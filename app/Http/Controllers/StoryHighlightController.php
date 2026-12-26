<?php
namespace App\Http\Controllers;

use App\Models\Story;
use App\Models\StoryHighlight;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** « À la une » : stories conservées sur le profil au-delà des 24 h. */
class StoryHighlightController extends Controller
{
    public function store(Request $request)
    {
        $data = $request->validate([
            'title'       => 'required|string|max:40',
            'story_ids'   => 'required|array|min:1|max:50',
            'story_ids.*' => 'integer',
        ]);

        // Seules ses propres stories (même archivées) peuvent être mises à la une.
        $ids = Story::withTrashed()->where('user_id', Auth::id())->whereNull('reshared_story_id')->whereIn('id', $data['story_ids'])->pluck('id');
        abort_if($ids->isEmpty(), 422, 'Aucune story valide sélectionnée.');

        $cover = Story::withTrashed()->whereIn('id', $ids)->whereNotNull('media_path')->value('media_path');
        $hl = StoryHighlight::create([
            'user_id' => Auth::id(), 'title' => $data['title'], 'cover_image' => $cover,
            'sort_order' => (int) StoryHighlight::where('user_id', Auth::id())->max('sort_order') + 1,
        ]);
        $hl->stories()->sync($ids->all());

        return response()->json(['id' => $hl->id], 201);
    }

    public function addStories(Request $request, StoryHighlight $highlight)
    {
        abort_unless($highlight->user_id === Auth::id(), 403);
        $request->validate(['story_ids' => 'required|array|min:1', 'story_ids.*' => 'integer']);
        $ids = Story::withTrashed()->where('user_id', Auth::id())->whereNull('reshared_story_id')->whereIn('id', $request->story_ids)->pluck('id');
        $highlight->stories()->syncWithoutDetaching($ids->all());
        return response()->json(['count' => $highlight->stories()->count()]);
    }

    public function removeStory(StoryHighlight $highlight, int $storyId)
    {
        abort_unless($highlight->user_id === Auth::id(), 403);
        $highlight->stories()->detach($storyId);
        return response()->json(['count' => $highlight->stories()->count()]);
    }

    public function destroy(StoryHighlight $highlight)
    {
        abort_unless($highlight->user_id === Auth::id(), 403);
        $highlight->delete();
        return response()->json(['ok' => true]);
    }

    /** Contenu d'une mise à la une, au format du lecteur de stories. Visible selon la confidentialité du profil. */
    public function show(StoryHighlight $highlight)
    {
        $owner = $highlight->user;
        $me = Auth::user();
        if ($owner->id !== $me->id) {
            $bloque = \App\Models\UserBlock::where(fn ($q) => $q->where('blocker_id', $me->id)->where('blocked_id', $owner->id))
                ->orWhere(fn ($q) => $q->where('blocker_id', $owner->id)->where('blocked_id', $me->id))->exists();
            abort_if($bloque, 403);
            abort_unless($owner->privacy_profile === 'public' || ($owner->privacy_profile === 'friends' && $me->friends()->where('users.id', $owner->id)->exists()), 403);
        }

        return response()->json([
            'user'    => ['id' => $owner->id, 'first_name' => $owner->first_name, 'full_name' => $owner->full_name, 'avatar_url' => $owner->avatar_url],
            'title'   => $highlight->title,
            'stories' => $highlight->stories()->orderBy('story_highlight_items.id')->get(),
        ]);
    }
}
