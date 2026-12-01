<?php
namespace App\Http\Controllers;

use App\Models\User;
use App\Models\Friendship;
use App\Models\UserBlock;
use App\Models\UserRestriction;
use App\Services\FriendService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class FriendController extends Controller
{
    public function __construct(private FriendService $friendService) {}

    public function index()
    {
        $user = Auth::user();
        return view('friends.index', [
            'friends'     => $this->friendService->getFriends($user),
            'suggestions' => $this->friendService->getSuggestions($user),
            'requests'    => $this->friendService->getPendingRequests($user),
            'sent'        => $this->friendService->getSentRequests($user),
        ]);
    }

    public function send(User $user)
    {
        $sender = Auth::user();
        abort_if($sender->id === $user->id, 400, 'Vous ne pouvez pas vous ajouter vous-même.');
        abort_if($sender->isFriendWith($user), 400, 'Déjà amis.');
        abort_if($sender->hasBlockedUser($user) || $user->hasBlockedUser($sender), 403, 'Action impossible.');
        $existing = Friendship::where('sender_id',$sender->id)->where('receiver_id',$user->id)->first();
        if ($existing) return response()->json(['status' => 'already_sent'], 400);
        $friendship = Friendship::create(['sender_id' => $sender->id, 'receiver_id' => $user->id]);
        $user->notify(new \App\Notifications\FriendRequestReceived($sender));
        return response()->json(['status' => 'sent', 'friendship_id' => $friendship->id]);
    }

    public function accept(Friendship $friendship)
    {
        abort_unless($friendship->receiver_id === Auth::id(), 403);
        $friendship->update(['status' => 'accepted', 'accepted_at' => now()]);
        $friendship->sender->notify(new \App\Notifications\FriendRequestAccepted(Auth::user()));
        return response()->json(['status' => 'accepted']);
    }

    public function decline(Friendship $friendship)
    {
        abort_unless($friendship->receiver_id === Auth::id(), 403);
        $friendship->update(['status' => 'declined']);
        return response()->json(['status' => 'declined']);
    }

    public function cancel(Friendship $friendship)
    {
        abort_unless($friendship->sender_id === Auth::id(), 403);
        $friendship->delete();
        return response()->json(['status' => 'cancelled']);
    }

    public function unfriend(User $user)
    {
        $me = Auth::user();
        Friendship::where(fn($q) => $q->where('sender_id',$me->id)->where('receiver_id',$user->id))
            ->orWhere(fn($q) => $q->where('sender_id',$user->id)->where('receiver_id',$me->id))
            ->delete();
        return response()->json(['status' => 'unfriended']);
    }

    public function block(User $user)
    {
        $me = Auth::user();
        abort_if($me->id === $user->id, 400);
        UserBlock::firstOrCreate(['blocker_id' => $me->id, 'blocked_id' => $user->id]);
        // Supprimer l'amitié
        Friendship::where(fn($q) => $q->where('sender_id',$me->id)->where('receiver_id',$user->id))
            ->orWhere(fn($q) => $q->where('sender_id',$user->id)->where('receiver_id',$me->id))
            ->delete();
        return response()->json(['blocked' => true]);
    }

    public function unblock(User $user)
    {
        UserBlock::where(['blocker_id' => Auth::id(), 'blocked_id' => $user->id])->delete();
        return response()->json(['unblocked' => true]);
    }

    public function follow(User $user)
    {
        $me = Auth::user();
        abort_if($me->id === $user->id, 400);
        \App\Models\Follow::firstOrCreate(['follower_id' => $me->id, 'following_id' => $user->id]);
        $user->notify(new \App\Notifications\NewFollower($me));
        return response()->json(['following' => true]);
    }

    public function unfollow(User $user)
    {
        \App\Models\Follow::where(['follower_id' => Auth::id(), 'following_id' => $user->id])->delete();
        return response()->json(['following' => false]);
    }

    public function restrict(User $user)
    {
        abort_if(Auth::id() === $user->id, 400);
        UserRestriction::firstOrCreate(['user_id' => Auth::id(), 'restricted_id' => $user->id]);
        return response()->json(['restricted' => true]);
    }

    public function unrestrict(User $user)
    {
        UserRestriction::where(['user_id' => Auth::id(), 'restricted_id' => $user->id])->delete();
        return response()->json(['restricted' => false]);
    }

    public function suggestions()
    {
        $suggestions = $this->friendService->getSuggestions(Auth::user());
        return response()->json($suggestions);
    }
}
