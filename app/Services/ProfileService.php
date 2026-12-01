<?php
namespace App\Services;

use App\Models\User;
use App\Models\Post;
use Illuminate\Pagination\LengthAwarePaginator;

class ProfileService
{
    public function __construct(private FriendService $friendService) {}

    public function getProfileData(User $profile, User $viewer): array
    {
        $is_owner = $profile->id === $viewer->id;

        $friendship_status = null;
        $is_friend         = false;
        $is_following      = false;

        if (!$is_owner) {
            $friendship = \App\Models\Friendship::where(fn($q) =>
                $q->where('sender_id', $viewer->id)->where('receiver_id', $profile->id))
                ->orWhere(fn($q) =>
                    $q->where('sender_id', $profile->id)->where('receiver_id', $viewer->id))
                ->first();

            $friendship_status = $friendship?->status;
            $is_friend         = $friendship_status === 'accepted';
            $is_following      = $viewer->following()->where('users.id', $profile->id)->exists();
        }

        $mutual_friends = $is_owner ? collect() : $this->friendService->getMutualFriends($viewer, $profile);
        $friends_count  = $profile->friends()->count();

        $posts = Post::where('user_id', $profile->id)
            ->where(function ($q) use ($is_owner, $is_friend, $viewer) {
                if ($is_owner) return;
                $q->where('privacy', 'public');
                if ($is_friend) {
                    $q->orWhere('privacy', 'friends');
                }
            })
            ->with('user','media','reactions','poll.options')
            ->withCount(['reactions','allComments'])
            ->latest()
            ->paginate(12);

        // Injecter my_reaction
        $posts->getCollection()->transform(function ($post) use ($viewer) {
            $post->my_reaction    = $post->getMyReactionForUser($viewer->id);
            $post->reactions_count= $post->reactions()->count();
            $post->comments_count = $post->allComments()->count();
            return $post;
        });

        // Ajouté : variables attendues par resources/views/profile/show.blade.php
        $can_view = $is_owner || match ($profile->privacy_profile ?? 'public') {
            'only_me' => false,
            'friends' => $is_friend,
            default   => true,
        };
        $work_education   = $profile->workEducation()->get();
        $story_highlights = $profile->storyHighlights()->get();

        return compact(
            'profile','is_owner','friendship_status','is_friend','is_following',
            'mutual_friends','friends_count','posts','can_view','work_education','story_highlights'
        );
    }

    public function getPhotos(User $profile, User $viewer): LengthAwarePaginator
    {
        return \App\Models\PostMedia::whereHas('post', fn($q) =>
            $q->where('user_id', $profile->id)->whereIn('privacy', ['public','friends'])
        )->where('type', 'image')
        ->with('post')
        ->latest()
        ->paginate(20);
    }
}
