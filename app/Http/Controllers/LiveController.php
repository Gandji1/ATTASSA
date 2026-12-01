<?php
namespace App\Http\Controllers;
use App\Models\Live;
use App\Models\LiveMessage;
use App\Events\LiveMessageEvent;
use App\Events\LiveReactionEvent;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

class LiveController extends Controller
{
    public function index() {
        $lives = Live::where('status','live')->with('user')->orderByDesc('total_viewers')->get();
        return view('lives.index', compact('lives'));
    }

    /** Statistiques des lives de l'utilisateur connecte. */
    public function stats() {
        $lives = Auth::user()->lives()->withCount('messages')->latest()->paginate(20);
        $totaux = [
            'lives'     => Auth::user()->lives()->count(),
            'vues'      => (int) Auth::user()->lives()->sum('total_viewers'),
            'pic'       => (int) Auth::user()->lives()->max('peak_viewers'),
            'reactions' => (int) Auth::user()->lives()->sum('reactions_count'),
            'badges'    => (float) \App\Models\LiveBadge::whereIn('live_id', Auth::user()->lives()->select('id'))->sum('amount'),
        ];
        return view('lives.stats', compact('lives', 'totaux'));
    }

    public function show(Live $live) {
        return view('lives.show', compact('live'));
    }

    public function create() { return view('lives.create'); }

    public function store(Request $request) {
        $validated = $request->validate([
            'title'       =>'nullable|string|max:100',
            'description' =>'nullable|string|max:500',
            'privacy'     =>'required|in:public,friends,only_me',
            'scheduled_at'=>'nullable|date|after:now',
            'is_multi'    =>'boolean',
        ]);
        $streamKey = Str::random(32);
        $live = Auth::user()->lives()->create([
            ...$validated,
            'stream_key'     => $streamKey,
            'status'         => $request->scheduled_at ? 'scheduled' : 'live',
            'started_at'     => $request->scheduled_at ? null : now(),
            'liveable_type'  => 'App\\Models\\User',
            'liveable_id'    => Auth::id(),
        ]);
        return response()->json(['live_id'=>$live->id,'stream_key'=>$streamKey], 201);
    }

    public function sendMessage(Request $request, Live $live) {
        $request->validate(['message'=>'required|string|max:500']);
        abort_if($live->status !== 'live' || !$live->allow_comments, 403);
        $msg = $live->messages()->create(['user_id'=>Auth::id(),'content'=>$request->message]);
        broadcast(new LiveMessageEvent($live, $msg->load('user')))->toOthers();
        return response()->json($msg->load('user'));
    }

    public function react(Request $request, Live $live) {
        $request->validate(['type'=>'required|in:like,love,haha,wow,sad,angry']);
        abort_if(!$live->allow_reactions, 403);
        $live->increment('reactions_count');
        broadcast(new LiveReactionEvent($live, Auth::user(), $request->type))->toOthers();
        return response()->json(['ok'=>true]);
    }

    public function end(Live $live) {
        abort_unless($live->user_id === Auth::id(), 403);
        $live->update(['status'=>'ended','ended_at'=>now()]);
        return response()->json(['ended'=>true]);
    }

    public function inviteGuest(Request $request, Live $live) {
        abort_unless($live->user_id === Auth::id(), 403);
        $request->validate(['user_id'=>'required|exists:users,id']);
        $live->guests()->firstOrCreate(['user_id'=>$request->user_id],['status'=>'invited']);
        \App\Models\User::find($request->user_id)?->notify(new \App\Notifications\LiveInvited($live, Auth::user()));
        return response()->json(['invited'=>true]);
    }
}
