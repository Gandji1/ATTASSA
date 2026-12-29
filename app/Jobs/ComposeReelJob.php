<?php

namespace App\Jobs;

use App\Models\Comment;
use App\Models\ReelDraft;
use App\Notifications\ReelDraftFinished;
use App\Services\ReelComposer;
use App\Services\ReelService;
use App\Services\VideoProcessor;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Http\UploadedFile;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Assemble un reel (duo, collage, son d'un autre reel, effets, vitesse, découpe) à partir de la vidéo envoyée par le membre,
 * puis le publie comme n'importe quel reel. Tant que le montage n'est pas terminé, rien n'est visible des autres membres.
 */
class ComposeReelJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;
    public int $timeout = 1800;

    public function __construct(public int $draftId)
    {
        $this->onQueue('media');
        $this->timeout = (int) config('media.video.timeout') + 300;
    }

    public function handle(ReelComposer $composer, ReelService $reels, VideoProcessor $ff): void
    {
        // On « prend » le montage : une seule exécution
        if (! ReelDraft::whereKey($this->draftId)->where('status', 'processing')->exists()) return;
        $draft = ReelDraft::with(['user', 'originalReel', 'sound'])->find($this->draftId);
        if (! $draft || ! $draft->user) return;

        $disk = Storage::disk(media_disk());
        $tmp = sys_get_temp_dir().'/reel_'.Str::random(12);
        @mkdir($tmp, 0700, true);
        try {
            if (! $ff->available()) throw new RuntimeException('Le montage vidéo est momentanément indisponible, réessayez plus tard.');
            $p = (array) $draft->params;

            // Plusieurs vidéos et photos : elles sont d'abord mises bout à bout, puis le montage s'applique à l'ensemble
            $sequence = array_slice((array) ($p['sequence'] ?? []), 0, ReelComposer::MAX_CLIPS);
            $sonore = true;
            if ($sequence) {
                $morceaux = [];
                foreach ($sequence as $i => $c) {
                    $morceaux[] = ['file' => $this->fetch($disk, $c['path'], $tmp.'/clip'.$i), 'photo' => ! empty($c['photo']), 'start' => $c['start'] ?? null, 'end' => $c['end'] ?? null];
                }
                $clip = $tmp.'/sequence.mp4';
                $sonore = $composer->sequence($morceaux, $p, $tmp, $clip);
                $p['trim_start'] = $p['trim_end'] = null;
            } else {
                $clip = $this->fetch($disk, $draft->clip_path, $tmp.'/clip');
            }
            $orig = $sound = null;
            if (in_array($draft->mode, ['duet', 'stitch'], true)) {
                if (! $draft->originalReel) throw new RuntimeException('La vidéo d\'origine a été supprimée.');
                $orig = $this->fetch($disk, $draft->originalReel->video_path, $tmp.'/orig');
            }
            if ($draft->mode === 'sound') {
                if (! $draft->sound) throw new RuntimeException('Le son a été supprimé.');
                $sound = $this->fetch($disk, $draft->sound->audio_path, $tmp.'/sound');
            }

            $p['overlays'] = [];
            foreach (array_slice((array) ($draft->params['overlays'] ?? []), 0, ReelComposer::MAX_OVERLAYS) as $i => $ov) {
                $p['overlays'][] = ['file' => $this->fetch($disk, $ov['path'], $tmp.'/ov'.$i.'.png'), 'a' => $ov['a'] ?? 0, 'b' => $ov['b'] ?? 100,
                    'cx' => $ov['cx'] ?? null, 'cy' => $ov['cy'] ?? null, 'in' => $ov['in'] ?? 'none', 'out' => $ov['out'] ?? 'none', 'loop' => $ov['loop'] ?? 'none'];
            }

            $out = $tmp.'/final.mp4';
            $res = $composer->compose(['mode' => $draft->mode, 'clip' => $clip, 'orig' => $orig, 'sound' => $sound, 'out' => $out, 'tmp' => $tmp, 'opts' => $p]);
            if (! $sonore && $draft->mode === 'normal') { $composer->dropAudio($out, $tmp.'/muet.mp4'); $out = $tmp.'/muet.mp4'; }

            $type = in_array($draft->mode, ['duet', 'stitch', 'sound'], true) ? $draft->mode : null;
            // Réponse par vidéo : si le commentaire a été supprimé entre-temps, le reel est publié tel quel, sans lien avec l'original
            $replyTo = ! empty($p['reply_comment_id']) ? Comment::with('user')->find($p['reply_comment_id']) : null;
            if ($replyTo) $type = 'reply';
            // Le son d'un reel n'est crédité à son auteur que si le reel d'origine existe encore
            $original = $draft->originalReel ?? ($draft->mode === 'sound' ? $draft->sound?->sourceReel : null);
            if (! empty($p['reply_comment_id']) && ! $replyTo) $original = null;
            $reel = $reels->publish($draft->user, [
                'content' => $p['content'] ?? null, 'privacy' => $p['privacy'] ?? 'public', 'allow_download' => (bool) ($p['allow_download'] ?? true),
                'duration' => max(1, (int) round($res['duration'])), 'audio_name' => $p['audio_name'] ?? null, 'audio_artist' => $p['audio_artist'] ?? null,
                'allow_remix' => (bool) ($p['allow_remix'] ?? true), 'allow_duet' => (bool) ($p['allow_duet'] ?? true),
                'allow_stitch' => (bool) ($p['allow_stitch'] ?? true), 'allow_sound' => (bool) ($p['allow_sound'] ?? true),
                'video_quality' => $p['video_quality'] ?? null,
            ], new UploadedFile($out, 'reel.mp4', 'video/mp4', null, true), null, $original, $type, $draft->mode === 'sound' ? $draft->sound : null, $replyTo);

            $draft->update(['status' => 'done', 'reel_id' => $reel->id, 'error' => null]);
        } catch (Throwable $e) {
            Log::warning('Montage de reel abandonné', ['draft' => $draft->id, 'erreur' => $e->getMessage()]);
            $draft->update(['status' => 'failed', 'error' => $e instanceof RuntimeException ? Str::limit($e->getMessage(), 200, '') : 'la vidéo n\'a pas pu être assemblée.']);
        } finally {
            try { $disk->delete($draft->clip_path); } catch (Throwable) {}
            foreach ((array) ($draft->params['sequence'] ?? []) as $c) { try { $disk->delete($c['path'] ?? ''); } catch (Throwable) {} }
            foreach ((array) ($draft->params['overlays'] ?? []) as $ov) { try { $disk->delete($ov['path'] ?? ''); } catch (Throwable) {} }
            foreach (glob($tmp.'/*') ?: [] as $f) @unlink($f);
            @rmdir($tmp);
        }
        $draft->user->notify(new ReelDraftFinished($draft->fresh()));
    }

    private function fetch($disk, string $path, string $to): string
    {
        if (preg_match('#^https?://#i', $path) || ! $disk->exists($path)) throw new RuntimeException('Un fichier du montage est introuvable.');
        $in = $disk->readStream($path);
        $out = fopen($to, 'wb');
        stream_copy_to_stream($in, $out);
        fclose($out);
        if (is_resource($in)) fclose($in);
        return $to;
    }
}
