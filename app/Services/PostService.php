<?php
namespace App\Services;
use App\Models\Post;
use App\Models\User;
use App\Models\Hashtag;
use Illuminate\Http\UploadedFile;

class PostService
{
    public function __construct(private MediaService $mediaService) {}

    public function create(User $user, array $data, array $files = []): Post
    {
        // Publication dans un groupe : la visibilité suit celle du groupe, jamais celle choisie par l'auteur.
        $group = ($data['postable_type'] ?? null) === 'group' ? \App\Models\Group::find($data['postable_id'] ?? 0) : null;
        if ($group) {
            $data['postable_type'] = \App\Models\Group::class;
            $data['privacy'] = $group->privacy === 'public' ? 'public' : 'friends';
        } elseif (($data['postable_type'] ?? null) === 'page' && ($page = \App\Models\Page::find($data['postable_id'] ?? 0))) {
            // Publication au nom d'une page (les droits ont été vérifiés par CreatePostRequest)
            $data['postable_type'] = \App\Models\Page::class;
            $data['privacy'] = in_array($data['privacy'] ?? 'public', ['public', 'page_followers'], true) ? $data['privacy'] : 'public';
            $data['subscribers_only'] = $page->hasPaidSubscription() && ! empty($data['subscribers_only']);
        } else {
            $data['postable_type'] = \App\Models\User::class;
            $data['postable_id']   = $user->id;
            if (($data['privacy'] ?? null) === 'page_followers') $data['privacy'] = 'friends';
        }

        // Tout ou rien : si un fichier ne peut pas être enregistré (stockage indisponible ou plein), aucune
        // publication vide ne reste derrière, et les fichiers déjà envoyés sont retirés.
        $envoyes = [];
        try {
            $post = \Illuminate\Support\Facades\DB::transaction(function () use ($user, $data, $files, $group, &$envoyes) {
                $post = $user->posts()->create([
                    'content'         => app(WordFilterService::class)->apply($data['content'] ?? null),
                    'type'            => $this->detectType($data, $files),
                    'category'        => $data['category'] ?? null,     // sujet choisi par l'auteur (Sport, Musique…)
                    'privacy'         => $data['privacy'] ?? $user->privacy_posts_default ?? 'public',
                    'comments_disabled'  => (bool) ($data['comments_disabled'] ?? false),
                    'allow_download'     => (bool) ($data['allow_download'] ?? true),
                    'reactions_disabled' => (bool) ($data['reactions_disabled'] ?? false),
                    'feeling'         => $data['feeling'] ?? null,
                    'feeling_emoji'   => $data['feeling_emoji'] ?? null,
                    'activity'        => $data['activity'] ?? null,
                    'location_name'   => $data['location_name'] ?? null,
                    'background_color'=> $data['background_color'] ?? null,
                    'postable_type'   => $data['postable_type'] ?? 'App\\Models\\User',
                    'postable_id'     => $data['postable_id'] ?? $user->id,
                    'subscribers_only'=> (bool) ($data['subscribers_only'] ?? false),
                    'group_section_id'=> $group && ! empty($data['group_section_id']) && $group->sections()->whereKey($data['group_section_id'])->exists() ? (int) $data['group_section_id'] : null,
                    'published_at'    => $data['scheduled_at'] ?? now(),
                ]);

                // Sondage : la question est le texte de la publication
                $options = collect($data['poll_options'] ?? [])->map(fn ($o) => trim((string) $o))->filter()->unique(fn ($o) => mb_strtolower($o))->values();
                if ($options->count() >= 2) {
                    $poll = \App\Models\Poll::create([
                        'post_id' => $post->id, 'question' => \Illuminate\Support\Str::limit((string) $post->content, 255, ''),
                        'multiple_choice' => (bool) ($data['poll_multiple'] ?? false), 'ends_at' => $data['poll_ends_at'] ?? null,
                    ]);
                    foreach ($options as $i => $text) $poll->options()->create(['text' => $text, 'sort_order' => $i]);
                }

                // Médias
                foreach ($files as $i => $file) {
                    $media = $this->mediaService->attachToPost($post, $file, $i, $i === 0 ? ($data['audio_cover'] ?? null) : null,
                        $i === 0 && isset($data['trim_start'], $data['trim_end']) ? [(float) $data['trim_start'], (float) $data['trim_end']] : null,
                        $data['video_quality'] ?? null);
                    array_push($envoyes, ...array_filter([$media->path, $media->thumbnail]));
                }

                return $post;
            });
        } catch (\Throwable $e) {
            foreach ($envoyes as $chemin) rescue(fn () => \Illuminate\Support\Facades\Storage::disk(media_disk())->delete($chemin));
            throw $e;
        }

        $this->syncHashtags($post);
        $this->syncAudience($post, $user, $data['privacy_custom'] ?? null);

        // Contenu réservé aux adultes : déclaré par l'auteur, ou reconnu aux mots employés. Une publication
        // ainsi marquée ne sortira jamais publiquement (voir App\Services\ContenuAdulte).
        app(\App\Services\ContenuAdulte::class)->marquer($post, (bool) ($data['is_sensitive'] ?? false));

        // Mentions, « X a publié » (amis, abonnés, hashtags suivis) : tout de suite, ou à l'heure d'une publication programmée
        $programme = $post->published_at && $post->published_at->gt(now());
        \App\Jobs\NotifyNewPostAudience::dispatch($post->id, true)->delay($programme ? $post->published_at : null);

        // Publication d'une page : prévenir les abonnés qui ont activé les notifications (en tâche de fond)
        if ($post->postable_type === \App\Models\Page::class && (! $post->published_at || $post->published_at->lte(now()))) {
            \App\Jobs\NotifyPageFollowers::dispatch($post->id);
        }

        return $post->load('user','media');
    }

    public function sharePost(User $user, Post $original, ?string $message, string $privacy): Post
    {
        // Partager un partage revient à partager la publication d'origine
        if ($original->shared_post_id && $original->sharedPost) {
            $original = $original->sharedPost;
        }
        return $user->posts()->create([
            'type'           => 'shared',
            'content'        => $message,
            'shared_post_id' => $original->id,
            'privacy'        => $privacy,
            'postable_type'  => 'App\\Models\\User',
            'postable_id'    => $user->id,
            'published_at'   => now(),
        ]);
    }

    public function formatPost(Post $post, User $viewer): array
    {
        return [
            'id'             => $post->id,
            'type'           => $post->type,
            'content'        => $post->content,
            'privacy'        => $post->privacy,
            'background_color'=> $post->background_color,
            'feeling'        => $post->feeling,
            'feeling_emoji'  => $post->feeling_emoji,
            'location_name'  => $post->location_name,
            'is_pinned'      => $post->is_pinned,
            'is_sponsored'   => $post->is_sponsored,
            'user'           => ['id'=>$post->user->id,'name'=>$post->user->full_name,'avatar'=>$post->user->avatar_url,'url'=>$post->user->profile_url,'is_verified'=>$post->user->is_verified],
            'media'          => $post->media->map(fn($m)=>['id'=>$m->id,'type'=>$m->type,'url'=>$m->url,'thumbnail'=>$m->thumbnail_url,'alt_text'=>$m->alt_text,'width'=>$m->width,'height'=>$m->height]),
            'reactions'      => $reactions = $post->reactionCountByType(),
            'reactions_total'=> array_sum($reactions),
            'user_reaction'  => $post->userReaction($viewer->id),
            'comments_count' => $post->allComments()->count(),
            'shares_count'   => $post->shares_count,
            'views_count'    => $post->total_views,
            'created_at'     => $post->created_at,
            'edited_at'      => $post->edited_at,
            'comments_disabled' => (bool) $post->comments_disabled,
            'allow_download'    => (bool) $post->allow_download,
            'reactions_disabled'=> (bool) $post->reactions_disabled,
            'can_edit'       => $viewer->id === $post->user_id,
            'can_delete'     => $viewer->can('delete', $post),
            'poll'           => $post->poll ? ['id'=>$post->poll->id,'question'=>$post->poll->question,'options'=>$post->poll->options,'ends_at'=>$post->poll->ends_at] : null,
            'shared_post'    => $post->sharedPost && $post->sharedPost->canBeSeenBy($viewer) ? $this->formatPost($post->sharedPost, $viewer) : null,
        ];
    }

    private function detectType(array $data, array $files): string
    {
        if (!empty($files)) {
            $mime = $files[0]->getMimeType();
            if (MediaService::isAudio($files[0])) return 'audio';
            if (str_starts_with($mime, 'video')) return 'video';
            if (str_starts_with($mime, 'image')) return count($files) > 1 ? 'photo' : 'photo';
        }
        if (collect($data['poll_options'] ?? [])->map(fn ($o) => trim((string) $o))->filter()->count() >= 2) return 'poll';
        if (!empty($data['link_url']))         return 'link';
        if (!empty($data['background_color'])) return 'colored_bg';
        if (!empty($data['feeling']))          return 'feeling';
        if (!empty($data['location_name']))    return 'checkin';
        return 'text';
    }

    /** Hashtags du texte, sans doublon, en minuscules. */
    public function extractHashtags(?string $content): array
    {
        if (! $content) return [];
        preg_match_all('/(?<![\w&])#([\p{L}\p{N}_]{1,60})/u', $content, $m);
        return collect($m[1] ?? [])->map(fn ($t) => mb_strtolower($t))->unique()->take(30)->values()->all();
    }

    /**
     * Synchronise les hashtags d'une publication et tient les compteurs à jour :
     * +1 pour un hashtag ajouté, -1 pour un hashtag retiré (jamais en dessous de zéro).
     */
    public function syncHashtags(Post $post): void
    {
        $names  = $this->extractHashtags($post->content);
        $before = $post->hashtags()->pluck('hashtags.id')->all();

        $ids = [];
        foreach ($names as $name) {
            $ids[] = Hashtag::firstOrCreate(['name' => $name])->id;
        }
        $post->hashtags()->sync($ids);

        $added   = array_diff($ids, $before);
        $removed = array_diff($before, $ids);
        if ($added)   Hashtag::whereIn('id', $added)->increment('posts_count');
        if ($removed) Hashtag::whereIn('id', $removed)->where('posts_count', '>', 0)->decrement('posts_count');
    }

    /** Retire la publication des compteurs de hashtags (suppression). */
    public function releaseHashtags(Post $post): void
    {
        $ids = $post->hashtags()->pluck('hashtags.id')->all();
        if ($ids) Hashtag::whereIn('id', $ids)->where('posts_count', '>', 0)->decrement('posts_count');
    }

    /**
     * Audience personnalisée : privacy_custom = {"lists":[ids], "except":[ids]}.
     * Seules les listes de l'auteur sont acceptées.
     */
    public function syncAudience(Post $post, User $author, ?array $custom): void
    {
        $post->audiences()->delete();
        if ($post->privacy !== 'custom') {
            $post->update(['privacy_custom' => null]);
            return;
        }
        $custom ??= [];
        $mine   = $author->friendLists()->pluck('id')->all();
        $lists  = array_values(array_intersect(array_map('intval', $custom['lists'] ?? []), $mine));
        $except = array_values(array_intersect(array_map('intval', $custom['except'] ?? []), $mine));
        foreach ($lists as $id)  $post->audiences()->create(['friend_list_id' => $id, 'mode' => 'include']);
        foreach ($except as $id) $post->audiences()->create(['friend_list_id' => $id, 'mode' => 'exclude']);
        $post->update(['privacy_custom' => ['lists' => $lists, 'except' => $except]]);
    }
}
