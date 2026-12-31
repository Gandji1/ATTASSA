<?php
namespace App\Http\Controllers;

use App\Models\Wallet;

use App\Models\Star;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

class StarController extends Controller
{
    private function pricePerStar(): float { return (float) config('monetization.star.price'); }
    private function creatorShare(): float { return (float) config('monetization.star.creator_share'); }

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

        $totalPrice = $request->amount * $this->pricePerStar();
        $wallet     = $sender->wallet;
        abort_if(!$wallet || $wallet->balance < $totalPrice, 400, 'Solde insuffisant.');

        $ref = 'STAR-'.Str::upper(Str::random(10));
        $net = $totalPrice * $this->creatorShare();
        $offert = Wallet::transfer($wallet, Wallet::forUser($receiver), $totalPrice, $net,
            "⭐ {$request->amount} étoiles → {$receiver->full_name}", "⭐ {$request->amount} étoiles reçues de {$sender->full_name}", $ref, 'etoiles');

        Star::create([
            'sender_id'         => $sender->id,
            'receiver_id'       => $receiver->id,
            'starable_type'     => $request->starable_type,
            'starable_id'       => $request->starable_id,
            'amount'            => $request->amount,
            'price_per_star'    => $this->pricePerStar(),
            'currency'          => 'XOF',
            'total_price'       => $totalPrice,
            'payment_reference' => $ref,
        ]);

        $receiver->notify((new \App\Notifications\MoneyReceived($sender, $net, 'stars', $request->amount))->deDotation($offert));

        return response()->json([
            'success' => true,
            'balance' => $wallet->fresh()->balance,
        ]);
    }
}
