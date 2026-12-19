<?php
namespace App\Http\Controllers;

use App\Models\FriendList;
use App\Models\FriendListMember;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** Listes d'amis : servent à choisir l'audience d'une publication (« Amis sauf… », « Amis proches »). */
class FriendListController extends Controller
{
    private const DEFAULTS = ['Amis proches', 'Connaissances'];

    /** Les listes par défaut existent dès la première utilisation (page des listes OU sélecteur d'audience). */
    private function ensureDefaults(User $me): void
    {
        foreach (self::DEFAULTS as $name) {
            FriendList::firstOrCreate(['user_id' => $me->id, 'name' => $name], ['is_default' => true]);
        }
    }

    public function index()
    {
        $me = Auth::user();
        $this->ensureDefaults($me);
        return view('friends.lists', [
            'lists'   => $me->friendLists()->withCount('members')->with('friends:users.id,first_name,last_name,username,avatar')->orderBy('name')->get(),
            'friends' => $me->friends()->select('users.id', 'first_name', 'last_name', 'username', 'avatar')->orderBy('first_name')->get(),
        ]);
    }

    /** JSON pour le sélecteur d'audience du composeur. */
    public function mine()
    {
        $this->ensureDefaults(Auth::user());
        return response()->json(Auth::user()->friendLists()->withCount('members')->orderBy('name')->get(['id', 'name']));
    }

    public function store(Request $request)
    {
        $data = $request->validate(['name' => 'required|string|max:60']);
        abort_if(Auth::user()->friendLists()->count() >= 30, 422, 'Maximum 30 listes.');
        abort_if(Auth::user()->friendLists()->where('name', $data['name'])->exists(), 422, 'Une liste porte déjà ce nom.');
        $list = Auth::user()->friendLists()->create(['name' => $data['name']]);
        return response()->json(['id' => $list->id, 'name' => $list->name], 201);
    }

    public function update(Request $request, FriendList $list)
    {
        abort_unless($list->user_id === Auth::id(), 403);
        $data = $request->validate(['name' => 'required|string|max:60']);
        abort_if(Auth::user()->friendLists()->where('name', $data['name'])->where('id', '!=', $list->id)->exists(), 422, 'Une liste porte déjà ce nom.');
        $list->update($data);
        return response()->json(['id' => $list->id, 'name' => $list->name]);
    }

    public function destroy(FriendList $list)
    {
        abort_unless($list->user_id === Auth::id(), 403);
        $list->delete();   // les audiences de publications liées sont supprimées en cascade
        return response()->json(['deleted' => true]);
    }

    public function addMember(Request $request, FriendList $list)
    {
        abort_unless($list->user_id === Auth::id(), 403);
        $data = $request->validate(['user_id' => 'required|integer|exists:users,id']);
        $friend = User::findOrFail($data['user_id']);
        abort_unless(Auth::user()->isFriendWith($friend), 422, 'Cette personne n\'est pas dans vos amis.');
        FriendListMember::firstOrCreate(['friend_list_id' => $list->id, 'user_id' => $friend->id]);
        return response()->json(['added' => true]);
    }

    public function removeMember(FriendList $list, User $user)
    {
        abort_unless($list->user_id === Auth::id(), 403);
        FriendListMember::where(['friend_list_id' => $list->id, 'user_id' => $user->id])->delete();
        return response()->json(['removed' => true]);
    }
}
