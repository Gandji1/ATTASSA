<?php
namespace App\Http\Controllers\Admin;
use App\Http\Controllers\Controller;
use App\Models\WalletTransaction;
use App\Models\User;
use App\Models\PlatformRevenue;
use App\Models\LiveBadge;
use App\Models\AdCampaign;
use App\Models\Wallet;
use App\Models\PaymentTransaction;
use App\Models\WithdrawalRequest;
use App\Services\WithdrawalService;
use Illuminate\Http\Request;

class FinanceController extends Controller
{
    public function index()
    {
        $stats = [
            'total_transactions'  => WalletTransaction::count(),
            'revenue_today'       => WalletTransaction::where('type','credit')->whereDate('created_at',today())->sum('amount'),
            'revenue_month'       => WalletTransaction::where('type','credit')->whereMonth('created_at',now()->month)->sum('amount'),
            'revenue_total'       => WalletTransaction::where('type','credit')->sum('amount'),
            'ad_revenue_month'    => AdCampaign::whereMonth('created_at',now()->month)->sum('total_budget'),
            'active_wallets'      => Wallet::where('balance','>',0)->count(),
            'total_balance_held'  => Wallet::sum('balance'),
        ];

        // Commissions réellement gardées par la plateforme (registre alimenté à chaque paiement entre membres)
        $stats['commission_today'] = (float) PlatformRevenue::where('created_at', '>=', today())->sum('commission');
        $stats['commission_month'] = (float) PlatformRevenue::where('created_at', '>=', now()->startOfMonth())->sum('commission');
        $stats['commission_total'] = (float) PlatformRevenue::sum('commission');
        $stats['gifts_month']      = (float) LiveBadge::where('created_at', '>=', now()->startOfMonth())->sum('amount');
        $commissions_by_source = PlatformRevenue::selectRaw('source, COUNT(*) as n, SUM(gross) as gross, SUM(payee_amount) as payee, SUM(commission) as commission')
            ->where('created_at', '>=', now()->startOfMonth())->groupBy('source')->orderByDesc('commission')->get();

        $recent_transactions = WalletTransaction::with('wallet.user')
            ->latest()
            ->paginate(30);

        $pending_withdrawals = WithdrawalRequest::with('user', 'paymentMethod')->whereIn('status', ['pending', 'processing'])->oldest()->get();
        $payout_auto = app(WithdrawalService::class)->autoEnabled();
        $processed_withdrawals = WithdrawalRequest::with('user', 'reviewer')->where('status', '!=', 'pending')->latest('reviewed_at')->limit(15)->get();
        $recent_payments = PaymentTransaction::with('user')->latest()->limit(15)->get();

        $stats['topups_total']    = (float) PaymentTransaction::where('status', 'succeeded')->sum('amount');
        $stats['withdrawn_total'] = (float) WithdrawalRequest::where('status', 'paid')->sum('net_amount');
        $stats['pending_withdrawals_total'] = (float) WithdrawalRequest::whereIn('status', ['pending', 'processing'])->sum('net_amount');
        $stats['marketplace_escrow'] = (float) \App\Models\MarketplaceOrder::whereIn('status', \App\Models\MarketplaceOrder::HELD)->sum('amount');
        $rates = \App\Services\FinanceRates::current();

        return view('admin.finance.index', compact('payout_auto', 'rates', 'stats','commissions_by_source','recent_transactions','pending_withdrawals','processed_withdrawals','recent_payments'));
    }

    /** Le retrait a été envoyé au membre (Mobile Money, virement...) : on le marque payé. */
    public function payWithdrawal(Request $request, WithdrawalRequest $withdrawal, WithdrawalService $service)
    {
        $data = $request->validate(['payout_reference' => 'nullable|string|max:100']);
        $paid = $service->markPaid($withdrawal, $request->user(), $data['payout_reference'] ?? null);
        $paid->user->notify(new \App\Notifications\WithdrawalProcessed($paid));
        \App\Support\Audit::log('withdrawal_paid', $paid, ['amount' => $paid->amount, 'reference' => $data['payout_reference'] ?? null]);
        return $request->expectsJson() ? response()->json(['status' => $paid->status]) : back()->with('success', 'Retrait marqué comme payé.');
    }

    /** Relance l'envoi automatique d'un retrait resté « à traiter » (après réapprovisionnement du solde de transfert, par exemple). */
    public function retryWithdrawal(Request $request, WithdrawalRequest $withdrawal, WithdrawalService $service)
    {
        abort_unless($withdrawal->status === 'pending', 409, 'Cette demande a déjà été traitée.');
        abort_unless($service->autoEnabled(), 422, 'L\'envoi automatique n\'est pas configuré (mot de passe du service de transfert CinetPay manquant).');
        abort_unless(app(\App\Services\Payments\CinetPayTransferGateway::class)->supports($withdrawal), 422, 'Ce retrait ne peut pas partir automatiquement : envoyez-le à la main.');
        \App\Jobs\SendWithdrawalPayout::dispatchSync($withdrawal->id);
        $withdrawal->refresh();
        \App\Support\Audit::log('withdrawal_retry', $withdrawal, ['status' => $withdrawal->status]);

        return back()->with($withdrawal->status === 'pending' ? 'error' : 'success',
            $withdrawal->status === 'pending' ? 'Envoi automatique impossible : '.($withdrawal->payout_error ?: 'raison inconnue') : 'Retrait envoyé à l\'opérateur, suivi en cours.');
    }

    /** Refus motivé : le membre est remboursé intégralement. */
    public function rejectWithdrawal(Request $request, WithdrawalRequest $withdrawal, WithdrawalService $service)
    {
        $data = $request->validate(['reason' => 'required|string|max:500']);
        $rejected = $service->reject($withdrawal, $request->user(), $data['reason']);
        $rejected->user->notify(new \App\Notifications\WithdrawalProcessed($rejected));
        \App\Support\Audit::log('withdrawal_rejected', $rejected, ['amount' => $rejected->amount, 'reason' => $data['reason']]);
        return $request->expectsJson() ? response()->json(['status' => $rejected->status]) : back()->with('success', 'Retrait refusé et membre remboursé.');
    }

    /**
     * Crédits offerts par Attasa (promotion, geste commercial, test des cadeaux) : le portefeuille du membre est crédité,
     * l'opération est inscrite au registre de la plateforme comme une DÉPENSE (commission négative) et au journal d'audit,
     * de sorte que les comptes restent justes.
     */
    public function grantCredit(Request $request)
    {
        $data = $request->validate([
            'member' => 'required|string|max:120',
            'amount' => 'required|integer|min:10|max:100000',
            'reason' => 'required|string|max:200',
        ]);
        $q = trim($data['member']);
        $digits = preg_replace('/\D+/', '', $q);
        $user = User::query()->where('email', $q)->orWhere('username', ltrim($q, '@'))
            ->when(ctype_digit($q), fn ($w) => $w->orWhere('id', (int) $q))
            ->when(strlen($digits) >= 8, fn ($w) => $w->orWhereRaw("REPLACE(REPLACE(REPLACE(phone, ' ', ''), '+', ''), '-', '') = ?", [$digits]))
            ->first();
        if (! $user) return back()->withErrors(['member' => 'Aucun membre ne correspond (e-mail, @identifiant, téléphone ou numéro).'])->withInput();

        $ref = 'GRANT-'.\Illuminate\Support\Str::upper(\Illuminate\Support\Str::random(8));
        \Illuminate\Support\Facades\DB::transaction(function () use ($user, $data, $ref, $request) {
            Wallet::forUser($user)->credit((float) $data['amount'], 'Crédit offert par Attasa : '.$data['reason'], $ref);
            PlatformRevenue::create(['source' => 'credit_offert', 'reference' => $ref, 'payer_id' => null, 'payee_id' => $user->id,
                'gross' => 0, 'payee_amount' => $data['amount'], 'commission' => -1 * (float) $data['amount']]);
            \App\Support\Audit::log('wallet_grant', $user, ['amount' => $data['amount'], 'reason' => $data['reason'], 'reference' => $ref], $request->user());
        });
        return back()->with('success', number_format((int) $data['amount'], 0, ',', ' ')." XOF offerts à {$user->full_name}.");
    }

    /** Taux de commission et règles de retrait (appliqués aussitôt, sans redéploiement). */
    public function updateRates(Request $request)
    {
        $data = $request->validate(\App\Services\FinanceRates::validationRules());
        $avant = \App\Services\FinanceRates::current();
        $values = array_map(fn ($v) => is_numeric($v) ? $v + 0 : $v, $data);
        \App\Services\FinanceRates::save($values);
        \App\Support\Audit::log('finance_rates_updated', null, ['avant' => $avant, 'apres' => $values], $request->user());
        return back()->with('success', 'Taux enregistrés : ils s\'appliquent aux prochaines opérations.');
    }

    public function transactions(Request $request)
    {
        $query = WalletTransaction::with('wallet.user');
        if ($request->filled('type')) $query->where('type',$request->type);
        if ($request->filled('from')) $query->whereDate('created_at','>=',$request->from);
        if ($request->filled('to'))   $query->whereDate('created_at','<=',$request->to);
        return response()->json($query->latest()->paginate(50));
    }
}
