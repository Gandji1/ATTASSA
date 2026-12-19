<?php

namespace App\Http\Controllers;

use App\Models\CookieConsent;
use Illuminate\Http\Request;

/** Enregistrement du choix de cookies (bandeau) et page de politique. */
class CookieConsentController extends Controller
{
    public function policy()
    {
        return view('legal.cookies');
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'ads'     => 'required|boolean',
            'visitor' => ['required', 'regex:/^[A-Za-z0-9_-]{16,64}$/'],
        ]);
        $ads = $request->boolean('ads');

        CookieConsent::create([
            'user_id'        => $request->user()?->id,
            'visitor_id'     => $data['visitor'],
            'policy_version' => CookieConsent::POLICY_VERSION,
            'ads'            => $ads,
            'ip_hash'        => hash('sha256', $request->ip().'|'.config('app.key')),   // jamais l'adresse en clair
            'user_agent'     => mb_substr((string) $request->userAgent(), 0, 255),
        ]);
        if ($user = $request->user()) $user->forceFill(['ad_personalization' => $ads])->save();

        return response()->json(['success' => true, 'ads' => $ads]);
    }
}
