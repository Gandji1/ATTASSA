<?php
namespace App\Services;
use App\Models\User;
use App\Models\Friendship;
use Illuminate\Support\Collection;

class FriendService
{
    public function getFriends(User $user): Collection
    {
        return $user->friends()->with('workEducation')->get();
    }

    public function getPendingRequests(User $user): Collection
    {
        return $user->receivedFriendRequests()->where('status','pending')->with('sender')->latest()->get();
    }

    public function getSentRequests(User $user): Collection
    {
        return $user->sentFriendRequests()->where('status','pending')->with('receiver')->latest()->get();
    }

    public function getSuggestions(User $user, int $limit = 10): Collection
    {
        $friendIds = $user->friends()->pluck('users.id');
        $excludeIds = $friendIds
            ->merge($user->sentFriendRequests()->pluck('receiver_id'))
            ->merge($user->receivedFriendRequests()->pluck('sender_id'))
            ->merge($user->blockedUsers()->pluck('blocked_id'))
            ->push($user->id);

        // Amis d'amis en priorité
        $friendOfFriends = User::whereIn('id',
            Friendship::where('status','accepted')
                ->whereIn('sender_id', $friendIds)->pluck('receiver_id')
                ->merge(Friendship::where('status','accepted')->whereIn('receiver_id', $friendIds)->pluck('sender_id'))
        )->whereNotIn('id', $excludeIds)->where('is_active', true);

        $suggestions = $friendOfFriends->limit($limit)->get();
        if ($suggestions->count() < $limit) {
            $extra = User::whereNotIn('id', $excludeIds->merge($suggestions->pluck('id')))->where('is_active', true)->inRandomOrder()->limit($limit - $suggestions->count())->get();
            $suggestions = $suggestions->merge($extra);
        }
        return $suggestions;
    }

    public function getMutualFriends(User $user, User $other): Collection
    {
        $myFriendIds   = $user->friends()->pluck('users.id');
        $theirFriendIds= $other->friends()->pluck('users.id');
        $mutualIds     = $myFriendIds->intersect($theirFriendIds);
        return User::whereIn('id', $mutualIds)->get();
    }
}
