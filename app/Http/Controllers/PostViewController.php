<?php
namespace App\Http\Controllers;

use App\Models\Post;
use App\Models\Reel;
use App\Services\ViewCounter;
use Illuminate\Support\Facades\Auth;

/** Compte la lecture d'une vidéo (publication vidéo ou reel) : une vue par membre et par jour, jamais celle de l'auteur. */
class PostViewController extends Controller
{
    public function store(Post $post, ViewCounter $counter)
    {
        $this->authorize('view', $post);
        $viewer = Auth::user();
        $counted = false;
        if ($post->type === 'reel' && ($reel = Reel::where('post_id', $post->id)->first())) {
            $counted = $counter->register($reel, $viewer, 'reel');
        } elseif ($post->type === 'video') {
            $counted = $counter->register($post, $viewer, 'post');
        }
        return response()->json(['counted' => $counted]);
    }
}
