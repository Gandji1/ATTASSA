<?php
namespace App\Http\Controllers\Admin;
use App\Http\Controllers\Controller;
use App\Models\Group;
use App\Models\Post;
use App\Models\Report;
use App\Notifications\SpaceModerated;
use App\Support\Audit;
use Illuminate\Http\Request;

/** Administration des groupes : recherche, filtres par état, signalements en attente, suspension motivée, suppression. */
class GroupManagerController extends Controller
{
    public const STATUTS = ['all' => 'Tous', 'active' => 'Actifs', 'suspended' => 'Suspendus', 'reported' => 'Signalés'];

    public function index(Request $request)
    {
        $statut = array_key_exists($request->query('status'), self::STATUTS) ? $request->query('status') : 'all';
        $reported = Report::where('reportable_type', Group::class)->where('status', 'pending')->select('reportable_id');

        $query = Group::with('owner');
        if ($request->filled('q')) {
            $q = '%'.trim($request->q).'%';
            $query->where(fn ($w) => $w->whereLike('name', $q)->orWhereHas('owner', fn ($o) => $o->whereLike('first_name', $q)->orWhereLike('last_name', $q)->orWhereLike('email', $q)->orWhereLike('phone', $q)));
        }
        if ($request->filled('privacy')) $query->where('privacy', $request->privacy);
        match ($statut) {
            'active'    => $query->where('is_active', true)->where('is_banned', false),
            'suspended' => $query->where(fn ($w) => $w->where('is_banned', true)->orWhere('is_active', false)),
            'reported'  => $query->whereIn('id', $reported),
            default     => null,
        };
        match ($request->query('sort')) {
            'members'  => $query->orderByDesc('membres_n'),
            'reported' => $query->orderByRaw('(select count(*) from reports r where r.reportable_type = ? and r.reportable_id = groups.id and r.status = ?) desc', [Group::class, 'pending'])->latest(),
            default    => $query->latest(),
        };
        $groups = $query->withCount('members as membres_n')->paginate(30)->withQueryString();

        $ids = $groups->pluck('id');
        $posts = Post::where('postable_type', Group::class)->whereIn('postable_id', $ids)->groupBy('postable_id')
            ->selectRaw('postable_id, count(*) as n, max(created_at) as last_at')->get()->keyBy('postable_id');
        $signalements = Report::where('reportable_type', Group::class)->whereIn('reportable_id', $ids)->where('status', 'pending')
            ->groupBy('reportable_id')->selectRaw('reportable_id, count(*) as n')->pluck('n', 'reportable_id');

        $compteurs = [
            'all' => Group::count(), 'active' => Group::where('is_active', true)->where('is_banned', false)->count(),
            'suspended' => Group::where(fn ($w) => $w->where('is_banned', true)->orWhere('is_active', false))->count(),
            'reported' => Group::whereIn('id', $reported)->count(),
        ];
        return view('admin.groups.index', compact('groups', 'posts', 'signalements', 'compteurs', 'statut'));
    }

    public function suspend(Request $request, Group $group)
    {
        $v = $request->validate(['reason' => 'required|string|min:3|max:255']);
        abort_if($group->is_banned, 409, 'Ce groupe est déjà suspendu.');
        $group->update(['is_active' => false, 'is_banned' => true, 'suspension_reason' => $v['reason'], 'suspended_at' => now()]);
        Audit::log('suspend_group', $group, ['reason' => $v['reason']]);
        $group->owner?->notify(new SpaceModerated($group, 'suspended', $v['reason']));
        return response()->json(['suspended' => true]);
    }

    public function restore(Group $group)
    {
        abort_unless($group->is_banned || ! $group->is_active, 409, 'Ce groupe est déjà actif.');
        $wasBanned = $group->is_banned;
        $group->update(['is_active' => true, 'is_banned' => false, 'suspension_reason' => null, 'suspended_at' => null]);
        Audit::log('restore_group', $group);
        if ($wasBanned) $group->owner?->notify(new SpaceModerated($group, 'restored'));
        return response()->json(['restored' => true]);
    }

    public function destroy(Group $group)
    {
        Audit::log('delete_group', $group, ['name' => $group->name, 'members' => (int) $group->members_count]);
        $group->delete();
        return response()->json(['deleted' => true]);
    }
}
