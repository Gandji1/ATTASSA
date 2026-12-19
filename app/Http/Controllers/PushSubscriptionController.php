<?php

namespace App\Http\Controllers;

use App\Models\PushSubscription;
use App\Services\PushService;
use Illuminate\Http\Request;

/** Abonnement d'un navigateur aux notifications push. */
class PushSubscriptionController extends Controller
{
    public function store(Request $request)
    {
        abort_unless(PushService::configured(), 404, 'Les notifications push ne sont pas activées sur ce site.');
        $data = $request->validate([
            'endpoint'    => ['required', 'url:https', 'max:2000'],
            'keys.p256dh' => ['required', 'string', 'max:255'],
            'keys.auth'   => ['required', 'string', 'max:255'],
        ]);
        // Un même navigateur peut changer de compte : l'adresse d'abonnement appartient toujours au dernier connecté
        PushSubscription::updateOrCreate(
            ['endpoint_hash' => PushSubscription::hashOf($data['endpoint'])],
            ['user_id' => $request->user()->id, 'endpoint' => $data['endpoint'], 'p256dh' => $data['keys']['p256dh'], 'auth' => $data['keys']['auth'],
             'user_agent' => mb_substr((string) $request->userAgent(), 0, 255)],
        );
        return response()->json(['success' => true, 'devices' => $request->user()->pushSubscriptions()->count()], 201);
    }

    public function destroy(Request $request)
    {
        $data = $request->validate(['endpoint' => ['required', 'url', 'max:2000']]);
        $request->user()->pushSubscriptions()->where('endpoint_hash', PushSubscription::hashOf($data['endpoint']))->delete();
        return response()->json(['success' => true]);
    }
}
