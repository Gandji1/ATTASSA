<?php

namespace App\Jobs;

use App\Models\Sound;
use App\Services\SoundImporter;
use App\Services\VideoProcessor;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/** Convertit le fichier envoyé par un membre (audio ou vidéo, tout format) en son AAC et rend le son disponible. */
class ImportSoundJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;
    public int $timeout = 1200;

    public function __construct(public int $soundId) { $this->onQueue('media'); }

    public function handle(SoundImporter $importer, VideoProcessor $ff): void
    {
        $sound = Sound::where('status', 'processing')->find($this->soundId);
        if (! $sound) return;
        $disk = Storage::disk(media_disk());
        $raw = $sound->audio_path;
        $tmp = sys_get_temp_dir().'/imp_'.Str::random(12);
        @mkdir($tmp, 0700, true);
        try {
            if (! $ff->available()) throw new RuntimeException('Le traitement des sons est momentanément indisponible, réessayez plus tard.');
            if (preg_match('#^https?://#i', $raw) || ! $disk->exists($raw)) throw new RuntimeException('Le fichier envoyé est introuvable, réessayez.');
            $in = $disk->readStream($raw);
            $f = fopen($tmp.'/in', 'wb');
            stream_copy_to_stream($in, $f);
            fclose($f);
            if (is_resource($in)) fclose($in);

            $res = $importer->convert($tmp.'/in', $tmp.'/out.m4a', (float) ($sound->import_opts['start'] ?? 0));
            $path = 'sounds/'.date('Y/m').'/'.Str::random(40).'.m4a';
            $disk->put($path, file_get_contents($tmp.'/out.m4a'));
            $sound->update(['audio_path' => $path, 'duration' => $res['duration'], 'status' => 'ready', 'error' => null, 'import_opts' => null]);
        } catch (Throwable $e) {
            Log::info('Import de son refusé', ['son' => $sound->id, 'erreur' => $e->getMessage()]);
            $sound->update(['status' => 'failed', 'error' => $e instanceof RuntimeException ? Str::limit($e->getMessage(), 190, '') : 'Le son n\'a pas pu être traité.']);
        } finally {
            try { $disk->delete($raw); } catch (Throwable) {}
            foreach (glob($tmp.'/*') ?: [] as $f) @unlink($f);
            @rmdir($tmp);
        }
    }
}
