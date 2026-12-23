<?php
namespace App\Http\Controllers;

use App\Models\Friendship;
use App\Models\MutedUser;
use App\Models\User;
use App\Models\UserBlock;
use App\Models\UserRestriction;
use App\Services\FollowService;
use App\Services\FriendService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class FriendController extends Controller
{
    public function __construct(private FriendService $friendService, private FollowService $follows) {}

    public function index()
    {
        $user = Auth::user();
        return view('friends.index', [
            'friends'     => $this->friendService->getFriends($user),
            'suggestions' => $this->friendService->getSuggestions($user),
            'retour'      => $this->follows->aSuivreEnRetour($user),
            'abonnes'     => $user->followers()->where('is_active', true)->orderByDesc('users.followers_count')->limit(100)->get(),
            'abonnements' => $user->following()->where('is_active', true)->orderByDesc('users.followers_count')->limit(100)->get(),
            'muted'       => $user->mutedUsers()->with('muted')->get(),
            'blocked'     => $user->blockedUsers()->with('blocked')->get(),
        ]);
    }

    /**
     * Ancien bouton « Ajouter un ami » : c'est maintenant un abonnement. On garde la route pour
     * les pages déjà ouvertes et les liens existants.
     */
    public function send(User $user)
    {
        $etat = $this->follows->follow(Auth::user(), $user);
        return response()->json($etat + ['status' => $etat['friends'] ? 'accepted' : 'sent']);
    }

    /** Ancienne demande restée en attente : l'accepter revient à s'abonner en retour. */
    public function accept(Friendship $friendship)
    {
        abort_unless($friendship->receiver_id === Auth::id(), 403);
        abort_unless($friendship->status === 'pending', 409, 'Cette demande n\'est plus en attente.');
        $this->follows->follow(Auth::user(), $friendship->sender);
        return response()->json(['status' => 'accepted']);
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

    /** « Retirer de mes amis » : je me désabonne, l'amitié tombe, l'autre reste libre de me suivre. */
    public function unfriend(User $user)
    {
        return response()->json($this->follows->unfollow(Auth::user(), $user) + ['status' => 'unfriended']);
    }

    public function block(User $user)
    {
        $me = Auth::user();
        abort_if($me->id === $user->id, 422);
        abort_if($user->hasRole(['super-admin', 'admin']), 403, 'Ce compte ne peut pas être bloqué.');
        DB::transaction(function () use ($me, $user) {
            UserBlock::firstOrCreate(['blocker_id' => $me->id, 'blocked_id' => $user->id]);
            $this->follows->separer($me->id, $user->id);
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

    /** S'abonner : le compteur d'abonnés de l'autre monte tout de suite. */
    public function follow(User $user)
    {
        return response()->json($this->follows->follow(Auth::user(), $user));
    }

    public function unfollow(User $user)
    {
        return response()->json($this->follows->unfollow(Auth::user(), $user));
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
