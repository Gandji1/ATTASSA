<?php
// Contrôleur reconstruit (l'original était corrompu dans l'archive livrée).
namespace App\Http\Controllers;

use App\Models\Post;
use App\Models\Reel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class ReelController extends Controller
{
    /** Fil des reels, le plus récent d'abord. */
    public function index()
    {
        $reels = Reel::with('user', 'post')
            ->withCount('remixes')
            ->latest()
            ->paginate(12);

        return view('reels.index', compact('reels'));
    }

    public function create()
    {
        return view('reels.create');
    }

    /** Publication d'un reel : crée la publication associée puis le reel. */
    public function store(Request $request)
    {
        $data = $request->validate([
            'video'            => 'required|file|mimes:mp4,mov,webm|max:204800', // 200 Mo
            'content'          => 'nullable|string|max:2000',
            'audio_name'       => 'nullable|string|max:255',
            'audio_artist'     => 'nullable|string|max:255',
            'duration'         => 'nullable|integer|min:1|max:180',
            'privacy'          => 'nullable|in:public,friends,only_me',
            'original_reel_id' => 'nullable|exists:reels,id',
        ]);

        $chemin = $request->file('video')->store('reels/'.date('Y/m'), media_disk());

        $post = Post::create([
            'user_id'      => Auth::id(),
            'content'      => $data['content'] ?? null,
            'type'         => 'reel',
            'privacy'      => $data['privacy'] ?? 'public',
            'published_at' => now(),
        ]);

        $reel = Reel::create([
            'user_id'          => Auth::id(),
            'post_id'          => $post->id,
            'video_path'       => $chemin,
            'duration'         => $data['duration'] ?? null,
            'audio_name'       => $data['audio_name'] ?? null,
            'audio_artist'     => $data['audio_artist'] ?? null,
            'original_reel_id' => $data['original_reel_id'] ?? null,
        ]);

        return response()->json(['reel_id' => $reel->id], 201);
    }

    /** Incrémente le compteur de vues (appelé par le lecteur). */
    public function view(Reel $reel)
    {
        app(\App\Services\ViewCounter::class)->register($reel, Auth::user(), 'reel');
        return response()->json(['views_count' => $reel->fresh()->views_count]);
    }

    public function destroy(Reel $reel)
    {
        abort_unless($reel->user_id === Auth::id(), 403);
        $reel->post?->delete();
        $reel->delete();
        return response()->json(['deleted' => true]);
    }
}
