<?php

namespace App\Services;

use App\Models\Post;
use App\Models\Reel;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Ce qui se pose sur une vidéo (ou un audio) : le rond « N vidéos créées », le bouton « créer à partir d'elle »
 * (duo, collage, son) et, pour une vidéo dérivée, le petit carré de l'original.
 * Tout est préparé en quelques requêtes pour toute une page de publications, republiées comprises.
 */
class VideoActions
{
    public function decorate(Collection $posts, User $viewer): void
    {
        $cibles = $posts->concat($posts->map(fn ($p) => $p->relationLoaded('sharedPost') ? $p->sharedPost : null))
            ->filter(fn ($p) => $p && ! $p->shared_post_id && $p->relationLoaded('media')
                && $p->media->contains(fn ($m) => $m->type === 'video' || $m->type === 'audio'));
        if ($cibles->isEmpty()) return;

        $reels = Reel::whereIn('post_id', $cibles->pluck('id')->unique())->get()->keyBy('post_id');
        $ids = $reels->pluck('id');
        $nombres = $ids->isEmpty() ? collect() : Reel::visibleTo($viewer)
            ->where(fn ($q) => $q->whereIn('reels.original_reel_id', $ids)->orWhereIn('reels.root_reel_id', $ids))
            ->selectRaw('reels.original_reel_id as o, reels.root_reel_id as r, count(*) as n')
            ->groupBy('reels.original_reel_id', 'reels.root_reel_id')->get();

        // L'original montré en petit carré est toujours la vidéo principale (pas une réponse à un commentaire)
        $racines = $reels->filter(fn ($r) => $r->remix_type !== 'reply')->map(fn ($r) => $r->root_reel_id ?: $r->original_reel_id)->filter()->unique()->values();
        $originaux = $racines->isEmpty() ? collect() : Reel::visibleTo($viewer)->with('user', 'post')->whereIn('reels.id', $racines)->get()->keyBy('id');

        foreach ($cibles as $post) {
            $reel = $reels->get($post->id);
            $n = $reel ? (int) $nombres->filter(fn ($l) => (int) $l->o === $reel->id || (int) $l->r === $reel->id)->sum('n') : 0;
            $original = $reel && $reel->remix_type !== 'reply' ? $originaux->get($reel->root_reel_id ?: $reel->original_reel_id) : null;
            $post->setAttribute('video_actions', $this->actions($post, $reel, $n, $original, $viewer));
        }
    }

    /** Pour une publication affichée hors d'une liste préparée. */
    public function pour(Post $post, User $viewer): ?array
    {
        if (! array_key_exists('video_actions', $post->getAttributes())) {
            $post->loadMissing('media');
            $this->decorate(collect([$post]), $viewer);
        }

        return $post->getAttributes()['video_actions'] ?? null;
    }

    private function actions(Post $post, ?Reel $reel, int $n, ?Reel $original, User $viewer): array
    {
        $audio = ! $post->media->contains('type', 'video');
        $mien = (int) $post->user_id === (int) $viewer->id;
        $choix = [];
        if ($post->type === 'reel') {
            if ($reel) {
                if ($reel->allowsFor($viewer, 'duet')) $choix['duet'] = route('reels.create', ['mode' => 'duet', 'of' => $reel->id]);
                if ($reel->allowsFor($viewer, 'stitch')) $choix['stitch'] = route('reels.create', ['mode' => 'stitch', 'of' => $reel->id]);
                if ($reel->sound_id && $reel->allowsFor($viewer, 'sound')) $choix['sound'] = route('reels.create', ['mode' => 'sound', 'of' => $reel->id]);
                if ($reel->allowsFor($viewer, 'normal')) $choix['remix'] = route('reels.create', ['remix' => $reel->id]);
            }
        } elseif ($post->allow_download || $mien) {
            foreach (['duet', 'stitch', 'sound'] as $mode) $choix[$mode] = route('reels.create', ['mode' => $mode, 'post' => $post->id]);
        }

        return [
            'audio'    => $audio,
            'reel'     => $post->type === 'reel',
            'nombre'   => $n,
            'creations' => $n > 0 && $reel ? route('reels.creations', $reel->id) : null,
            'choix'    => $choix,
            'original' => $original ? [
                'url'   => route('reels.creations', $original->id),
                'image' => $original->thumbnail_url,
                'video' => $original->video_url,
                'nom'   => $original->user?->full_name ?? '',
            ] : null,
        ];
    }
}
