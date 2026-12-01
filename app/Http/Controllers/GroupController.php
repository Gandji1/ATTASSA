<?php
namespace App\Http\Controllers;
use App\Models\Group;
use App\Models\GroupMember;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

class GroupController extends Controller
{
    public function index() {
        $user = Auth::user();
        return view('groups.index', [
            'myGroups'    => $user->groupMemberships()->where('status','approved')->with('pivot')->get(),
            'suggestions' => Group::public()->where('is_active',true)->inRandomOrder()->limit(10)->get(),
        ]);
    }

    public function show(Group $group) {
        $user = Auth::user();
        $member = $group->members()->where('user_id',$user->id)->first();
        if ($group->privacy === 'secret' && !$member) abort(404);
        return view('groups.show', [
            'group'       => $group->load('owner'),
            'member'      => $member,
            'posts'       => $member ? $group->posts()->with('user','media','reactions')->latest()->paginate(15) : collect(),
            'membersCount'=> $group->members_count,
        ]);
    }

    public function create() { return view('groups.create'); }

    public function store(Request $request) {
        $validated = $request->validate([
            'name'     =>'required|string|max:100',
            'privacy'  =>'required|in:public,private,secret',
            'description'=>'nullable|string|max:3000',
            'category' =>'nullable|string|max:80',
        ]);
        $group = Auth::user()->groups()->create([...$validated,'slug'=>$this->uniqueSlug($request->name)]);
        $group->members()->create(['user_id'=>Auth::id(),'role'=>'admin','status'=>'approved','approved_at'=>now()]);
        $group->increment('members_count');
        return response()->json(['group_id'=>$group->id,'slug'=>$group->slug], 201);
    }

    public function join(Group $group) {
        abort_if($group->privacy === 'secret', 403);
        $user = Auth::user();
        if ($group->isMember($user->id)) return response()->json(['status'=>'already_member']);
        $status = $group->approval === 'auto' ? 'approved' : 'pending';
        $group->members()->create(['user_id'=>$user->id,'status'=>$status,'approved_at'=>$status==='approved' ? now():null]);
        if ($status === 'approved') $group->increment('members_count');
        return response()->json(['status'=>$status]);
    }

    public function leave(Group $group) {
        $me = Auth::user();
        abort_if($group->user_id === $me->id, 400, 'Le créateur ne peut pas quitter.');
        $group->members()->where('user_id',$me->id)->delete();
        $group->decrement('members_count');
        return response()->json(['left'=>true]);
    }

    public function approveRequest(Group $group, GroupMember $member) {
        abort_unless($group->userRole(Auth::id()) !== 'member', 403);
        $member->update(['status'=>'approved','approved_at'=>now()]);
        $group->increment('members_count');
        $member->user->notify(new \App\Notifications\GroupRequestApproved($group));
        return response()->json(['approved'=>true]);
    }

    public function ban(Request $request, Group $group, \App\Models\User $user) {
        abort_unless(in_array($group->userRole(Auth::id()), ['admin','moderator']), 403);
        $group->members()->where('user_id',$user->id)->delete();
        $group->bans()->create(['user_id'=>$user->id,'banned_by'=>Auth::id(),'reason'=>$request->reason]);
        $group->decrement('members_count');
        return response()->json(['banned'=>true]);
    }

    public function update(Request $request, Group $group) {
        abort_unless($group->userRole(Auth::id()) === 'admin', 403);
        $group->update($request->validate(['name'=>'string|max:100','description'=>'nullable|string|max:3000','rules'=>'nullable|array']));
        return response()->json(['success'=>true]);
    }

    private function uniqueSlug(string $name): string {
        $slug = Str::slug($name);
        $i = 1;
        while (Group::where('slug', $slug)->exists()) $slug = Str::slug($name).'-'.$i++;
        return $slug;
    }
}
