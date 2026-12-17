<?php
namespace App\Http\Controllers\Admin;
use App\Http\Controllers\Controller;
use App\Models\Group;
use Illuminate\Http\Request;

class GroupManagerController extends Controller
{
    public function index(Request $request)
    {
        $query = Group::with('owner');
        if ($request->filled('q')) $query->whereLike('name', "%{$request->q}%");
        if ($request->filled('privacy')) $query->where('privacy',$request->privacy);
        $groups = $query->withCount('members')->latest()->paginate(30);
        return view('admin.groups.index', compact('groups'));
    }

    public function suspend(Group $group)
    {
        $group->update(['is_active' => false, 'is_banned' => true]);
        \App\Support\Audit::log('suspend_group', $group);
        return response()->json(['suspended' => true]);
    }

    public function restore(Group $group)
    {
        $group->update(['is_active' => true, 'is_banned' => false]);
        \App\Support\Audit::log('restore_group', $group);
        return response()->json(['restored' => true]);
    }

    public function destroy(Group $group)
    {
        \App\Support\Audit::log('delete_group', $group, ['name' => $group->name]);
        $group->delete();
        return response()->json(['deleted' => true]);
    }
}
