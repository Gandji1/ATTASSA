<?php
namespace App\Http\Controllers;
use App\Models\Page;
use App\Models\PageAdmin;
use App\Models\PageFollower;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

class PageController extends Controller
{
    public function index() {
        $pages = Auth::user()->followedPages()->latest()->get();
        return view('pages.index', compact('pages'));
    }

    public function show(Page $page) {
        abort_if($page->is_banned || !$page->is_published, 404);
        return view('pages.show', [
            'page'       => $page->load('admins.user'),
            'posts'      => $page->posts()->with('user','media','reactions')->latest()->paginate(10),
            'isFollower' => PageFollower::where(['page_id'=>$page->id,'user_id'=>Auth::id()])->exists(),
            'userRole'   => $page->userRole(Auth::id()),
        ]);
    }

    public function create() { return view('pages.create'); }

    public function store(Request $request) {
        $validated = $request->validate([
            'name'          =>'required|string|max:75',
            'category'      =>'required|string|max:80',
            'description'   =>'nullable|string|max:255',
            'website'       =>'nullable|url',
            'phone'         =>'nullable|string|max:20',
            'email'         =>'nullable|email',
            'action_button' =>'nullable|in:call,message,book,reserve,sign_up,buy,learn_more',
            'action_button_url'=>'nullable|url',
        ]);
        $page = Auth::user()->pages()->create([
            ...$validated,
            'slug' => $this->uniqueSlug($request->name),
        ]);
        $page->admins()->create(['user_id'=>Auth::id(),'role'=>'admin']);
        return response()->json(['page_id'=>$page->id,'slug'=>$page->slug], 201);
    }

    public function update(Request $request, Page $page) {
        abort_unless($page->hasAdmin(Auth::id()), 403);
        $page->update($request->validate([
            'name'=>'string|max:75','description'=>'nullable|string|max:255',
            'website'=>'nullable|url','phone'=>'nullable|string|max:20','email'=>'nullable|email',
            'address'=>'nullable|string','hours'=>'nullable|array',
        ]));
        return response()->json(['success'=>true]);
    }

    public function updateAvatar(Request $request, Page $page) {
        abort_unless($page->hasAdmin(Auth::id()), 403);
        $request->validate(['avatar'=>'required|image|max:5120']);
        $path = $request->file('avatar')->store('pages/avatars', media_disk());
        $page->update(['avatar'=>$path]);
        return response()->json(['avatar_url'=>$page->avatar_url]);
    }

    public function follow(Page $page) {
        $follower = PageFollower::firstOrCreate(['page_id'=>$page->id,'user_id'=>Auth::id()]);
        if ($follower->wasRecentlyCreated) $page->increment('followers_count');
        return response()->json(['following'=>true]);
    }

    public function unfollow(Page $page) {
        PageFollower::where(['page_id'=>$page->id,'user_id'=>Auth::id()])->delete();
        $page->decrement('followers_count');
        return response()->json(['following'=>false]);
    }

    public function addAdmin(Request $request, Page $page) {
        abort_unless($page->userRole(Auth::id()) === 'admin', 403);
        $request->validate(['user_id'=>'required|exists:users,id','role'=>'required|in:admin,editor,moderator,advertiser,analyst']);
        $page->admins()->updateOrCreate(['user_id'=>$request->user_id],['role'=>$request->role]);
        return response()->json(['success'=>true]);
    }

    public function stats(Page $page) {
        abort_unless($page->hasAdmin(Auth::id()), 403);
        return response()->json([
            'followers'  => $page->followers_count,
            'likes'      => $page->likes_count,
            'posts'      => $page->posts()->count(),
            'reach'      => $page->posts()->sum('views_count'),
            'engagement' => $page->posts()->withCount('reactions','allComments')->get()->sum(fn($p)=>$p->reactions_count+$p->all_comments_count),
        ]);
    }

    private function uniqueSlug(string $name): string {
        $slug = Str::slug($name);
        $i = 1;
        while (Page::where('slug', $slug)->exists()) $slug = Str::slug($name).'-'.$i++;
        return $slug;
    }
}
