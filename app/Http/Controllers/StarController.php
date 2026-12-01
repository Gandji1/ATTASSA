<?php
namespace App\Http\Controllers;

use App\Models\Star;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

class StarController extends Controller
{
    private const PRICE_PER_STAR = 25; // XOF
    private const CREATOR_SHARE  = 0.80;

    public function send(Request $request)
    {
        $request->validate([
            'receiver_id'   => 'required|exists:users,id',
            'amount'        => 'required|integer|min:1|max:500',
            'starable_type' => 'nullable|string',
            'starable_id'   => 'nullable|integer',
        ]);

        $sender    = Auth::user();
        $receiver  = User::findOrFail($request->receiver_id);
        abort_if($sender->id === $receiver->id, 400);

        $totalPrice = $request->amount * self::PRICE_PER_STAR;
        $wallet     = $sender->wallet;
        abort_if(!$wallet || $wallet->balance < $totalPrice, 400, 'Solde insuffisant.');

        $ref = 'STAR-'.Str::upper(Str::random(10));
        $wallet->debit($totalPrice, "⭐ {$request->amount} étoiles → {$receiver->full_name}", $ref);

        $net = $totalPrice * self::CREATOR_SHARE;
        if ($receiver->wallet) {
            $receiver->wallet->credit($net, "⭐ {$request->amount} étoiles reçues de {$sender->full_name}", $ref.'-CR');
        }

        Star::create([
            'sender_id'         => $sender->id,
            'receiver_id'       => $receiver->id,
            'starable_type'     => $request->starable_type,
            'starable_id'       => $request->starable_id,
            'amount'            => $request->amount,
            'price_per_star'    => self::PRICE_PER_STAR,
            'currency'          => 'XOF',
            'total_price'       => $totalPrice,
            'payment_reference' => $ref,
        ]);

        $receiver->notify(new \App\Notifications\MoneyReceived($sender, $net, 'stars', $request->amount));

        return response()->json([
            'success' => true,
            'balance' => $wallet->fresh()->balance,
        ]);
    }
}
