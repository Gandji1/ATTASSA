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
        $user = Auth::user();
        $wallet = $user->wallet ?? Wallet::create(['user_id'=>Auth::id()]);
        $transactions = $wallet->transactions()->latest()->paginate(20);
        $withdrawals  = $user->withdrawalRequests()->latest()->limit(10)->get();
        $methods      = $user->paymentMethods()->whereIn('type', ['mobile_money', 'bank', 'paypal'])->get();
        $topupDisponible = app(\App\Services\Payments\TopupService::class)->available();
        return view('wallet.index', compact('wallet','transactions','withdrawals','methods','topupDisponible'));
    }

    /**
     * Recharge : le membre est envoyé sur la page de paiement CinetPay (Mobile Money, carte).
     * Le portefeuille n'est crédité qu'après confirmation serveur à serveur (voir PaymentWebhookController).
     */
    public function topup(Request $request, \App\Services\Payments\TopupService $topup) {
        // Mode démo local uniquement : crédit factice, jamais en production.
        if (app()->environment('local') && config('services.wallet.fake_topup')) {
            $request->validate([
                'amount'            => 'required|numeric|min:100|max:500000',
                'payment_method_id' => 'required|exists:payment_methods,id',
            ]);
            $wallet = Wallet::forUser(Auth::user());
            $tx = $wallet->credit($request->amount, 'Recharge du portefeuille (démo)', 'TOP-'.Str::upper(Str::random(10)));
            return response()->json(['transaction_id'=>$tx->id,'balance'=>$wallet->fresh()->balance]);
        }

        // Sans prestataire configuré, aucune recharge : on ne crédite jamais de l'argent gratuit.
        abort_unless($topup->available(), 503, 'Recharge indisponible : aucun prestataire de paiement n\'est configuré.');

        $data = $request->validate([
            'amount' => ['required', 'integer', 'min:'.config('monetization.topup.min'), 'max:'.config('monetization.topup.max'),
                         fn ($attr, $v, $fail) => $v % config('monetization.topup.step') === 0 ?: $fail('Le montant doit être un multiple de '.config('monetization.topup.step').' XOF.')],
        ]);

        try {
            $tx = $topup->start(Auth::user(), (float) $data['amount']);
        } catch (\Throwable $e) {
            report($e);
            return response()->json(['message' => 'Le service de paiement est momentanément indisponible. Réessayez dans quelques minutes.'], 502);
        }

        return response()->json(['payment_url' => $tx->payment_url, 'reference' => $tx->reference], 201);
    }

    /** Retour du client après la page de paiement : on vérifie auprès du prestataire sans attendre la notification. */
    public function topupReturn(Request $request, \App\Services\Payments\TopupService $topup) {
        $tx = \App\Models\PaymentTransaction::where('reference', (string) $request->query('reference'))
            ->where('user_id', Auth::id())->firstOrFail();

        try {
            $tx = $topup->settle($tx);
        } catch (\Throwable $e) {
            report($e);
            return redirect()->route('wallet.index')->with('error', 'Nous vérifions votre paiement. Votre solde sera mis à jour dès confirmation.');
        }

        return match ($tx->status) {
            'succeeded' => redirect()->route('wallet.index')->with('success', 'Recharge confirmée : '.number_format((float) $tx->amount, 0, ',', ' ').' XOF ajoutés.'),
            'failed'    => redirect()->route('wallet.index')->with('error', 'Le paiement a échoué ou a été annulé. Aucun montant n\'a été débité.'),
            default     => redirect()->route('wallet.index')->with('success', 'Paiement en cours de confirmation. Votre solde sera mis à jour dans quelques instants.'),
        };
    }

    /** Demande de retrait vers un moyen de paiement enregistré (validée ensuite par un administrateur). */
    public function withdraw(Request $request, \App\Services\WithdrawalService $withdrawals) {
        $data = $request->validate([
            'amount'            => 'required|numeric|min:'.config('monetization.withdrawal.min'),
            'payment_method_id' => 'required|integer',
            'pin'               => 'required|string',
        ]);
        $user   = Auth::user();
        $wallet = $user->wallet;
        abort_unless($wallet && $wallet->pin_hash, 422, 'Définissez d\'abord votre code PIN.');
        abort_unless($wallet->checkPin($data['pin']), 400, 'PIN incorrect.');

        $method = $user->paymentMethods()->findOrFail($data['payment_method_id']);
        $retrait = $withdrawals->request($user, (float) $data['amount'], $method);

        return response()->json(['reference' => $retrait->reference, 'net_amount' => $retrait->net_amount, 'balance' => $wallet->fresh()->balance], 201);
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
