<?php
namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\MarketplaceOrder;
use App\Services\MarketplaceOrderService;
use App\Support\Audit;
use Illuminate\Http\Request;

/** Arbitrage des litiges des ventes sécurisées Marketplace. */
class MarketplaceOrderManagerController extends Controller
{
    public function index(Request $request)
    {
        $filter = in_array($request->query('status'), ['disputed', 'held', 'closed'], true) ? $request->query('status') : 'disputed';
        $q = MarketplaceOrder::with('listing', 'buyer', 'seller');
        $q = match ($filter) {
            'held'   => $q->whereIn('status', ['paid', 'delivered']),
            'closed' => $q->whereIn('status', ['released', 'refunded']),
            default  => $q->where('status', 'disputed'),
        };
        $orders = $q->oldest('id')->paginate(30)->withQueryString();
        $escrow = (float) MarketplaceOrder::whereIn('status', MarketplaceOrder::HELD)->sum('amount');
        return view('admin.marketplace.orders', compact('orders', 'filter', 'escrow'));
    }

    public function resolve(Request $request, MarketplaceOrder $order, MarketplaceOrderService $service)
    {
        $data = $request->validate(['decision' => 'required|in:release,refund', 'note' => 'required|string|min:5|max:1000']);
        $order = $service->resolve($order, $request->user(), $data['decision'], $data['note']);
        Audit::log('marketplace_dispute_'.$data['decision'], $order, ['amount' => (float) $order->amount, 'reference' => $order->reference, 'note' => $data['note']]);
        return response()->json(['status' => $order->status]);
    }
}
