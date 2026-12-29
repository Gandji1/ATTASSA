<?php

namespace App\Jobs;

use App\Models\PostMedia;
use App\Models\Reel;
use App\Services\VideoProcessor;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Prépare une vidéo de publication pour la lecture : version LÉGÈRE (voir VideoProcessor), MP4 « démarrage rapide » sans métadonnées
 * (position GPS comprise), durée et dimensions réelles, et image d'aperçu. La qualité d'origine est gardée à part (path_origine).
 * La vidéo d'origine reste lisible tant que la tâche n'est pas terminée ; en cas d'échec, elle est conservée telle quelle.
 */
class ProcessPostVideoJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;
    public int $timeout = 1800;

    public function __construct(public PostMedia $media)
    {
        $this->onQueue('media');
        $this->timeout = (int) config('media.video.timeout') + 120;
    }

    public function handle(VideoProcessor $ff): void
    {
        $media = $this->media->fresh();
        if (! $media || $media->type !== 'video' || ! $ff->available()) return;

        $disk = Storage::disk(media_disk());
        if (! $disk->exists($media->path)) return;

        $tmp = sys_get_temp_dir().'/vid_'.Str::random(12);
        @mkdir($tmp, 0700, true);
        $src = $tmp.'/source';
        try {
            $stream = $disk->readStream($media->path);
            file_put_contents($src, $stream);
            if (is_resource($stream)) fclose($stream);

            $info = $ff->probe($src);

            // 0. Découpe demandée par le membre sur la barre de la vidéo : on ne garde que la partie choisie
            if ($media->trim_start !== null && $media->trim_end !== null) {
                $total = (float) ($info['duration'] ?? 0);
                $debut = max(0.0, (float) $media->trim_start);
                $fin = $total > 0 ? min((float) $media->trim_end, $total) : (float) $media->trim_end;
                if ($fin - $debut >= 0.5 && ($debut > 0.1 || ($total > 0 && $fin < $total - 0.1))) {
                    try {
                        $ff->cut($src, $tmp.'/cut.mp4', $debut, $fin);
                        $src = $tmp.'/cut.mp4';
                        $info = $ff->probe($src);
                    } catch (Throwable $e) {
                        Log::warning('Découpe vidéo impossible : la vidéo entière est conservée', ['media' => $media->id, 'erreur' => $e->getMessage()]);
                    }
                }
            }
            $update = ['trim_start' => null, 'trim_end' => null, 'duration' => $info['duration'], 'width' => $info['width'], 'height' => $info['height'], 'allegee_at' => now()];
            $dir  = trim(dirname($media->path), '/');
            $name = Str::random(40);

            // 1. Aperçu (sauf si le membre en a fourni un)
            if (! $media->thumbnail) {
                try {
                    $ff->poster($src, $tmp.'/poster.jpg', $info['duration']);
                    $tpath = $dir.'/thumbs/'.$name.'.jpg';
                    $disk->put($tpath, file_get_contents($tmp.'/poster.jpg'));
                    $update['thumbnail'] = $tpath;
                } catch (Throwable $e) {
                    Log::warning('Aperçu vidéo impossible', ['media' => $media->id, 'erreur' => $e->getMessage()]);
                }
            }

            // 2. Conversion
            $oldPath = $media->path;
            try {
                $qualite = $media->quality;   // choix de l'auteur à la publication (vide : standard)
                $reencodee = $ff->needsReencode($info, $qualite);
                try {
                    $ff->convert($src, $tmp.'/out.mp4', $info, $qualite);
                } catch (Throwable $e) {
                    if (! $qualite) throw $e;
                    // Haute qualité impossible (vidéo très longue…) : on publie au moins la version standard
                    Log::warning('Qualité choisie impossible, version standard', ['media' => $media->id, 'qualite' => $qualite, 'erreur' => $e->getMessage()]);
                    $reencodee = $ff->needsReencode($info);
                    $ff->convert($src, $tmp.'/out.mp4', $info);
                }
                $newPath = $dir.'/'.$name.'.mp4';
                $disk->put($newPath, file_get_contents($tmp.'/out.mp4'));
                $out = $ff->probe($tmp.'/out.mp4');
                $update += ['path' => $newPath, 'size' => filesize($tmp.'/out.mp4'), 'mime_type' => 'video/mp4'];
                $update['duration'] = $out['duration'] ?? $update['duration'];
                $update['width'] = $out['width'] ?? $update['width'];
                $update['height'] = $out['height'] ?? $update['height'];

                // La qualité d'origine est mise de côté (sans métadonnées) tant que la version légère est moins bonne
                clearstatcache();
                if ($reencodee && config('media.video.keep_original') && \App\Support\Origines::pret() && ! $media->path_origine && filesize($tmp.'/out.mp4') < filesize($src)
                    && filesize($src) <= (int) config('media.video.originals_max_mb', 300) * 1048576) {
                    try {
                        $ext = strtolower(pathinfo($src, PATHINFO_EXTENSION) ?: pathinfo($oldPath, PATHINFO_EXTENSION)) ?: 'mp4';
                        $ff->remux($src, $tmp.'/origine.'.$ext);
                        $copie = $dir.'/origine/'.Str::random(40).'.'.$ext;
                        $flux = fopen($tmp.'/origine.'.$ext, 'r');
                        \App\Support\Origines::disque()->writeStream($copie, $flux);
                        if (is_resource($flux)) fclose($flux);
                        $update['path_origine'] = $copie;
                    } catch (Throwable $e) {
                        Log::warning('Copie de la qualité d\'origine impossible', ['media' => $media->id, 'erreur' => $e->getMessage()]);
                    }
                }
            } catch (Throwable $e) {
                Log::warning('Conversion vidéo impossible : la vidéo d\'origine est conservée', ['media' => $media->id, 'erreur' => $e->getMessage()]);
            }

            $media->update($update);
            if (isset($update['path'])) {
                Reel::where('video_path', $oldPath)->update(array_filter(['video_path' => $update['path'], 'duration' => $update['duration'] ?? null]) + (isset($update['thumbnail']) ? ['thumbnail' => $update['thumbnail']] : []));
                $disk->delete($oldPath);
            } elseif (isset($update['thumbnail'])) {
                Reel::where('video_path', $oldPath)->whereNull('thumbnail')->update(['thumbnail' => $update['thumbnail']]);
            }
            // Reel : la vidéo est définitive, on en tire le « son original » que les autres pourront utiliser
            $reel = Reel::where('video_path', $update['path'] ?? $oldPath)->whereNull('sound_id')->first();
            if ($reel) \App\Jobs\ExtractReelSoundJob::dispatch($reel->id);
        } catch (Throwable $e) {
            $media->forceFill(['allegee_at' => now()])->saveQuietly();   // illisible : le rattrapage n'y revient pas en boucle
            // Jamais d'échec visible pour le membre : sa vidéo d'origine reste en place
            Log::warning('Traitement vidéo abandonné', ['media' => $media->id, 'erreur' => $e->getMessage()]);
        } finally {
            foreach (glob($tmp.'/*') ?: [] as $f) @unlink($f);
            @rmdir($tmp);
        }
    }
}
