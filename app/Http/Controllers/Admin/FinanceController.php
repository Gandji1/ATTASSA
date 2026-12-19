<?php
namespace App\Http\Controllers\Admin;
use App\Http\Controllers\Controller;
use App\Models\WalletTransaction;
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

        $pending_withdrawals = WithdrawalRequest::with('user', 'paymentMethod')->where('status', 'pending')->oldest()->get();
        $processed_withdrawals = WithdrawalRequest::with('user', 'reviewer')->where('status', '!=', 'pending')->latest('reviewed_at')->limit(15)->get();
        $recent_payments = PaymentTransaction::with('user')->latest()->limit(15)->get();

        return view('admin.finance.index', compact('stats','commissions_by_source','recent_transactions','pending_withdrawals','processed_withdrawals','recent_payments'));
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

    /** Refus motivé : le membre est remboursé intégralement. */
    public function rejectWithdrawal(Request $request, WithdrawalRequest $withdrawal, WithdrawalService $service)
    {
        $data = $request->validate(['reason' => 'required|string|max:500']);
        $rejected = $service->reject($withdrawal, $request->user(), $data['reason']);
        $rejected->user->notify(new \App\Notifications\WithdrawalProcessed($rejected));
        \App\Support\Audit::log('withdrawal_rejected', $rejected, ['amount' => $rejected->amount, 'reason' => $data['reason']]);
        return $request->expectsJson() ? response()->json(['status' => $rejected->status]) : back()->with('success', 'Retrait refusé et membre remboursé.');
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
