<?php
namespace App\Http\Controllers;

use App\Models\Wallet;

use App\Models\Tip;
use App\Models\User;
use App\Models\Post;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

class TipController extends Controller
{
    public function store(Request $request)
    {
        $request->validate([
            'receiver_id'     => 'required|exists:users,id',
            'amount'          => 'required|numeric|min:100|max:500000',
            'message'         => 'nullable|string|max:300',
            'tippable_type'   => 'nullable|string',
            'tippable_id'     => 'nullable|integer',
        ]);

        $sender   = Auth::user();
        $receiver = User::findOrFail($request->receiver_id);
        abort_if($sender->id === $receiver->id, 400, 'Vous ne pouvez pas vous envoyer un pourboire.');

        $wallet = $sender->wallet;
        abort_if(!$wallet || $wallet->balance < $request->amount, 400, 'Solde insuffisant.');

        $ref = 'TIP-'.Str::upper(Str::random(10));
        $commission = $request->amount * (float) config('monetization.tip_commission');
        $net        = $request->amount - $commission;
        $offert = Wallet::transfer($wallet, Wallet::forUser($receiver), $request->amount, $net,
            "Pourboire à {$receiver->full_name}", "Pourboire de {$sender->full_name}", $ref, 'pourboire');

        $tip = Tip::create([
            'sender_id'      => $sender->id,
            'receiver_id'    => $receiver->id,
            'tippable_type'  => $request->tippable_type,
            'tippable_id'    => $request->tippable_id,
            'amount'         => $request->amount,
            'currency'       => 'XOF',
            'message'        => $request->message,
            'payment_reference' => $ref,
        ]);

        $receiver->notify((new \App\Notifications\MoneyReceived($sender, $net, 'tip'))->deDotation($offert));

        return response()->json([
            'success'  => true,
            'tip_id'   => $tip->id,
            'balance'  => $wallet->fresh()->balance,
        ]);
    }
}
