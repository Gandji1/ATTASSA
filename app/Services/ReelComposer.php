<?php

namespace App\Services;

use RuntimeException;

/**
 * Montage d'un reel avec ffmpeg : effets (filtre, vitesse, miroir, volume, découpe), duo, collage (stitch) et « utiliser ce son ».
 * Tout travaille sur des fichiers locaux ; le résultat est un MP4 H.264/AAC de 720 px de haut au plus (donc pas ré-encodé ensuite).
 *
 * Toile des duos et collages : 404 × 720 (9:16, pair, même plafond de 720 px que le reste de la plateforme).
 */
class ReelComposer
{
    public const W = 404;
    public const H = 720;
    public const MAX_SECONDS = 180;
    public const STITCH_MAX = 5.0;
    public const MAX_OVERLAYS = 10;

    /** Filtres de couleur proposés (ffmpeg). « none » : image d'origine. */
    public const FILTERS = [
        'none'  => null,
        'noir'  => 'hue=s=0,eq=contrast=1.1',
        'sepia' => 'colorchannelmixer=.393:.769:.189:0:.349:.686:.168:0:.272:.534:.131',
        'chaud' => 'colorbalance=rs=.12:bs=-.12,eq=saturation=1.15',
        'froid' => 'colorbalance=rs=-.1:bs=.14,eq=saturation=1.05',
        'vif'   => 'eq=saturation=1.55:contrast=1.08',
        'fade'  => 'eq=saturation=.7:contrast=.88:brightness=.05',
    ];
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
        $volOwn = $this->vol($o['vol_own'] ?? 1);
        $volOther = $this->vol($o['vol_other'] ?? 1);

        // 1. Sa propre vidéo : découpe, miroir, filtre, vitesse, volume de la voix
        $own = $tmp.'/own.mp4';
        $this->normalize($spec['clip'], $own, [
            'start' => $this->num($o['trim_start'] ?? null), 'end' => $this->num($o['trim_end'] ?? null),
            'vf' => $this->vf($o), 'speed' => $this->speed($o['speed'] ?? 1), 'volume' => $volOwn, 'height' => true,
        ]);
        $info = $this->ff->probe($own);
        $d = (float) ($info['duration_f'] ?? 0);
        $ownD = $d; $offset = 0.0;
        if ($d < 0.5) throw new RuntimeException('La vidéo est trop courte.');

        // 2. Selon le mode
        switch ($mode) {
            case 'duet':
                if (! $spec['orig']) throw new RuntimeException('La vidéo d\'origine est introuvable.');
                $d = min($d, (float) self::MAX_SECONDS); $ownD = $d;
                // La vidéo d'origine suit la sienne : même début après découpe, même vitesse (elles restent synchronisées)
                $speed = $this->speed($o['speed'] ?? 1);
                $ts = max(0.0, (float) ($o['trim_start'] ?? 0));
                $orig = $tmp.'/orig.mp4';
                $this->normalize($spec['orig'], $orig, ['start' => $ts, 'end' => $ts + $d * $speed + 0.3, 'vf' => '', 'speed' => $speed, 'volume' => $volOther, 'height' => false]);
                $this->duet($own, $orig, in_array($o['layout'] ?? 'side', self::LAYOUTS, true) ? $o['layout'] : 'side', $d, $spec['out']);
                break;

            case 'stitch':
                if (! $spec['orig']) throw new RuntimeException('La vidéo d\'origine est introuvable.');
                $a = max(0.0, (float) ($o['stitch_start'] ?? 0));
                $b = min((float) ($o['stitch_end'] ?? $a + self::STITCH_MAX), $a + self::STITCH_MAX);
                if ($b - $a < 0.5) throw new RuntimeException('L\'extrait gardé de la vidéo d\'origine est trop court.');
                $seg = $tmp.'/seg.mp4';
                $this->normalize($spec['orig'], $seg, ['start' => $a, 'end' => $b, 'vf' => '', 'speed' => 1.0, 'volume' => $volOther, 'height' => false]);
                $segInfo = $this->ff->probe($seg);
                $offset = (float) ($segInfo['duration_f'] ?? ($b - $a));
                $d = $offset + $d;
                $this->stitch($seg, $own, $spec['out']);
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

    /**
     * Découpe, effets et uniformisation (30 images/s, son stéréo 48 kHz ; un silence est ajouté si la vidéo n'a pas de son).
     * @param array{start:?float,end:?float,vf:string,speed:float,volume:float,height:bool} $p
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
        if ($p['height']) $vf[] = 'scale=-2:min('.(int) config('media.video.max_height').'\,ih)';
        $vf[] = 'format=yuv420p';
        if ($p['height']) $vf[] = 'scale=trunc(iw/2)*2:trunc(ih/2)*2';
        $af = [];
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
        $W = self::W; $H = self::H;
        $cover = fn (int $w, int $h) => "scale={$w}:{$h}:force_original_aspect_ratio=increase,crop={$w}:{$h},setsar=1";
        $half = intdiv($W, 2); $hh = intdiv($H, 2);
        $v = match ($layout) {
            // Côte à côte : l'original à gauche, soi à droite, chacun entier (bandes noires en haut et en bas)
            'side'  => "[1:v]{$cover($half, intdiv($H, 2))}[o];[0:v]{$cover($half, intdiv($H, 2))}[m];[o][m]hstack=inputs=2,pad={$W}:{$H}:0:".intdiv($H - intdiv($H, 2), 2).':black[v]',
            // L'un au-dessus de l'autre : l'original en haut, soi en bas
            'stack' => "[1:v]{$cover($W, $hh)}[o];[0:v]{$cover($W, $hh)}[m];[o][m]vstack=inputs=2[v]",
            // Réaction : soi en plein écran, l'original en petite fenêtre en bas à droite
            default => "[0:v]{$cover($W, $H)}[m];[1:v]{$cover(130, 232)}[o];[m][o]overlay=W-w-12:H-h-12[v]",
        };
        $a = '[0:a]aresample=48000,aformat=channel_layouts=stereo[a0];[1:a]aresample=48000,aformat=channel_layouts=stereo[a1];[a0][a1]amix=inputs=2:duration=first:normalize=0[a]';
        $this->ff->ffmpeg(['-i', $own, '-i', $orig, '-filter_complex', $v.';'.$a, '-map', '[v]', '-map', '[a]', '-t', $this->t($d), '-map_metadata', '-1',
            '-c:v', 'libx264', '-preset', 'veryfast', '-crf', (string) (int) config('media.video.crf'), '-pix_fmt', 'yuv420p', '-r', '30',
            '-c:a', 'aac', '-b:a', '128k', '-movflags', '+faststart', $out]);
    }

    /**
     * Pose chaque image (PNG transparent aux proportions de la vidéo) de $a % à $b % de la partie du membre (décalée de $offset s pour un collage).
     * @param array<int,array{file:string,a:float|int,b:float|int}> $items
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
            array_push($args, '-i', $it['file']);
            $g[] = "[{$n}:v]format=rgba,scale={$w}:{$h}[o{$n}]";
            $g[] = "[{$last}][o{$n}]overlay=0:0:format=auto:enable='between(t,".$this->t($a).','.$this->t($b).")'[v{$n}]";
            $last = "v{$n}";
        }
        if ($n === 0) return;
        array_push($args, '-filter_complex', implode(';', $g), '-map', "[{$last}]", '-map', '0:a?', '-map_metadata', '-1',
            '-c:v', 'libx264', '-preset', 'veryfast', '-crf', (string) (int) config('media.video.crf'), '-pix_fmt', 'yuv420p',
            '-c:a', 'copy', '-movflags', '+faststart', $out);
        $this->ff->ffmpeg($args);
    }

    /** Collage : l'extrait de la vidéo d'origine, puis la sienne. */
    private function stitch(string $seg, string $own, string $out): void
    {
        $W = self::W; $H = self::H;
        $c = "scale={$W}:{$H}:force_original_aspect_ratio=increase,crop={$W}:{$H},setsar=1,fps=30";
        $a = 'aresample=48000,aformat=channel_layouts=stereo';
        $g = "[0:v]{$c}[v0];[1:v]{$c}[v1];[0:a]{$a}[a0];[1:a]{$a}[a1];[v0][a0][v1][a1]concat=n=2:v=1:a=1[v][a]";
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

    private function speed($s): float { $s = (float) $s; return in_array($s, self::SPEEDS, true) ? $s : 1.0; }
    private function vol($v): float { return max(0.0, min(2.0, (float) $v)); }
    private function num($v): ?float { return $v === null || $v === '' ? null : (float) $v; }
    private function t(float $v): string { return rtrim(rtrim(number_format($v, 3, '.', ''), '0'), '.') ?: '0'; }
}
