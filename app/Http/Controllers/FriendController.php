<?php
namespace App\Http\Controllers;

use App\Models\Follow;
use App\Models\Friendship;
use App\Models\MutedUser;
use App\Models\User;
use App\Models\UserBlock;
use App\Models\UserRestriction;
use App\Services\FriendService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class FriendController extends Controller
{
    /** Délai avant de pouvoir renvoyer une demande refusée. */
    private const RESEND_AFTER_DAYS = 14;

    public function __construct(private FriendService $friendService) {}

    public function index()
    {
        $user = Auth::user();
        return view('friends.index', [
            'friends'     => $this->friendService->getFriends($user),
            'suggestions' => $this->friendService->getSuggestions($user),
            'requests'    => $this->friendService->getPendingRequests($user),
            'sent'        => $this->friendService->getSentRequests($user),
            'muted'       => $user->mutedUsers()->with('muted')->get(),
            'blocked'     => $user->blockedUsers()->with('blocked')->get(),
        ]);
    }

    /**
     * Envoie une demande d'ami. Si la personne m'en avait déjà envoyé une, les deux demandes
     * se rejoignent : l'amitié est acceptée directement.
     */
    public function send(User $user)
    {
        $me = Auth::user();
        abort_if($me->id === $user->id, 422, 'Vous ne pouvez pas vous ajouter vous-même.');
        abort_if($me->isBlockedWith($user), 403, 'Action impossible.');
        abort_if(! $user->is_active, 404);

        if ($user->who_can_add_friends === 'friends_of_friends') {
            abort_unless($me->hasMutualFriendWith($user), 403, 'Cette personne accepte uniquement les demandes d\'amis d\'amis.');
        }

        $existing = Friendship::where(fn ($q) => $q->where('sender_id', $me->id)->where('receiver_id', $user->id))
            ->orWhere(fn ($q) => $q->where('sender_id', $user->id)->where('receiver_id', $me->id))->first();

        if ($existing) {
            abort_if($existing->status === 'accepted', 422, 'Vous êtes déjà amis.');

            if ($existing->status === 'pending') {
                if ($existing->sender_id === $me->id) {
                    return response()->json(['status' => 'already_sent'], 422);
                }
                // Demande croisée : on accepte
                $this->acceptFriendship($existing);
                return response()->json(['status' => 'accepted', 'friendship_id' => $existing->id]);
            }

            // Demande refusée : nouvelle tentative possible après un délai, dans le sens de celui qui la renvoie
            abort_if($existing->updated_at->gt(now()->subDays(self::RESEND_AFTER_DAYS)), 422,
                'Vous pourrez renvoyer une demande dans '.self::RESEND_AFTER_DAYS.' jours.');
            $existing->forceFill(['sender_id' => $me->id, 'receiver_id' => $user->id, 'status' => 'pending', 'accepted_at' => null])->save();
            $friendship = $existing;
        } else {
            $friendship = Friendship::create(['sender_id' => $me->id, 'receiver_id' => $user->id, 'status' => 'pending']);
        }

        $user->notify(new \App\Notifications\FriendRequestReceived($me));
        return response()->json(['status' => 'sent', 'friendship_id' => $friendship->id]);
    }

    public function accept(Friendship $friendship)
    {
        abort_unless($friendship->receiver_id === Auth::id(), 403);
        abort_unless($friendship->status === 'pending', 409, 'Cette demande n\'est plus en attente.');
        $this->acceptFriendship($friendship);
        return response()->json(['status' => 'accepted']);
    }

    private function acceptFriendship(Friendship $friendship): void
    {
        $friendship->update(['status' => 'accepted', 'accepted_at' => now()]);
        // Deux amis se suivent mutuellement : leurs publications arrivent dans le fil de l'autre
        foreach ([[$friendship->sender_id, $friendship->receiver_id], [$friendship->receiver_id, $friendship->sender_id]] as [$a, $b]) {
            Follow::firstOrCreate(['follower_id' => $a, 'following_id' => $b]);
        }
        $accepter = $friendship->receiver_id === Auth::id() ? Auth::user() : $friendship->receiver;
        $friendship->sender->notify(new \App\Notifications\FriendRequestAccepted($accepter));
    }

    public function decline(Friendship $friendship)
    {
        abort_unless($friendship->receiver_id === Auth::id(), 403);
        abort_unless($friendship->status === 'pending', 409, 'Cette demande n\'est plus en attente.');
        $friendship->update(['status' => 'declined']);
        return response()->json(['status' => 'declined']);
    }

    public function cancel(Friendship $friendship)
    {
        abort_unless($friendship->sender_id === Auth::id(), 403);
        abort_unless($friendship->status === 'pending', 409, 'Cette demande n\'est plus en attente.');
        $friendship->delete();
        return response()->json(['status' => 'cancelled']);
    }

    public function unfriend(User $user)
    {
        $me = Auth::user();
        DB::transaction(function () use ($me, $user) {
            $this->removeRelations($me->id, $user->id, keepFollows: false);
        });
        return response()->json(['status' => 'unfriended']);
    }

    public function block(User $user)
    {
        $me = Auth::user();
        abort_if($me->id === $user->id, 422);
        abort_if($user->hasRole(['super-admin', 'admin']), 403, 'Ce compte ne peut pas être bloqué.');
        DB::transaction(function () use ($me, $user) {
            UserBlock::firstOrCreate(['blocker_id' => $me->id, 'blocked_id' => $user->id]);
            $this->removeRelations($me->id, $user->id, keepFollows: false);
            UserRestriction::where('user_id', $me->id)->where('restricted_id', $user->id)->delete();
            MutedUser::where('user_id', $me->id)->where('muted_user_id', $user->id)->delete();
        });
        return response()->json(['blocked' => true]);
    }

    public function unblock(User $user)
    {
        UserBlock::where(['blocker_id' => Auth::id(), 'blocked_id' => $user->id])->delete();
        return response()->json(['unblocked' => true]);
    }

    /** Supprime amitié, abonnements croisés et appartenance aux listes d'amis des deux côtés. */
    private function removeRelations(int $a, int $b, bool $keepFollows): void
    {
        Friendship::where(fn ($q) => $q->where('sender_id', $a)->where('receiver_id', $b))
            ->orWhere(fn ($q) => $q->where('sender_id', $b)->where('receiver_id', $a))->delete();
        if (! $keepFollows) {
            Follow::where(fn ($q) => $q->where('follower_id', $a)->where('following_id', $b))
                ->orWhere(fn ($q) => $q->where('follower_id', $b)->where('following_id', $a))->delete();
        }
        foreach ([[$a, $b], [$b, $a]] as [$owner, $member]) {
            \App\Models\FriendListMember::where('user_id', $member)
                ->whereIn('friend_list_id', \App\Models\FriendList::where('user_id', $owner)->select('id'))->delete();
        }
    }

    public function follow(User $user)
    {
        $me = Auth::user();
        abort_if($me->id === $user->id, 422);
        abort_if($me->isBlockedWith($user) || ! $user->is_active, 403);
        $follow = Follow::firstOrCreate(['follower_id' => $me->id, 'following_id' => $user->id]);
        if ($follow->wasRecentlyCreated) {
            $user->notify(new \App\Notifications\NewFollower($me));
        }
        return response()->json(['following' => true]);
    }

    public function unfollow(User $user)
    {
        Follow::where(['follower_id' => Auth::id(), 'following_id' => $user->id])->delete();
        return response()->json(['following' => false]);
    }

    public function restrict(User $user)
    {
        abort_if(Auth::id() === $user->id, 422);
        UserRestriction::firstOrCreate(['user_id' => Auth::id(), 'restricted_id' => $user->id]);
        return response()->json(['restricted' => true]);
    }

    public function unrestrict(User $user)
    {
        UserRestriction::where(['user_id' => Auth::id(), 'restricted_id' => $user->id])->delete();
        return response()->json(['restricted' => false]);
    }

    /** Masquer un compte : on reste ami/abonné mais ses publications quittent le fil. */
    public function mute(User $user)
    {
        abort_if(Auth::id() === $user->id, 422);
        MutedUser::firstOrCreate(['user_id' => Auth::id(), 'muted_user_id' => $user->id]);
        return response()->json(['muted' => true]);
    }

    public function unmute(User $user)
    {
        MutedUser::where(['user_id' => Auth::id(), 'muted_user_id' => $user->id])->delete();
        return response()->json(['muted' => false]);
    }

    public function suggestions()
    {
        return response()->json($this->friendService->getSuggestions(Auth::user())->map(fn (User $u) => [
            'id' => $u->id, 'name' => $u->full_name, 'username' => $u->username, 'avatar' => $u->avatar_url,
        ]));
    }
}
