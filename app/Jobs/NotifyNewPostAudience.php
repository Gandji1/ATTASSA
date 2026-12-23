<?php

namespace App\Jobs;

use App\Models\Post;
use App\Models\User;
use App\Notifications\HashtagPostPublished;
use App\Notifications\NewPostPublished;
use App\Services\MentionService;
use App\Support\MentionGroups;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Une publication vient de paraître (tout de suite ou à l'heure programmée) :
 *  - les @mentions sont prévenues (si la publication était programmée, c'est le moment) ;
 *  - les amis et abonnés de l'auteur reçoivent « X a publié » ;
 *  - les membres qui suivent un des #hashtags de la publication sont prévenus.
 * Anti-spam : une seule alerte par publication et par personne, au plus une par auteur et par personne dans la fenêtre
 * configurée, plafond quotidien par personne. On ne prévient jamais quelqu'un qui ne peut pas voir la publication.
 */
class NotifyNewPostAudience implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;
    public int $timeout = 300;

    public function __construct(public int $postId, public bool $withMentions = false) {}

    public function handle(MentionService $mentions): void
    {
        $post = Post::with('user')->find($this->postId);
        if (! $post || ! $post->user) return;
        if ($post->published_at && $post->published_at->isFuture()) return;
        if (! Cache::add("npost-done:{$post->id}", 1, now()->addDays(30))) return;   // une seule fois par publication
        $author = $post->user;

        $deja = $this->withMentions ? $mentions->notifyPost($post, $author) : [];

        $cfg = (array) config('feed.post_notifications');
        if (! ($cfg['enabled'] ?? true)) return;

        // Publications de page (déjà gérées par NotifyPageFollowers) et de groupe, privées ou réservées aux abonnés payants :
        // pas d'alerte « X a publié ».
        // Contenu réservé aux adultes : aucune alerte « X a publié » ne part. Ceux qui l'ont activé le
        // trouveront dans leur fil, les autres n'en entendent pas parler.
        if ($post->is_sensitive) return;

        $profil = $post->postable_type === User::class && ! $post->subscribers_only;
        if ($profil && in_array($post->privacy, ['public', 'friends', 'custom'], true)) {
            $deja = $this->notifyFriendsAndFollowers($post, $author, $deja, $cfg);
        }
        if ($profil && $post->privacy === 'public') $this->notifyHashtagFollowers($post, $author, $deja, $cfg);
    }

    /** @return array<int> identifiants déjà prévenus */
    private function notifyFriendsAndFollowers(Post $post, User $author, array $deja, array $cfg): array
    {
        // Les audiences déjà prévenues par une mention de groupe (@amis, @abonnes, @public) ne reçoivent pas une seconde alerte
        $couvert = MentionGroups::in($post->content);
        $tous = in_array(MentionGroups::PUBLIC, $couvert, true);
        $ids = collect();
        if (! $tous && ! in_array(MentionGroups::FRIENDS, $couvert, true)) $ids = $ids->merge($author->friends()->pluck('users.id'));
        if ($post->privacy === 'public' && ! $tous && ! in_array(MentionGroups::FOLLOWERS, $couvert, true)) {
            $ids = $ids->merge(DB::table('follows')->where('following_id', $author->id)->pluck('follower_id'));
        }

        $exclus = collect($deja)->push($author->id)
            ->merge(DB::table('user_blocks')->where('blocker_id', $author->id)->pluck('blocked_id'))
            ->merge(DB::table('user_blocks')->where('blocked_id', $author->id)->pluck('blocker_id'))->all();
        $ids = $ids->unique()->reject(fn ($id) => in_array($id, $exclus))->take((int) ($cfg['max_recipients'] ?? 5000))->values();

        $notified = [];
        foreach ($ids->chunk(200) as $chunk) {
            User::whereIn('id', $chunk)->where('is_active', true)->where('is_banned', false)->get()->each(function (User $u) use ($post, $author, $cfg, &$notified) {
                if ($post->privacy === 'custom' && ! $post->canBeSeenBy($u)) return;
                if (! self::allowed($u->id, "auteur:{$author->id}", (int) ($cfg['per_author_hours'] ?? 3), (int) ($cfg['per_day'] ?? 12))) return;
                $u->notify(new NewPostPublished($post, $author));
                $notified[] = $u->id;
            });
        }
        return array_merge($deja, $notified);
    }

    private function notifyHashtagFollowers(Post $post, User $author, array $deja, array $cfg): void
    {
        $tags = $post->hashtags()->get(['hashtags.id', 'hashtags.name']);
        if ($tags->isEmpty()) return;
        $seen = collect($deja)->push($author->id)->flip();
        foreach ($tags as $tag) {
            DB::table('hashtag_follows')->where('hashtag_id', $tag->id)->orderBy('id')->chunk(200, function ($rows) use ($post, $author, $tag, $cfg, &$seen) {
                User::whereIn('id', $rows->pluck('user_id'))->where('is_active', true)->where('is_banned', false)->get()->each(function (User $u) use ($post, $author, $tag, $cfg, &$seen) {
                    if ($seen->has($u->id) || $u->isBlockedWith($author) || ! $post->canBeSeenBy($u)) return;
                    if (! self::allowed($u->id, "tag:{$tag->id}", (int) ($cfg['per_author_hours'] ?? 3), (int) ($cfg['hashtag_per_day'] ?? 8))) return;
                    $seen->put($u->id, true);
                    $u->notify(new HashtagPostPublished($post, $author, $tag->name));
                });
            });
        }
    }

    /** Délai minimal par source (auteur ou hashtag) + plafond quotidien par destinataire. */
    private static function allowed(int $userId, string $source, int $hours, int $perDay): bool
    {
        if (! Cache::add("npost:{$userId}:{$source}", 1, now()->addHours(max(1, $hours)))) return false;
        $k = 'npost-jour:'.explode(':', $source)[0].":{$userId}:".now()->format('Ymd');
        Cache::add($k, 0, now()->addDay());
        if (Cache::increment($k) > $perDay) { Cache::forget("npost:{$userId}:{$source}"); return false; }
        return true;
    }
}
