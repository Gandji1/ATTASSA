<?php
namespace App\Http\Controllers;

use App\Models\Page;
use App\Models\PageSubscription;
use App\Services\PageSubscriptionService;
use Illuminate\Support\Facades\Auth;

class PageSubscriptionController extends Controller
{
    public function __construct(private PageSubscriptionService $service) {}

    public function subscribe(Page $page)
    {
        $this->authorize('view', $page);
        $user = Auth::user();
        abort_unless($page->hasPaidSubscription(), 422, 'Cette page n\'a pas d\'abonnement payant.');
        abort_if($page->userRole($user->id) !== null, 422, 'Vous faites partie de l\'équipe de cette page.');
        abort_if($page->owner && $user->isBlockedWith($page->owner), 403);

        $sub = $this->service->subscribe($page, $user);
        return response()->json(['subscribed' => true, 'expires_at' => $sub->expires_at, 'auto_renew' => $sub->auto_renew]);
    }

    /** Arrête le renouvellement : l'accès reste ouvert jusqu'à l'échéance déjà payée. */
    public function cancel(Page $page)
    {
        $sub = PageSubscription::where('page_id', $page->id)->where('user_id', Auth::id())->where('status', 'active')->first();
        abort_unless($sub, 404, 'Aucun abonnement actif.');
        $sub->update(['auto_renew' => false, 'cancelled_at' => now()]);
        return response()->json(['cancelled' => true, 'access_until' => $sub->expires_at]);
    }

    public function resume(Page $page)
    {
        $sub = PageSubscription::where('page_id', $page->id)->where('user_id', Auth::id())->where('status', 'active')->where('expires_at', '>', now())->first();
        abort_unless($sub, 404, 'Aucun abonnement actif.');
        abort_unless($page->hasPaidSubscription() && ! $page->is_banned, 422, 'Cet abonnement n\'est plus proposé.');
        $sub->update(['auto_renew' => true, 'cancelled_at' => null]);
        return response()->json(['resumed' => true]);
    }
}
