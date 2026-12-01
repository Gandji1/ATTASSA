<?php
namespace App\Services;
use App\Models\User;
use App\Models\Post;
use App\Models\Story;
use App\Models\Event;
use Illuminate\Pagination\LengthAwarePaginator;

class FeedService
{
    public function getFeedPosts(User $user, int $page = 1): LengthAwarePaginator
    {
        $friendIds = $user->friends()->pluck('users.id');
        $followingIds = $user->following()->pluck('users.id');
        $visibleIds = $friendIds->merge($followingIds)->push($user->id)->unique();

        $blockedIds = $user->blockedUsers()->pluck('blocked_id')
            ->merge($user->blockedBy()->pluck('blocker_id'));

        return Post::whereIn('user_id', $visibleIds)
            ->whereNotIn('user_id', $blockedIds)
            ->whereNotIn('id', fn($q) => $q->select('post_id')->from('hidden_posts')->where('user_id', $user->id))
            ->where(fn($q) => $q
                ->where('privacy', 'public')
                ->orWhere(fn($q2) => $q2->where('privacy','friends')->whereIn('user_id', $friendIds->push($user->id)))
                ->orWhere(fn($q2) => $q2->where('privacy','only_me')->where('user_id', $user->id))
            )
            ->with(['user','media','reactions','poll.options','sharedPost.user','sharedPost.media'])
            ->withCount(['reactions','allComments'])
            ->orderByDesc('is_pinned')
            ->orderByDesc('created_at')
            ->paginate(15, ['*'], 'page', $page);
    }

    public function getChronologicalFeed(User $user): LengthAwarePaginator
    {
        $friendIds = $user->friends()->pluck('users.id')->push($user->id);
        return Post::whereIn('user_id', $friendIds)->whereIn('privacy',['public','friends'])->with('user','media')->latest()->paginate(15);
    }

    public function getStories(User $user): \Illuminate\Support\Collection
    {
        $friendIds = $user->friends()->pluck('users.id')->push($user->id);
        return Story::whereIn('user_id', $friendIds)
            ->where('expires_at', '>', now())
            ->with('user')
            ->get()
            ->groupBy('user_id')
            ->map(fn($stories, $uid) => [
                'user'       => $stories->first()->user,
                'stories'    => $stories,
                'has_unseen' => $stories->contains(fn($s) => !$s->hasBeenViewedBy($user->id)),
            ])
            ->values();
    }

    public function getFriendSuggestions(User $user, int $limit = 6): \Illuminate\Support\Collection
    {
        $existingIds = $user->friends()->pluck('users.id')
            ->merge($user->sentFriendRequests()->pluck('receiver_id'))
            ->merge($user->receivedFriendRequests()->pluck('sender_id'))
            ->merge($user->blockedUsers()->pluck('blocked_id'))
            ->push($user->id);

        return User::whereNotIn('id', $existingIds)
            ->where('is_active', true)
            ->inRandomOrder()
            ->limit($limit)
            ->get();
    }

    public function getTodayBirthdays(User $user): \Illuminate\Support\Collection
    {
        $friendIds = $user->friends()->pluck('users.id');
        return User::whereIn('id', $friendIds)
            ->whereMonth('birth_date', now()->month)
            ->whereDay('birth_date', now()->day)
            ->get();
    }

    public function getUpcomingEvents(User $user, int $limit = 3): \Illuminate\Support\Collection
    {
        $friendIds = $user->friends()->pluck('users.id');
        return Event::whereIn('user_id', $friendIds)
            ->where('starts_at', '>', now())
            ->orderBy('starts_at')
            ->limit($limit)
            ->get();
    }
}
