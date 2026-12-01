<?php
namespace App\Http\Controllers;

use App\Models\Page;
use App\Models\PageSubscription;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class PageSubscriptionController extends Controller
{
    public function subscribe(Request $request, Page $page)
    {
        abort_unless($page->subscription_price > 0, 400, 'Cette page n\'a pas d\'abonnement payant.');

        $user   = Auth::user();
        $wallet = $user->wallet;
        abort_if(!$wallet || $wallet->balance < $page->subscription_price, 400, 'Solde insuffisant.');

        $existing = PageSubscription::where('page_id',$page->id)->where('user_id',$user->id)
            ->where('expires_at','>'  ,now())->first();
        if ($existing) return response()->json(['subscribed' => true, 'expires_at' => $existing->expires_at]);

        $wallet->debit($page->subscription_price, "Abonnement page {$page->name}", 'SUB-'.$page->id.'-'.time());

        $sub = PageSubscription::create([
            'page_id'   => $page->id,
            'user_id'   => $user->id,
            'price'     => $page->subscription_price,
            'currency'  => 'XOF',
            'period'    => 'monthly',
            'starts_at' => now(),
            'expires_at'=> now()->addMonth(),
            'status'    => 'active',
        ]);

        return response()->json(['subscribed' => true, 'expires_at' => $sub->expires_at]);
    }

    public function cancel(Page $page)
    {
        PageSubscription::where('page_id', $page->id)->where('user_id', Auth::id())->update(['status' => 'cancelled']);
        return response()->json(['cancelled' => true]);
    }
}
