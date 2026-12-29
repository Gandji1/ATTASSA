<?php

namespace App\Jobs;

use App\Models\Live;
use App\Notifications\LiveReplayReady;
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
 * Assemble les morceaux envoyés par le navigateur de l'hôte (MediaRecorder) en un MP4 lisible partout.
 * Un « segment » est une session d'enregistrement ; il y en a plusieurs si l'hôte a dû se reconnecter en cours de live.
 */
class AssembleLiveReplayJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;
    public int $timeout = 1800;

    public function __construct(public int $liveId)
    {
        $this->onQueue('media');
        $this->timeout = (int) config('media.video.timeout') + 300;
    }

    public function handle(VideoProcessor $ff): void
    {
        // Une seule exécution : on « prend » la rediffusion en passant de recording à processing
        $claimed = Live::whereKey($this->liveId)->where('replay_status', 'recording')->whereNotNull('rec_key')->update(['replay_status' => 'processing']);
        if (! $claimed) return;
        $live = Live::findOrFail($this->liveId);

        $disk = Storage::disk(media_disk());
        $dir  = 'live-rec/'.$live->rec_key;
        $tmp  = sys_get_temp_dir().'/replay_'.Str::random(12);
        @mkdir($tmp, 0700, true);

        try {
            // 1. Regrouper les morceaux par segment, dans l'ordre
            $segments = [];
            foreach ($disk->files($dir) as $f) {
                if (preg_match('/(\d+)-(\d+)\.part$/', $f, $m)) $segments[(int) $m[1]][(int) $m[2]] = $f;
            }
            ksort($segments);
            if (! $segments) { $this->fail_($live, $disk, $dir, null); return; }

            $ext = str_contains((string) $live->rec_mime, 'mp4') ? 'mp4' : 'webm';
            $files = [];
            foreach ($segments as $seg => $chunks) {
                ksort($chunks);
                $raw = "{$tmp}/seg{$seg}.{$ext}";
                $out = fopen($raw, 'wb');
                foreach ($chunks as $path) {
                    $in = $disk->readStream($path);
                    if (is_resource($in)) { stream_copy_to_stream($in, $out); fclose($in); }
                }
                fclose($out);
                if (filesize($raw) > 0) $files[] = $raw;
            }
            if (! $files) { $this->fail_($live, $disk, $dir, null); return; }

            // 2. Un MP4 H.264/AAC « démarrage rapide » (ou le fichier brut si ffmpeg est absent)
            $final = "{$tmp}/replay.mp4";
            if ($ff->available()) {
                $mp4s = [];
                foreach ($files as $i => $raw) {
                    $info = $ff->probe($raw);
                    $dst = "{$tmp}/s{$i}.mp4";
                    $ff->convert($raw, $dst, $info);
                    $mp4s[] = $dst;
                }
                if (count($mp4s) === 1) {
                    rename($mp4s[0], $final);
                } else {
                    $ff->concat($mp4s, $final);
                }
                $info = $ff->probe($final);
                $contentExt = 'mp4';
            } else {
                $final = $files[0];
                $info = ['duration' => null, 'width' => null, 'height' => null];
                $contentExt = $ext;
            }

            $duration = $info['duration'];
            if ($duration !== null && $duration < (int) config('live.replay.min_seconds', 3)) { $this->fail_($live, $disk, $dir, null); return; }

            // 3. Aperçu (celui du live s'il existe, sinon une image de la rediffusion)
            $thumb = null;
            if (! $live->thumbnail && $ff->available()) {
                try {
                    $ff->poster($final, "{$tmp}/poster.jpg", $duration);
                    $thumb = 'lives/replays/thumbs/'.date('Y/m').'/'.$live->id.'-'.Str::random(16).'.jpg';
                    $disk->put($thumb, file_get_contents("{$tmp}/poster.jpg"));
                } catch (Throwable $e) {
                    Log::warning('Aperçu de rediffusion impossible', ['live' => $live->id, 'erreur' => $e->getMessage()]);
                }
            }

            // 4. Envoi sur le disque des médias, puis nettoyage des morceaux
            $path = 'lives/replays/'.date('Y/m').'/'.$live->id.'-'.Str::random(24).'.'.$contentExt;
            $stream = fopen($final, 'rb');
            $disk->put($path, $stream, ['ContentType' => $contentExt === 'mp4' ? 'video/mp4' : 'video/webm']);
            if (is_resource($stream)) fclose($stream);
            $size = filesize($final);

            $garde = Live::whereKey($live->id)->whereNotIn('replay_status', ['deleted', 'expired'])->update([
                'recording_path' => $path, 'replay_status' => 'ready', 'replay_duration' => $duration,
                'replay_size' => $size, 'replay_thumbnail' => $thumb, 'rec_key' => null,
            ]);
            $disk->deleteDirectory($dir);
            // Supprimé par l'hôte pendant la préparation : rien ne doit réapparaître
            if (! $garde) { $disk->delete(array_filter([$path, $thumb])); return; }
            $live->user?->notify(new LiveReplayReady($live->fresh()));
        } catch (Throwable $e) {
            Log::error('Assemblage de la rediffusion échoué', ['live' => $live->id, 'erreur' => $e->getMessage()]);
            Live::whereKey($live->id)->where('replay_status', 'processing')->update(['replay_status' => 'failed']);
        } finally {
            foreach (glob($tmp.'/*') ?: [] as $f) @unlink($f);
            @rmdir($tmp);
        }
    }

    /** Rien d'exploitable (live trop court, aucun morceau) : on ne garde rien. */
    private function fail_(Live $live, $disk, string $dir, ?string $why): void
    {
        $disk->deleteDirectory($dir);
        Live::whereKey($live->id)->where('replay_status', 'processing')->update(['replay_status' => null, 'rec_key' => null]);
    }
}
