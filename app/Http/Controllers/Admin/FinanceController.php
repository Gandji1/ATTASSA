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
    public function index(Request $request)
    {
        $today = today(); $month = now()->startOfMonth();
        $topups = fn ($from = null) => (float) PaymentTransaction::where('status', 'succeeded')->when($from, fn ($q) => $q->where('created_at', '>=', $from))->sum('amount');
        $stats = [
            'topups_today' => $topups($today), 'topups_month' => $topups($month),
            'active_wallets'      => Wallet::where('balance','>',0)->count(),
            'total_balance_held'  => round((float) Wallet::sum('balance') - (float) Wallet::sum('dotation_balance'), 2),
            'dotation_held'       => (float) Wallet::sum('dotation_balance'),
            'withdrawn_month'     => (float) WithdrawalRequest::where('status', 'paid')->where('reviewed_at', '>=', $month)->sum('net_amount'),
        ];
        $integrity = $this->integrity();

        // Commissions réellement gardées par la plateforme (registre alimenté à chaque paiement entre membres)
        $stats['commission_today'] = (float) PlatformRevenue::where('created_at', '>=', today())->sum('commission');
        $stats['commission_month'] = (float) PlatformRevenue::where('created_at', '>=', now()->startOfMonth())->sum('commission');
        $stats['commission_total'] = (float) PlatformRevenue::sum('commission');
        $stats['gifts_month']      = (float) LiveBadge::where('created_at', '>=', now()->startOfMonth())->sum('amount');
        $commissions_by_source = PlatformRevenue::selectRaw('source, COUNT(*) as n, SUM(gross) as gross, SUM(payee_amount) as payee, SUM(commission) as commission')
            ->where('created_at', '>=', now()->startOfMonth())->groupBy('source')->orderByDesc('commission')->get();

        $recent_transactions = $this->transactionsQuery($request)->paginate(30)->withQueryString();

        $pending_withdrawals = WithdrawalRequest::with('user', 'paymentMethod')->whereIn('status', ['pending', 'processing'])->oldest()->get();
        $payout_auto = app(WithdrawalService::class)->autoEnabled();
        // Gains d'abonnés demandés par les créateurs : rien n'est crédité sans validation
        $follower_requests = \App\Models\FollowerPayoutRequest::with('user')->where('status', 'pending')->oldest()->get();
        $follower_now = $follower_requests->mapWithKeys(fn ($d) => [$d->id => $d->user
            ? app(\App\Services\CreatorEarningsService::class)->followerProgress($d->user_id, $d->user->followers()->count()) : null]);
        $processed_withdrawals = WithdrawalRequest::with('user', 'reviewer')->whereNotIn('status', ['pending', 'processing'])->latest('reviewed_at')->limit(15)->get();
        $recent_payments = PaymentTransaction::with('user')->latest()->limit(15)->get();

        $stats['topups_total']    = (float) PaymentTransaction::where('status', 'succeeded')->sum('amount');
        $stats['withdrawn_total'] = (float) WithdrawalRequest::where('status', 'paid')->sum('net_amount');
        $stats['pending_withdrawals_total'] = (float) WithdrawalRequest::whereIn('status', ['pending', 'processing'])->sum('net_amount');
        $stats['marketplace_escrow'] = (float) \App\Models\MarketplaceOrder::whereIn('status', \App\Models\MarketplaceOrder::HELD)->sum('amount');

        // Boosts et publicités : ce que la plateforme a encaissé, ce qui est encore retenu, ce qui a été rendu
        $boostsVivants = \App\Models\PostBoost::whereIn('status', \App\Models\PostBoost::LIVE);
        $campsVivantes = \App\Models\AdCampaign::whereIn('status', ['active', 'paused', 'pending_review']);
        $pub = fn ($from = null) => (float) PlatformRevenue::whereIn('source', ['boost_publication', 'publicite'])
            ->when($from, fn ($q) => $q->where('created_at', '>=', $from))->sum('commission');
        $stats['ads_today']   = $pub($today);
        $stats['ads_month']   = $pub($month);
        $stats['ads_total']   = $pub();
        // Dépensé mais pas encore inscrit (la tâche planifiée l'inscrit au fil de l'eau)
        $stats['ads_running'] = round(
            (float) (clone $boostsVivants)->sum('spent') - (float) (clone $boostsVivants)->sum('revenue_booked')
            + (float) (clone $campsVivantes)->sum('total_spent') - (float) (clone $campsVivantes)->sum('revenue_booked'), 2);
        // Budgets retenus sur les portefeuilles, pas encore consommés : rendus si le boost s'arrête
        // (GREATEST par ligne : un boost qui a dépassé son budget ne vient pas diminuer le total des autres)
        $stats['ads_held'] = round(
            (float) (clone $boostsVivants)->selectRaw('COALESCE(SUM(GREATEST(budget_held - spent, 0)), 0) as t')->value('t')
            + (float) (clone $campsVivantes)->selectRaw('COALESCE(SUM(GREATEST(budget_held - total_spent, 0)), 0) as t')->value('t'), 2);
        $stats['ads_refunded_month'] = (float) \App\Models\WalletTransaction::where('reference', 'like', 'ADREFUND-%')
            ->where('created_at', '>=', $month)->sum('amount');
        // Même ensemble que la somme ci-dessus, pour que la phrase reste juste
        $stats['ads_en_cours'] = (int) (clone $boostsVivants)->count() + (int) (clone $campsVivantes)->count();
        $rates = \App\Services\FinanceRates::current();

        return view('admin.finance.index', compact('follower_requests', 'follower_now', 'integrity', 'payout_auto', 'rates', 'stats','commissions_by_source','recent_transactions','pending_withdrawals','processed_withdrawals','recent_payments'));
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
        abort_unless($service->autoEnabled(), 422, 'L\'envoi automatique n\'est pas actif : activez un prestataire qui envoie de l\'argent (page Passerelles de paiement) et le réglage « envoi automatique ».');
        abort_unless(app(\App\Services\Payments\PaymentRouter::class)->payoutCandidates($withdrawal) !== [], 422, 'Ce retrait ne peut pas partir automatiquement : envoyez-le à la main.');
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

    public function approveFollowerPayout(Request $request, \App\Models\FollowerPayoutRequest $demande, \App\Services\FollowerPayoutService $service)
    {
        $d = $service->approve($demande, $request->user());
        $d->user->notify(new \App\Notifications\FollowerPayoutProcessed($d));
        \App\Support\Audit::log('follower_payout_approved', $d, ['amount' => (float) $d->amount, 'followers' => $d->followers]);
        return $request->expectsJson() ? response()->json(['status' => $d->status]) : back()->with('success', 'Gains validés et ajoutés au portefeuille du membre.');
    }

    public function rejectFollowerPayout(Request $request, \App\Models\FollowerPayoutRequest $demande, \App\Services\FollowerPayoutService $service)
    {
        $data = $request->validate(['reason' => 'required|string|max:500']);
        $d = $service->reject($demande, $request->user(), $data['reason']);
        $d->user->notify(new \App\Notifications\FollowerPayoutProcessed($d));
        \App\Support\Audit::log('follower_payout_rejected', $d, ['amount' => (float) $d->amount, 'reason' => $data['reason']]);
        return $request->expectsJson() ? response()->json(['status' => $d->status]) : back()->with('success', 'Demande refusée : rien n\'a été versé.');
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

    /** Transactions des portefeuilles, filtrées : type, membre (nom, e-mail, @identifiant) ou texte (description, référence), période. */
    private function transactionsQuery(Request $request)
    {
        return WalletTransaction::with('wallet.user')
            ->when(in_array($request->type, ['credit', 'debit'], true), fn ($q) => $q->where('type', $request->type))
            ->when($request->filled('q'), function ($q) use ($request) {
                $t = trim((string) $request->q);
                $q->where(fn ($w) => $w->whereLike('description', "%$t%")->orWhere('reference', $t)
                    ->orWhereIn('wallet_id', Wallet::query()->select('id')->whereIn('user_id', User::query()->select('id')
                        ->where(fn ($u) => $u->whereLike('first_name', "%$t%")->orWhereLike('last_name', "%$t%")->orWhereLike('username', "%$t%")->orWhereLike('email', "%$t%")))));
            })
            ->when($request->filled('from'), fn ($q) => $q->whereDate('created_at', '>=', $request->from))
            ->when($request->filled('to'), fn ($q) => $q->whereDate('created_at', '<=', $request->to))
            ->latest('id');
    }

    /** Export CSV des transactions filtrées (5 000 lignes au plus) ; journalisé. */
    public function transactions(Request $request)
    {
        $rows = $this->transactionsQuery($request)->limit(5000)->get();
        \App\Support\Audit::log('finance_export', null, ['lignes' => $rows->count()]);
        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Date', 'Membre', 'Type', 'Montant', 'Dont dotation', 'Devise', 'Solde après (argent + dotation)', 'Description', 'Référence'], ';');
            $cell = fn ($v) => preg_match('/^[=+\-@\t\r]/', (string) $v) ? "'".$v : $v;
            foreach ($rows as $t) {
                fputcsv($out, [$t->created_at->format('Y-m-d H:i:s'), $cell($t->wallet?->user?->full_name ?? ''), $t->type === 'credit' ? 'Crédit' : 'Débit',
                    ($t->type === 'credit' ? '' : '-').$t->amount, $t->dotation_amount, $t->currency, $t->balance_after, $cell($t->description), $t->reference], ';');
            }
            fclose($out);
        }, 'transactions-'.now()->format('Ymd-His').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * Contrôle de cohérence : la somme des soldes doit être égale aux crédits moins les débits enregistrés.
     * Un écart signale une opération qui n'a pas laissé de trace (à investiguer avant tout versement).
     */
    private function integrity(): array
    {
        $credits = (float) WalletTransaction::where('type', 'credit')->where('status', 'completed')->sum('amount');
        $debits = (float) WalletTransaction::where('type', 'debit')->where('status', 'completed')->sum('amount');
        $held = (float) Wallet::sum('balance');
        $gap = round($held - ($credits - $debits), 2);
        $wallets = [];
        if (abs($gap) >= 0.01) {
            $sums = WalletTransaction::selectRaw("wallet_id, SUM(CASE WHEN type = 'credit' THEN amount ELSE -amount END) as net")->where('status', 'completed')->groupBy('wallet_id');
            $wallets = Wallet::with('user:id,first_name,last_name,username')
                ->leftJoinSub($sums, 'tx', 'tx.wallet_id', '=', 'wallets.id')
                ->selectRaw('wallets.*, COALESCE(tx.net, 0) as net, wallets.balance - COALESCE(tx.net, 0) as gap')
                ->whereRaw('ABS(wallets.balance - COALESCE(tx.net, 0)) >= 0.01')->orderByRaw('ABS(wallets.balance - COALESCE(tx.net, 0)) DESC')->limit(10)->get();
        }
        return ['credits' => $credits, 'debits' => $debits, 'held' => $held, 'gap' => $gap, 'ok' => abs($gap) < 0.01, 'wallets' => $wallets];
    }
}
