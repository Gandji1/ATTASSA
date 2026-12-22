<?php

namespace App\Jobs;

use App\Models\Reel;
use App\Models\Sound;
use App\Services\ReelComposer;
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

/** Extrait la piste audio d'un reel : c'est son « son original », que les autres membres pourront utiliser. */
class ExtractReelSoundJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;
    public int $timeout = 600;

    public function __construct(public int $reelId) { $this->onQueue('media'); }

    public function handle(ReelComposer $composer, VideoProcessor $ff): void
    {
        $reel = Reel::with('user')->find($this->reelId);
        if (! $reel || $reel->sound_id || ! $reel->user || ! $ff->available()) return;      // déjà un son (original ou emprunté)
        if (Sound::where('source_reel_id', $reel->id)->exists()) return;

        $disk = Storage::disk(media_disk());
        if (preg_match('#^https?://#i', $reel->video_path) || ! $disk->exists($reel->video_path)) return;
        $tmp = sys_get_temp_dir().'/snd_'.Str::random(12);
        @mkdir($tmp, 0700, true);
        try {
            $in = $disk->readStream($reel->video_path);
            file_put_contents($tmp.'/v', $in);
            if (is_resource($in)) fclose($in);
            if (! $composer->extractAudio($tmp.'/v', $tmp.'/a.m4a')) return;                 // vidéo muette : pas de son à partager
            $dur = (int) round($ff->duration($tmp.'/a.m4a') ?? 0);
            $path = 'sounds/'.date('Y/m').'/'.Str::random(40).'.m4a';
            $disk->put($path, file_get_contents($tmp.'/a.m4a'));
            $sound = Sound::create([
                'user_id' => $reel->user_id, 'source_reel_id' => $reel->id, 'audio_path' => $path, 'duration' => $dur,
                'title' => $reel->audio_name ?: 'Son original', 'artist' => $reel->audio_artist ?: $reel->user->full_name,
            ]);
            $reel->forceFill(['sound_id' => $sound->id])->save();
        } catch (Throwable $e) {
            Log::warning('Extraction du son impossible', ['reel' => $reel->id, 'erreur' => $e->getMessage()]);
        } finally {
            foreach (glob($tmp.'/*') ?: [] as $f) @unlink($f);
            @rmdir($tmp);
        }
    }
}
