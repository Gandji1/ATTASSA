<?php
namespace App\Http\Controllers;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

class WalletController extends Controller
{
    public function index() {
        $wallet = Auth::user()->wallet ?? Wallet::create(['user_id'=>Auth::id()]);
        $transactions = $wallet->transactions()->latest()->paginate(20);
        return view('wallet.index', compact('wallet','transactions'));
    }

    public function topup(Request $request) {
        $request->validate(['amount'=>'required|numeric|min:100','payment_method_id'=>'required|exists:payment_methods,id']);
        $wallet = Auth::user()->wallet;
        $ref    = 'TOP-'.Str::upper(Str::random(10));
        // Ici intégration paiement réel (Stripe, Mobile Money…)
        $tx = $wallet->credit($request->amount, 'Recharge du portefeuille', $ref);
        return response()->json(['transaction_id'=>$tx->id,'balance'=>$wallet->fresh()->balance]);
    }

    public function send(Request $request) {
        $request->validate(['receiver_identifier'=>'required|string','amount'=>'required|numeric|min:100','pin'=>'required|string']);
        $sender = Auth::user();
        $wallet = $sender->wallet;
        abort_unless($wallet->checkPin($request->pin), 400, 'PIN incorrect.');
        $receiver = User::where('email',$request->receiver_identifier)->orWhere('phone',$request->receiver_identifier)->firstOrFail();
        abort_if($receiver->id === $sender->id, 400, 'Impossible de vous envoyer à vous-même.');
        $ref = 'SEND-'.Str::upper(Str::random(10));
        $wallet->debit($request->amount, "Envoi à {$receiver->full_name}", $ref);
        $receiverWallet = $receiver->wallet ?? Wallet::create(['user_id'=>$receiver->id]);
        $receiverWallet->credit($request->amount, "Reçu de {$sender->full_name}", $ref);
        $receiver->notify(new \App\Notifications\MoneyReceived($sender, $request->amount));
        return response()->json(['success'=>true,'balance'=>$wallet->fresh()->balance]);
    }

    public function setPin(Request $request) {
        $request->validate(['pin'=>'required|string|size:4|confirmed']);
        $wallet = Auth::user()->wallet ?? Wallet::create(['user_id'=>Auth::id()]);
        $wallet->update(['pin_hash'=>bcrypt($request->pin)]);
        return response()->json(['success'=>true]);
    }
}
