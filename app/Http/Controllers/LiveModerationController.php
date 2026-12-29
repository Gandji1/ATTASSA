<?php
namespace App\Http\Controllers;

use App\Events\LiveMessageEvent;
use App\Events\LiveSignal;
use App\Models\Live;
use App\Models\LiveBattle;
use App\Models\LiveMessage;
use App\Models\LiveRestriction;
use App\Models\User;
use App\Services\Live\LiveStateService;
use App\Services\LiveKit\LiveKitService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

/** Outils de l'hôte et de ses modérateurs : épingle, suppression, silence, expulsion, réglages, duels. */
class LiveModerationController extends Controller
{
    public function __construct(private LiveKitService $livekit, private LiveStateService $state) {}

    private function host(Live $live): void
    {
        abort_unless($live->user_id === Auth::id(), 403, 'Réservé à l\'hôte du live.');
    }

    private function moderator(Live $live): void
    {
        abort_unless($live->canModerate(Auth::user()), 403, 'Réservé à l\'hôte et aux modérateurs.');
        abort_if(in_array($live->status, ['ended', 'cancelled'], true), 409, 'Ce live est terminé.');
    }

    // ─── Chat ────────────────────────────────────────────────────────────────

    public function pin(Live $live, LiveMessage $message)
    {
        $this->moderator($live);
        abort_unless($message->live_id === $live->id, 404);
        $live->update(['pinned_message_id' => $message->id]);
        broadcast(new LiveSignal($live, 'pinned', ['message' => LiveMessageEvent::payload($message)]));
        return response()->json(['pinned' => LiveMessageEvent::payload($message)]);
    }

    public function unpin(Live $live)
    {
        $this->moderator($live);
        $live->update(['pinned_message_id' => null]);
        broadcast(new LiveSignal($live, 'pinned', ['message' => null]));
        return response()->json(['pinned' => null]);
    }

    public function deleteMessage(Live $live, LiveMessage $message)
    {
        $this->moderator($live);
        abort_unless($message->live_id === $live->id, 404);
        // Un modérateur ne supprime pas les messages de l'hôte
        abort_if($message->user_id === $live->user_id && Auth::id() !== $live->user_id, 403);
        if ($live->pinned_message_id === $message->id) {
            $live->update(['pinned_message_id' => null]);
            broadcast(new LiveSignal($live, 'pinned', ['message' => null]));
        }
        $id = $message->id;
        $message->delete();
        broadcast(new LiveSignal($live, 'message_deleted', ['id' => $id]));
        return response()->json(['deleted' => true]);
    }

    // ─── Sanctions ───────────────────────────────────────────────────────────

    /** Silence (messages bloqués un temps) ou expulsion (accès au live retiré). */
    public function restrict(Request $request, Live $live, User $user)
    {
        $this->moderator($live);
        $data = $request->validate(['type' => 'required|in:mute,kick', 'minutes' => 'nullable|integer|min:1|max:1440']);
        $me = Auth::user();
        abort_if($user->id === $me->id, 422, 'Vous ne pouvez pas vous sanctionner vous-même.');
        abort_if($user->id === $live->user_id, 403, 'L\'hôte ne peut pas être sanctionné.');
        abort_if($live->isModerator($user) && $me->id !== $live->user_id, 403, 'Seul l\'hôte peut sanctionner un modérateur.');

        $expires = $data['type'] === 'mute' ? now()->addMinutes((int) ($data['minutes'] ?? config('live.mute_minutes'))) : null;
        LiveRestriction::updateOrCreate(
            ['live_id' => $live->id, 'user_id' => $user->id, 'type' => $data['type']],
            ['by_user_id' => $me->id, 'expires_at' => $expires],
        );

        if ($data['type'] === 'kick') {
            \App\Models\LiveViewer::where('live_id', $live->id)->where('user_id', $user->id)->whereNull('left_at')->update(['left_at' => now()]);
            if ($live->isGuest($user)) {
                $live->guests()->where('user_id', $user->id)->update(['status' => 'left']);
                $live->endBattleOf($user->id);
                broadcast(new \App\Events\LiveStateChanged($live, 'guest_left', $user->id));
            }
            $this->livekit->removeParticipant($this->livekit->liveRoom($live->id), $user);
            broadcast(new LiveSignal($live, 'kicked', ['user_id' => $user->id, 'name' => $user->full_name]));
        } else {
            broadcast(new LiveSignal($live, 'muted', ['user_id' => $user->id, 'until' => $expires?->toIso8601String()]));
        }
        return response()->json(['restricted' => $data['type'], 'until' => $expires?->toIso8601String()]);
    }

    public function lift(Request $request, Live $live, User $user)
    {
        $this->moderator($live);
        $data = $request->validate(['type' => 'required|in:mute,kick']);
        $live->restrictions()->where('user_id', $user->id)->where('type', $data['type'])->delete();
        if ($data['type'] === 'mute') broadcast(new LiveSignal($live, 'unmuted', ['user_id' => $user->id]));
        return response()->json(['lifted' => true]);
    }

    /** L'hôte nomme (ou retire) un modérateur. */
    public function toggleModerator(Live $live, User $user)
    {
        $this->host($live);
        abort_if($user->id === $live->user_id, 422, 'Vous êtes déjà l\'hôte.');
        $existing = $live->moderators()->where('user_id', $user->id)->first();
        if ($existing) {
            $existing->delete();
            $is = false;
        } else {
            abort_unless($live->canBeWatchedBy($user), 422, 'Cette personne ne peut pas accéder au live.');
            abort_if($live->moderators()->count() >= (int) config('live.max_moderators'), 422, 'Maximum '.config('live.max_moderators').' modérateurs.');
            $live->moderators()->create(['user_id' => $user->id]);
            $is = true;
        }
        broadcast(new LiveSignal($live, 'moderator', ['user_id' => $user->id, 'name' => $user->full_name, 'is_moderator' => $is]));
        return response()->json(['moderator' => $is]);
    }

    // ─── Réglages ────────────────────────────────────────────────────────────

    /** Boutique en direct : les articles que l'hôte peut mettre en avant (ses annonces encore en vente). */
    public function sellable(Live $live)
    {
        $this->host($live);
        return response()->json(\App\Models\MarketplaceListing::where('user_id', $live->user_id)
            ->whereIn('status', ['active', 'reserved'])->with('images')->latest('id')->limit(30)->get()
            ->map(fn ($l) => [
                'id' => $l->id, 'title' => $l->title, 'price' => (float) $l->price,
                'currency' => $l->currency ?: 'XOF', 'image' => $l->first_image_url,
            ])->values());
    }

    /** Épingle (ou retire) l'article mis en avant pendant le live. Seul l'hôte vend : les modérateurs n'y touchent pas. */
    public function product(Request $request, Live $live)
    {
        $this->host($live);
        abort_if(in_array($live->status, ['ended', 'cancelled'], true), 409, 'Ce live est terminé.');
        $data = $request->validate(['listing_id' => 'nullable|integer']);
        $id = null;
        if (! empty($data['listing_id'])) {
            $listing = \App\Models\MarketplaceListing::find($data['listing_id']);
            abort_unless($listing, 404);
            abort_unless($listing->user_id === $live->user_id, 403, 'Cet article ne vous appartient pas.');
            abort_unless(in_array($listing->status, ['active', 'reserved'], true), 422, "Cet article n'est plus en vente.");
            $id = $listing->id;
        }
        $live->update(['pinned_listing_id' => $id]);
        $live->refresh()->load('pinnedListing.images');
        $product = $this->state->product($live);
        broadcast(new LiveSignal($live, 'product', ['product' => $product]));
        return response()->json(['product' => $product]);
    }

    public function settings(Request $request, Live $live)
    {
        $this->host($live);
        abort_if(in_array($live->status, ['ended', 'cancelled'], true), 409, 'Ce live est terminé.');
        $data = $request->validate([
            'allow_comments'    => 'sometimes|boolean',
            'allow_reactions'   => 'sometimes|boolean',
            'slow_mode_seconds' => ['sometimes', 'integer', Rule::in(config('live.slow_mode_options'))],
            'goal_label'        => 'sometimes|nullable|string|max:60',
            'goal_amount'       => 'sometimes|nullable|numeric|min:100|max:'.(int) config('live.max_goal'),
            'layout'            => ['sometimes', Rule::in(Live::LAYOUTS)],
            'layout_focus'      => 'sometimes|nullable|integer',
            'allow_join_requests' => 'sometimes|boolean',
            'record'              => 'sometimes|boolean',   // l'enregistrement ne se fait que si l'hôte le demande
        ]);
        // La vedette est l'hôte ou un invité sur scène
        if (! empty($data['layout_focus']) && (int) $data['layout_focus'] !== $live->user_id && ! $live->guests()->where('user_id', $data['layout_focus'])->where('status', 'joined')->exists()) {
            $data['layout_focus'] = null;
        }
        if (! empty($data['goal_label'])) $data['goal_label'] = app(\App\Services\WordFilterService::class)->apply($data['goal_label'], 'goal_label');
        if (array_key_exists('goal_amount', $data) && $data['goal_amount'] === null) $data['goal_label'] = null;
        $live->update($data);
        $live->refresh();
        broadcast(new LiveSignal($live, 'settings', [
            'allow_comments' => (bool) $live->allow_comments, 'allow_reactions' => (bool) $live->allow_reactions,
            'slow_mode' => (int) $live->slow_mode_seconds, 'goal' => $this->state->goal($live),
            'layout' => $live->layout ?: 'auto', 'layout_focus' => $live->layout_focus ? (int) $live->layout_focus : null, 'allow_join_requests' => (bool) $live->allow_join_requests,
            'stage' => $this->state->stage($live),
        ]));
        return response()->json($this->state->snapshot($live, Auth::user()));
    }

    /**
     * Place de chacun sur la scène : liste ordonnée d'identifiants (hôte, invités). La première place est la vedette.
     * Les personnes oubliées restent à la suite ; les inconnues sont ignorées.
     */
    public function slots(Request $request, Live $live)
    {
        $this->host($live);
        abort_if(in_array($live->status, ['ended', 'cancelled'], true), 409, 'Ce live est terminé.');
        $data = $request->validate(['slots' => 'required|array|min:1|max:'.(int) config('live.max_stage', 40), 'slots.*' => 'integer']);
        $valid = collect($this->state->stage($live))->pluck('id');
        $order = collect($data['slots'])->map(fn ($i) => (int) $i)->filter(fn ($i) => $valid->contains($i))->unique()->values();
        $first = $order->first();
        $live->update([
            'layout_slots' => $order->all(),
            'layout_focus' => $first && $first !== (int) $live->user_id ? $first : null,
        ]);
        $live->refresh();
        broadcast(new LiveSignal($live, 'settings', [
            'allow_comments' => (bool) $live->allow_comments, 'allow_reactions' => (bool) $live->allow_reactions,
            'slow_mode' => (int) $live->slow_mode_seconds, 'goal' => $this->state->goal($live),
            'layout' => $live->layout ?: 'auto', 'layout_focus' => $live->layout_focus ? (int) $live->layout_focus : null, 'allow_join_requests' => (bool) $live->allow_join_requests,
            'stage' => $this->state->stage($live),
        ]));
        return response()->json($this->state->snapshot($live, Auth::user()));
    }

    // ─── Duels ───────────────────────────────────────────────────────────────

    public function battleStart(Request $request, Live $live)
    {
        $this->host($live);
        abort_unless($live->status === 'live', 409, 'Le live n\'est pas en cours.');
        $b = config('live.battle');
        $data = $request->validate([
            'opponent_id'   => 'required_without:opponent_ids|integer|exists:users,id',
            'opponent_ids'  => 'required_without:opponent_id|array|min:1|max:3',   // match à 2 (1 adversaire) ou à 4 (3 adversaires)
            'opponent_ids.*' => 'integer|exists:users,id',
            'duration'      => 'nullable|integer|min:'.$b['min'].'|max:'.$b['max'],
            'repeat'        => 'nullable|boolean',                                  // relancer automatiquement après chaque manche
        ]);
        $ids = collect($data['opponent_ids'] ?? [$data['opponent_id']])->map(fn ($i) => (int) $i)
            ->unique()->reject(fn ($i) => $i === (int) $live->user_id)->values();
        abort_if($ids->isEmpty(), 422, 'Choisissez au moins une personne sur scène.');
        $adversaires = User::whereIn('id', $ids)->get();
        foreach ($adversaires as $u) abort_unless($live->isGuest($u), 422, 'Le match se joue entre personnes présentes sur scène.');
        abort_if($live->activeBattle(), 409, 'Un match est déjà en cours.');
        $duration = (int) ($data['duration'] ?? $b['default']);
        $opponent = $adversaires->first();
        $battle = LiveBattle::create([
            'live_id' => $live->id, 'opponent_id' => $opponent->id, 'status' => 'active', 'duration_seconds' => $duration,
            'starts_at' => now(), 'ends_at' => now()->addSeconds($duration), 'auto_repeat' => $request->boolean('repeat'),
        ]);
        $battle->update(['series_id' => $battle->id]);
        // Un camp par participant : l'hôte d'abord, puis les adversaires (match à 2 ou à 4)
        foreach (collect([$live->user_id])->merge($adversaires->pluck('id')) as $uid) {
            \App\Models\LiveBattleSide::firstOrCreate(['battle_id' => $battle->id, 'user_id' => (int) $uid], ['score' => 0]);
        }
        $battle->load('sides.user');
        broadcast(new LiveSignal($live, 'battle', $battle->payload()));
        return response()->json($battle->payload(), 201);
    }

    public function battleEnd(Live $live)
    {
        $this->host($live);
        $battle = $live->battles()->where('status', 'active')->latest('id')->first();
        abort_unless($battle, 404, 'Aucun duel en cours.');
        // Arrêt pendant la pause, avant le moindre cadeau : la manche suivante n'a pas eu lieu, on revient au résultat de la dernière
        $derniere = $battle->startsIn() > 0 && ! $battle->sides()->where('score', '>', 0)->exists()
            ? $live->battles()->where('series_id', $battle->series_id)->where('id', '<', $battle->id)->latest('id')->first()
            : null;
        if ($derniere) { $battle->delete(); $battle = $derniere; }
        else $battle->finish();
        $battle->update(['auto_repeat' => false]);
        $payload = $battle->fresh()->payload();
        broadcast(new LiveSignal($live, 'battle', $payload));
        return response()->json($payload);
    }
}
