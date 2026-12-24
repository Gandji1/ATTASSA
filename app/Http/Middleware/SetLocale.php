<?php
namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Auth;

class SetLocale
{
    /** Langues réellement traduites (lang/fr, lang/en). On n'en propose pas d'autres tant que les fichiers n'existent pas. */
    private array $supported = ['fr', 'en'];

    public function handle(Request $request, Closure $next)
    {
        $locale = null;

        if (Auth::check()) {
            $locale = Auth::user()->language;
        }

        if (!$locale && $request->hasCookie('locale')) {
            $locale = $request->cookie('locale');
        }

        if (!$locale) {
            $locale = $request->getPreferredLanguage($this->supported) ?? config('app.locale', 'fr');
        }

        if (!in_array($locale, $this->supported)) {
            $locale = config('app.locale', 'fr');
        }

        App::setLocale($locale);
        return $next($request);
    }
}
