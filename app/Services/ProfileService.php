<?php
namespace App\Services;

use App\Models\Friendship;
use App\Models\Post;
use App\Models\User;
use Illuminate\Pagination\LengthAwarePaginator;

class ProfileService
{
    public function __construct(private FriendService $friendService, private FeedService $feed) {}

    public function getProfileData(User $profile, User $viewer): array
    {
        $is_owner = $profile->id === $viewer->id;
        $access   = $profile->visibleTo($viewer);

        $friendship_status = null;   // friends | sent | received | declined
        $friendship_id     = null;
        $is_friend = $is_following = $is_muted = $is_restricted = $is_blocked_by_me = false;

        if (! $is_owner) {
            $friendship = Friendship::where(fn ($q) => $q->where('sender_id', $viewer->id)->where('receiver_id', $profile->id))
                ->orWhere(fn ($q) => $q->where('sender_id', $profile->id)->where('receiver_id', $viewer->id))->first();

            if ($friendship) {
                $friendship_id = $friendship->id;
                $friendship_status = match (true) {
                    $friendship->status === 'accepted' => 'friends',
                    $friendship->status === 'pending' && $friendship->sender_id === $viewer->id => 'sent',
                    $friendship->status === 'pending' => 'received',
                    default => 'declined',
                };
            }
            $is_friend        = $friendship_status === 'friends';
            $is_following     = $viewer->following()->where('users.id', $profile->id)->exists();
            $is_muted         = $viewer->mutedUsers()->where('muted_user_id', $profile->id)->exists();
            $is_restricted    = $viewer->hasRestricted($profile);
            $is_blocked_by_me = $viewer->hasBlockedUser($profile);
        }

        $can_view = $access['profile'];

        $mutual_friends = ($is_owner || ! $can_view) ? collect() : $this->friendService->getMutualFriends($viewer, $profile);
        $friends_count  = $access['friends'] ? $profile->friends()->count() : null;

        $posts = $can_view ? $this->profilePosts($profile, $viewer) : null;

        $work_education   = $can_view ? $profile->workEducation()->get() : collect();
        $story_highlights = $can_view ? $profile->storyHighlights()->get() : collect();

        return compact(
            'profile', 'is_owner', 'friendship_status', 'friendship_id', 'is_friend', 'is_following',
            'is_muted', 'is_restricted', 'is_blocked_by_me', 'mutual_friends', 'friends_count',
            'posts', 'can_view', 'work_education', 'story_highlights'
        );
    }

    /** Publications du PROFIL (pas celles publiées dans un groupe ou une page), épinglée en tête. */
    public function profilePosts(User $profile, User $viewer): LengthAwarePaginator
    {
        $posts = Post::visibleTo($viewer)->forViewer($viewer)
            ->where('posts.user_id', $profile->id)
            ->where('posts.postable_type', User::class)->where('posts.postable_id', $profile->id)
            ->with(['user', 'media', 'poll.options', 'sharedPost.user', 'sharedPost.media'])
            ->orderByDesc('posts.is_pinned')
            ->orderByRaw('COALESCE(posts.published_at, posts.created_at) DESC')
            ->orderByDesc('posts.id')
            ->paginate(12);

        return $this->feed->decorate($posts, $viewer);
    }

    public function getPhotos(User $profile, User $viewer): LengthAwarePaginator
    {
        if (! $profile->visibleTo($viewer)['profile']) {
            return new \Illuminate\Pagination\LengthAwarePaginator([], 0, 20);
        }
        return \App\Models\PostMedia::whereHas('post', fn ($q) => $q->visibleTo($viewer)
                ->where('posts.user_id', $profile->id)->where('posts.postable_type', User::class))
            ->where('type', 'image')
            ->with('post')
            ->latest()
            ->paginate(20);
    }
}
