<?php

namespace App\Jobs;

use App\Models\Ad;
use App\Models\Message;
use App\Models\Story;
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
 * Même traitement que ProcessPostVideoJob (MP4 H.264/AAC 720 p « démarrage rapide », sans métadonnées ni position GPS)
 * pour les vidéos de stories, de messages privés et de publicités. La vidéo d'origine reste en place tant que la tâche
 * n'est pas terminée ; en cas d'échec elle est conservée telle quelle.
 */
class ProcessStoredVideoJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /** Modèles pris en charge => colonne du chemin (tableau JSON pour les pubs : `$index` désigne l'élément). */
    public const TARGETS = [Story::class => 'media_path', Message::class => 'attachment', Ad::class => 'media'];
    public const VIDEO_EXT = ['mp4', 'mov', 'webm', 'avi', 'mkv', 'm4v'];

    public int $tries = 1;
    public int $timeout = 1800;

    public function __construct(public string $model, public int $id, public ?int $index = null)
    {
        $this->onQueue('media');
        $this->timeout = (int) config('media.video.timeout') + 120;
    }

    public static function isVideoPath(?string $path): bool
    {
        return $path && in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), self::VIDEO_EXT, true);
    }

    public function handle(VideoProcessor $ff): void
    {
        $column = self::TARGETS[$this->model] ?? null;
        if (! $column || ! $ff->available()) return;
        $record = $this->model::find($this->id);
        if (! $record) return;

        $old = $this->index === null ? $record->{$column} : ($record->{$column}[$this->index] ?? null);
        $disk = Storage::disk(media_disk());
        if (! self::isVideoPath($old) || ! $disk->exists($old)) return;

        $tmp = sys_get_temp_dir().'/vid_'.Str::random(12);
        @mkdir($tmp, 0700, true);
        try {
            $stream = $disk->readStream($old);
            file_put_contents($tmp.'/source', $stream);
            if (is_resource($stream)) fclose($stream);

            $info = $ff->probe($tmp.'/source');
            $ff->convert($tmp.'/source', $tmp.'/out.mp4', $info);
            $new = trim(dirname($old), '/').'/'.Str::random(40).'.mp4';
            $disk->put($new, file_get_contents($tmp.'/out.mp4'));

            // L'enregistrement a pu changer pendant la conversion (message supprimé, pub modifiée) : on relit avant d'écrire
            $fresh = $this->model::find($this->id);
            if (! $fresh) { $disk->delete($new); return; }
            if ($this->index === null) {
                $fresh->{$column} === $old ? $fresh->update([$column => $new]) : $disk->delete($new);
                if ($this->model === Message::class && $fresh->attachment === $new) $fresh->update(['attachment_size' => filesize($tmp.'/out.mp4')]);
            } else {
                $list = $fresh->{$column} ?? [];
                if (($list[$this->index] ?? null) !== $old) { $disk->delete($new); return; }
                $list[$this->index] = $new;
                $fresh->update([$column => $list]);
            }
            if ($disk->exists($new) && ($this->index === null ? $this->model::find($this->id)?->{$column} === $new : true)) $disk->delete($old);
        } catch (Throwable $e) {
            Log::warning('Traitement vidéo abandonné : la vidéo d\'origine est conservée', ['modele' => $this->model, 'id' => $this->id, 'erreur' => $e->getMessage()]);
        } finally {
            foreach (glob($tmp.'/*') ?: [] as $f) @unlink($f);
            @rmdir($tmp);
        }
    }
}
