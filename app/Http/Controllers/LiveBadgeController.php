<?php
namespace App\Http\Controllers;

use App\Events\LiveGiftEvent;
use App\Models\Live;
use App\Models\LiveBadge;
use App\Models\LiveBattle;
use App\Models\Wallet;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Cadeaux virtuels offerts pendant un live (portefeuille Attasa Pay → créateur, avec combos, objectif et duels). */
class LiveBadgeController extends Controller
{
    public function catalog()
    {
        $wallet = Wallet::forUser(Auth::user());
        return response()->json(['gifts' => config('live.gifts'), 'balance' => (float) $wallet->balance, 'max_quantity' => (int) config('live.max_gift_quantity')]);
    }

    public function buy(Request $request, Live $live)
    {
        $gifts = (array) config('live.gifts');
        $data = $request->validate([
            'badge_type' => ['required', Rule::in(array_keys($gifts))],
            'quantity'   => 'nullable|integer|min:1|max:'.(int) config('live.max_gift_quantity'),
            'to'         => 'nullable|in:host,opponent',
        ]);

        $me = Auth::user();
        abort_unless($live->canBeWatchedBy($me), 403, 'Ce live n\'est pas accessible.');
        abort_unless($live->status === 'live', 409, 'Ce live n\'est pas en cours.');
        abort_if($me->id === $live->user_id, 422, 'Vous ne pouvez pas vous offrir un cadeau.');

        $battle = $live->activeBattle();
        $toOpponent = $battle && ($data['to'] ?? 'host') === 'opponent';
        $recipient = $toOpponent ? $battle->opponent : $live->user;
        abort_if($recipient->id === $me->id, 422, 'Vous ne pouvez pas vous offrir un cadeau.');

        $key   = $data['badge_type'];
        $gift  = $gifts[$key];
        $qty   = (int) ($data['quantity'] ?? 1);
        $total = (float) $gift['price'] * $qty;
        $share = round($total * (float) config('monetization.badge_creator_share'), 2);

        $result = DB::transaction(function () use ($live, $me, $recipient, $key, $gift, $qty, $total, $share, $battle, $toOpponent) {
            $wallet = Wallet::forUser($me);   // relu en base : un solde déjà chargé peut être périmé
            $avant = (float) LiveBadge::where('sender_id', $me->id)->where('receiver_id', $recipient->id)->sum('amount');

            Wallet::transfer($wallet, Wallet::forUser($recipient), $total, $share,
                "Cadeau {$gift['label']} × {$qty} (live #{$live->id})", "Cadeau reçu pendant le live #{$live->id}", 'BADGE-'.Str::upper(Str::random(8)), 'cadeau_live');

            $lb = LiveBadge::create([
                'live_id' => $live->id, 'sender_id' => $me->id, 'receiver_id' => $recipient->id, 'badge_type' => $key,
                'amount' => $total, 'currency' => 'XOF', 'quantity' => $qty, 'battle_id' => $battle?->id,
            ]);

            $goalBefore = (float) $live->fresh()->gifts_total;
            Live::whereKey($live->id)->update(['gifts_total' => DB::raw('gifts_total + '.$total)]);
            if ($battle) {
                LiveBattle::whereKey($battle->id)->where('status', 'active')->increment($toOpponent ? 'opponent_score' : 'host_score', (int) $total);
            }
            return [$lb, $wallet->refresh(), $avant, $goalBefore];
        });
        [$lb, $wallet, $avant, $goalBefore] = $result;

        $live->refresh();
        $state = app(\App\Services\Live\LiveStateService::class);
        $goal = $state->goal($live);
        $level = Live::fanLevel($avant + $total);
        $payload = [
            'id' => $lb->id, 'gift' => $key, 'label' => $gift['label'], 'emoji' => $gift['emoji'], 'tier' => $gift['tier'],
            'quantity' => $qty, 'amount' => $total,
            'sender' => ['id' => $me->id, 'name' => $me->full_name, 'avatar' => $me->avatar_url, 'level' => $level],
            'level_up' => $level > Live::fanLevel($avant),
            'recipient_id' => $recipient->id, 'recipient_name' => $recipient->full_name,
            'gifts_total' => (float) $live->gifts_total, 'goal' => $goal,
            'goal_reached' => $goal && $goal['reached'] && $goalBefore < (float) $live->goal_amount,
            'battle' => $battle ? $live->activeBattle()?->payload() ?? $battle->fresh()->payload() : null,
            'top_gifters' => $state->topGifters($live),
        ];
        broadcast(new LiveGiftEvent($live, $payload))->toOthers();

        return response()->json(['success' => true, 'gift' => $payload, 'balance' => (float) $wallet->balance]);
    }
}
