<?php
namespace App\Http\Controllers;

use App\Models\MarketplaceListing;
use App\Models\MarketplaceOrder;
use App\Models\Wallet;
use App\Services\MarketplaceOrderService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** Paiement sécurisé Attasa Pay : payer, déclarer la remise, confirmer, annuler, litige. */
class MarketplaceOrderController extends Controller
{
    public function __construct(private MarketplaceOrderService $orders) {}

    /** Mes achats et mes ventes sécurisés. */
    public function index(Request $request)
    {
        $uid = Auth::id();
        $tab = $request->query('tab') === 'sales' ? 'sales' : 'purchases';
        $orders = MarketplaceOrder::with('listing.images', 'buyer', 'seller')
            ->where($tab === 'sales' ? 'seller_id' : 'buyer_id', $uid)->latest('id')->paginate(20)->withQueryString();
        $held = [
            'purchases' => (float) MarketplaceOrder::where('buyer_id', $uid)->whereIn('status', MarketplaceOrder::HELD)->sum('amount'),
            'sales'     => (float) MarketplaceOrder::where('seller_id', $uid)->whereIn('status', MarketplaceOrder::HELD)->sum('seller_amount'),
        ];
        return view('marketplace.orders', compact('orders', 'tab', 'held'));
    }

    public function pay(Request $request, MarketplaceListing $listing)
    {
        abort_unless(MarketplaceListing::visibleTo(Auth::user())->whereKey($listing->id)->exists(), 404);
        $data = $request->validate(['pin' => 'required|string']);
        Wallet::forUser(Auth::user())->verifyPin($data['pin']);
        $order = $this->orders->pay($listing, Auth::user());
        return response()->json(['order_id' => $order->id, 'url' => route('marketplace.orders', ['tab' => 'purchases'])]);
    }

    public function deliver(MarketplaceOrder $order)  { return $this->done($this->orders->markDelivered($order, Auth::user())); }
    public function confirm(MarketplaceOrder $order)  { return $this->done($this->orders->confirm($order, Auth::user())); }
    public function cancel(MarketplaceOrder $order)   { return $this->done($this->orders->cancel($order, Auth::user())); }

    public function dispute(Request $request, MarketplaceOrder $order)
    {
        $data = $request->validate(['reason' => 'required|string|min:10|max:1000']);
        return $this->done($this->orders->dispute($order, Auth::user(), $data['reason']));
    }

    public function reply(Request $request, MarketplaceOrder $order)
    {
        $data = $request->validate(['reply' => 'required|string|min:3|max:1000']);
        return $this->done($this->orders->reply($order, Auth::user(), $data['reply']));
    }

    private function done(MarketplaceOrder $o) { return response()->json(['status' => $o->status]); }
}
