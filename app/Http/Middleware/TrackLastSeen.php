<?php
namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;

class TrackLastSeen
{
    public function handle(Request $request, Closure $next)
    {
        if (Auth::check()) {
            $key = 'last_seen_'.Auth::id();
            if (!Cache::has($key)) {
                Auth::user()->update(['last_seen_at' => now()]);
                Cache::put($key, now(), now()->addMinutes(3));
            }
        }
        return $next($request);
    }
}
