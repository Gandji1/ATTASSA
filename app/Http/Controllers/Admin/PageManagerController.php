<?php
namespace App\Http\Controllers\Admin;
use App\Http\Controllers\Controller;
use App\Models\Page;
use App\Models\Post;
use App\Models\Report;
use App\Notifications\SpaceModerated;
use App\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Administration des pages : recherche, filtres par état, signalements en attente, suspension motivée, badge vérifié, suppression. */
class PageManagerController extends Controller
{
    public const STATUTS = ['all' => 'Toutes', 'online' => 'En ligne', 'verified' => 'Vérifiées', 'unverified' => 'Non vérifiées', 'suspended' => 'Suspendues', 'offline' => 'Hors ligne', 'reported' => 'Signalées'];

    public function index(Request $request)
    {
        $statut = array_key_exists($request->query('status'), self::STATUTS) ? $request->query('status') : 'all';
        $reported = Report::where('reportable_type', Page::class)->where('status', 'pending')->select('reportable_id');

        $query = Page::with('owner');
        if ($request->filled('q')) {
            $q = '%'.trim($request->q).'%';
            $query->where(fn ($w) => $w->whereLike('name', $q)->orWhereHas('owner', fn ($o) => $o->whereLike('first_name', $q)->orWhereLike('last_name', $q)->orWhereLike('email', $q)->orWhereLike('phone', $q)));
        }
        if ($request->filled('category')) $query->where('category', $request->category);
        match ($statut) {
            'online'     => $query->where('is_published', true)->where('is_banned', false),
            'verified'   => $query->where('is_verified', true),
            'unverified' => $query->where('is_verified', false),
            'suspended'  => $query->where('is_banned', true),
            'offline'    => $query->where('is_published', false)->where('is_banned', false),
            'reported'   => $query->whereIn('id', $reported),
            default      => null,
        };
        match ($request->query('sort')) {
            'followers' => $query->orderByDesc('followers_count'),
            'reported'  => $query->orderByRaw('(select count(*) from reports r where r.reportable_type = ? and r.reportable_id = pages.id and r.status = ?) desc', [Page::class, 'pending'])->latest(),
            default     => $query->latest(),
        };
        $pages = $query->paginate(30)->withQueryString();

        // Informations groupées (pas de requête par ligne)
        $ids = $pages->pluck('id');
        $posts = Post::where('postable_type', Page::class)->whereIn('postable_id', $ids)->groupBy('postable_id')
            ->selectRaw('postable_id, count(*) as n, max(created_at) as last_at')->get()->keyBy('postable_id');
        $signalements = Report::where('reportable_type', Page::class)->whereIn('reportable_id', $ids)->where('status', 'pending')
            ->groupBy('reportable_id')->selectRaw('reportable_id, count(*) as n')->pluck('n', 'reportable_id');
        $abonnes = DB::table('page_subscriptions')->whereIn('page_id', $ids)->where('status', 'active')->where('expires_at', '>', now())
            ->groupBy('page_id')->selectRaw('page_id, count(*) as n')->pluck('n', 'page_id');

        $compteurs = [
            'all' => Page::count(), 'online' => Page::where('is_published', true)->where('is_banned', false)->count(),
            'verified' => Page::where('is_verified', true)->count(), 'unverified' => Page::where('is_verified', false)->count(),
            'suspended' => Page::where('is_banned', true)->count(), 'offline' => Page::where('is_published', false)->where('is_banned', false)->count(),
            'reported' => Page::whereIn('id', $reported)->count(),
        ];
        $categories = Page::query()->distinct()->orderBy('category')->pluck('category');
        return view('admin.pages.index', compact('pages', 'posts', 'signalements', 'abonnes', 'compteurs', 'categories', 'statut'));
    }

    public function verify(Page $page)
    {
        if (! $page->is_verified) {
            $page->update(['is_verified' => true]);
            Audit::log('verify_page', $page);
            $page->owner?->notify(new SpaceModerated($page, 'verified'));
        }
        return response()->json(['verified' => true]);
    }

    public function unverify(Request $request, Page $page)
    {
        $v = $request->validate(['reason' => 'nullable|string|max:255']);
        if ($page->is_verified) {
            $page->update(['is_verified' => false]);
            Audit::log('unverify_page', $page, ['reason' => $v['reason'] ?? null]);
            $page->owner?->notify(new SpaceModerated($page, 'unverified', $v['reason'] ?? null));
        }
        return response()->json(['verified' => false]);
    }

    public function suspend(Request $request, Page $page)
    {
        $v = $request->validate(['reason' => 'required|string|min:3|max:255']);
        abort_if($page->is_banned, 409, 'Cette page est déjà suspendue.');
        $page->update(['is_published' => false, 'is_banned' => true, 'suspension_reason' => $v['reason'], 'suspended_at' => now()]);
        Audit::log('suspend_page', $page, ['reason' => $v['reason']]);
        $page->owner?->notify(new SpaceModerated($page, 'suspended', $v['reason']));
        return response()->json(['suspended' => true]);
    }

    public function restore(Page $page)
    {
        abort_unless($page->is_banned || ! $page->is_published, 409, 'Cette page est déjà en ligne.');
        $wasBanned = $page->is_banned;
        $page->update(['is_published' => true, 'is_banned' => false, 'suspension_reason' => null, 'suspended_at' => null]);
        Audit::log('restore_page', $page);
        if ($wasBanned) $page->owner?->notify(new SpaceModerated($page, 'restored'));
        return response()->json(['restored' => true]);
    }

    public function destroy(Page $page)
    {
        // Comme à la suppression par son propriétaire : les abonnements payants en cours prennent fin (aucun renouvellement sur une page supprimée)
        $fin = $page->subscriptions()->where('status', 'active')->update(['status' => 'cancelled', 'auto_renew' => false, 'cancelled_at' => now()]);
        Audit::log('delete_page', $page, ['name' => $page->name, 'followers' => $page->followers_count, 'abonnements_resilies' => $fin]);
        $page->delete();
        return response()->json(['deleted' => true]);
    }
}
