<?php
namespace App\Http\Controllers\Admin;
use App\Http\Controllers\Controller;
use App\Models\WalletTransaction;
use App\Models\AdCampaign;
use App\Models\Wallet;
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

        $recent_transactions = WalletTransaction::with('wallet.user')
            ->latest()
            ->paginate(30);

        return view('admin.finance.index', compact('stats','recent_transactions'));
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
