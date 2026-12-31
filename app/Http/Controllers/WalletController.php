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
        $wallet = Wallet::forUser($user);
        $transactions = $wallet->transactions()->latest()->paginate(20);
        $withdrawals  = $user->withdrawalRequests()->latest()->limit(10)->get();
        $methods      = $user->paymentMethods()->whereIn('type', ['mobile_money', 'bank', 'paypal'])->get();
        $topupProviders = app(\App\Services\Payments\TopupService::class)->providersFor($user);
        $topupDisponible = $topupProviders !== [];
        $suiviDotation = app(\App\Services\Dotation::class)->etat($user);
        return view('wallet.index', compact('wallet','transactions','withdrawals','methods','topupDisponible','topupProviders','suiviDotation'));
    }

    /** « Ma dotation » : son montant, ce qu'elle permet, et uniquement les mouvements qui la concernent. */
    public function dotation(\App\Services\Dotation $service)
    {
        $user = Auth::user();
        $suiviDotation = $service->etat($user);
        $mouvements = Wallet::forUser($user)->transactions()->where('dotation_amount', '>', 0)->latest('id')->paginate(20);

        return view('wallet.dotation', compact('suiviDotation', 'mouvements'));
    }

    /**
     * Recharge : le membre est envoyé sur la page de paiement du prestataire activé en administration (FedaPay, CinetPay, PayDunya,
     * KKiaPay : Mobile Money, carte).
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
            'provider' => ['nullable', 'string', 'max:20'],
            'amount' => ['required', 'integer', 'min:'.config('monetization.topup.min'), 'max:'.config('monetization.topup.max'),
                         fn ($attr, $v, $fail) => $v % config('monetization.topup.step') === 0 ?: $fail('Le montant doit être un multiple de '.config('monetization.topup.step').' XOF.')],
        ]);

        try {
            $tx = $topup->start(Auth::user(), (float) $data['amount'], $data['provider'] ?? null);
        } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e) {
            throw $e;   // refus clair (moyen indisponible…) : on le laisse remonter tel quel
        } catch (\Throwable $e) {
            report($e);
            return response()->json(['message' => 'Le service de paiement est momentanément indisponible. Réessayez dans quelques minutes.'], 502);
        }

        return response()->json(['payment_url' => $tx->payment_url, 'reference' => $tx->reference], 201);
    }

    /** Retour du client après la page de paiement : on vérifie auprès du prestataire sans attendre la notification. */
    public function topupReturn(Request $request, \App\Services\Payments\TopupService $topup) {
        // Retour du prestataire : une référence absente ou inconnue ne doit jamais montrer une page d'erreur
        // à quelqu'un qui vient de payer. On renvoie au portefeuille avec un message clair.
        $tx = \App\Models\PaymentTransaction::where('reference', (string) $request->query('reference'))
            ->where('user_id', Auth::id())->first();
        if (! $tx) {
            return redirect()->route('wallet.index')
                ->with('error', 'Nous vérifions votre paiement. Si le montant a été prélevé, votre solde sera mis à jour dès confirmation.');
        }

        try {
            // KKiaPay : le navigateur revient avec l'identifiant de transaction (recontrôlé chez KKiaPay, lié à notre référence)
            $tx = $topup->settle($tx, $request->query('transaction_id') ? (string) $request->query('transaction_id') : null);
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

    /** Page KKiaPay : affiche le widget de paiement (clé publique) pour une recharge du membre connecté. */
    public function topupPay(string $reference, \App\Services\Payments\PaymentRouter $router) {
        $tx = \App\Models\PaymentTransaction::where('reference', $reference)->where('user_id', Auth::id())
            ->where('provider', 'kkiapay')->where('status', 'pending')->firstOrFail();
        $gateway = $router->topupGatewayConfigured('kkiapay');
        abort_unless($gateway, 503, 'KKiaPay n\'est plus configuré.');

        return view('wallet.kkiapay', ['cfg' => $gateway->widgetConfig($tx, Auth::user(), route('wallet.topup.return', ['reference' => $tx->reference])), 'tx' => $tx]);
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
        abort_unless($wallet, 422, 'Définissez d\'abord votre code PIN.');
        $wallet->verifyPin($data['pin']);

        $method = $user->paymentMethods()->findOrFail($data['payment_method_id']);
        $retrait = $withdrawals->request($user, (float) $data['amount'], $method);

        return response()->json(['reference' => $retrait->reference, 'net_amount' => $retrait->net_amount, 'balance' => $wallet->fresh()->balance], 201);
    }

    /** Envoi d'argent à un autre membre (e-mail, téléphone ou @pseudo), protégé par le PIN. */
    public function send(Request $request) {
        $cfg = config('monetization.transfer');
        $data = $request->validate([
            'receiver_identifier' => 'required|string|max:190',
            'amount'              => ['required', 'integer', 'min:'.$cfg['min'], 'max:'.$cfg['max']],
            'pin'                 => 'required|string',
        ], [
            'amount.integer' => 'Le montant doit être un nombre entier de XOF.',
            'amount.min'     => 'Le montant minimum est de '.number_format($cfg['min'], 0, ',', ' ').' XOF.',
            'amount.max'     => 'Le montant maximum par envoi est de '.number_format($cfg['max'], 0, ',', ' ').' XOF.',
        ]);
        $sender = Auth::user();
        $wallet = $sender->wallet;
        abort_unless($wallet, 422, 'Définissez d\'abord votre code PIN.');
        abort_unless($wallet->is_active, 422, 'Votre portefeuille n\'est pas actif.');
        $wallet->verifyPin($data['pin']);

        $id = trim($data['receiver_identifier']);
        $receiver = User::where('is_active', true)->where('is_banned', false)->where(function ($q) use ($id) {
            $q->where('email', mb_strtolower($id))->orWhereIn('phone', \App\Support\Phone::candidates($id) ?: [$id])->orWhere('username', ltrim($id, '@'));
        })->first();
        abort_unless($receiver, 422, 'Aucun membre ne correspond à ce destinataire.');
        abort_if($receiver->id === $sender->id, 422, 'Impossible de vous envoyer de l\'argent à vous-même.');
        abort_if($sender->isBlockedWith($receiver), 403, 'Vous ne pouvez pas envoyer d\'argent à ce membre.');
        $to = Wallet::forUser($receiver);
        abort_unless($to->is_active, 422, 'Le portefeuille du destinataire n\'est pas disponible.');

        $ref = 'SEND-'.Str::upper(Str::random(10));
        Wallet::transfer($wallet, $to, $data['amount'], $data['amount'],
            "Envoi à {$receiver->full_name}", "Reçu de {$sender->full_name}", $ref,
            sansDotation: app(\App\Services\Dotation::class)->bloquee($sender) > 0, dotationSuit: false);
        $receiver->notify(new \App\Notifications\MoneyReceived($sender, $data['amount']));
        return response()->json(['success'=>true,'balance'=>$wallet->fresh()->balance,'reference'=>$ref,'receiver'=>$receiver->full_name]);
    }

    /**
     * Définit le PIN (premier réglage) ou le change : un PIN existant ne se remplace qu'avec le mot de passe du compte,
     * sinon une session volée suffirait à reprendre la main sur l'argent.
     */
    public function setPin(Request $request) {
        $data = $request->validate(['pin' => 'required|digits:4|confirmed', 'password' => 'nullable|string'],
            ['pin.digits' => 'Le PIN doit comporter exactement 4 chiffres.', 'pin.confirmed' => 'Les deux saisies du PIN ne correspondent pas.']);
        $user   = Auth::user();
        $wallet = Wallet::forUser($user);

        if ($wallet->pin_hash) {
            abort_if($user->password === null, 422, 'Définissez d\'abord un mot de passe (Réglages, onglet Sécurité) pour changer votre PIN.');
            abort_unless(filled($data['password'] ?? null) && \Illuminate\Support\Facades\Hash::check($data['password'], $user->password), 422, 'Mot de passe du compte incorrect.');
        }

        $wallet->update(['pin_hash' => bcrypt($data['pin']), 'pin_attempts' => 0, 'pin_locked_until' => null]);
        return response()->json(['success' => true]);
    }
}
