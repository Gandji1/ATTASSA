<?php

namespace App\Services;

use App\Models\Event;
use App\Models\Group;
use App\Models\Job;
use App\Models\MarketplaceListing;
use App\Models\Page;
use App\Models\PageReview;
use App\Models\Post;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Fait apparaître dans le fil d'actualité ce qui est publié ailleurs : annonce Marketplace, offre d'emploi,
 * avis sur une page, événement. Une vraie publication est créée (type listing | job | review | event) et pointe vers
 * l'objet d'origine : le fil la classe, la filtre (blocages, groupes, amis) et l'affiche comme les autres,
 * avec réactions et commentaires ; un clic sur la carte mène à la page de l'objet.
 */
class FeedAnnouncementService
{
    public const TYPES = ['listing', 'job', 'review', 'event'];

    /** Crée (ou met à jour) la publication du fil liée à $source ; null si l'objet ne doit pas être diffusé. */
    public function publish(Model $source, bool $backfill = false, bool $boosting = false): ?Post
    {
        $spec = $this->spec($source, $boosting);
        if (! $spec) {
            $this->retract($source);
            return null;
        }
        $post = Post::where('attachable_type', $source::class)->where('attachable_id', $source->getKey())->first();
        $attrs = [
            'user_id' => $spec['user_id'], 'type' => $spec['type'], 'content' => $spec['content'],
            'privacy' => $spec['privacy'], 'postable_type' => $spec['postable']::class, 'postable_id' => $spec['postable']->getKey(),
        ];
        if ($post) {
            $post->update($attrs);
            return $post;
        }
        $when = $backfill && $source->created_at ? $source->created_at : now();
        $post = new Post($attrs + ['attachable_type' => $source::class, 'attachable_id' => $source->getKey(), 'published_at' => $when]);
        $post->created_at = $when; $post->updated_at = $when;
        $post->save();
        return $post;
    }

    /** Version « jamais d'erreur » pour les contrôleurs : la diffusion dans le fil ne doit jamais bloquer l'action d'origine. */
    public function publishSafely(Model $source): ?Post
    {
        try {
            return $this->publish($source);
        } catch (\Throwable $e) {
            report($e);
            return null;
        }
    }

    /** Retire du fil les publications liées à $source (objet supprimé, archivé ou devenu privé). */
    public function retract(Model $source): void
    {
        Post::where('attachable_type', $source::class)->where('attachable_id', $source->getKey())->get()->each->delete();
    }

    /** @return array{user_id:int,type:string,content:?string,privacy:string,postable:Model}|null */
    private function spec(Model $s, bool $boosting = false): ?array
    {
        if ($s instanceof MarketplaceListing) {
            // Une annonce reste sur Marketplace ; elle ne paraît dans le fil que le temps d'un boost.
            if (! $boosting && ! $s->hasLiveBoost()) return null;
            if (! in_array($s->status, ['active', 'reserved'], true)) return null;
            $group = $s->group_id ? Group::find($s->group_id) : null;
            if ($s->group_id && (! $group || $group->is_banned)) return null;
            return [
                'user_id' => $s->user_id, 'type' => 'listing', 'content' => $this->excerpt($s->description),
                'privacy' => $group ? ($group->privacy === 'public' ? 'public' : 'friends') : 'public',
                'postable' => $group ?? User::findOrFail($s->user_id),
            ];
        }
        if ($s instanceof Job) {
            $page = $s->page;
            if (! $page || ! $page->is_published || $page->is_banned || ! $s->isOpen()) return null;
            return ['user_id' => $s->user_id, 'type' => 'job', 'content' => $this->excerpt($s->description), 'privacy' => 'public', 'postable' => $page];
        }
        if ($s instanceof PageReview) {
            $page = $s->page;
            if (! $page || ! $page->is_published || $page->is_banned) return null;
            return ['user_id' => $s->user_id, 'type' => 'review', 'content' => $this->excerpt($s->comment), 'privacy' => 'public', 'postable' => User::findOrFail($s->user_id)];
        }
        if ($s instanceof Event) {
            if ($s->privacy === 'private') return null;                   // événement privé : jamais dans le fil
            $owner = $s->eventable;
            if ($owner instanceof Page && (! $owner->is_published || $owner->is_banned)) return null;
            if ($owner instanceof Group && $owner->is_banned) return null;
            $privacy = $s->privacy === 'friends' ? 'friends' : 'public';
            if ($owner instanceof Group) $privacy = $owner->privacy === 'public' && $privacy === 'public' ? 'public' : 'friends';
            return ['user_id' => $s->user_id, 'type' => 'event', 'content' => $this->excerpt($s->description), 'privacy' => $privacy,
                'postable' => $owner instanceof Page || $owner instanceof Group ? $owner : User::findOrFail($s->user_id)];
        }
        return null;
    }

    private function excerpt(?string $text): ?string
    {
        $text = trim((string) $text);
        return $text === '' ? null : Str::limit($text, 240);
    }
}
