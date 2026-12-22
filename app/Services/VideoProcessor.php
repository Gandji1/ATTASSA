<?php

namespace App\Services;

use RuntimeException;
use Symfony\Component\Process\Process;

/**
 * Outils ffmpeg/ffprobe : analyse, image d'aperçu, conversion H.264/AAC avec démarrage rapide.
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
        return [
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

    /** Un MP4 H.264/AAC déjà à la bonne taille n'a besoin que d'un « démarrage rapide », pas d'un ré-encodage. */
    public function needsReencode(array $info, ?int $maxHeight = null): bool
    {
        $maxH = $maxHeight ?: (int) config('media.video.max_height');
        return ! (str_contains($info['container'], 'mp4') && $info['video_codec'] === 'h264'
            && ($info['audio_codec'] === null || $info['audio_codec'] === 'aac')
            && ($info['height'] ?? 0) <= $maxH);
    }

    /** Produit un MP4 lisible partout, sans métadonnées, au plus config('media.video.max_height') de haut. */
    public function convert(string $in, string $out, array $info, ?int $maxHeight = null): void
    {
        $ff = config('media.video.ffmpeg');
        $maxH = $maxHeight ?: (int) config('media.video.max_height');
        $cmd = $this->needsReencode($info, $maxH)
            ? [$ff, '-y', '-v', 'error', '-i', $in, '-map', '0:v:0', '-map', '0:a:0?', '-map_metadata', '-1',
               '-vf', 'scale=-2:min('.$maxH.'\,ih)',
               '-c:v', 'libx264', '-preset', 'veryfast', '-crf', (string) (int) config('media.video.crf'), '-pix_fmt', 'yuv420p',
               '-c:a', 'aac', '-b:a', '128k', '-movflags', '+faststart', $out]
            : [$ff, '-y', '-v', 'error', '-i', $in, '-map', '0:v:0', '-map', '0:a:0?', '-map_metadata', '-1', '-c', 'copy', '-movflags', '+faststart', $out];
        $this->run($cmd, (int) config('media.video.timeout'));
        if (! is_file($out) || filesize($out) === 0) throw new RuntimeException('La conversion de la vidéo a échoué.');
    }

    /**
     * Produit un MP4 limité aux $seconds premières secondes.
     *
     * Une annonce n'a pas besoin d'une vidéo longue : on garde le début, ce qui
     * évite d'imposer un montage au vendeur et garde le fichier léger. La coupe
     * et la conversion se font en une seule passe ffmpeg.
     */
    public function trim(string $in, string $out, array $info, int $seconds): void
    {
        $ff = config('media.video.ffmpeg');
        $maxH = (int) config('media.video.max_height');

        // « -t » placé après « -i » coupe à la durée voulue. On réencode toujours :
        // une copie brute couperait au groupe d'images le plus proche, pas à la seconde.
        $this->run([
            $ff, '-y', '-v', 'error', '-i', $in, '-t', (string) $seconds,
            '-map', '0:v:0', '-map', '0:a:0?', '-map_metadata', '-1',
            '-vf', 'scale=-2:min('.$maxH.'\,ih)',
            '-c:v', 'libx264', '-preset', 'veryfast', '-crf', (string) (int) config('media.video.crf'), '-pix_fmt', 'yuv420p',
            '-c:a', 'aac', '-b:a', '96k', '-movflags', '+faststart', $out,
        ], (int) config('media.video.timeout'));

        if (! is_file($out) || filesize($out) === 0) throw new RuntimeException('La découpe de la vidéo a échoué.');
    }

    /**
     * Garde la partie [$start ; $end] de la vidéo (secondes) et produit un MP4 lisible partout.
     * Le début est cherché avant l'ouverture (rapide) puis le flux est réencodé : la coupe est exacte à l'image près.
     */
    public function cut(string $in, string $out, float $start, float $end): void
    {
        $ff = config('media.video.ffmpeg');
        $maxH = (int) config('media.video.max_height');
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
        $labels = '';
        foreach ($files as $i => $f) {
            $info = $this->probe($f);
            $dur = max(0.1, (float) ($info['duration'] ?? 1));
            $parts[] = "[{$i}:v]scale={$w}:{$h}:force_original_aspect_ratio=decrease,pad={$w}:{$h}:(ow-iw)/2:(oh-ih)/2,setsar=1,fps=24[v{$i}]";
            $parts[] = $info['audio_codec'] !== null
                ? "[{$i}:a]aresample=48000,aformat=channel_layouts=stereo[a{$i}]"
                : "anullsrc=channel_layout=stereo:sample_rate=48000,atrim=duration={$dur}[a{$i}]";
            $labels .= "[v{$i}][a{$i}]";
        }
        $parts[] = "{$labels}concat=n={$n}:v=1:a=1[v][a]";
        array_push($cmd, '-filter_complex', implode(';', $parts), '-map', '[v]', '-map', '[a]', '-map_metadata', '-1',
            '-c:v', 'libx264', '-preset', 'veryfast', '-crf', (string) (int) config('media.video.crf'), '-pix_fmt', 'yuv420p',
            '-c:a', 'aac', '-b:a', '128k', '-movflags', '+faststart', $out);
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
