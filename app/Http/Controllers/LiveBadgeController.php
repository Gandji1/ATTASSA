<?php
namespace App\Http\Controllers;

use App\Events\LiveGiftEvent;
use App\Models\Live;
use App\Models\LiveBadge;
use App\Models\LiveBattle;
use App\Models\Wallet;
use App\Services\LiveKit\LiveKitService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Cadeaux virtuels offerts pendant un live (portefeuille Attasa Pay → créateur, avec combos, objectif et duels). */
class LiveBadgeController extends Controller
{
    public function catalog()
    {
        $wallet = Wallet::forUser(Auth::user());
        return response()->json(['gifts' => config('live.gifts'), 'balance' => (float) $wallet->balance, 'dotation' => $wallet->partDotation(), 'max_quantity' => (int) config('live.max_gift_quantity')]);
    }

    /** Spectateurs présents dans le live (l'hôte et les modérateurs choisissent à qui offrir un cadeau). */
    public function audience(Live $live, LiveKitService $livekit)
    {
        // Toute personne qui peut regarder ce live peut voir qui le regarde (les arrivées sont déjà annoncées dans la discussion)
        abort_unless($live->canModerate(Auth::user()) || $live->canBeWatchedBy(Auth::user()), 403);
        $this->rattraper($live, $livekit);
        $rows = \App\Models\LiveViewer::where('live_id', $live->id)->whereNull('left_at')->where('user_id', '!=', $live->user_id)
            ->with('user:id,first_name,last_name,username,avatar')->orderByDesc('joined_at')->limit(500)->get()->unique('user_id');
        $scene = $live->guests()->where('status', 'joined')->pluck('user_id')->flip();

        // Les personnes sur scène d'abord, puis les dernières arrivées
        return response()->json($rows->filter(fn ($r) => $r->user)->map(fn ($r) => [
            'id' => $r->user->id, 'name' => $r->user->full_name, 'avatar' => $r->user->avatar_url, 'scene' => isset($scene[$r->user_id]),
        ])->sortByDesc('scene')->values());
    }

    /** Le serveur vidéo fait foi : une personne qui est dans la salle mais absente de la liste y est remise. */
    private function rattraper(Live $live, LiveKitService $livekit): void
    {
        if ($live->status !== 'live' || ! Cache::add('live:'.$live->id.':presents', 1, 5)) return;
        $dedans = $livekit->membresPresents($livekit->liveRoom($live->id));
        if (! $dedans) return;
        $listes = \App\Models\LiveViewer::where('live_id', $live->id)->whereNull('left_at')->pluck('user_id')->push($live->user_id);
        foreach (\App\Models\User::whereIn('id', collect($dedans)->diff($listes)->values())->get() as $user) {
            if ($live->canBeWatchedBy($user)) $live->marquerPresent($user);
        }
    }

    public function buy(Request $request, Live $live)
    {
        $gifts = (array) config('live.gifts');
        $data = $request->validate([
            'badge_type' => ['required', Rule::in(array_keys($gifts))],
            'quantity'   => 'nullable|integer|min:1|max:'.(int) config('live.max_gift_quantity'),
            'to'         => 'nullable|in:host,opponent',
            'to_side'    => 'nullable|integer|exists:users,id',   // match à plusieurs : le camp que l'on soutient
            'to_user'    => 'nullable|integer|exists:users,id',   // l'hôte offre un cadeau à un spectateur
        ]);

        $me = Auth::user();
        abort_unless($live->canBeWatchedBy($me), 403, 'Ce live n\'est pas accessible.');
        abort_unless($live->status === 'live', 409, 'Ce live n\'est pas en cours.');
        $hostGives = $me->id === $live->user_id;

        if ($hostGives) {
            // L'hôte offre un cadeau à quelqu'un qui est dans son live (jamais compté dans l'objectif ni dans le duel : ce n'est pas un cadeau reçu)
            abort_if(empty($data['to_user']), 422, 'Choisissez la personne à qui offrir ce cadeau.');
            abort_if((int) $data['to_user'] === $me->id, 422, 'Vous ne pouvez pas vous offrir un cadeau.');
            $recipient = \App\Models\User::findOrFail($data['to_user']);
            $livekit = app(LiveKitService::class);
            abort_unless(\App\Models\LiveViewer::where('live_id', $live->id)->where('user_id', $recipient->id)->whereNull('left_at')->exists()
                || $livekit->inRoom($livekit->liveRoom($live->id), $recipient) === true, 422, 'Cette personne n\'est plus dans votre live.');
            $battle = null; $toOpponent = false;
        } else {
            $battle = $live->activeBattle();
            // Match à 2 ou à 4 : le cadeau va au camp choisi ; sinon, ancien fonctionnement (hôte ou adversaire).
            $camp = $battle && ! empty($data['to_side'])
                ? $battle->sides()->where('user_id', (int) $data['to_side'])->with('user')->first()
                : null;
            $toOpponent = $battle && ! $camp && ($data['to'] ?? 'host') === 'opponent';
            $recipient = $camp?->user ?: ($toOpponent ? $battle->opponent : $live->user);
            abort_if($recipient->id === $me->id, 422, 'Vous ne pouvez pas vous offrir un cadeau.');
        }

        $key   = $data['badge_type'];
        $gift  = $gifts[$key];
        $qty   = (int) ($data['quantity'] ?? 1);
        $total = (float) $gift['price'] * $qty;
        $share = round($total * (float) config('monetization.badge_creator_share'), 2);

        $result = DB::transaction(function () use ($live, $me, $recipient, $key, $gift, $qty, $total, $share, $battle, $toOpponent, $hostGives) {
            $wallet = Wallet::forUser($me);   // relu en base : un solde déjà chargé peut être périmé
            $avant = (float) LiveBadge::where('sender_id', $me->id)->where('receiver_id', $recipient->id)->sum('amount');

            $offert = Wallet::transfer($wallet, Wallet::forUser($recipient), $total, $share,
                "Cadeau {$gift['label']} × {$qty} (live #{$live->id})", "Cadeau reçu pendant le live #{$live->id}", 'BADGE-'.Str::upper(Str::random(8)), 'cadeau_live');

            $lb = LiveBadge::create([
                'live_id' => $live->id, 'sender_id' => $me->id, 'receiver_id' => $recipient->id, 'badge_type' => $key,
                'amount' => $total, 'creator_amount' => $share, 'currency' => 'XOF', 'quantity' => $qty, 'battle_id' => $battle?->id,
            ]);

            $goalBefore = (float) $live->fresh()->gifts_total;
            if (! $hostGives) Live::whereKey($live->id)->update(['gifts_total' => DB::raw('gifts_total + '.$total)]);
            if ($battle) {
                \App\Models\LiveBattleSide::where('battle_id', $battle->id)->where('user_id', $recipient->id)->increment('score', (int) $total);
                // Les colonnes d'origine restent justes pour les duels à deux (et pour les matchs enregistrés avant cette version)
                if ($recipient->id === $live->user_id) LiveBattle::whereKey($battle->id)->where('status', 'active')->increment('host_score', (int) $total);
                elseif ($recipient->id === $battle->opponent_id) LiveBattle::whereKey($battle->id)->where('status', 'active')->increment('opponent_score', (int) $total);
            }
            return [$lb, $wallet->refresh(), $avant, $goalBefore, $offert];
        });
        [$lb, $wallet, $avant, $goalBefore, $offert] = $result;

        $live->refresh();
        $state = app(\App\Services\Live\LiveStateService::class);
        $goal = $state->goal($live);
        $level = $hostGives ? 0 : Live::fanLevel($avant + $total);
        $payload = [
            'id' => $lb->id, 'gift' => $key, 'label' => $gift['label'], 'emoji' => $gift['emoji'], 'tier' => $gift['tier'],
            'quantity' => $qty, 'amount' => $total,
            'sender' => ['id' => $me->id, 'name' => $me->full_name, 'avatar' => $me->avatar_url, 'level' => $level],
            'level_up' => ! $hostGives && $level > Live::fanLevel($avant),
            'from_host' => $hostGives,
            'recipient_id' => $recipient->id, 'recipient_name' => $recipient->full_name,
            'gifts_total' => (float) $live->gifts_total, 'goal' => $goal,
            'goal_reached' => ! $hostGives && $goal && $goal['reached'] && $goalBefore < (float) $live->goal_amount,
            'battle' => $battle ? $live->activeBattle()?->payload() ?? $battle->fresh()->payload() : null,
            'top_gifters' => $state->topGifters($live),
        ];
        broadcast(new LiveGiftEvent($live, $payload))->toOthers();
        if ($hostGives) {
            try {
                $recipient->notify((new \App\Notifications\MoneyReceived($me, $share, 'live_gift'))->deDotation($offert));
            } catch (\Throwable $e) {
                report($e); // l'argent est déjà transféré : une notification ratée ne doit jamais faire échouer le cadeau
            }
        }

        return response()->json(['success' => true, 'gift' => $payload, 'balance' => (float) $wallet->balance, 'dotation' => $wallet->partDotation()]);
    }
}
