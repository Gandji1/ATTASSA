<?php

namespace App\Http\Controllers;

use App\Models\Live;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Rediffusion des lives : réception des morceaux enregistrés par l'hôte, page de lecture, téléchargement
 * (autorisé ou non par l'hôte), réglage et suppression.
 */
class LiveReplayController extends Controller
{
    /** Morceau d'enregistrement envoyé par le navigateur de l'hôte (toutes les ~5 s pendant le live). */
    public function chunk(Request $request, Live $live)
    {
        abort_unless($live->user_id === Auth::id(), 403);
        // « rec_key » : l'hôte vient d'arrêter l'enregistrement, les derniers morceaux déjà filmés arrivent encore
        abort_unless($live->record || $live->rec_key, 409, 'Ce live n\'est pas enregistré.');
        abort_if(in_array($live->replay_status, ['deleted', 'expired'], true), 409, 'Cet enregistrement a été supprimé.');
        $grace = (int) config('live.replay.grace_minutes', 15);
        $open = $live->status === 'live' || ($live->status === 'ended' && $live->replay_status === 'recording' && $live->ended_at && $live->ended_at->gt(now()->subMinutes($grace)));
        abort_unless($open, 409, 'L\'enregistrement de ce live est clos.');

        $data = $request->validate([
            'chunk' => 'required|file|max:'.(int) config('live.replay.chunk_max_kb', 12288),
            'seg'   => 'required|integer|min:0|max:99',
            'seq'   => 'required|integer|min:0|max:100000',
            'mime'  => 'nullable|string|max:60',
        ]);

        if (! $live->rec_key) {
            // Premier morceau : on fixe le dossier (aléatoire, donc non devinable) une seule fois
            Live::whereKey($live->id)->whereNull('rec_key')->update(['rec_key' => Str::random(32), 'replay_status' => 'recording', 'rec_mime' => $data['mime'] ?? null]);
            $live->refresh();
        }
        if ($live->replay_status !== 'recording') abort(409, 'L\'enregistrement de ce live est clos.');

        Storage::disk(media_disk())->putFileAs('live-rec/'.$live->rec_key, $request->file('chunk'), sprintf('%02d-%06d.part', $data['seg'], $data['seq']));
        Live::whereKey($live->id)->update(['rec_last_at' => now()]);

        return response()->json(['ok' => true, 'seg' => (int) $data['seg'], 'seq' => (int) $data['seq']]);
    }

    private function viewer(): ?\App\Models\User { return Auth::user(); }

    /** Page de lecture de la rediffusion (membres et visiteurs). */
    public function show(Live $live)
    {
        $me = $this->viewer();
        // L'hôte peut ouvrir la page pendant que l'enregistrement se prépare (et y faire son choix)
        $enPreparation = $me?->id === $live->user_id && in_array($live->replay_status, ['recording', 'processing'], true);
        abort_unless($enPreparation || $live->replayVisibleTo($me), 404);
        if (! $enPreparation) $this->countView($live, $me);
        $others = Live::replaysFor($me, 7)->where('id', '!=', $live->id)->where('user_id', $live->user_id)->take(6);
        return view('lives.replay', [
            'live' => $live->load('user'), 'isHost' => $me?->id === $live->user_id,
            'canDownload' => $live->replayDownloadableBy($me), 'others' => $others,
        ]);
    }

    private function countView(Live $live, ?\App\Models\User $me): void
    {
        if ($me?->id === $live->user_id) return;
        $who = $me ? 'u'.$me->id : 'ip'.request()->ip();
        if (Cache::add("live:{$live->id}:rv:{$who}", 1, 3600)) {
            Live::whereKey($live->id)->increment('replay_views');
            $live->replay_views++;
        }
    }

    /** Téléchargement : réservé à l'hôte et à la modération quand l'hôte l'a interdit. */
    public function download(Live $live)
    {
        $me = $this->viewer();
        abort_unless($live->replayVisibleTo($me), 404);
        abort_unless($live->replayDownloadableBy($me), 403, 'L\'hôte n\'autorise pas le téléchargement de cette rediffusion.');
        $disk = Storage::disk(media_disk());
        abort_unless($disk->exists($live->recording_path), 404);
        $ext = pathinfo($live->recording_path, PATHINFO_EXTENSION) ?: 'mp4';
        return $disk->download($live->recording_path, config('app.name').'-live-'.$live->id.'.'.$ext);
    }

    /** L'hôte choisit de rediffuser (ou de garder pour lui), et autorise ou non le téléchargement, même après coup. */
    public function update(Request $request, Live $live)
    {
        abort_unless($live->user_id === Auth::id(), 403);
        $data = $request->validate(['allow_download' => 'required_without:publish|boolean', 'publish' => 'required_without:allow_download|boolean']);
        if (array_key_exists('publish', $data)) {
            abort_unless(in_array($live->replay_status, ['recording', 'processing', 'ready'], true), 409, 'Cet enregistrement n\'existe plus.');
            $live->replay_public = (bool) $data['publish'];
        }
        if (array_key_exists('allow_download', $data)) $live->allow_download = (bool) $data['allow_download'];
        $live->save();
        return response()->json(['allow_download' => (bool) $live->allow_download, 'publish' => (bool) $live->replay_public]);
    }

    /** Suppression de la rediffusion par l'hôte (ou la modération). Le live et ses statistiques restent. */
    public function destroy(Live $live)
    {
        $me = Auth::user();
        abort_unless($live->user_id === $me->id || $me->hasRole(['super-admin', 'admin', 'moderator']), 403);
        self::purge($live, 'deleted');
        return response()->json(['deleted' => true]);
    }

    /** Supprime les fichiers d'une rediffusion et l'indique sur le live. */
    public static function purge(Live $live, string $status): void
    {
        $disk = Storage::disk(media_disk());
        foreach ([$live->recording_path, $live->replay_thumbnail] as $p) {
            if ($p) { try { $disk->delete($p); } catch (\Throwable) {} }
        }
        if ($live->rec_key) { try { $disk->deleteDirectory('live-rec/'.$live->rec_key); } catch (\Throwable) {} }
        Live::whereKey($live->id)->update(['recording_path' => null, 'replay_thumbnail' => null, 'replay_status' => $status, 'rec_key' => null, 'replay_public' => false]);
    }
}
