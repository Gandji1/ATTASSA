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
        // SÉCURITÉ : sans prestataire de paiement, une recharge créditait de l'argent
        // gratuitement. Elle n'est plus autorisée qu'en mode démo local
        // (WALLET_FAKE_TOPUP=true). En production, le crédit doit venir du webhook
        // du prestataire (Mobile Money, Stripe…) après confirmation du paiement.
        // Ce contrôle passe AVANT la validation : l'endpoint est désactivé en bloc.
        abort_unless(app()->environment('local') && config('services.wallet.fake_topup'), 503,
            'Recharge indisponible : aucun prestataire de paiement n\'est configuré.');
        $request->validate([
            'amount'            => 'required|numeric|min:100|max:500000',
            'payment_method_id' => 'required|exists:payment_methods,id',
        ]);
        $wallet = Wallet::forUser(Auth::user());
        $ref    = 'TOP-'.Str::upper(Str::random(10));
        $tx = $wallet->credit($request->amount, 'Recharge du portefeuille (démo)', $ref);
        return response()->json(['transaction_id'=>$tx->id,'balance'=>$wallet->fresh()->balance]);
    }

    public function send(Request $request) {
        $request->validate(['receiver_identifier'=>'required|string','amount'=>'required|numeric|min:100','pin'=>'required|string']);
        $sender = Auth::user();
        $wallet = $sender->wallet;
        abort_unless($wallet && $wallet->checkPin($request->pin), 400, 'PIN incorrect.');
        $receiver = User::where('email',$request->receiver_identifier)->orWhere('phone',$request->receiver_identifier)->firstOrFail();
        abort_if($receiver->id === $sender->id, 400, 'Impossible de vous envoyer à vous-même.');
        $ref = 'SEND-'.Str::upper(Str::random(10));
        Wallet::transfer($wallet, Wallet::forUser($receiver), $request->amount, $request->amount,
            "Envoi à {$receiver->full_name}", "Reçu de {$sender->full_name}", $ref);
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
