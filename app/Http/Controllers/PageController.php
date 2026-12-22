<?php
namespace App\Http\Controllers;

use App\Models\Page;
use App\Models\PageAdmin;
use App\Models\PageFollower;
use App\Models\Post;
use App\Models\User;
use App\Notifications\PageTeamChanged;
use App\Services\FeedService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class PageController extends Controller
{
    private const MAX_PAGES_PER_USER = 20;

    public function index(Request $request)
    {
        $user = Auth::user();
        if (! $user) {
            $q = mb_substr(trim((string) $request->input('q')), 0, 80);
            $pages = Page::where('is_published', true)->where('is_banned', false)
                ->when($q !== '', fn ($w) => $w->whereLike('name', '%'.addcslashes($q, '%_\\').'%'))
                ->orderByDesc('followers_count')->orderBy('name')->paginate(24)->withQueryString();
            return view('visiteur.pages', ['pages' => $pages, 'q' => $q]);
        }
        $followed = $user->followedPages()->where('is_published', true)->where('is_banned', false)->latest('page_followers.created_at')->get();
        $mine = Page::where('user_id', $user->id)->orWhereIn('id', PageAdmin::where('user_id', $user->id)->select('page_id'))->latest()->get();
        $discover = Page::where('is_published', true)->where('is_banned', false)
            ->whereNotIn('id', PageFollower::where('user_id', $user->id)->select('page_id'))
            ->whereNotIn('user_id', fn ($q) => $q->select('blocked_id')->from('user_blocks')->where('blocker_id', $user->id))
            ->whereNotIn('user_id', fn ($q) => $q->select('blocker_id')->from('user_blocks')->where('blocked_id', $user->id))
            ->orderByDesc('followers_count')->limit(12)->get();

        return view('pages.index', ['pages' => $followed, 'mine' => $mine, 'discover' => $discover]);
    }

    public function show(Page $page, FeedService $feed)
    {
        $viewer = Auth::user();
        if (! $viewer) {
            // Visiteur : fiche publique de la page, publications « tout le monde » (hors contenus réservés aux abonnés payants)
            abort_unless($page->is_published && ! $page->is_banned, 404);
            abort_if(! $page->owner || $page->owner->is_banned, 404);
            $posts = Post::publicToAll()->where('posts.postable_type', Page::class)->where('posts.postable_id', $page->id)
                ->select('posts.*')->withCount(['reactions', 'allComments'])
                ->with(['user', 'media', 'poll.options', 'postable', 'sharedPost.user', 'sharedPost.media'])
                ->orderByDesc('posts.is_pinned')->orderByRaw('COALESCE(posts.published_at, posts.created_at) DESC')->simplePaginate(10);
            $posts->getCollection()->each(fn ($p) => $p->comments_count = $p->all_comments_count ?? $p->comments_count);
            return view('visiteur.page', [
                'page' => $page, 'posts' => $posts,
                'reviews' => $page->reviews()->with('user:id,first_name,last_name,username,avatar')->latest()->limit(10)->get(),
            ]);
        }
        $this->authorize('view', $page);
        abort_if($page->owner && $viewer->isBlockedWith($page->owner), 404);

        $posts = Post::visibleTo($viewer)->forViewer($viewer)
            ->where('posts.postable_type', Page::class)->where('posts.postable_id', $page->id)
            ->with(['user', 'media', 'poll.options', 'postable', 'sharedPost.user', 'sharedPost.media'])
            ->orderByDesc('posts.is_pinned')
            ->orderByRaw('COALESCE(posts.published_at, posts.created_at) DESC')
            ->paginate(10);
        $feed->decorate($posts, $viewer);

        $role = $page->userRole($viewer->id);
        $subscription = $page->hasPaidSubscription() ? $page->activeSubscriptionFor($viewer->id) : null;
        $lockedCount = 0;
        if ($page->hasPaidSubscription() && ! $subscription && ! $role) {
            $lockedCount = $page->posts()->where('subscribers_only', true)->where(fn ($q) => $q->whereNull('published_at')->orWhere('published_at', '<=', now()))->count();
        }

        $follower = PageFollower::where(['page_id' => $page->id, 'user_id' => $viewer->id])->first();

        return view('pages.show', [
            'page'         => $page->load('admins.user'),
            'posts'        => $posts,
            'isFollower'   => (bool) $follower,
            'notificationsOn' => (bool) ($follower?->notifications_on),
            'userRole'     => $role,
            'subscription' => $subscription,
            'lockedCount'  => $lockedCount,
            'reviews'      => $page->reviews()->with('user:id,first_name,last_name,username,avatar')->latest()->limit(10)->get(),
            'myReview'     => $page->reviews()->where('user_id', $viewer->id)->first(),
            'canEditPage'  => $viewer->can('edit', $page),
        ]);
    }

    public function create()
    {
        return view('pages.create');
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name'          => 'required|string|max:75',
            'category'      => 'required|string|max:80',
            'description'   => 'nullable|string|max:255',
            'website'       => 'nullable|url|max:200',
            'phone'         => 'nullable|string|max:20',
            'email'         => 'nullable|email|max:150',
            'action_button' => 'nullable|in:call,message,book,reserve,sign_up,buy,learn_more',
            'action_button_url' => 'nullable|url|max:300',
        ]);
        abort_if(Page::where('user_id', Auth::id())->count() >= self::MAX_PAGES_PER_USER, 422, 'Nombre maximum de pages atteint.');

        $page = DB::transaction(function () use ($validated) {
            $page = Auth::user()->pages()->create([...$validated, 'slug' => $this->uniqueSlug($validated['name']), 'is_published' => true]);
            $page->admins()->create(['user_id' => Auth::id(), 'role' => 'admin']);
            return $page;
        });
        return response()->json(['page_id' => $page->id, 'slug' => $page->slug], 201);
    }

    public function edit(Page $page)
    {
        $this->authorize('insights', $page);
        $page->load('admins.user');
        return view('pages.edit', [
            'page'      => $page,
            'userRole'  => $page->userRole(Auth::id()),
            'canEdit'   => Auth::user()->can('edit', $page),
            'canTeam'   => Auth::user()->can('manageTeam', $page),
            'subscribers' => Auth::user()->can('seeSubscribers', $page)
                ? $page->subscriptions()->with('user:id,first_name,last_name,username,avatar')->where('status', 'active')->where('expires_at', '>', now())->latest()->limit(100)->get()
                : collect(),
            'revenue'   => Auth::user()->can('seeSubscribers', $page)
                ? (float) \App\Models\WalletTransaction::where('wallet_id', \App\Models\Wallet::forUser($page->owner)->id)
                    ->where('reference', 'like', "PSUB-{$page->id}-%-CR")->sum('amount') : null,
        ]);
    }

    public function update(Request $request, Page $page)
    {
        $this->authorize('edit', $page);
        $data = $request->validate([
            'name'              => 'sometimes|required|string|max:75',
            'category'          => 'sometimes|required|string|max:80',
            'description'       => 'nullable|string|max:255',
            'website'           => 'nullable|url|max:200',
            'phone'             => 'nullable|string|max:20',
            'email'             => 'nullable|email|max:150',
            'address'           => 'nullable|string|max:300',
            'hours'             => 'nullable|array',
            'hours.*'           => 'array',
            'hours.*.closed'    => 'nullable|boolean',
            'hours.*.open'      => 'nullable|date_format:H:i',
            'hours.*.close'     => 'nullable|date_format:H:i',
            'price_range'       => 'nullable|string|max:10',
            'action_button'     => 'nullable|in:call,message,book,reserve,sign_up,buy,learn_more',
            'action_button_url' => 'nullable|url|max:300',
            'subscription_price'=> 'nullable|numeric|min:0|max:100000',
            'is_published'      => 'sometimes|boolean',
        ]);
        // Prix d'abonnement et publication : réservés aux administrateurs
        if ((array_key_exists('subscription_price', $data) || array_key_exists('is_published', $data)) && ! $page->userCan(Auth::id(), 'team')) {
            abort(403, 'Seul un administrateur peut changer l\'abonnement ou la publication de la page.');
        }
        if (isset($data['subscription_price'])) {
            $min = (int) config('monetization.page_subscription_min', 500);
            abort_if($data['subscription_price'] > 0 && $data['subscription_price'] < $min, 422, "Le prix minimum d'un abonnement est de {$min} XOF.");
            if ((float) $data['subscription_price'] === 0.0) $data['subscription_price'] = null;
        }
        if (array_key_exists('hours', $data)) {
            // Horaires : sept jours au plus, chacun « fermé » ou avec une ouverture et une fermeture
            $clean = [];
            foreach (array_keys(Page::DAYS) as $d) {
                $h = $data['hours'][$d] ?? null;
                if (! $h) continue;
                if (! empty($h['closed'])) { $clean[$d] = ['closed' => true]; continue; }
                if (! empty($h['open']) && ! empty($h['close'])) $clean[$d] = ['open' => $h['open'], 'close' => $h['close']];
            }
            $data['hours'] = $clean ?: null;
        }
        $page->update($data);
        return response()->json(['success' => true, 'page' => $page->fresh()]);
    }

    public function updateAvatar(Request $request, Page $page)
    {
        $this->authorize('edit', $page);
        $request->validate(['avatar' => 'required|image|max:5120']);
        $old = $page->avatar;
        $path = app(\App\Services\ImageProcessor::class)->storePath($request->file('avatar'), 'pages/avatars', 'avatar');
        $page->update(['avatar' => $path]);
        if ($old && ! str_starts_with($old, 'http')) Storage::disk(media_disk())->delete($old);
        return response()->json(['avatar_url' => $page->avatar_url]);
    }

    public function updateCover(Request $request, Page $page)
    {
        $this->authorize('edit', $page);
        $request->validate(['cover' => 'required|image|max:10240']);
        $old = $page->cover_photo;
        $path = app(\App\Services\ImageProcessor::class)->storePath($request->file('cover'), 'pages/covers', 'cover');
        $page->update(['cover_photo' => $path]);
        if ($old && ! str_starts_with($old, 'http')) Storage::disk(media_disk())->delete($old);
        return response()->json(['cover_url' => $page->cover_url]);
    }

    public function removeAvatar(Page $page)
    {
        $this->authorize('edit', $page);
        $this->dropImage($page, 'avatar');
        return response()->json(['avatar_url' => $page->fresh()->avatar_url]);
    }

    public function removeCover(Page $page)
    {
        $this->authorize('edit', $page);
        $this->dropImage($page, 'cover_photo');
        return response()->json(['cover_url' => $page->fresh()->cover_url]);
    }

    private function dropImage(Page $page, string $column): void
    {
        $old = $page->{$column};
        $page->update([$column => null]);
        if ($old && ! str_starts_with($old, 'http')) Storage::disk(media_disk())->delete($old);
    }

    public function destroy(Page $page)
    {
        $this->authorize('delete', $page);
        // Abonnés payants actifs : on met fin aux abonnements (pas de renouvellement sur une page supprimée)
        $page->subscriptions()->where('status', 'active')->update(['status' => 'cancelled', 'auto_renew' => false, 'cancelled_at' => now()]);
        $page->delete();
        return response()->json(['deleted' => true]);
    }

    public function follow(Page $page)
    {
        $this->authorize('view', $page);
        abort_if($page->owner && Auth::user()->isBlockedWith($page->owner), 403);
        $follower = PageFollower::firstOrCreate(['page_id' => $page->id, 'user_id' => Auth::id()], ['notifications_on' => true]);
        if ($follower->wasRecentlyCreated) $page->refreshFollowersCount();
        return response()->json(['following' => true, 'followers_count' => $page->followers_count, 'notifications_on' => (bool) $follower->notifications_on]);
    }

    public function unfollow(Page $page)
    {
        $deleted = PageFollower::where(['page_id' => $page->id, 'user_id' => Auth::id()])->delete();
        if ($deleted) $page->refreshFollowersCount();
        return response()->json(['following' => false, 'followers_count' => $page->followers_count]);
    }

    public function toggleNotifications(Request $request, Page $page)
    {
        $request->validate(['enabled' => 'required|boolean']);
        $n = PageFollower::where(['page_id' => $page->id, 'user_id' => Auth::id()])->update(['notifications_on' => $request->boolean('enabled')]);
        abort_unless($n, 422, 'Abonnez-vous d\'abord à la page.');
        return response()->json(['notifications_on' => $request->boolean('enabled')]);
    }

    public function addAdmin(Request $request, Page $page)
    {
        $this->authorize('manageTeam', $page);
        $data = $request->validate(['user_id' => 'required|exists:users,id', 'role' => 'required|in:admin,editor,moderator,advertiser,analyst']);
        $target = User::findOrFail($data['user_id']);
        abort_if($target->id === $page->user_id, 422, 'Le rôle du propriétaire ne peut pas être modifié.');
        abort_unless($target->is_active && ! $target->is_banned, 422, 'Ce compte n\'est pas disponible.');
        abort_if(Auth::user()->isBlockedWith($target), 403);
        $existing = $page->admins()->where('user_id', $target->id)->first();
        $page->admins()->updateOrCreate(['user_id' => $target->id], ['role' => $data['role']]);
        if (! $existing || $existing->role !== $data['role']) {
            $target->notify(new PageTeamChanged($page, $data['role']));
        }
        return response()->json(['success' => true]);
    }

    public function removeAdmin(Page $page, User $user)
    {
        // Un membre peut toujours quitter l'équipe ; sinon il faut être administrateur
        abort_unless($user->id === Auth::id() || Auth::user()->can('manageTeam', $page), 403);
        abort_if($user->id === $page->user_id, 422, 'Le propriétaire ne peut pas quitter l\'équipe de sa page.');
        $removed = $page->admins()->where('user_id', $user->id)->delete();
        if ($removed && $user->id !== Auth::id()) $user->notify(new PageTeamChanged($page, null));
        return response()->json(['removed' => (bool) $removed]);
    }

    /** Bascule une publication de la page en « épinglée » (une seule à la fois). */
    public function pinPost(Page $page, Post $post)
    {
        $this->authorize('edit', $page);
        abort_unless($post->postable_type === Page::class && $post->postable_id === $page->id, 404);
        $page->posts()->where('is_pinned', true)->update(['is_pinned' => false]);
        $post->update(['is_pinned' => true]);
        return response()->json(['pinned' => true]);
    }

    public function stats(Page $page)
    {
        $this->authorize('insights', $page);
        $posts = $page->posts();
        return response()->json([
            'followers'  => $page->followers_count,
            'likes'      => $page->likes_count,
            'rating'     => (float) $page->rating,
            'reviews'    => $page->reviews_count,
            'posts'      => $posts->count(),
            'reach'      => (int) $page->posts()->sum('views_count'),
            'engagement' => (int) (\App\Models\Reaction::where('reactable_type', Post::class)->whereIn('reactable_id', $page->posts()->select('id'))->count()
                          + \App\Models\Comment::whereIn('post_id', $page->posts()->select('id'))->count()),
            'subscribers'=> $page->subscriptions()->where('status', 'active')->where('expires_at', '>', now())->count(),
            'new_followers_30d' => $page->followers()->where('created_at', '>=', now()->subDays(30))->count(),
        ]);
    }

    private function uniqueSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'page';
        $slug = $base; $i = 1;
        while (Page::withTrashed()->where('slug', $slug)->exists()) $slug = $base.'-'.$i++;
        return $slug;
    }
}
