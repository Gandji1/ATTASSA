<?php

namespace App\Services;

use RuntimeException;
use Symfony\Component\Process\Process;

/**
 * Transforme n'importe quel fichier audio ou vidéo en son AAC (.m4a, lisible partout) : tout ce que ffmpeg sait lire est accepté
 * (mp3, wav, m4a, aac, ogg, opus, flac, wma, amr, aiff… et les pistes son de mp4, mov, mkv, webm, avi, 3gp, flv…).
 * C'est le contenu qui décide, pas l'extension : on ne se fie ni au nom ni au type annoncé par le navigateur.
 *
 * Sécurité : le fichier vient d'un membre. Les « fichiers » qui ne sont en fait que des listes (playlists HLS, concat, SDP…) pourraient
 * faire lire d'autres fichiers du serveur ou des adresses réseau : ils sont refusés (aspect du contenu, format détecté) et ffmpeg ne peut
 * ouvrir que des fichiers locaux (-protocol_whitelist file).
 */
class SoundImporter
{
    public const MAX_SECONDS = 600;
    public const MIN_SECONDS = 1;
    /** Formats ffmpeg qui ne sont pas des médias mais des listes ou des scripts. */
    private const DENY = ['hls', 'applehttp', 'concat', 'tee', 'rtsp', 'rtp', 'sdp', 'lavfi', 'ffmetadata', 'image2', 'image2pipe', 'mpegtsraw', 'srt', 'ass', 'webvtt', 'subviewer', 'microdvd', 'mpl2', 'realtext', 'sami', 'stl', 'vplayer', 'jacosub', 'pjs', 'aqtitle', 'mov_text', 'dash', 'ico', 'png_pipe', 'jpeg_pipe', 'gif', 'apng', 'bmp_pipe', 'webp_pipe', 'tiff_pipe'];

    public function __construct(private VideoProcessor $ff) {}

    /**
     * @param float $start début (secondes) à partir duquel on garde le son ; on garde au plus MAX_SECONDS
     * @return array{duration:int}
     */
    public function convert(string $in, string $out, float $start = 0.0): array
    {
        $this->assertLooksBinary($in);
        $info = $this->probe($in);
        if (! $info['audio']) throw new RuntimeException('Ce fichier ne contient aucune piste audio. Choisissez un fichier son ou une vidéo avec du son.');
        if ($info['duration'] !== null && $info['duration'] - $start < self::MIN_SECONDS) {
            throw new RuntimeException($start > 0 ? 'Le début choisi dépasse la durée du fichier.' : 'Ce son est trop court (1 seconde au minimum).');
        }

        $args = [config('media.video.ffmpeg'), '-y', '-v', 'error', '-protocol_whitelist', 'file'];
        if ($start > 0) array_push($args, '-ss', number_format($start, 2, '.', ''));
        array_push($args, '-i', $in, '-vn', '-sn', '-dn', '-map', '0:a:0', '-map_metadata', '-1', '-map_chapters', '-1',
            '-t', (string) self::MAX_SECONDS, '-ac', '2', '-ar', '44100', '-c:a', 'aac', '-b:a', '128k', '-movflags', '+faststart', $out);
        $this->run($args, 900);

        if (! is_file($out) || filesize($out) === 0) throw new RuntimeException('La conversion du son a échoué : le fichier est peut-être abîmé.');
        $dur = $this->ff->duration($out);
        if ($dur === null || $dur < self::MIN_SECONDS - 0.2) throw new RuntimeException('Ce son est trop court (1 seconde au minimum).');
        return ['duration' => (int) round($dur)];
    }

    /** @return array{audio:bool,video:bool,duration:?float,format:string} */
    public function probe(string $file): array
    {
        $json = $this->run([config('media.video.ffprobe'), '-v', 'error', '-protocol_whitelist', 'file', '-print_format', 'json', '-show_format', '-show_streams', $file], 90, 'Ce fichier n\'est pas un son ni une vidéo lisible.');
        $d = json_decode((string) $json, true) ?: [];
        $format = strtolower((string) ($d['format']['format_name'] ?? ''));
        foreach (explode(',', $format) as $f) {
            if (in_array(trim($f), self::DENY, true)) throw new RuntimeException('Ce type de fichier n\'est pas accepté. Envoyez un fichier son ou une vidéo.');
        }
        $streams = collect($d['streams'] ?? []);
        $dur = isset($d['format']['duration']) && is_numeric($d['format']['duration']) ? (float) $d['format']['duration'] : null;
        return ['audio' => $streams->contains('codec_type', 'audio'), 'video' => $streams->contains('codec_type', 'video'), 'duration' => $dur, 'format' => $format];
    }

    /** Un « son » qui n'est que du texte (playlist, script, liste de fichiers) n'est jamais un vrai média. */
    private function assertLooksBinary(string $file): void
    {
        $head = (string) @file_get_contents($file, false, null, 0, 2048);
        if ($head === '') throw new RuntimeException('Le fichier est vide.');
        $printable = preg_match_all('/[\x09\x0A\x0D\x20-\x7E]/', $head);
        if (! str_contains($head, "\0") && $printable / strlen($head) > 0.95) {
            throw new RuntimeException('Ce fichier est un texte, pas un son. Envoyez un fichier audio ou une vidéo.');
        }
    }

    private function run(array $cmd, int $timeout, ?string $failure = null): string
    {
        try {
            $p = new Process($cmd);
            $p->setTimeout($timeout);
            $p->run();
        } catch (\Throwable $e) {
            throw new RuntimeException($failure ?? 'Le traitement du son a échoué ou a pris trop de temps.', 0, $e);
        }
        if (! $p->isSuccessful()) throw new RuntimeException($failure ?? 'Impossible de lire ce fichier : le format n\'est pas reconnu ou le fichier est abîmé.');
        return $p->getOutput();
    }
}
