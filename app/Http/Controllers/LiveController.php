<?php
namespace App\Http\Controllers;

use App\Events\LiveMessageEvent;
use App\Events\LiveReactionEvent;
use App\Events\LiveSignal;
use App\Events\LiveStateChanged;
use App\Models\Live;
use App\Models\LiveViewer;
use App\Models\User;
use App\Models\UserBlock;
use App\Services\ImageProcessor;
use App\Services\Live\LiveStateService;
use App\Services\LiveKit\LiveKitService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class LiveController extends Controller
{
    private const REACTIONS = ['like' => '👍', 'love' => '❤️', 'haha' => '😂', 'wow' => '😮', 'sad' => '😢', 'angry' => '😡'];

    public function __construct(private LiveKitService $livekit, private LiveStateService $state) {}

    public function index() {
        if (! Auth::check()) return view('lives.visiteur-index', ['lives' => Live::discoverPublic(), 'replays' => Live::replaysFor(null)]);
        $lives = Live::discoverFor(Auth::user());
        $amis = Auth::user()->friends()->pluck('users.id');
        $scheduled = Auth::user()->lives()->where('status', 'scheduled')->orderBy('scheduled_at')->get();
        // Hôtes que j'ai mis en favori (via un de leurs lives) : onglet « Favoris »
        $favoriteHosts = \App\Models\LiveFavorite::where('live_favorites.user_id', Auth::id())
            ->join('lives', 'lives.id', '=', 'live_favorites.live_id')->pluck('lives.user_id')->unique()->values();
        $favoriteLiveIds = \App\Models\LiveFavorite::where('user_id', Auth::id())->pluck('live_id');
        $replays = Live::replaysFor(Auth::user());
        // Mes enregistrements, publiés ou non : je les rediffuse, les enregistre ou les supprime
        $mine = Live::where('user_id', Auth::id())->whereIn('replay_status', ['recording', 'processing', 'ready'])->where('status', 'ended')->latest('ended_at')->limit(40)->get();
        return view('lives.index', compact('lives', 'amis', 'scheduled', 'favoriteHosts', 'favoriteLiveIds', 'replays', 'mine'));
    }

    /** Live suivant / précédent (glisser vers le haut / le bas, façon TikTok). */
    public function next(Request $request) {
        $request->validate(['current' => 'nullable|integer', 'dir' => 'nullable|in:next,prev']);
        $ids = Live::discoverFor(Auth::user())->pluck('id')->values();
        $cur = $ids->search((int) $request->current);
        $others = $ids->reject(fn ($id) => $id === (int) $request->current);
        if ($others->isEmpty()) return response()->json(['id' => null, 'url' => null]);
        if ($cur === false) {
            $id = $ids->first();
        } else {
            $id = $ids[($cur + ($request->dir === 'prev' ? -1 : 1) + $ids->count()) % $ids->count()];
        }
        return response()->json(['id' => $id, 'url' => route('lives.show', $id)]);
    }

    /** Met le live en favori / le retire. L'hôte est prévenu en direct (compteur) et le spectateur sera averti de ses prochains directs. */
    public function favorite(Live $live) {
        $me = Auth::user();
        abort_unless($live->canBeWatchedBy($me), 403);
        abort_if($live->user_id === $me->id, 422, 'Vous ne pouvez pas mettre votre propre live en favori.');
        $existing = $live->favorites()->where('user_id', $me->id)->first();
        if ($existing) { $existing->delete(); } else { $live->favorites()->create(['user_id' => $me->id]); }
        $count = $live->favorites()->count();
        if ($live->status === 'live') broadcast(new LiveSignal($live, 'favorites', ['count' => $count]))->toOthers();
        return response()->json(['favorite' => ! $existing, 'count' => $count]);
    }

    public function snapshot(Request $request, Live $live) {
        abort_unless($live->canBeWatchedBy(Auth::user()), 403);
        // La page du live, reliée à la vidéo, signale sa présence : une personne retirée à tort de la liste y revient
        if ($request->boolean('present') && $live->status === 'live') $live->marquerPresent(Auth::user());
        return response()->json($this->state->snapshot($live, Auth::user()));
    }

    /** Statistiques des lives de l'utilisateur connecte. */
    public function stats() {
        $lives = Auth::user()->lives()->withCount('messages')->latest()->paginate(20);
        $totaux = [
            'lives'     => Auth::user()->lives()->count(),
            'vues'      => (int) Auth::user()->lives()->sum('total_viewers'),
            'pic'       => (int) Auth::user()->lives()->max('peak_viewers'),
            'reactions' => (int) Auth::user()->lives()->sum('reactions_count'),
            'badges'    => (float) \App\Models\LiveBadge::whereIn('live_id', Auth::user()->lives()->select('id'))->where('sender_id', '!=', Auth::id())->sum('amount'),
        ];
        return view('lives.stats', compact('lives', 'totaux'));
    }

    /** Visiteur sans compte : il regarde un live PUBLIC ; tout le reste (écrire, aimer, offrir) demande de se connecter. */
    private function visitorLive(Live $live): Live {
        abort_unless($live->privacy === 'public' && ! in_array($live->status, ['cancelled', 'scheduled'], true), 404);
        abort_if(! $live->user || $live->user->is_banned || ! $live->user->is_active, 404);
        return $live;
    }

    private function visitorShow(Live $live) {
        $this->visitorLive($live);
        if ($live->status === 'ended' && $live->replayVisibleTo(null)) return redirect()->route('lives.replay', $live);
        $recent = LiveMessageEvent::payloads($live, $live->messages()->reorder()->with('user')->latest('id')->limit(25)->get()->reverse()->values());
        return view('lives.visiteur', ['live' => $live->load('user'), 'ready' => $this->livekit->isConfigured(), 'snapshot' => $this->state->snapshot($live), 'recent' => $recent]);
    }

    /**
     * Écoute d'un live croisé dans le fil ou la liste, avant d'y entrer : jeton invisible, en réception seule,
     * sans compter comme spectateur. Mêmes droits d'accès que pour regarder.
     */
    public function previewToken(Live $live) {
        abort_unless($this->livekit->isConfigured(), 503, 'Les lives ne sont pas encore disponibles.');
        if ($me = Auth::user()) {
            abort_unless(! $me->is_banned && $me->is_active !== false && $live->user && ! $live->user->is_banned && $live->canBeWatchedBy($me), 403);
        } else {
            $this->visitorLive($live);
        }
        abort_unless($live->status === 'live', 409, 'Ce live est terminé.');

        return response()->json([
            'url'   => $this->livekit->url(),
            'token' => $this->livekit->guestToken($this->livekit->liveRoom($live->id), 3600, hidden: true),
            'host'  => $this->livekit->identity($live->user_id),
        ]);
    }

    /** Jeton « spectateur seul » pour un visiteur. */
    public function visitorToken(Live $live) {
        abort_unless($this->livekit->isConfigured(), 503, 'Les lives ne sont pas encore disponibles.');
        $this->visitorLive($live);
        abort_unless($live->status === 'live', 409, 'Ce live est terminé.');
        return response()->json(['url' => $this->livekit->url(), 'token' => $this->livekit->guestToken($this->livekit->liveRoom($live->id)), 'role' => 'viewer']);
    }

    /** Compteurs + derniers messages d'un live public (interrogé toutes les 10 s par la page visiteur). */
    public function visitorPeek(Live $live) {
        $this->visitorLive($live);
        $recent = LiveMessageEvent::payloads($live, $live->messages()->reorder()->with('user')->latest('id')->limit(25)->get()->reverse()->values());
        return response()->json(['snapshot' => $this->state->snapshot($live), 'recent' => $recent])->header('Cache-Control', 'no-store');
    }

    public function show(Live $live) {
        if (! Auth::check()) return $this->visitorShow($live);
        abort_unless($live->canBeWatchedBy(Auth::user()), 403, 'Ce live n\'est pas accessible.');
        $me = Auth::user();
        $isHost  = $live->user_id === $me->id;
        if ($live->status === 'ended' && ! $isHost && $live->replayVisibleTo($me)) return redirect()->route('lives.replay', $live);
        $invite  = $isHost ? null : $live->guests()->where('user_id', $me->id)->first();
        $canManage = $live->canModerate($me);
        $guests  = $live->guests()->with('user')->whereIn('status', $canManage ? ['requested', 'invited', 'joined'] : ['invited', 'joined'])->get();
        $amis    = collect();
        $recent = LiveMessageEvent::payloads($live, $live->messages()->reorder()->with('user')->latest('id')->limit(30)->get()->reverse()->values());
        return view('lives.show', [
            'live' => $live, 'isHost' => $isHost, 'invite' => $invite, 'guests' => $guests, 'amis' => $amis,
            'livekitReady' => $this->livekit->isConfigured(),
            'snapshot' => $this->state->snapshot($live, $me), 'recent' => $recent,
            'canModerate' => $live->canModerate($me), 'gifts' => config('live.gifts'),
            'balance' => (float) \App\Models\Wallet::forUser($me)->balance,
            'dotation' => \App\Models\Wallet::forUser($me)->partDotation(),
            'isFollowing' => ! $isHost && $me->following()->where('users.id', $live->user_id)->exists(),
            'moderatorIds' => $live->moderators()->pluck('user_id'),
            'isFavorite' => ! $isHost && $live->isFavoriteOf($me),
            'fanLevel' => $isHost ? 0 : Live::fanLevel((float) \App\Models\LiveBadge::where('sender_id', $me->id)->where('receiver_id', $live->user_id)->sum('amount')),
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
            'goal_label'  =>'nullable|string|max:60',
            'goal_amount' =>'nullable|numeric|min:100|max:'.(int) config('live.max_goal'),
            'allow_comments' =>'nullable|boolean',
            'allow_reactions'=>'nullable|boolean',
            'record'=>'nullable|boolean',
            'allow_download'=>'nullable|boolean',
            'slow_mode_seconds'=>['nullable', 'integer', \Illuminate\Validation\Rule::in(config('live.slow_mode_options'))],
        ]);
        foreach (['goal_label', 'goal_amount', 'allow_comments', 'allow_reactions', 'slow_mode_seconds', 'record', 'allow_download'] as $k) {
            if (array_key_exists($k, $validated) && $validated[$k] === null) unset($validated[$k]);
        }
        $validated['record'] = (bool) ($validated['record'] ?? false);   // jamais d'enregistrement sans demande de l'hôte
        $filter = app(\App\Services\WordFilterService::class);
        foreach (['title', 'description', 'goal_label'] as $k) {
            if (! empty($validated[$k])) $validated[$k] = $filter->apply($validated[$k], $k);
        }
        $live = Auth::user()->lives()->create([
            ...$validated,
            'stream_key'     => Str::random(32),
            'status'         => $request->scheduled_at ? 'scheduled' : 'live',
            'started_at'     => $request->scheduled_at ? null : now(),
            'liveable_type'  => 'App\\Models\\User',
            'liveable_id'    => Auth::id(),
        ]);
        if ($live->status === 'live') \App\Jobs\NotifyLiveStarted::dispatch($live->id)->afterCommit();
        return response()->json(['live_id' => $live->id, 'url' => route('lives.show', $live)], 201);
    }

    /** L'hôte démarre un live programmé. */
    public function start(Live $live) {
        abort_unless($live->user_id === Auth::id(), 403);
        abort_unless($live->status === 'scheduled', 409, 'Ce live ne peut pas être démarré.');
        $live->update(['status' => 'live', 'started_at' => now()]);
        broadcast(new LiveStateChanged($live, 'started'));
        \App\Jobs\NotifyLiveStarted::dispatch($live->id)->afterCommit();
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
        $guestRow = $isHost || ! $publish ? null : $live->guests()->where('user_id', $me->id)->where('status', 'joined')->first();

        if (! $isHost) {
            $this->trackViewer($live, $me);
        }

        return response()->json([
            'url'   => $this->livekit->url(),
            'token' => $this->livekit->token($me, $this->livekit->liveRoom($live->id), canPublish: $publish, roomAdmin: $isHost, sources: $guestRow && ($guestRow->mic_locked || $guestRow->cam_locked) ? $guestRow->publishSources() : null),
            'role'  => $isHost ? 'host' : ($publish ? 'guest' : 'viewer'),
        ]);
    }

    /** Spectateur qui quitte la page (sendBeacon) : le webhook LiveKit fait la même chose en secours. */
    public function leave(Live $live) {
        $this->closeViewer($live->id, Auth::id());
        if ($live->status === 'live') $this->signalAudience($live);
        return response()->json(['ok' => true]);
    }

    /**
     * Une coupure vécue par un participant, signalée après son retour : une ligne « [live] » dans les journaux du serveur
     * (durée, motif, navigateur) pour comprendre ensuite ce qui s'est passé. Aucune adresse ni donnée personnelle.
     */
    public function incident(Request $request, Live $live) {
        $data = $request->validate(['type' => 'required|in:coupure,fige', 'reason' => 'nullable|integer|min:0|max:99', 'ms' => 'required|integer|min:0|max:3600000']);
        abort_unless($live->canBeWatchedBy(Auth::user()), 403);
        preg_match('~(SamsungBrowser|EdgA?|OPR|Firefox|CriOS|Chrome|Version)/(\d+)~', (string) $request->userAgent(), $nav);
        // « Linux; Android » : Android doit être reconnu avant Linux
        $systeme = collect(['Android', 'iPhone', 'iPad', 'Windows', 'Macintosh', 'Linux'])->first(fn ($s) => str_contains((string) $request->userAgent(), $s), '?');
        error_log(sprintf('[live] %s live=%d membre=%d motif=%s duree=%.1fs navigateur=%s/%s %s',
            $data['type'], $live->id, Auth::id(), $data['reason'] ?? '-', $data['ms'] / 1000, $nav[1] ?? '?', $nav[2] ?? '?', $systeme));
        return response()->noContent();
    }

    public function closeViewer(int $liveId, int $userId): void {
        LiveViewer::where('live_id', $liveId)->where('user_id', $userId)->whereNull('left_at')->update(['left_at' => now()]);
    }

    private function trackViewer(Live $live, User $me): void {
        // Reconnexion, ou montée sur scène : la personne n'a pas vraiment quitté le live, on ne la réannonce pas
        $retour = $live->marquerPresent($me);
        if ($retour !== null) $this->signalAudience($live, $retour ? null : $me);
    }

    /** Compteur d'audience + « X a rejoint » (au plus un signal par seconde et par live, pour ne pas inonder le canal). */
    private function signalAudience(Live $live, ?User $joined = null): void {
        if (! Cache::add('live:'.$live->id.':aud', 1, 1)) return;
        broadcast(new LiveSignal($live, 'viewers', ['count' => $live->currentViewersCount(), 'peak' => (int) $live->fresh()->peak_viewers]));
        if ($joined) {
            broadcast(new LiveSignal($live, 'joined', ['user_id' => $joined->id, 'name' => $joined->full_name, 'avatar' => $joined->avatar_url]));
        }
    }

    public function sendMessage(Request $request, Live $live) {
        $request->validate(['message'=>'required|string|max:500']);
        $me = Auth::user();
        abort_unless($live->canBeWatchedBy($me), 403);
        abort_if($live->status !== 'live' || !$live->allow_comments, 403, 'Les commentaires sont désactivés.');

        if (! $live->canModerate($me)) {
            $mute = $live->restrictionOf($me, 'mute');
            if ($mute) abort(403, 'Vous avez été réduit au silence par l\'hôte.'.($mute->expires_at ? ' Fin : '.$mute->expires_at->format('H:i').'.' : ''));
            if ($live->slow_mode_seconds > 0) {
                $last = $live->messages()->reorder()->where('user_id', $me->id)->latest('id')->first();
                $wait = $last ? $live->slow_mode_seconds - (int) $last->created_at->diffInSeconds(now()) : 0;
                abort_if($wait > 0, 429, "Mode lent : encore {$wait} s avant votre prochain message.");
            }
        }

        $msg = $live->messages()->create(['user_id'=>$me->id,'content'=>app(\App\Services\WordFilterService::class)->apply($request->message, 'message')]);
        broadcast(new LiveMessageEvent($live, $msg))->toOthers();
        return response()->json(LiveMessageEvent::payload($msg));
    }

    /** Cœurs : le client envoie ses taps par rafales (`count` jusqu'à 30) pour ne pas saturer le serveur. */
    public function react(Request $request, Live $live) {
        $request->validate(['type'=>'required|in:'.implode(',', array_keys(self::REACTIONS)), 'count'=>'nullable|integer|min:1|max:30']);
        abort_unless($live->canBeWatchedBy(Auth::user()), 403);
        abort_if($live->status !== 'live' || !$live->allow_reactions, 403);
        $count = (int) ($request->count ?? 1);
        $live->increment('reactions_count', $count);
        broadcast(new LiveReactionEvent($live, Auth::user(), $request->type, $count))->toOthers();
        return response()->json(['ok'=>true, 'likes' => (int) $live->fresh()->reactions_count]);
    }

    public function end(Live $live) {
        abort_unless($live->user_id === Auth::id(), 403);
        if ($live->status === 'ended') {
            return response()->json(['ended' => true, 'summary' => $this->state->summary($live)]);
        }
        $live->update(['status'=>'ended','ended_at'=>now()]);
        $live->battles()->where('status', 'active')->get()->each->finish();
        LiveViewer::where('live_id', $live->id)->whereNull('left_at')->update(['left_at' => now()]);
        $live->guests()->whereIn('status', ['invited', 'joined'])->update(['status' => 'left']);
        $this->livekit->deleteRoom($this->livekit->liveRoom($live->id));
        broadcast(new LiveStateChanged($live, 'ended'));
        return response()->json(['ended'=>true, 'summary' => $this->state->summary($live->fresh())]);
    }

    /** Vignette du live, capturée depuis la caméra de l'hôte (affichée dans la grille de découverte). */
    public function thumbnail(Request $request, Live $live) {
        abort_unless($live->user_id === Auth::id(), 403);
        abort_unless($live->status === 'live', 409);
        $request->validate(['image' => 'required|image|mimes:jpeg,png,webp|max:2048']);
        $old = $live->thumbnail;
        $path = app(ImageProcessor::class)->store($request->file('image'), 'lives/thumbs', 'thumb')['path'];
        $live->update(['thumbnail' => $path]);
        if ($old && $old !== $path) Storage::disk(media_disk())->delete($old);
        return response()->json(['thumbnail' => $live->thumbnail_url]);
    }

    /** Hôte ou modérateur : peut inviter, accepter ou refuser les demandes. */
    private function manager(Live $live): void
    {
        abort_unless($live->canModerate(Auth::user()), 403, 'Réservé à l\'hôte et aux modérateurs du live.');
        abort_if(in_array($live->status, ['ended', 'cancelled'], true), 409, 'Ce live est terminé.');
    }

    private function blockedBetween(int $a, int $b): bool
    {
        return UserBlock::where(fn ($q) => $q->where('blocker_id', $a)->where('blocked_id', $b))
            ->orWhere(fn ($q) => $q->where('blocker_id', $b)->where('blocked_id', $a))->exists();
    }

    /**
     * Invite une ou plusieurs personnes (cases cochées) : amis, spectateurs ou n'importe quel membre ; aucune limite de nombre.
     * Chaque invité reçoit l'invitation tout de suite (temps réel + notification). `user_ids` ou, pour l'ancien format, `user_id`.
     */
    public function inviteGuest(Request $request, Live $live) {
        $this->manager($live);
        $data = $request->validate([
            'user_id'    => 'nullable|integer|exists:users,id',
            'user_ids'   => 'nullable|array|max:500',
            'user_ids.*' => 'integer|exists:users,id',
        ]);
        $ids = collect($data['user_ids'] ?? [])->push($data['user_id'] ?? null)->filter()->unique()->values();
        abort_if($ids->isEmpty(), 422, 'Choisissez au moins une personne.');
        $single = $ids->count() === 1 && empty($data['user_ids']);

        $invited = []; $skipped = [];
        foreach (User::whereIn('id', $ids)->get() as $guest) {
            if ($guest->id === $live->user_id) { $skipped[$guest->id] = 'L\'hôte est déjà à l\'écran.'; continue; }
            if ($this->blockedBetween($guest->id, Auth::id()) || $this->blockedBetween($guest->id, $live->user_id)) { $skipped[$guest->id] = 'Cette personne ne peut pas être invitée.'; continue; }
            if ($live->restrictionOf($guest, 'kick')) { $skipped[$guest->id] = 'Cette personne a été retirée du live.'; continue; }
            $existing = $live->guests()->where('user_id', $guest->id)->first();
            if ($existing && in_array($existing->status, ['invited', 'joined'], true)) { $invited[] = $guest->id; continue; }
            $live->guests()->updateOrCreate(['user_id' => $guest->id], ['status' => 'invited', 'joined_at' => null]);
            $guest->notify(new \App\Notifications\LiveInvited($live, $live->user));
            broadcast(new LiveStateChanged($live, 'guest_invited', $guest->id));
            $invited[] = $guest->id;
        }
        if ($single && ! $invited) abort(422, reset($skipped) ?: 'Invitation impossible.');
        return response()->json(['invited' => $single ? true : $invited, 'ids' => $invited, 'skipped' => $skipped]);
    }

    /** Un spectateur demande à monter sur scène ; l'hôte (et les modérateurs) la voient aussitôt. */
    public function requestJoin(Live $live) {
        $me = Auth::user();
        abort_unless($live->canBeWatchedBy($me), 403, 'Ce live n\'est pas accessible.');
        abort_unless($live->status === 'live', 409, 'Le live n\'est pas en cours.');
        abort_if($live->user_id === $me->id, 422, 'Vous êtes l\'hôte.');
        abort_unless($live->allow_join_requests, 403, 'L\'hôte n\'accepte pas les demandes pour le moment.');
        abort_if($live->restrictionOf($me, 'kick'), 403);
        $g = $live->guests()->where('user_id', $me->id)->first();
        if ($g && in_array($g->status, ['invited', 'joined'], true)) return response()->json(['status' => $g->status]);
        if (! $g || $g->status !== 'requested') {
            $live->guests()->updateOrCreate(['user_id' => $me->id], ['status' => 'requested', 'joined_at' => null]);
            broadcast(new LiveStateChanged($live, 'guest_requested', $me->id));
        }
        return response()->json(['status' => 'requested']);
    }

    /** L'hôte ou un modérateur accepte (→ invitation) ou refuse une demande. */
    public function answerRequest(Request $request, Live $live, User $user) {
        $this->manager($live);
        $data = $request->validate(['action' => 'required|in:accept,decline']);
        $g = $live->guests()->where('user_id', $user->id)->where('status', 'requested')->first();
        abort_unless($g, 404, 'Cette demande n\'existe plus.');
        if ($data['action'] === 'accept') {
            // La personne a déjà demandé à monter : accepter la fait entrer tout de suite,
            // sans lui redemander d'accepter une invitation (c'était le double pas de trop).
            $g->update(['status' => 'joined', 'joined_at' => $g->joined_at ?? now()]);
            $this->donnerLaParole($live, $g);
            $user->notify(new \App\Notifications\LiveInvited($live, $live->user));
            broadcast(new LiveStateChanged($live, 'guest_joined', $user->id));
        } else {
            $g->update(['status' => 'declined']);
            broadcast(new LiveStateChanged($live, 'guest_request_declined', $user->id));
        }
        return response()->json(['ok' => true]);
    }

    /**
     * Personnes qu'on peut inviter, dans l'ordre : demandes en cours, AMIS (de l'hôte et de celui qui gère), puis AUTRES personnes
     * (spectateurs présents, abonnés, abonnements, puis tout membre trouvé par la recherche). Aucune limite d'invités.
     */
    public function invitable(Request $request, Live $live) {
        $this->manager($live);
        $me = Auth::user();
        $q = trim((string) $request->query('q', ''));
        $states = $live->guests()->pluck('status', 'user_id');
        $out = [];
        $add = function ($u, string $why) use (&$out, $states, $live) {
            if (! $u || $u->id === $live->user_id || isset($out[$u->id])) return;
            $out[$u->id] = ['id' => $u->id, 'name' => $u->full_name, 'avatar' => $u->avatar_url, 'why' => $why, 'state' => in_array($states[$u->id] ?? null, ['requested', 'invited', 'joined'], true) ? $states[$u->id] : null];
        };
        $match = fn ($u) => $q === '' || mb_stripos($u->full_name, $q) !== false || ($u->username && mb_stripos($u->username, $q) !== false);
        $cols = ['users.id', 'first_name', 'last_name', 'username', 'avatar'];
        foreach ($live->guests()->where('status', 'requested')->with('user')->get() as $g) { if ($g->user && $match($g->user)) $add($g->user, 'request'); }

        $friends = $live->user->friends()->select($cols)->get();
        if ($me->id !== $live->user_id) $friends = $friends->merge($me->friends()->select($cols)->get());
        foreach ($friends->sortBy(fn ($u) => mb_strtolower($u->full_name)) as $f) { if ($match($f)) $add($f, 'friend'); }

        $viewers = $live->viewers()->whereNull('left_at')->with('user')->latest('id')->limit(200)->get()->pluck('user')->filter();
        foreach ($viewers as $u) { if ($match($u)) $add($u, 'viewer'); }
        if ($q === '') {
            foreach ($live->user->followers()->select($cols)->limit(100)->get() as $u) { $add($u, 'other'); }
        } else {
            $found = User::query()->select($cols)->searchableBy($me, $q)->where('users.id', '!=', $live->user_id)->limit(40)->get();
            foreach ($found as $u) { $add($u, 'other'); }
        }
        // Personnes bloquées dans un sens ou dans l'autre : jamais proposées
        $blocked = UserBlock::where('blocker_id', $me->id)->pluck('blocked_id')->merge(UserBlock::where('blocked_id', $me->id)->pluck('blocker_id'))->flip();
        $list = collect($out)->reject(fn ($u) => isset($blocked[$u['id']]))->values();
        return response()->json(['users' => $list->take(600)->values(), 'friends' => $list->where('why', 'friend')->count()]);
    }

    /**
     * La personne monte sur scène sans quitter la salle : sa connexion en cours reçoit le droit d'émettre, et le son qu'elle
     * entend déjà ne s'interrompt pas. Si le serveur vidéo ne répond pas, son application se reconnecte avec un nouveau jeton.
     */
    private function donnerLaParole(Live $live, \App\Models\LiveGuest $g): void
    {
        if ($live->status === 'live') $this->livekit->setPublishSources($this->livekit->liveRoom($live->id), (int) $g->user_id, $g->publishSources());
    }

    /** L'invité accepte : il peut émettre tout de suite. */
    public function acceptGuest(Live $live) {
        $g = $live->guests()->where('user_id', Auth::id())->first();
        abort_unless($g, 403);
        abort_if(in_array($live->status, ['ended', 'cancelled'], true), 409, 'Ce live est terminé.');
        abort_unless(in_array($g->status, ['invited', 'joined'], true), 409, 'Invitation expirée.');
        $g->update(['status' => 'joined', 'joined_at' => $g->joined_at ?? now()]);
        $this->donnerLaParole($live, $g);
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
        $live->endBattleOf(Auth::id());
        $this->dropFocus($live, Auth::id());
        broadcast(new LiveStateChanged($live, 'guest_left', Auth::id()));
        return response()->json(['declined' => true]);
    }

    /** L'hôte retire un invité : il est déconnecté de la salle immédiatement. */
    public function removeGuest(Live $live, User $user) {
        // L'hôte et ses modérateurs peuvent retirer quelqu'un de la scène ; personne ne retire l'hôte
        abort_unless($live->canModerate(Auth::user()), 403);
        abort_if($user->id === $live->user_id, 422, 'On ne peut pas retirer l\'hôte.');
        $g = $live->guests()->where('user_id', $user->id)->firstOrFail();
        $g->update(['status' => 'left']);
        $this->livekit->removeParticipant($this->livekit->liveRoom($live->id), $user);
        $live->endBattleOf($user->id);
        $this->dropFocus($live, $user->id);
        broadcast(new LiveStateChanged($live, 'guest_left', $user->id));
        return response()->json(['removed' => true]);
    }

    /**
     * Coupe le micro ou la caméra d'une personne sur scène (hôte ou modérateur) ET verrouille la coupure : la personne ne peut pas
     * la rallumer tant que l'hôte ou un modérateur ne l'a pas autorisée (`allow` = true). Seul l'hôte peut agir sur un modérateur ;
     * personne ne peut couper l'hôte.
     */
    public function muteGuest(Request $request, Live $live, User $user) {
        $actor = Auth::user();
        abort_unless($live->canModerate($actor), 403);
        abort_if($live->status !== 'live', 409, 'Le live n\'est pas en cours.');
        $data = $request->validate(['kind' => 'required|in:mic,cam', 'allow' => 'sometimes|boolean']);
        abort_if($user->id === $live->user_id, 422, 'On ne peut pas couper l\'hôte.');
        abort_if($live->moderators()->where('user_id', $user->id)->exists() && $actor->id !== $live->user_id, 403, 'Seul l\'hôte peut couper un modérateur.');
        $guest = $live->guests()->where('user_id', $user->id)->where('status', 'joined')->first();
        abort_unless($guest, 404);
        $result = $this->applyLock($live, $guest, $data['kind'], ! ($data['allow'] ?? false));
        return response()->json($result);
    }

    /** Coupe (ou autorise de nouveau) le micro ou la caméra de TOUS les invités présents, sauf l'hôte et les modérateurs. */
    public function muteAll(Request $request, Live $live) {
        abort_unless($live->canModerate(Auth::user()), 403);
        abort_if($live->status !== 'live', 409, 'Le live n\'est pas en cours.');
        $data = $request->validate(['kind' => 'required|in:mic,cam', 'allow' => 'sometimes|boolean']);
        $mods = $live->moderators()->pluck('user_id')->all();
        $count = 0;
        foreach ($live->guests()->where('status', 'joined')->whereNotIn('user_id', $mods)->where('user_id', '!=', $live->user_id)->get() as $guest) {
            $this->applyLock($live, $guest, $data['kind'], ! ($data['allow'] ?? false));
            $count++;
        }
        return response()->json(['count' => $count, 'kind' => $data['kind'], 'locked' => ! ($data['allow'] ?? false)]);
    }

    private function applyLock(Live $live, \App\Models\LiveGuest $guest, string $kind, bool $lock): array
    {
        $room = $this->livekit->liveRoom($live->id);
        $guest->update([$kind === 'mic' ? 'mic_locked' : 'cam_locked' => $lock]);
        $ok = true;
        if ($lock) $ok = $this->livekit->muteMedia($room, $guest->user_id, $kind);                       // coupe tout de suite ce qui est en cours
        $this->livekit->setPublishSources($room, $guest->user_id, $guest->publishSources());             // et retire (ou rend) le droit de le rallumer
        broadcast(new \App\Events\LiveSignal($live, 'guest_muted', ['user_id' => $guest->user_id, 'kind' => $kind, 'locked' => $lock, 'by' => Auth::user()->first_name]));
        broadcast(new \App\Events\LiveSignal($live, 'settings', [
            'allow_comments' => (bool) $live->allow_comments, 'allow_reactions' => (bool) $live->allow_reactions, 'slow_mode' => (int) $live->slow_mode_seconds,
            'goal' => app(\App\Services\Live\LiveStateService::class)->goal($live), 'layout' => $live->layout ?: 'auto', 'layout_focus' => $live->layout_focus ? (int) $live->layout_focus : null,
            'allow_join_requests' => (bool) $live->allow_join_requests, 'stage' => app(\App\Services\Live\LiveStateService::class)->stage($live),
        ]));
        return ['muted' => $ok, 'kind' => $kind, 'locked' => $lock];
    }

    /** Invitations à monter sur scène encore en attente, pour les lives en cours : affichées partout sur le site. */
    public function invitations() {
        $rows = \App\Models\LiveGuest::where('user_id', Auth::id())->where('status', 'invited')
            ->whereHas('live', fn ($q) => $q->where('status', 'live'))->with('live.user')->latest('id')->limit(5)->get();
        return response()->json(['invitations' => $rows->map(fn ($g) => [
            'live_id' => $g->live_id, 'title' => $g->live->title, 'host' => $g->live->user->full_name, 'avatar' => $g->live->user->avatar_url,
            'url' => route('lives.show', $g->live_id),
        ])->values()]);
    }

    /** Quand la personne mise en vedette quitte la scène, l'écran revient à l'hôte. */
    private function dropFocus(Live $live, int $userId): void
    {
        if ((int) $live->layout_focus === $userId) {
            $live->update(['layout_focus' => null]);
            broadcast(new \App\Events\LiveSignal($live, 'settings', [
                'allow_comments' => (bool) $live->allow_comments, 'allow_reactions' => (bool) $live->allow_reactions, 'slow_mode' => (int) $live->slow_mode_seconds,
                'goal' => app(\App\Services\Live\LiveStateService::class)->goal($live), 'layout' => $live->layout ?: 'auto', 'layout_focus' => null, 'allow_join_requests' => (bool) $live->allow_join_requests, 'stage' => app(\App\Services\Live\LiveStateService::class)->stage($live),
            ]));
        }
    }
}
