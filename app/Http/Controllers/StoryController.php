<?php
// Fichier reconstruit (l'original était corrompu).
namespace App\Http\Controllers;

use App\Models\Story;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class StoryController extends Controller
{
    public function index()
    {
        return view('stories.index');
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'type'             => 'required|in:image,video,text',
            'media'            => 'required_unless:type,text|file|mimes:jpg,jpeg,png,gif,webp,mp4,mov,webm|max:51200',
            'text_content'     => 'nullable|string|max:500',
            'background_color' => 'nullable|string|max:20',
            'text_color'       => 'nullable|string|max:20',
            'privacy'          => 'nullable|in:public,friends,close_friends',
        ]);

        $story = Auth::user()->stories()->create([
            'type'             => $data['type'],
            'media_path'       => $request->hasFile('media') ? $request->file('media')->store('stories', media_disk()) : null,
            'text_content'     => $data['text_content'] ?? null,
            'background_color' => $data['background_color'] ?? null,
            'text_color'       => $data['text_color'] ?? null,
            'privacy'          => $data['privacy'] ?? 'friends',
            'expires_at'       => now()->addDay(),
        ]);

        return $request->expectsJson()
            ? response()->json(['story' => $story->load('user')], 201)
            : redirect()->route('feed.index')->with('success', 'Story publiée.');
    }

    public function view(Story $story)
    {
        $userId = Auth::id();
        if ($story->user_id !== $userId && !$story->hasBeenViewedBy($userId)) {
            $story->views()->create(['user_id' => $userId, 'viewed_at' => now()]);
            $story->increment('views_count');
        }
        return response()->json(['ok' => true, 'views_count' => $story->views_count]);
    }

    /** Liste des personnes ayant vu une story (reservee a son auteur). */
    public function viewers(Story $story)
    {
        abort_unless($story->user_id === Auth::id(), 403);
        $viewers = $story->views()->with('user')->latest('viewed_at')->paginate(50);
        return view('stories.viewers', compact('story', 'viewers'));
    }

    public function archive()
    {
        $stories = Auth::user()->stories()->withTrashed()->latest()->paginate(30);
        return view('stories.archive', compact('stories'));
    }

    public function destroy(Story $story)
    {
        abort_unless($story->user_id === Auth::id(), 403);
        $story->delete();
        return response()->json(['ok' => true]);
    }
}
