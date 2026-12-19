<?php
namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class EnsureUserNotBanned
{
    public function handle(Request $request, Closure $next)
    {
        if (Auth::check()) {
            $user = Auth::user();
            if ($user->is_banned) {
                if ($user->banned_until && $user->banned_until->isPast()) {
                    $user->update(['is_banned' => false, 'ban_reason' => null, 'banned_until' => null]);
                } else {
                    $msg = $user->banned_until
                        ? "Compte suspendu jusqu'au {$user->banned_until->format('d/m/Y H:i')}."
                        : 'Compte suspendu définitivement.';
                    Auth::logout();
                    return $request->expectsJson()
                        ? response()->json(['message' => $msg], 403)
                        : redirect()->route('auth.login')->withErrors(['login' => $msg])->with('banned_appeal', true);
                }
            }
        }
        return $next($request);
    }
}
