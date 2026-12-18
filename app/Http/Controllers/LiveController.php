<?php
namespace App\Http\Controllers;

use App\Events\LiveMessageEvent;
use App\Events\LiveReactionEvent;
use App\Events\LiveStateChanged;
use App\Models\Live;
use App\Models\LiveViewer;
use App\Models\User;
use App\Models\UserBlock;
use App\Services\LiveKit\LiveKitService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class LiveController extends Controller
{
    private const MAX_GUESTS = 3;
    private const REACTIONS = ['like' => '👍', 'love' => '❤️', 'haha' => '😂', 'wow' => '😮', 'sad' => '😢', 'angry' => '😡'];

    public function __construct(private LiveKitService $livekit) {}

    public function index() {
        $me = Auth::user();
        $bloques = UserBlock::where('blocker_id', $me->id)->pluck('blocked_id')
            ->merge(UserBlock::where('blocked_id', $me->id)->pluck('blocker_id'));
        $amis = $me->friends()->pluck('users.id');

        $lives = Live::where('status', 'live')->with('user')
            ->whereNotIn('user_id', $bloques)
            ->where(fn ($q) => $q->where('privacy', 'public')
                ->orWhere('user_id', $me->id)
                ->orWhere(fn ($f) => $f->where('privacy', 'friends')->whereIn('user_id', $amis)))
            ->orderByDesc('total_viewers')->get();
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
        abort_unless($live->canBeWatchedBy(Auth::user()), 403, 'Ce live n\'est pas accessible.');
        $me = Auth::user();
        $isHost  = $live->user_id === $me->id;
        $invite  = $isHost ? null : $live->guests()->where('user_id', $me->id)->first();
        $guests  = $live->guests()->with('user')->whereIn('status', ['invited', 'joined'])->get();
        $amis    = $isHost ? $me->friends()->select('users.id', 'first_name', 'last_name', 'username')->limit(100)->get() : collect();
        return view('lives.show', [
            'live' => $live, 'isHost' => $isHost, 'invite' => $invite, 'guests' => $guests, 'amis' => $amis,
            'livekitReady' => $this->livekit->isConfigured(),
        ]);
    }

    public function create() { return view('lives.create'); }

    public function store(Request $request) {
        abort_unless($this->livekit->isConfigured(), 503, 'Les lives ne sont pas encore disponibles.');
        $validated = $request->validate([
            'title'       =>'nullable|string|max:100',
            'description' =>'nullable|string|max:500',
            'privacy'     =>'required|in:public,friends,only_me',
            'scheduled_at'=>'nullable|date|after:now',
        ]);
        $live = Auth::user()->lives()->create([
            ...$validated,
            'stream_key'     => Str::random(32),
            'status'         => $request->scheduled_at ? 'scheduled' : 'live',
            'started_at'     => $request->scheduled_at ? null : now(),
            'liveable_type'  => 'App\\Models\\User',
            'liveable_id'    => Auth::id(),
        ]);
        return response()->json(['live_id' => $live->id, 'url' => route('lives.show', $live)], 201);
    }

    /** L'hôte démarre un live programmé. */
    public function start(Live $live) {
        abort_unless($live->user_id === Auth::id(), 403);
        abort_unless($live->status === 'scheduled', 409, 'Ce live ne peut pas être démarré.');
        $live->update(['status' => 'live', 'started_at' => now()]);
        broadcast(new LiveStateChanged($live, 'started'));
        return response()->json(['started' => true]);
    }

    /**
     * Jeton LiveKit. Hôte et invités acceptés : émission autorisée ; spectateurs : réception seule.
     * Les spectateurs ne peuvent jamais publier (ni audio, ni vidéo, ni données).
     */
    public function token(Live $live) {
        abort_unless($this->livekit->isConfigured(), 503, 'Les lives ne sont pas encore disponibles.');
        $me = Auth::user();
        abort_unless($live->canBeWatchedBy($me), 403, 'Ce live n\'est pas accessible.');
        abort_unless($live->status === 'live', 409, $live->status === 'ended' ? 'Ce live est terminé.' : 'Ce live n\'a pas encore commencé.');

        $isHost  = $live->user_id === $me->id;
        $publish = $isHost || $live->isGuest($me);

        if (! $isHost) {
            $this->trackViewer($live, $me);
        }

        return response()->json([
            'url'   => $this->livekit->url(),
            'token' => $this->livekit->token($me, $this->livekit->liveRoom($live->id), canPublish: $publish, roomAdmin: $isHost),
            'role'  => $isHost ? 'host' : ($publish ? 'guest' : 'viewer'),
        ]);
    }

    /** Spectateur qui quitte la page (sendBeacon) : le webhook LiveKit fait la même chose en secours. */
    public function leave(Live $live) {
        $this->closeViewer($live->id, Auth::id());
        return response()->json(['ok' => true]);
    }

    public function closeViewer(int $liveId, int $userId): void {
        LiveViewer::where('live_id', $liveId)->where('user_id', $userId)->whereNull('left_at')->update(['left_at' => now()]);
    }

    private function trackViewer(Live $live, User $me): void {
        DB::transaction(function () use ($live, $me) {
            $open = LiveViewer::where('live_id', $live->id)->where('user_id', $me->id)->whereNull('left_at')->exists();
            if ($open) return;
            $deja = LiveViewer::where('live_id', $live->id)->where('user_id', $me->id)->exists();
            LiveViewer::create(['live_id' => $live->id, 'user_id' => $me->id, 'joined_at' => now()]);
            if (! $deja) {
                $live->increment('total_viewers');
            }
            $now = $live->viewers()->whereNull('left_at')->count();
            Live::whereKey($live->id)->where('peak_viewers', '<', $now)->update(['peak_viewers' => $now]);
        });
    }

    public function sendMessage(Request $request, Live $live) {
        $request->validate(['message'=>'required|string|max:500']);
        abort_unless($live->canBeWatchedBy(Auth::user()), 403);
        abort_if($live->status !== 'live' || !$live->allow_comments, 403);
        $msg = $live->messages()->create(['user_id'=>Auth::id(),'content'=>app(\App\Services\WordFilterService::class)->apply($request->message, 'message')]);
        broadcast(new LiveMessageEvent($live, $msg))->toOthers();
        return response()->json(LiveMessageEvent::payload($msg));
    }

    public function react(Request $request, Live $live) {
        $request->validate(['type'=>'required|in:'.implode(',', array_keys(self::REACTIONS))]);
        abort_unless($live->canBeWatchedBy(Auth::user()), 403);
        abort_if($live->status !== 'live' || !$live->allow_reactions, 403);
        $live->increment('reactions_count');
        broadcast(new LiveReactionEvent($live, Auth::user(), $request->type))->toOthers();
        return response()->json(['ok'=>true]);
    }

    public function end(Live $live) {
        abort_unless($live->user_id === Auth::id(), 403);
        if ($live->status === 'ended') {
            return response()->json(['ended' => true]);
        }
        $live->update(['status'=>'ended','ended_at'=>now()]);
        LiveViewer::where('live_id', $live->id)->whereNull('left_at')->update(['left_at' => now()]);
        $live->guests()->whereIn('status', ['invited', 'joined'])->update(['status' => 'left']);
        $this->livekit->deleteRoom($this->livekit->liveRoom($live->id));
        broadcast(new LiveStateChanged($live, 'ended'));
        return response()->json(['ended'=>true]);
    }

    public function inviteGuest(Request $request, Live $live) {
        abort_unless($live->user_id === Auth::id(), 403);
        abort_if(in_array($live->status, ['ended', 'cancelled'], true), 409, 'Ce live est terminé.');
        $data = $request->validate(['user_id'=>'required|integer|exists:users,id']);
        $guest = User::findOrFail($data['user_id']);
        abort_if($guest->id === Auth::id(), 422, 'Vous êtes déjà l\'hôte.');
        abort_unless(Auth::user()->isFriendWith($guest), 422, 'Vous ne pouvez inviter que vos amis.');
        abort_if(UserBlock::where(fn ($q) => $q->where('blocker_id', $guest->id)->where('blocked_id', Auth::id()))
            ->orWhere(fn ($q) => $q->where('blocker_id', Auth::id())->where('blocked_id', $guest->id))->exists(), 403);

        $existing = $live->guests()->where('user_id', $guest->id)->first();
        if (! $existing || ! in_array($existing->status, ['invited', 'joined'], true)) {
            abort_if($live->guests()->whereIn('status', ['invited', 'joined'])->count() >= self::MAX_GUESTS, 422, 'Maximum '.self::MAX_GUESTS.' invités en même temps.');
            $live->guests()->updateOrCreate(['user_id' => $guest->id], ['status' => 'invited', 'joined_at' => null]);
            $guest->notify(new \App\Notifications\LiveInvited($live, Auth::user()));
        }
        return response()->json(['invited'=>true]);
    }

    /** L'invité accepte : son prochain jeton l'autorise à émettre. */
    public function acceptGuest(Live $live) {
        $g = $live->guests()->where('user_id', Auth::id())->first();
        abort_unless($g, 403);
        abort_if(in_array($live->status, ['ended', 'cancelled'], true), 409, 'Ce live est terminé.');
        abort_unless(in_array($g->status, ['invited', 'joined'], true), 409, 'Invitation expirée.');
        $g->update(['status' => 'joined', 'joined_at' => $g->joined_at ?? now()]);
        broadcast(new LiveStateChanged($live, 'guest_joined', Auth::id()));
        return response()->json(['accepted' => true]);
    }

    public function declineGuest(Live $live) {
        $g = $live->guests()->where('user_id', Auth::id())->first();
        abort_unless($g, 403);
        $etaitEnLigne = $g->status === 'joined';
        $g->update(['status' => $etaitEnLigne ? 'left' : 'declined']);
        if ($etaitEnLigne) {
            // Il quitte la scène : on le déconnecte pour qu'il se reconnecte en simple spectateur
            $this->livekit->removeParticipant($this->livekit->liveRoom($live->id), Auth::user());
        }
        broadcast(new LiveStateChanged($live, 'guest_left', Auth::id()));
        return response()->json(['declined' => true]);
    }

    /** L'hôte retire un invité : il est déconnecté de la salle immédiatement. */
    public function removeGuest(Live $live, User $user) {
        abort_unless($live->user_id === Auth::id(), 403);
        $g = $live->guests()->where('user_id', $user->id)->firstOrFail();
        $g->update(['status' => 'left']);
        $this->livekit->removeParticipant($this->livekit->liveRoom($live->id), $user);
        broadcast(new LiveStateChanged($live, 'guest_left', $user->id));
        return response()->json(['removed' => true]);
    }
}
