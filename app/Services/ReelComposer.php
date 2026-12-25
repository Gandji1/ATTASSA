<?php

namespace App\Services;

use RuntimeException;

/**
 * Montage d'un reel avec ffmpeg : effets (filtre, vitesse, miroir, volume, découpe), duo, collage (stitch) et « utiliser ce son ».
 * Tout travaille sur des fichiers locaux ; le résultat est un MP4 H.264/AAC de 720 px (HD) ou 1080 px (Full HD) de haut au plus.
 *
 * Toile des duos et collages : en portrait 404 × 720 en HD, 606 × 1080 en Full HD (9:16) ; en paysage 1280 × 720 et 1920 × 1080 (16:9) — au choix du membre (option « orientation »).
 * Un reel ordinaire garde les proportions de la vidéo filmée ou importée, portrait comme paysage.
 * Textes et autocollants : images PNG rognées à leur contenu, posées par leur centre et animées par ffmpeg (entrée, mouvement continu, sortie).
 */
class ReelComposer
{
    public const W = 404;
    public const H = 720;
    public const MAX_SECONDS = 180;
    public const STITCH_MAX = 5.0;
    /** Fichiers « vidéo » fabriqués à partir d'un audio publié (voir audioCard). */
    public const AUDIO_CARD_DIR = 'reels/audio/';
    public const MAX_OVERLAYS = 10;
    /** Vidéos et photos enchaînées dans un même montage, et durée maximale d'une photo à l'écran (secondes). */
    public const MAX_CLIPS = 20;
    public const PHOTO_MAX = 15.0;
    /** Qualités proposées : hauteur de l'image finale. */
    public const QUALITIES = ['hd' => 720, 'fhd' => 1080];
    /** Hauteur (px) de la toile sur laquelle le navigateur dessine les textes : sert à régler la taille des images posées. */
    public const OVERLAY_FRAME = 1080;
    public const ANIM_IN = ['none', 'fade', 'slide_up', 'slide_down', 'slide_left', 'slide_right', 'pop', 'zoom', 'write'];
    public const ANIM_OUT = ['none', 'fade'];
    public const ANIM_LOOP = ['none', 'float', 'pulse', 'bounce', 'shake', 'wiggle'];
    private const ANIM_SECS = 0.45;

    /** Dimensions de la toile du montage en cours (duo, collage). */
    private int $cw = self::W;
    private int $ch = self::H;
    /** Toile en paysage (16:9) plutôt qu'en portrait (9:16). */
    private bool $land = false;

    /** Filtres de couleur proposés (ffmpeg). « none » : image d'origine. */
    public const FILTERS = [
        'none'  => null,
        'noir'  => 'hue=s=0,eq=contrast=1.1',
        'sepia' => 'colorchannelmixer=.393:.769:.189:0:.349:.686:.168:0:.272:.534:.131',
        'chaud' => 'colorbalance=rs=.12:bs=-.12,eq=saturation=1.15',
        'froid' => 'colorbalance=rs=-.1:bs=.14,eq=saturation=1.05',
        'vif'   => 'eq=saturation=1.55:contrast=1.08',
        'fade'  => 'eq=saturation=.7:contrast=.88:brightness=.05',
        'cinema'   => 'eq=contrast=1.12:saturation=1.12:brightness=-.02,colorbalance=rs=.06:bs=-.08:rh=-.04:bh=.08',
        'vintage'  => 'colorchannelmixer=.5:.4:.1:0:.3:.55:.15:0:.2:.35:.35,eq=contrast=.95:saturation=1.2,noise=alls=6:allf=t',
        'vhs'      => 'eq=saturation=1.3:contrast=1.08,noise=alls=10:allf=t,gblur=sigma=0.7',
        'glow'     => 'eq=brightness=.05:contrast=.95:saturation=1.1,gblur=sigma=0.6',
        'drama'    => 'eq=contrast=1.3:saturation=.85:brightness=-.03',
        'neon'     => 'eq=saturation=1.9:contrast=1.15,hue=h=8',
        'lissage'  => 'gblur=sigma=0.6,eq=saturation=1.05:brightness=.03',
        'vignette' => 'vignette=angle=PI/4,eq=contrast=1.05',
        'glitch'   => 'rgbashift=rh=-5:bh=5:gv=2,noise=alls=14:allf=t+u',
        'chroma'   => 'chromashift=cbh=-4:crh=4,eq=saturation=1.2',
        'negatif'  => 'negate',
        'contour'  => 'edgedetect=mode=colormix:high=0.12:low=0.04',
        'dore'     => 'colorbalance=rs=.18:gs=.06:bs=-.2:rm=.1:bm=-.1,eq=saturation=1.2:contrast=1.05',
        'nuit'     => 'colorbalance=rs=-.15:bs=.2:bm=.08,eq=brightness=-.04:saturation=1.1',
        'rose'     => 'colorbalance=rs=.12:bs=.1:gs=-.08,eq=saturation=1.2',
        'pastel'   => 'eq=saturation=.7:brightness=.07:contrast=.88',
        'contraste' => 'hue=s=0,eq=contrast=1.5:brightness=-.02',
    ];
    /** Mouvements donnés à l'image d'un reel simple (la vidéo bouge doucement, en rythme ou par à-coups). */
    public const MOTIONS = ['none', 'zoom_in', 'zoom_out', 'pulse', 'shake', 'swing'];
    /** Effets de voix appliqués à la voix du membre. */
    public const VOICES = ['none', 'aigu', 'grave', 'echo', 'stade', 'radio', 'robot', 'clair'];
    /** Transitions du collage entre l'extrait de l'original et la vidéo du membre (noms xfade de ffmpeg). */
    public const TRANSITIONS = ['none', 'fade', 'fadeblack', 'fadewhite', 'slideleft', 'slideright', 'zoomin', 'circleopen', 'wipeleft', 'pixelize', 'dissolve'];
    private const TRANSITION_SECS = 0.6;
    public const SPEEDS = [0.5, 0.75, 1.0, 1.5, 2.0];
    public const LAYOUTS = ['side', 'stack', 'pip'];

    public function __construct(private VideoProcessor $ff) {}

    /**
     * @param array{mode:string,clip:string,orig?:?string,sound?:?string,out:string,tmp:string,opts:array} $spec
     *   opts : overlays [{file, a, b}] (images PNG posées de a % à b % de la partie du membre), trim_start, trim_end, filter, speed, mirror, vol_own (0–2), vol_other (0–2), layout, stitch_start, stitch_end, sound_start
     * @return array{duration:float}
     */
    public function compose(array $spec): array
    {
        $o = $spec['opts'];
        $tmp = $spec['tmp'];
        $mode = $spec['mode'];
        $q = $this->quality($o);
        $this->canvas($o);
        $volOwn = $this->vol($o['vol_own'] ?? 1);
        $volOther = $this->vol($o['vol_other'] ?? 1);

        // 1. Sa propre vidéo : découpe, miroir, filtre, vitesse, volume de la voix
        $own = $tmp.'/own.mp4';
        $this->normalize($spec['clip'], $own, [
            'start' => $this->num($o['trim_start'] ?? null), 'end' => $this->num($o['trim_end'] ?? null),
            'vf' => $this->vf($o), 'speed' => $this->speed($o['speed'] ?? 1), 'volume' => $volOwn, 'height' => self::QUALITIES[$q],
            'voice' => $this->voice($o['voice'] ?? 'none'),
        ]);
        $info = $this->ff->probe($own);
        $d = (float) ($info['duration_f'] ?? 0);
        $ownD = $d; $offset = 0.0;
        if ($d < 0.5) throw new RuntimeException('La vidéo est trop courte.');
        // Fondu au début et à la fin, zoom doux (reels simples, sons et réponses : un duo ou un collage garde son image fixe)
        $motion = in_array($o['motion'] ?? 'none', self::MOTIONS, true) ? ($o['motion'] ?? 'none') : 'none';
        if ($motion === 'none' && ! empty($o['kenburns'])) $motion = 'zoom_in';     // ancien réglage « zoom doux »
        if (! in_array($mode, ['duet', 'stitch'], true) && (! empty($o['fade_io']) || $motion !== 'none')) {
            $fx = $tmp.'/fx.mp4';
            $this->finish($own, $fx, $d, ! empty($o['fade_io']), $motion);
            if (! @rename($fx, $own)) copy($fx, $own);
        }

        // 2. Selon le mode
        switch ($mode) {
            case 'duet':
                if (! $spec['orig']) throw new RuntimeException('La vidéo d\'origine est introuvable.');
                $d = min($d, (float) self::MAX_SECONDS); $ownD = $d;
                // La vidéo d'origine suit la sienne : même début après découpe, même vitesse (elles restent synchronisées)
                $speed = $this->speed($o['speed'] ?? 1);
                $ts = max(0.0, (float) ($o['trim_start'] ?? 0));
                $orig = $tmp.'/orig.mp4';
                $this->normalize($spec['orig'], $orig, ['start' => $ts, 'end' => $ts + $d * $speed + 0.3, 'vf' => '', 'speed' => $speed, 'volume' => $volOther, 'height' => 0]);
                $this->duet($own, $orig, in_array($o['layout'] ?? 'side', self::LAYOUTS, true) ? $o['layout'] : 'side', $d, $spec['out']);
                break;

            case 'stitch':
                if (! $spec['orig']) throw new RuntimeException('La vidéo d\'origine est introuvable.');
                $a = max(0.0, (float) ($o['stitch_start'] ?? 0));
                $b = min((float) ($o['stitch_end'] ?? $a + self::STITCH_MAX), $a + self::STITCH_MAX);
                if ($b - $a < 0.5) throw new RuntimeException('L\'extrait gardé de la vidéo d\'origine est trop court.');
                $seg = $tmp.'/seg.mp4';
                $this->normalize($spec['orig'], $seg, ['start' => $a, 'end' => $b, 'vf' => '', 'speed' => 1.0, 'volume' => $volOther, 'height' => 0]);
                $segInfo = $this->ff->probe($seg);
                $segD = (float) ($segInfo['duration_f'] ?? ($b - $a));
                // Transition entre l'extrait et la vidéo du membre : les deux se chevauchent pendant $T secondes
                $tr = in_array($o['transition'] ?? 'none', self::TRANSITIONS, true) ? $o['transition'] : 'none';
                $T = ($tr !== 'none' && $segD >= 1.2 && $d >= 1.2) ? min(self::TRANSITION_SECS, $segD / 2, $d / 2) : 0.0;
                $offset = $segD - $T;
                $d = $offset + $d;
                $this->stitch($seg, $own, $spec['out'], $tr, $T, $segD);
                break;

            case 'sound':
                if (! $spec['sound']) throw new RuntimeException('Le son est introuvable.');
                $d = min($d, (float) self::MAX_SECONDS); $ownD = $d;
                $this->mixSound($own, $spec['sound'], (float) ($o['sound_start'] ?? 0), $volOther, $d, $spec['out']);
                break;

            default:
                $d = min($d, (float) self::MAX_SECONDS); $ownD = $d;
                if (! @rename($own, $spec['out'])) copy($own, $spec['out']);
        }

        if (! is_file($spec['out']) || filesize($spec['out']) === 0) throw new RuntimeException('Le montage de la vidéo a échoué.');

        // 3. Textes et autocollants : images transparentes posées sur la vidéo pendant leur plage d'affichage
        if (! empty($o['overlays'])) {
            $withText = $tmp.'/texte.mp4';
            $this->overlay($spec['out'], array_slice((array) $o['overlays'], 0, self::MAX_OVERLAYS), $ownD, $offset, $withText);
            if (! @rename($withText, $spec['out'])) copy($withText, $spec['out']);
        }
        $final = $this->ff->probe($spec['out']);
        if (($final['duration_f'] ?? 0) > self::MAX_SECONDS + 1) throw new RuntimeException('Le reel dépasse 3 minutes : raccourcissez la vidéo.');
        return ['duration' => (float) ($final['duration_f'] ?? $d)];
    }

    /** Toile du montage d'après la qualité et le format choisis. */
    private function canvas(array $o): void
    {
        $this->ch = self::QUALITIES[$this->quality($o)];
        $this->land = ($o['orientation'] ?? 'portrait') === 'landscape';
        $this->cw = $this->land ? (int) (round($this->ch * 16 / 9 / 2) * 2) : ($this->ch === self::H ? self::W : (int) (round($this->ch * self::W / self::H / 2) * 2));
    }

    /**
     * Enchaîne des vidéos et des photos, dans l'ordre choisi par le membre, en une seule vidéo au format de la toile. Ce qui n'a
     * pas la même forme est posé entier sur sa propre image floutée. Chaque morceau est fabriqué seul (la mémoire ne grandit pas
     * avec leur nombre), puis mis bout à bout ; le son reste non compressé jusque-là pour qu'aucun blanc ne s'entende entre deux.
     * @param array<int,array{file:string,photo:bool,start?:mixed,end?:mixed}> $items  start/end : extrait gardé d'une vidéo, temps d'affichage d'une photo
     * @return bool au moins une vidéo apporte du son
     */
    public function sequence(array $items, array $o, string $tmp, string $out): bool
    {
        if (! $items) throw new RuntimeException('Aucune vidéo ni photo à assembler.');
        $this->canvas($o);
        $W = $this->cw; $H = $this->ch;
        $bw = (int) round($W / 8) * 2; $bh = (int) round($H / 8) * 2;          // le fond flouté est calculé en petit : bien plus rapide
        $total = 0.0; $sonore = false; $liste = '';

        foreach (array_values($items) as $i => $it) {
            $file = $it['file'];
            $start = max(0.0, (float) ($it['start'] ?? 0));
            $end = $this->num($it['end'] ?? null);
            if (! empty($it['photo'])) {
                $len = max(0.5, min(self::PHOTO_MAX, $end !== null ? $end - $start : 3.0));
                $in = ['-loop', '1', '-framerate', '30', '-t', $this->t($len), '-i', $file];
                $hasAudio = false;
            } else {
                $hasAudio = $this->ff->probe($file)['audio_codec'] !== null;
                $duree = $this->ff->duration($file);
                if (! $duree) {
                    // Enregistrement de navigateur (WebM) sans durée écrite : une simple recopie la calcule
                    $copie = $tmp.'/copie'.$i.'.mkv';
                    $this->ff->ffmpeg(['-i', $file, '-map', '0:v:0', '-map', '0:a:0?', '-c', 'copy', $copie]);
                    $file = $copie; $duree = $this->ff->duration($file);
                }
                if (! $duree) throw new RuntimeException('La durée d\'une des vidéos est illisible.');
                $len = min($end ?? $duree, $duree) - $start;
                $in = [...($start > 0 ? ['-ss', $this->t($start)] : []), '-i', $file];
                $sonore = $sonore || $hasAudio;
            }
            $len = floor($len * 30 + 0.001) / 30;
            if ($len < 0.2) throw new RuntimeException('Un des morceaux gardés est trop court.');
            $total += $len;
            if ($total > self::MAX_SECONDS + 0.5) throw new RuntimeException('Le reel dépasse 3 minutes : raccourcissez la vidéo.');
            if (! $hasAudio) array_push($in, '-f', 'lavfi', '-i', 'anullsrc=r=48000:cl=stereo');

            $g = "[0:v]scale=w='trunc(iw*sar/2)*2':h='trunc(ih/2)*2':out_range=tv,format=yuv420p,setsar=1,split[a][b];"
               ."[a]scale={$bw}:{$bh}:force_original_aspect_ratio=increase,crop={$bw}:{$bh},boxblur=6:2,scale={$W}:{$H},eq=brightness=-0.12[bg];"
               ."[b]scale={$W}:{$H}:force_original_aspect_ratio=decrease:force_divisible_by=2[fg];"
               .'[bg][fg]overlay=(W-w)/2:(H-h)/2,setsar=1,fps=30,tpad=stop_mode=clone:stop_duration='.$this->t($len).',format=yuv420p,'
               .'setparams=range=tv:color_primaries=bt709:color_trc=bt709:colorspace=bt709[v];'
               .'['.($hasAudio ? 0 : 1).':a]aresample=48000:async=1:first_pts=0,aformat=sample_fmts=s16:channel_layouts=stereo,apad[s]';
            $part = $tmp.'/part'.$i.'.mov';
            $this->ff->ffmpeg([...$in, '-filter_complex', $g, '-map', '[v]', '-map', '[s]', '-t', $this->t($len), '-map_metadata', '-1',
                '-c:v', 'libx264', '-preset', 'veryfast', '-crf', '20', '-pix_fmt', 'yuv420p', '-g', '60', '-video_track_timescale', '15360',
                '-c:a', 'pcm_s16le', $part]);
            $liste .= "file '".$part."'\n";
        }

        file_put_contents($tmp.'/liste.txt', $liste);
        $this->ff->ffmpeg(['-f', 'concat', '-safe', '0', '-i', $tmp.'/liste.txt', '-map', '0:v:0', '-map', '0:a:0', '-map_metadata', '-1',
            '-c:v', 'copy', '-c:a', 'aac', '-b:a', '128k', '-movflags', '+faststart', $out]);
        foreach (glob($tmp.'/part*.mov') ?: [] as $f) @unlink($f);
        return $sonore;
    }

    /** Retire la piste son (suite de photos sans musique : un silence ne doit pas devenir un « son original » réutilisable). */
    public function dropAudio(string $in, string $out): void
    {
        $this->ff->ffmpeg(['-i', $in, '-map', '0:v:0', '-c', 'copy', '-an', '-movflags', '+faststart', $out]);
    }

    /**
     * Découpe, effets et uniformisation (30 images/s, son stéréo 48 kHz ; un silence est ajouté si la vidéo n'a pas de son).
     * @param array{start:?float,end:?float,vf:string,speed:float,volume:float,height:int} $p  (height : plafond de hauteur en pixels, 0 = taille d'origine)
     */
    private function normalize(string $in, string $out, array $p): void
    {
        $info = $this->ff->probe($in);
        $hasAudio = $info['audio_codec'] !== null;
        $args = [];
        if ($p['start'] !== null && $p['start'] > 0) { $args[] = '-ss'; $args[] = $this->t($p['start']); }
        if ($p['end'] !== null) {
            $len = $p['end'] - ($p['start'] ?? 0);
            if ($len > 0.1) { $args[] = '-t'; $args[] = $this->t($len); }
        }
        array_push($args, '-i', $in);
        if (! $hasAudio) array_push($args, '-f', 'lavfi', '-i', 'anullsrc=r=48000:cl=stereo');

        $vf = array_filter([$p['vf'], 'setpts=PTS/'.$this->t($p['speed']), 'fps=30', 'setsar=1']);
        if ($p['height']) $vf[] = 'scale=-2:min('.(int) $p['height'].'\,ih)';
        $vf[] = 'format=yuv420p';
        if ($p['height']) $vf[] = 'scale=trunc(iw/2)*2:trunc(ih/2)*2';
        $af = [];
        if (! empty($p['voice'])) { $af[] = 'aresample=48000'; $af[] = $p['voice']; }
        if (abs($p['speed'] - 1.0) > 0.01) $af[] = 'atempo='.$this->t($p['speed']);
        $af[] = 'volume='.$this->t($p['volume']);
        $af[] = 'aresample=48000';
        $af[] = 'aformat=channel_layouts=stereo';

        array_push($args, '-map', '0:v:0', '-map', $hasAudio ? '0:a:0' : '1:a:0', '-map_metadata', '-1',
            '-vf', implode(',', $vf), '-af', implode(',', $af));
        if (! $hasAudio) $args[] = '-shortest';
        array_push($args, '-c:v', 'libx264', '-preset', 'veryfast', '-crf', (string) (int) config('media.video.crf'), '-pix_fmt', 'yuv420p',
            '-c:a', 'aac', '-b:a', '128k', '-movflags', '+faststart', $out);
        $this->ff->ffmpeg($args);
    }

    /** Duo : la vidéo d'origine et la sienne, jouées ensemble. */
    private function duet(string $own, string $orig, string $layout, float $d, string $out): void
    {
        $W = $this->cw; $H = $this->ch; $k = $H / self::H;
        $cover = fn (int $w, int $h) => "scale={$w}:{$h}:force_original_aspect_ratio=increase,crop={$w}:{$h},setsar=1";
        $half = intdiv($W, 2); $hh = intdiv($H, 2); $mg = (int) round(12 * $k);
        $v = match ($layout) {
            // Côte à côte : l'original à gauche, soi à droite, chacun entier (bandes noires en haut et en bas)
            // (en paysage, chacun occupe toute la hauteur de sa moitié)
            'side'  => $this->land
                ? "[1:v]{$cover($half, $H)}[o];[0:v]{$cover($half, $H)}[m];[o][m]hstack=inputs=2[v]"
                : "[1:v]{$cover($half, intdiv($H, 2))}[o];[0:v]{$cover($half, intdiv($H, 2))}[m];[o][m]hstack=inputs=2,pad={$W}:{$H}:0:".intdiv($H - intdiv($H, 2), 2).':black[v]',
            // L'un au-dessus de l'autre : l'original en haut, soi en bas
            'stack' => "[1:v]{$cover($W, $hh)}[o];[0:v]{$cover($W, $hh)}[m];[o][m]vstack=inputs=2[v]",
            // Réaction : soi en plein écran, l'original en petite fenêtre en bas à droite
            default => "[0:v]{$cover($W, $H)}[m];[1:v]{$cover((int) round(($this->land ? 232 : 130) * $k / 2) * 2, (int) round(($this->land ? 130 : 232) * $k / 2) * 2)}[o];[m][o]overlay=W-w-{$mg}:H-h-{$mg}[v]",
        };
        $a = '[0:a]aresample=48000,aformat=channel_layouts=stereo[a0];[1:a]aresample=48000,aformat=channel_layouts=stereo[a1];[a0][a1]amix=inputs=2:duration=first:normalize=0[a]';
        $this->ff->ffmpeg(['-i', $own, '-i', $orig, '-filter_complex', $v.';'.$a, '-map', '[v]', '-map', '[a]', '-t', $this->t($d), '-map_metadata', '-1',
            '-c:v', 'libx264', '-preset', 'veryfast', '-crf', (string) (int) config('media.video.crf'), '-pix_fmt', 'yuv420p', '-r', '30',
            '-c:a', 'aac', '-b:a', '128k', '-movflags', '+faststart', $out]);
    }

    /**
     * Pose chaque image (PNG transparent) de $a % à $b % de la partie du membre (décalée de $offset s pour un collage).
     * Une image « rognée » (cx, cy en % de la vidéo) est posée par son centre et peut être animée ; une image sans position couvre toute la vidéo.
     * @param array<int,array{file:string,a:float|int,b:float|int,cx?:?float,cy?:?float,in?:string,out?:string,loop?:string}> $items
     */
    private function overlay(string $in, array $items, float $ownD, float $offset, string $out): void
    {
        $info = $this->ff->probe($in);
        $w = (int) ($info['width'] ?? 0); $h = (int) ($info['height'] ?? 0);
        if ($w < 2 || $h < 2) throw new RuntimeException('Impossible de lire la taille de la vidéo.');
        $args = ['-i', $in]; $g = []; $last = '0:v'; $n = 0;
        foreach ($items as $it) {
            if (! is_file($it['file'] ?? '')) throw new RuntimeException('Un texte ou un autocollant est introuvable.');
            $n++;
            $a = $offset + max(0.0, min(100.0, (float) $it['a'])) / 100 * $ownD;
            $b = $offset + max(0.0, min(100.0, (float) $it['b'])) / 100 * $ownD;
            if ($b - $a < 0.1) $b = $a + 0.1;
            $en = "enable='between(t,".$this->t($a).','.$this->t($b).")'";

            $size = @getimagesize($it['file']) ?: [0, 0];
            if (! isset($it['cx'], $it['cy']) || $size[0] < 2 || $size[1] < 2) {
                // Image pleine vidéo (anciens montages) : posée telle quelle
                array_push($args, '-i', $it['file']);
                $g[] = "[{$n}:v]format=rgba,scale={$w}:{$h}[o{$n}]";
                $g[] = "[{$last}][o{$n}]overlay=0:0:format=auto:{$en}[v{$n}]";
                $last = "v{$n}";
                continue;
            }
            [$chain, $x, $y, $secs] = $this->animatedOverlay($it, $size, $w, $h, $a, $b);
            if ($secs === null) array_push($args, '-i', $it['file']);
            else array_push($args, '-loop', '1', '-framerate', '30', '-t', $this->t($secs), '-i', $it['file']);
            $g[] = "[{$n}:v]{$chain}[o{$n}]";
            $g[] = "[{$last}][o{$n}]overlay=x='{$x}':y='{$y}':eval=frame:format=auto:{$en}[v{$n}]";
            $last = "v{$n}";
        }
        if ($n === 0) return;
        array_push($args, '-filter_complex', implode(';', $g), '-map', "[{$last}]", '-map', '0:a?', '-map_metadata', '-1',
            '-c:v', 'libx264', '-preset', 'veryfast', '-crf', (string) (int) config('media.video.crf'), '-pix_fmt', 'yuv420p',
            '-c:a', 'copy', '-movflags', '+faststart', $out);
        $this->ff->ffmpeg($args);
    }

    /**
     * Filtres et expressions de position d'une image animée.
     * @return array{0:string,1:string,2:string,3:?float} [chaîne de filtres, x, y, durée de l'entrée à fournir (null = image fixe)]
     */
    private function animatedOverlay(array $it, array $size, int $w, int $h, float $a, float $b): array
    {
        $in = in_array($it['in'] ?? 'none', self::ANIM_IN, true) ? $it['in'] : 'none';
        $out = in_array($it['out'] ?? 'none', self::ANIM_OUT, true) ? $it['out'] : 'none';
        $loop = in_array($it['loop'] ?? 'none', self::ANIM_LOOP, true) ? $it['loop'] : 'none';
        $k = $h / self::OVERLAY_FRAME;
        $tw = max(2, (int) round($size[0] * $k)); $th = max(2, (int) round($size[1] * $k));
        $cx = round(max(0.0, min(100.0, (float) $it['cx'])) / 100 * $w, 1);
        $cy = round(max(0.0, min(100.0, (float) $it['cy'])) / 100 * $h, 1);
        $D = self::ANIM_SECS; $A = $this->t($a);
        // progression de l'entrée (0 → 1) et son inverse adouci
        $p = "min(1,max(0,(t-{$A})/{$D}))";
        $rest = "pow(1-{$p},3)";

        $sc = '1';                      // facteur d'échelle
        $dx = '0'; $dy = '0';           // décalage de position (pixels)
        switch ($in) {
            case 'slide_up':    $dy = "{$h}*.12*{$rest}"; break;
            case 'slide_down':  $dy = "-{$h}*.12*{$rest}"; break;
            case 'slide_left':  $dx = "{$w}*.3*{$rest}"; break;
            case 'slide_right': $dx = "-{$w}*.3*{$rest}"; break;
            case 'pop':         $sc = "(1+2.70158*pow({$p}-1,3)+1.70158*pow({$p}-1,2))"; break;
            case 'zoom':        $sc = "(.5+.5*(1-{$rest}))"; break;
        }
        $rot = false;
        switch ($loop) {
            case 'float':  $dy .= "-{$h}*.012*sin(2*PI*t*.6)"; break;
            case 'bounce': $dy .= "-{$h}*.035*abs(sin(PI*t*1.4))"; break;
            case 'shake':  $dx .= "+{$w}*.006*sin(t*55)"; break;
            case 'pulse':  $sc = "({$sc})*(1+.07*sin(2*PI*t*1.2))"; break;
            case 'wiggle': $rot = true; break;
        }
        $scaled = $sc !== '1';
        $f = ['format=rgba'];
        if ($in === 'write') $f[] = "geq=r='r(X,Y)':g='g(X,Y)':b='b(X,Y)':a='if(lte(X,W*min(1,max(0,(T-{$A})/".$this->t($D * 2)."))),alpha(X,Y),0)'";
        $f[] = $scaled
            ? "scale=w='max(2,round({$tw}*({$sc})))':h='max(2,round({$th}*({$sc})))':eval=frame"
            : "scale={$tw}:{$th}";
        if ($rot) $f[] = "rotate=a='.07*sin(8*t)':c=none:ow='ceil(hypot(iw,ih))':oh='ceil(hypot(iw,ih))'";
        if ($in === 'fade') $f[] = 'fade=t=in:st='.$A.':d='.$this->t($D).':alpha=1';
        if ($out === 'fade') $f[] = 'fade=t=out:st='.$this->t(max($a, $b - $D)).':d='.$this->t($D).':alpha=1';

        $animated = $in !== 'none' || $loop !== 'none' || $out === 'fade';
        // Entrée seule : l'image n'a besoin d'être animée que pendant l'entrée, puis la dernière image est répétée
        $needsAll = $loop !== 'none' || $out === 'fade';
        $secs = ! $animated ? null : ($needsAll ? $b + 0.2 : $a + ($in === 'write' ? $D * 2 : $D) + 0.2);
        return [implode(',', $f), "{$cx}-w/2+({$dx})", "{$cy}-h/2+({$dy})", $secs];
    }

    /** Fondu au début et à la fin, mouvement de l'image (zoom, pulsation, tremblement, balancier) : une passe sur la vidéo du membre. */
    private function finish(string $in, string $out, float $d, bool $fade, string $motion): void
    {
        $info = $this->ff->probe($in);
        $w = (int) ($info['width'] ?? 0); $h = (int) ($info['height'] ?? 0);
        $vf = []; $af = [];
        if ($motion !== 'none' && $w >= 2 && $h >= 2) {
            $frames = max(1, (int) round($d * 30));
            $zp = fn (string $z, string $x = "iw/2-(iw/zoom/2)", string $y = "ih/2-(ih/zoom/2)") => "scale=".($w * 2).":".($h * 2).",zoompan=z='{$z}':x='{$x}':y='{$y}':d=1:s={$w}x{$h}:fps=30";
            $vf[] = match ($motion) {
                'zoom_in'  => $zp("1+.12*on/{$frames}"),                                        // de 100 % à 112 %
                'zoom_out' => $zp("1.12-.12*on/{$frames}"),
                'pulse'    => $zp('1+.06*pow(sin(on/30*PI*1.6),2)'),                            // battement régulier
                'shake'    => $zp('1.07', "iw/2-(iw/zoom/2)+iw*.011*sin(on*1.9)", "ih/2-(ih/zoom/2)+ih*.011*cos(on*2.3)"),
                default    => "rotate=a='.035*sin(t*2.2)':c=black:ow=iw:oh=ih,crop=iw*.88:ih*.88,scale={$w}:{$h}",   // balancier
            };
        }
        if ($fade) {
            $fd = min(0.4, $d / 4);
            $vf[] = 'fade=t=in:st=0:d='.$this->t($fd); $vf[] = 'fade=t=out:st='.$this->t(max(0.0, $d - $fd)).':d='.$this->t($fd);
            $af[] = 'afade=t=in:st=0:d='.$this->t($fd); $af[] = 'afade=t=out:st='.$this->t(max(0.0, $d - $fd)).':d='.$this->t($fd);
        }
        $vf[] = 'format=yuv420p';
        $args = ['-i', $in, '-vf', implode(',', $vf)];
        if ($af) array_push($args, '-af', implode(',', $af));
        array_push($args, '-map', '0:v:0', '-map', '0:a?', '-map_metadata', '-1', '-c:v', 'libx264', '-preset', 'veryfast', '-crf', (string) (int) config('media.video.crf'),
            '-pix_fmt', 'yuv420p', '-c:a', 'aac', '-b:a', '128k', '-movflags', '+faststart', $out);
        $this->ff->ffmpeg($args);
    }

    private function quality(array $o): string { return array_key_exists($o['quality'] ?? '', self::QUALITIES) ? $o['quality'] : 'hd'; }

    /** Collage : l'extrait de la vidéo d'origine, puis la sienne. */
    private function stitch(string $seg, string $own, string $out, string $transition = 'none', float $T = 0.0, float $segD = 0.0): void
    {
        $W = $this->cw; $H = $this->ch;
        $c = "scale={$W}:{$H}:force_original_aspect_ratio=increase,crop={$W}:{$H},setsar=1,fps=30";
        $a = 'aresample=48000,aformat=channel_layouts=stereo';
        $g = $T > 0
            // Transition : les deux vidéos se chevauchent (image : xfade, son : acrossfade)
            ? "[0:v]{$c}[v0];[1:v]{$c}[v1];[0:a]{$a}[a0];[1:a]{$a}[a1];[v0][v1]xfade=transition={$transition}:duration=".$this->t($T).':offset='.$this->t(max(0.0, $segD - $T - 0.05))."[v];[a0][a1]acrossfade=d=".$this->t($T)."[a]"
            : "[0:v]{$c}[v0];[1:v]{$c}[v1];[0:a]{$a}[a0];[1:a]{$a}[a1];[v0][a0][v1][a1]concat=n=2:v=1:a=1[v][a]";
        $this->ff->ffmpeg(['-i', $seg, '-i', $own, '-filter_complex', $g, '-map', '[v]', '-map', '[a]', '-map_metadata', '-1',
            '-c:v', 'libx264', '-preset', 'veryfast', '-crf', (string) (int) config('media.video.crf'), '-pix_fmt', 'yuv420p',
            '-c:a', 'aac', '-b:a', '128k', '-movflags', '+faststart', $out]);
    }

    /** « Utiliser ce son » : la piste choisie (à partir de $start) est mélangée à l'audio de sa propre vidéo. */
    private function mixSound(string $own, string $sound, float $start, float $vol, float $d, string $out): void
    {
        $g = '[1:a]volume='.$this->t($vol).',aresample=48000,aformat=channel_layouts=stereo,apad[s];'
           . '[0:a]aresample=48000,aformat=channel_layouts=stereo[m];[m][s]amix=inputs=2:duration=first:normalize=0[a]';
        $args = ['-i', $own];
        if ($start > 0) array_push($args, '-ss', $this->t($start));
        array_push($args, '-i', $sound, '-filter_complex', $g, '-map', '0:v:0', '-map', '[a]', '-t', $this->t($d), '-map_metadata', '-1',
            '-c:v', 'copy', '-c:a', 'aac', '-b:a', '128k', '-movflags', '+faststart', $out);
        $this->ff->ffmpeg($args);
    }

    /**
     * La « vidéo » d'un audio publié : une image fixe (pochette ou dégradé) avec le dessin de son onde, et le son. C'est elle qui
     * sert d'original aux duos et aux collages. Tout ce qui compte tient au centre : la disposition haut / bas rogne le haut et
     * le bas. Deux images par seconde suffisent : le fichier reste à peine plus lourd que l'audio (données mobiles).
     * @param string $audio son AAC déjà vérifié (SoundImporter)  @param ?string $image pochette, facultative
     */
    public function audioCard(string $audio, ?string $image, string $still, string $out): void
    {
        $wave = '[1:a]aformat=channel_layouts=mono,showwavespic=s=600x150:colors=white:scale=sqrt[w]';
        if ($image) {
            $input = ['-i', $image];
            $g = '[0:v]split[a][b];[a]scale=720:1280:force_original_aspect_ratio=increase,crop=720:1280,boxblur=30:2,eq=brightness=-0.25[bg];'
               . '[b]scale=440:440:force_original_aspect_ratio=decrease[fg];[bg][fg]overlay=(W-w)/2:340+(440-h)/2[c];'.$wave.';[c][w]overlay=(W-w)/2:800,format=yuvj420p';
        } else {
            $input = ['-f', 'lavfi', '-i', 'gradients=s=720x1280:c0=0xF97316:c1=0x8B5CF6:x0=0:y0=0:x1=720:y1=1280:d=1:speed=0.00001'];
            $g = $wave.';[0:v][w]overlay=(W-w)/2:(H-h)/2,format=yuvj420p';
        }
        $this->ff->ffmpeg([...$input, '-i', $audio, '-filter_complex', $g, '-frames:v', '1', '-q:v', '4', $still]);
        $this->ff->ffmpeg(['-loop', '1', '-framerate', '2', '-i', $still, '-i', $audio, '-map', '0:v:0', '-map', '1:a:0', '-map_metadata', '-1',
            '-c:v', 'libx264', '-preset', 'veryfast', '-tune', 'stillimage', '-crf', (string) (int) config('media.video.crf'), '-pix_fmt', 'yuv420p', '-r', '2', '-g', '20',
            '-c:a', 'copy', '-shortest', '-movflags', '+faststart', $out]);
    }

    /** Extrait la piste audio d'une vidéo (AAC) ; false si elle n'a pas de son. */
    public function extractAudio(string $video, string $out): bool
    {
        $info = $this->ff->probe($video);
        if ($info['audio_codec'] === null) return false;
        $this->ff->ffmpeg(['-i', $video, '-vn', '-map', '0:a:0', '-map_metadata', '-1', '-c:a', 'aac', '-b:a', '96k', '-movflags', '+faststart', $out]);
        return is_file($out) && filesize($out) > 0;
    }

    private function vf(array $o): string
    {
        $parts = [];
        if (! empty($o['mirror'])) $parts[] = 'hflip';
        $f = self::FILTERS[$o['filter'] ?? 'none'] ?? null;
        if ($f) $parts[] = $f;
        return implode(',', $parts);
    }

    /** Chaîne de filtres audio d'un effet de voix (null = voix naturelle). La hauteur change sans changer la vitesse. */
    private function voice(string $v): ?string
    {
        return match ($v) {
            'aigu'  => 'asetrate=60000,aresample=48000,atempo=0.8',
            'grave' => 'asetrate=38400,aresample=48000,atempo=1.25',
            'echo'  => 'aecho=0.8:0.85:70|140:0.4|0.25',
            'stade' => 'aecho=0.8:0.9:400|800:0.3|0.2',
            'radio' => 'highpass=f=450,lowpass=f=3000,acompressor=threshold=0.1:ratio=4,volume=1.3',
            'robot' => "afftfilt=real='hypot(re,im)':imag='0':win_size=512:overlap=0.75",
            'clair' => 'highpass=f=90,afftdn=nf=-30,acompressor=threshold=0.15:ratio=3:makeup=2',
            default => null,
        };
    }

    private function speed($s): float { $s = (float) $s; return in_array($s, self::SPEEDS, true) ? $s : 1.0; }
    private function vol($v): float { return max(0.0, min(2.0, (float) $v)); }
    private function num($v): ?float { return $v === null || $v === '' ? null : (float) $v; }
    private function t(float $v): string { return rtrim(rtrim(number_format($v, 3, '.', ''), '0'), '.') ?: '0'; }
}
