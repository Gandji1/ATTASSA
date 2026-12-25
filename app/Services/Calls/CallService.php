<?php

namespace App\Services\Calls;

use App\Events\CallStarted;
use App\Events\CallStatusChanged;
use App\Jobs\SendPushNotificationJob;
use App\Models\Call;
use App\Models\Conversation;
use App\Models\User;
use App\Models\UserBlock;
use App\Notifications\CallMissed;
use App\Services\LiveKit\LiveKitService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Throwable;

/**
 * Cycle de vie d'un appel : sonnerie → décroché → terminé / manqué / refusé.
 * Les médias passent par LiveKit ; ici on ne gère que l'état et les notifications.
 */
class CallService
{
    /** Durée de sonnerie avant « appel manqué ». */
    public const RING_SECONDS = 45;

    public function __construct(private LiveKitService $livekit) {}

    public function initiate(User $caller, Conversation $conv, string $type): Call
    {
        abort_unless($conv->participants()->where('users.id', $caller->id)->wherePivotNull('left_at')->exists(), 403, 'Vous ne participez pas à cette conversation.');

        $others = $conv->participants()->wherePivotNull('left_at')->where('users.id', '!=', $caller->id)->pluck('users.id')->all();
        abort_if(empty($others), 422, 'Personne à appeler dans cette conversation.');
        abort_if(count($others) + 1 > (int) config('services.livekit.call_room_max', 12), 422, 'Trop de participants pour un appel.');

        $blocked = UserBlock::where(fn ($q) => $q->where('blocker_id', $caller->id)->whereIn('blocked_id', $others))
            ->orWhere(fn ($q) => $q->where('blocked_id', $caller->id)->whereIn('blocker_id', $others))->exists();
        abort_if($blocked && count($others) === 1, 403, 'Impossible d\'appeler cette personne.');
        if ($blocked) {
            $bloques = UserBlock::where(fn ($q) => $q->where('blocker_id', $caller->id)->whereIn('blocked_id', $others))->pluck('blocked_id')
                ->merge(UserBlock::where('blocked_id', $caller->id)->whereIn('blocker_id', $others)->pluck('blocker_id'));
            $others = array_values(array_diff($others, $bloques->all()));
        }

        // Un seul appel en cours par conversation / par personne (on libère d'abord les sonneries échues)
        $this->expireRinging();
        abort_if(Call::where('conversation_id', $conv->id)->whereIn('status', ['ringing', 'active'])->exists(), 409, 'Un appel est déjà en cours dans cette conversation.');
        abort_if($this->activeCallOf($caller), 409, 'Vous êtes déjà en appel.');

        $call = DB::transaction(function () use ($caller, $conv, $type, $others) {
            $call = Call::create(['conversation_id' => $conv->id, 'initiator_id' => $caller->id, 'type' => $type, 'status' => 'ringing']);
            $call->participants()->create(['user_id' => $caller->id, 'status' => 'joined', 'joined_at' => now()]);
            foreach ($others as $id) {
                $call->participants()->create(['user_id' => $id, 'status' => 'invited']);
            }
            return $call;
        });

        $this->diffuser(new CallStarted($call->load('initiator'), $others));
        $this->sonner($call, $others);

        return $call;
    }

    /** Appel (hors salon ouvert) auquel la personne participe déjà. */
    public function activeCallOf(User $user): ?Call
    {
        return Call::where('is_room', false)->whereIn('status', ['ringing', 'active'])
            ->whereHas('participants', fn ($q) => $q->where('user_id', $user->id)->where('status', 'joined'))
            ->first();
    }

    /** Le participant décroche. Retourne le participant. */
    public function accept(Call $call, User $user)
    {
        abort_unless(in_array($call->status, ['ringing', 'active'], true), 409, 'Cet appel est terminé.');
        $p = $call->participants()->where('user_id', $user->id)->first();
        abort_unless($p && $p->status !== 'left', 403);

        $p->update(['status' => 'joined', 'joined_at' => now()]);
        if ($call->status === 'ringing') {
            $call->update(['status' => 'active', 'started_at' => now()]);
        }
        $this->notifyStatus($call);

        return $p;
    }

    public function decline(Call $call, User $user): void
    {
        abort_unless($call->status === 'ringing', 409, 'Cet appel n\'est plus en sonnerie.');
        $p = $call->participants()->where('user_id', $user->id)->where('status', 'invited')->first();
        abort_unless($p, 403);
        $p->update(['status' => 'declined']);

        // Plus personne à faire sonner → l'appel est refusé
        if (! $call->participants()->where('status', 'invited')->exists()) {
            $call->update(['status' => 'declined', 'ended_at' => now(), 'duration' => 0]);
            $call->participants()->where('status', 'joined')->update(['status' => 'left', 'left_at' => now()]);
        }
        $this->notifyStatus($call);
    }

    /** Un participant raccroche (bouton, fermeture de page détectée par LiveKit). */
    public function leave(Call $call, User $user): void
    {
        if (in_array($call->status, ['ended', 'missed', 'declined'], true)) {
            return;
        }
        $call->participants()->where('user_id', $user->id)->whereIn('status', ['joined', 'invited'])
            ->update(['status' => 'left', 'left_at' => now()]);

        // L'appelant raccroche pendant la sonnerie → manqué pour les autres
        if ($call->status === 'ringing' && $call->initiator_id === $user->id) {
            $this->markMissed($call);
            return;
        }
        if ($call->participants()->where('status', 'joined')->count() === 0) {
            $this->finish($call);
            return;
        }
        // Appel 1:1 : si l'interlocuteur raccroche, il ne reste qu'une personne → terminé
        if (! $call->is_room && $call->participants()->where('status', 'joined')->count() < 2 && ! $call->participants()->where('status', 'invited')->exists()) {
            $call->participants()->where('status', 'joined')->update(['status' => 'left', 'left_at' => now()]);
            $this->finish($call);
            return;
        }
        $this->notifyStatus($call);
    }

    public function expireRinging(): int
    {
        $n = 0;
        Call::where('status', 'ringing')->where('created_at', '<=', now()->subSeconds(self::RING_SECONDS))
            ->get()->each(function (Call $call) use (&$n) { $this->markMissed($call); $n++; });

        return $n;
    }

    private function markMissed(Call $call): void
    {
        $invites = $call->participants()->where('status', 'invited')->get();
        $call->participants()->where('status', 'invited')->update(['status' => 'missed']);
        $call->participants()->where('status', 'joined')->update(['status' => 'left', 'left_at' => now()]);
        $call->update(['status' => 'missed', 'ended_at' => now(), 'duration' => 0]);
        $this->livekit->deleteRoom($this->livekit->callRoom($call->id));
        $call->loadMissing('initiator');
        foreach ($invites as $p) {
            $p->user?->notify(new CallMissed($call));
        }
        $this->sonnerieTerminee($call, $invites->pluck('user_id')->all());
        $this->notifyStatus($call);
    }

    private function finish(Call $call): void
    {
        $duration = $call->started_at ? (int) $call->started_at->diffInSeconds(now(), true) : 0;
        $call->update(['status' => 'ended', 'ended_at' => now(), 'duration' => $duration]);
        $this->livekit->deleteRoom($this->livekit->callRoom($call->id));
        $this->notifyStatus($call);
    }

    private function notifyStatus(Call $call): void
    {
        $ids = $call->participants()->pluck('user_id')->all();
        if ($ids) {
            $this->diffuser(new CallStatusChanged($call->fresh(), $ids));
        }
    }

    /** Envoi immédiat (sans file d'attente : un appel ne patiente pas) ; une panne du temps réel ne doit pas faire échouer l'appel. */
    private function diffuser(object $evenement): void
    {
        try {
            broadcast($evenement);
        } catch (Throwable $e) {
            report($e);
        }
    }

    /**
     * Fait sonner les téléphones, même site fermé : notification « appel entrant » avec Décrocher / Refuser.
     * Envoyée juste après la réponse, sans passer par la file d'attente.
     */
    private function sonner(Call $call, array $ids): void
    {
        foreach (User::whereIn('id', $ids)->get(['id', 'language']) as $u) {
            $l = $u->language ?: 'fr';
            SendPushNotificationJob::dispatchAfterResponse($u->id, [
                'kind'    => 'appel',
                'title'   => $call->initiator->full_name,
                'body'    => __($call->type === 'video' ? 'Appel vidéo entrant…' : 'Appel audio entrant…', [], $l),
                'icon'    => $call->initiator->avatar_url,
                'tag'     => 'attasa-appel-'.$call->id,
                'url'     => '/messages/'.$call->conversation_id,
                'answer'  => '/calls/'.$call->id.'?repondre=1',
                'refuse'  => URL::temporarySignedRoute('calls.refuser-lien', now()->addSeconds(self::RING_SECONDS + 30), ['call' => $call->id, 'u' => $u->id], false),
                'actions' => [['action' => 'decrocher', 'title' => __('Décrocher', [], $l)], ['action' => 'refuser', 'title' => __('Refuser', [], $l)]],
            ]);
        }
    }

    /** La sonnerie est coupée et remplacée par « Appel manqué » sur les téléphones restés sans réponse. */
    private function sonnerieTerminee(Call $call, array $ids): void
    {
        foreach (User::whereIn('id', $ids)->get(['id', 'language']) as $u) {
            SendPushNotificationJob::dispatchAfterResponse($u->id, [
                'kind'  => 'appel-manque',
                'title' => $call->initiator->full_name,
                'body'  => __('Appel manqué', [], $u->language ?: 'fr'),
                'icon'  => $call->initiator->avatar_url,
                'tag'   => 'attasa-appel-'.$call->id,
                'url'   => '/messages/'.$call->conversation_id,
            ]);
        }
    }
}
