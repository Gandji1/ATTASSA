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
        } else {
            $data['postable_type'] = \App\Models\User::class;
            $data['postable_id']   = $user->id;
        }

        $post = $user->posts()->create([
            'content'         => $data['content'] ?? null,
            'type'            => $this->detectType($data, $files),
            'privacy'         => $data['privacy'] ?? 'friends',
            'feeling'         => $data['feeling'] ?? null,
            'feeling_emoji'   => $data['feeling_emoji'] ?? null,
            'activity'        => $data['activity'] ?? null,
            'location_name'   => $data['location_name'] ?? null,
            'background_color'=> $data['background_color'] ?? null,
            'privacy_custom'  => $data['privacy_custom'] ?? null,
            'postable_type'   => $data['postable_type'] ?? 'App\\Models\\User',
            'postable_id'     => $data['postable_id'] ?? $user->id,
            'published_at'    => $data['scheduled_at'] ?? now(),
        ]);

        // Médias
        foreach ($files as $i => $file) {
            $this->mediaService->attachToPost($post, $file, $i);
        }

        // Hashtags
        if ($post->content) {
            $this->extractAndSyncHashtags($post);
        }

        return $post->load('user','media');
    }

    public function sharePost(User $user, Post $original, ?string $message, string $privacy): Post
    {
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
            'reactions'      => $post->reactionCountByType(),
            'reactions_total'=> $post->reactions()->count(),
            'user_reaction'  => $post->userReaction($viewer->id),
            'comments_count' => $post->allComments()->count(),
            'shares_count'   => $post->shares_count,
            'views_count'    => $post->views_count,
            'created_at'     => $post->created_at,
            'can_edit'       => $viewer->id === $post->user_id,
            'can_delete'     => $viewer->id === $post->user_id,
            'poll'           => $post->poll ? ['id'=>$post->poll->id,'question'=>$post->poll->question,'options'=>$post->poll->options,'ends_at'=>$post->poll->ends_at] : null,
            'shared_post'    => $post->sharedPost ? $this->formatPost($post->sharedPost, $viewer) : null,
        ];
    }

    private function detectType(array $data, array $files): string
    {
        if (!empty($files)) {
            $mime = $files[0]->getMimeType();
            if (str_starts_with($mime, 'video')) return 'video';
            if (str_starts_with($mime, 'image')) return count($files) > 1 ? 'photo' : 'photo';
        }
        if (!empty($data['link_url']))         return 'link';
        if (!empty($data['background_color'])) return 'colored_bg';
        if (!empty($data['feeling']))          return 'feeling';
        if (!empty($data['location_name']))    return 'checkin';
        return 'text';
    }

    private function extractAndSyncHashtags(Post $post): void
    {
        preg_match_all('/#(\w+)/u', $post->content, $matches);
        $tags = $matches[1] ?? [];
        $tagIds = [];
        foreach (array_unique($tags) as $name) {
            $tag = Hashtag::firstOrCreate(['name' => mb_strtolower($name)]);
            $tag->increment('posts_count');
            $tagIds[] = $tag->id;
        }
        $post->hashtags()->sync($tagIds);
    }
}
