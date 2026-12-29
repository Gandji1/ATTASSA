<?php

namespace App\Services;

use RuntimeException;
use Symfony\Component\Process\Process;

/**
 * Outils ffmpeg/ffprobe : analyse, image d'aperçu, conversion H.264/AAC avec démarrage rapide.
 *
 * TOUTE vidéo diffusée est recodée en version légère (l'Internet mobile est cher) : plus petit côté 480 px,
 * 30 images/s, débit plafonné d'après la durée (environ 1 Mo pour une vidéo courte), son AAC 64 kbit/s.
 * Toutes les opérations travaillent sur des fichiers locaux (le job se charge du disque média).
 */
class VideoProcessor
{
    private static ?bool $available = null;

    public function available(): bool
    {
        if (! config('media.video.transcode')) return false;
        return self::$available ??= $this->run([config('media.video.ffmpeg'), '-version'], 15, false) !== null
            && $this->run([config('media.video.ffprobe'), '-version'], 15, false) !== null;
    }

    public static function forgetAvailability(): void
    {
        self::$available = null;
    }

    /** @return array{duration:?int,width:?int,height:?int,video_codec:?string,audio_codec:?string,container:string} */
    public function probe(string $file): array
    {
        $json = $this->run([config('media.video.ffprobe'), '-v', 'error', '-print_format', 'json', '-show_format', '-show_streams', $file], 60);
        $d = json_decode((string) $json, true) ?: [];
        $v = collect($d['streams'] ?? [])->firstWhere('codec_type', 'video');
        $a = collect($d['streams'] ?? [])->firstWhere('codec_type', 'audio');
        if (! $v) throw new RuntimeException('Aucune piste vidéo dans ce fichier.');
        // Une rotation déclarée (téléphones) échange la largeur et la hauteur à l'affichage
        $rot = abs((int) ($v['tags']['rotate'] ?? collect($v['side_data_list'] ?? [])->pluck('rotation')->filter()->first() ?? 0)) % 180;
        [$w, $h] = $rot === 90 ? [$v['height'] ?? null, $v['width'] ?? null] : [$v['width'] ?? null, $v['height'] ?? null];
        [$n, $d2] = array_pad(explode('/', (string) ($v['avg_frame_rate'] ?? '')), 2, 1);
        return [
            'fps'         => (float) $d2 > 0 && (float) $n > 0 ? (float) $n / (float) $d2 : null,
            'kbps'        => isset($d['format']['bit_rate']) ? (int) round($d['format']['bit_rate'] / 1000) : null,
            'duration'    => isset($d['format']['duration']) ? (int) round((float) $d['format']['duration']) : null,
            'duration_f'  => isset($d['format']['duration']) ? (float) $d['format']['duration'] : null,
            'width'       => $w ? (int) $w : null,
            'height'      => $h ? (int) $h : null,
            'video_codec' => $v['codec_name'] ?? null,
            'audio_codec' => $a['codec_name'] ?? null,
            'container'   => (string) ($d['format']['format_name'] ?? ''),
        ];
    }

    /** Durée en secondes d'un fichier audio ou vidéo (null si illisible). */
    public function duration(string $file): ?float
    {
        $out = $this->run([config('media.video.ffprobe'), '-v', 'error', '-show_entries', 'format=duration', '-of', 'default=nw=1:nk=1', $file], 60, false);
        return $out !== null && is_numeric(trim($out)) ? (float) trim($out) : null;
    }

    /** Image d'aperçu (JPEG) prise à ~1 s, ou au début pour une vidéo plus courte. */
    public function poster(string $in, string $out, ?int $duration = null, int $side = 480): void
    {
        $at = ($duration ?? 0) >= 3 ? '1' : '0';
        $this->run([config('media.video.ffmpeg'), '-y', '-v', 'error', '-ss', $at, '-i', $in, '-frames:v', '1',
            '-vf', "scale='min({$side},iw)':-2", '-q:v', '4', '-map_metadata', '-1', $out], 120);
        if (! is_file($out) || filesize($out) === 0) throw new RuntimeException("Impossible d'extraire l'aperçu de la vidéo.");
    }

    /**
     * Réglages de la version diffusée. `$qualite` est le choix de l'auteur (config media.video.qualites) ;
     * vide ou « standard » : les réglages habituels.
     *
     * @return array{side:int, target_kb:int, min_kbps:int, max_kbps:int, audio_kbps:int, crf:int}
     */
    private function profil(?string $qualite): array
    {
        return config('media.video.qualites.'.($qualite ?: 'standard')) ?: [
            'side' => (int) config('media.video.light_side'), 'target_kb' => (int) config('media.video.light_target_kb'),
            'min_kbps' => (int) config('media.video.light_min_kbps'), 'max_kbps' => (int) config('media.video.light_max_kbps'),
            'audio_kbps' => (int) config('media.video.light_audio_kbps'), 'crf' => (int) config('media.video.light_crf'),
        ];
    }

    /** Débit vidéo (kbit/s) de la version diffusée : le poids visé réparti sur la durée, borné pour rester regardable. */
    public function lightKbps(?float $duration, ?string $qualite = null): int
    {
        $p = $this->profil($qualite);
        if (! $duration || $duration <= 0) return $p['max_kbps'];
        $kbps = (int) floor($p['target_kb'] * 8 / $duration) - $p['audio_kbps'];

        return max($p['min_kbps'], min($p['max_kbps'], $kbps));
    }

    /** Réduit le plus petit côté à la taille diffusée (portrait comme paysage), sans jamais agrandir ; dimensions paires. */
    private function lightScale(?string $qualite = null): string
    {
        $s = $this->profil($qualite)['side'];

        return "scale=w='if(gt(iw,ih),-2,trunc(min({$s},iw)/2)*2)':h='if(gt(iw,ih),trunc(min({$s},ih)/2)*2,-2)'";
    }

    /** Réglages d'encodage de la version diffusée (image et son). */
    private function lightCodecs(?float $duration, ?string $qualite = null): array
    {
        $p = $this->profil($qualite);
        $kbps = $this->lightKbps($duration, $qualite);

        return ['-c:v', 'libx264', '-preset', (string) config('media.video.light_preset'), '-profile:v', 'main',
            '-crf', (string) $p['crf'], '-maxrate', $kbps.'k', '-bufsize', ($kbps * 2).'k', '-pix_fmt', 'yuv420p',
            '-c:a', 'aac', '-b:a', $p['audio_kbps'].'k', '-ac', '2', '-movflags', '+faststart'];
    }

    /** MP4 H.264/AAC que tous les navigateurs lisent tel quel. */
    private function playable(array $info): bool
    {
        return str_contains($info['container'], 'mp4') && $info['video_codec'] === 'h264'
            && ($info['audio_codec'] === null || $info['audio_codec'] === 'aac');
    }

    /** Faux seulement pour un MP4 déjà léger : il n'a alors besoin que d'un « démarrage rapide ». */
    public function needsReencode(array $info, ?string $qualite = null): bool
    {
        $p = $this->profil($qualite);
        if (! $this->playable($info)) return true;
        $cote = min((int) ($info['width'] ?? 0), (int) ($info['height'] ?? 0));
        if ($cote > $p['side']) return true;
        $plafond = $this->lightKbps($info['duration_f'] ?? null, $qualite) + $p['audio_kbps'];

        return ($info['kbps'] ?? PHP_INT_MAX) > $plafond * 1.25;
    }

    /** Recopie sans rien recalculer (qualité intacte), sans métadonnées ni position GPS. */
    public function remux(string $in, string $out): void
    {
        $this->run([config('media.video.ffmpeg'), '-y', '-v', 'error', '-i', $in, '-map', '0:v:0', '-map', '0:a:0?', '-map_metadata', '-1',
            '-c', 'copy', '-movflags', '+faststart', $out], (int) config('media.video.timeout'));
        if (! is_file($out) || filesize($out) === 0) throw new RuntimeException('La recopie de la vidéo a échoué.');
    }

    /** Produit la version diffusée : un MP4 léger, lisible partout, sans métadonnées. */
    public function convert(string $in, string $out, array $info, ?string $qualite = null): void
    {
        if (! $this->needsReencode($info, $qualite)) {
            $this->remux($in, $out);
            return;
        }
        // Cadence inconnue ou supérieure à 30 images/s : ramenée à 30 (inutile de payer des images en plus)
        $filtres = (($info['fps'] ?? null) === null || $info['fps'] > 31 ? 'fps=30,' : '').$this->lightScale($qualite);
        $this->run(array_merge([config('media.video.ffmpeg'), '-y', '-v', 'error', '-i', $in, '-map', '0:v:0', '-map', '0:a:0?', '-map_metadata', '-1',
            '-vf', $filtres], $this->lightCodecs($info['duration_f'] ?? null, $qualite), [$out]), (int) config('media.video.timeout'));
        if (! is_file($out) || filesize($out) === 0) throw new RuntimeException('La conversion de la vidéo a échoué.');
        // La source était déjà plus légère que le résultat : on la garde telle quelle
        clearstatcache();
        if ($this->playable($info) && filesize($out) >= filesize($in)) $this->remux($in, $out);
    }

    /**
     * Produit un MP4 limité aux $seconds premières secondes, en version légère.
     *
     * Une annonce n'a pas besoin d'une vidéo longue : on garde le début, ce qui
     * évite d'imposer un montage au vendeur et garde le fichier léger. La coupe
     * et la conversion se font en une seule passe ffmpeg.
     */
    public function trim(string $in, string $out, array $info, int $seconds): void
    {
        $duree = min((float) ($info['duration_f'] ?? $seconds) ?: $seconds, $seconds);

        // « -t » placé après « -i » coupe à la durée voulue. On réencode toujours :
        // une copie brute couperait au groupe d'images le plus proche, pas à la seconde.
        $this->run(array_merge([config('media.video.ffmpeg'), '-y', '-v', 'error', '-i', $in, '-t', (string) $seconds,
            '-map', '0:v:0', '-map', '0:a:0?', '-map_metadata', '-1', '-vf', $this->lightScale()],
            $this->lightCodecs($duree), [$out]), (int) config('media.video.timeout'));

        if (! is_file($out) || filesize($out) === 0) throw new RuntimeException('La découpe de la vidéo a échoué.');
    }

    /**
     * Garde la partie [$start ; $end] de la vidéo (secondes) et produit un MP4 lisible partout.
     * Le début est cherché avant l'ouverture (rapide) puis le flux est réencodé : la coupe est exacte à l'image près.
     */
    public function cut(string $in, string $out, float $start, float $end): void
    {
        $ff = config('media.video.ffmpeg');
        $maxH = (int) config('media.video.master_max_height');   // la découpe reste en haute qualité : la version légère est faite ensuite
        $this->run([
            $ff, '-y', '-v', 'error', '-ss', number_format($start, 2, '.', ''), '-i', $in, '-t', number_format(max($end - $start, 0.1), 2, '.', ''),
            '-map', '0:v:0', '-map', '0:a:0?', '-map_metadata', '-1',
            '-vf', 'scale=-2:min('.$maxH.'\,ih)',
            '-c:v', 'libx264', '-preset', 'veryfast', '-crf', (string) (int) config('media.video.crf'), '-pix_fmt', 'yuv420p',
            '-c:a', 'aac', '-b:a', '128k', '-movflags', '+faststart', $out,
        ], (int) config('media.video.timeout'));
        if (! is_file($out) || filesize($out) === 0) throw new RuntimeException('La découpe de la vidéo a échoué.');
    }

    /**
     * Met bout à bout plusieurs MP4 (segments d'un même live). Tous sont ramenés à la taille du premier,
     * et un segment sans son reçoit un silence pour que le montage reste synchronisé.
     *
     * @param  string[]  $files
     */
    public function concat(array $files, string $out): void
    {
        $ff = config('media.video.ffmpeg');
        $first = $this->probe($files[0]);
        $w = max(2, (int) ($first['width'] ?? 540)); $h = max(2, (int) ($first['height'] ?? 960));
        $w -= $w % 2; $h -= $h % 2;
        $cmd = [$ff, '-y', '-v', 'error'];
        $parts = []; $n = count($files);
        foreach ($files as $i => $f) {
            $cmd[] = '-i'; $cmd[] = $f;
        }
        $labels = ''; $total = 0.0;
        foreach ($files as $i => $f) {
            $info = $this->probe($f);
            $dur = max(0.1, (float) ($info['duration'] ?? 1));
            $total += $dur;
            $parts[] = "[{$i}:v]scale={$w}:{$h}:force_original_aspect_ratio=decrease,pad={$w}:{$h}:(ow-iw)/2:(oh-ih)/2,setsar=1,fps=24[v{$i}]";
            $parts[] = $info['audio_codec'] !== null
                ? "[{$i}:a]aresample=48000,aformat=channel_layouts=stereo[a{$i}]"
                : "anullsrc=channel_layout=stereo:sample_rate=48000,atrim=duration={$dur}[a{$i}]";
            $labels .= "[v{$i}][a{$i}]";
        }
        $parts[] = "{$labels}concat=n={$n}:v=1:a=1[v][a]";
        array_push($cmd, '-filter_complex', implode(';', $parts), '-map', '[v]', '-map', '[a]', '-map_metadata', '-1');
        $cmd = array_merge($cmd, $this->lightCodecs($total), [$out]);
        $this->run($cmd, (int) config('media.video.timeout'));
        if (! is_file($out) || filesize($out) === 0) throw new RuntimeException('L\'assemblage des segments a échoué.');
    }

    /** Lance ffmpeg avec ces arguments (« -y -v error » ajoutés) ; lève une exception en cas d'échec. */
    public function ffmpeg(array $args, ?int $timeout = null): void
    {
        $this->run(array_merge([config('media.video.ffmpeg'), '-y', '-v', 'error'], $args), $timeout ?? (int) config('media.video.timeout'));
    }

    /** Exécute une commande ; renvoie la sortie standard (null en cas d'échec si $throw est faux). */
    private function run(array $cmd, int $timeout, bool $throw = true): ?string
    {
        // Recodage en priorité basse et sur peu de cœurs : le même serveur héberge les appels et les lives
        if ($cmd[0] === config('media.video.ffmpeg')) {
            $fils = (int) config('media.video.threads');
            if ($fils > 0) array_splice($cmd, -1, 0, ['-threads', (string) $fils]);
        }
        try {
            $p = new Process($cmd);
            $p->setTimeout($timeout);
            $p->run();
        } catch (\Throwable $e) {
            if ($throw) throw new RuntimeException($e->getMessage(), 0, $e);
            return null;
        }
        if (! $p->isSuccessful()) {
            if ($throw) throw new RuntimeException(trim(substr($p->getErrorOutput(), -600)) ?: 'ffmpeg a échoué.');
            return null;
        }
        return $p->getOutput();
    }
}
