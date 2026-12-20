<?php
namespace App\Http\Middleware;

use App\Models\Setting;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Applique les réglages d'administration qui n'étaient jusqu'ici que des cases à cocher sans effet :
 *  - maintenance_mode          : seuls les comptes d'équipe (admin / modérateur) passent ;
 *  - allow_register            : ferme les pages d'inscription ;
 *  - require_email_verification: un compte non vérifié ne voit que la page de vérification ;
 *  - *_enabled                 : coupe un module entier (marketplace, emplois, lives, stories, reels, pub, portefeuille, créateur, watch, rooms).
 */
class EnforceSiteSettings
{
    /** Préfixe de nom de route → réglage qui l'active. */
    public const FEATURES = [
        'marketplace.' => 'marketplace_enabled',
        'jobs.'        => 'jobs_enabled',
        'lives.'       => 'lives_enabled',
        'stories.'     => 'stories_enabled',
        'highlights.'  => 'stories_enabled',
        'reels.'       => 'reels_enabled',
        'watch.'       => 'watch_enabled',
        'rooms.'       => 'rooms_enabled',
        'ads.'         => 'ads_enabled',
        'wallet.'      => 'wallet_enabled',
        'tips.'        => 'wallet_enabled',
        'stars.'       => 'wallet_enabled',
        'payment-methods.' => 'wallet_enabled',
        'creator.'     => 'creator_program_enabled',
        'games.'       => 'games_enabled',
    ];

    /** Routes qui restent ouvertes en maintenance (connexion de l'équipe, retours de paiement, recours, santé). */
    private const OPEN_DURING_MAINTENANCE = ['auth.', 'verification.', 'appeals.', 'webhooks.', 'wallet.topup.return', 'terms', 'privacy', 'community-standards'];

    /** Routes accessibles à un compte dont l'e-mail n'est pas confirmé. */
    private const OPEN_UNVERIFIED = ['auth.', 'verification.', 'appeals.', 'webhooks.', 'settings.email', 'terms', 'privacy', 'community-standards', 'notifications.'];

    public function handle(Request $request, Closure $next): Response
    {
        $route = $request->route();
        if (! $route) return $next($request);
        $name = (string) $route->getName();
        $user = $request->user();

        if (Setting::enabled('maintenance_mode', false)
            && ! $this->matches($name, self::OPEN_DURING_MAINTENANCE)
            && ! ($user && $user->hasAnyRole(['super-admin', 'admin', 'moderator']))
            && ! $request->is('up')) {
            return $this->refuse($request, 503, 'Maintenance en cours', Setting::get('maintenance_message') ?: 'Attasa Book est momentanément en maintenance. Nous revenons très vite.');
        }

        if (in_array($name, ['auth.register', 'auth.register.post'], true) && ! Setting::enabled('allow_register', true)) {
            return $this->refuse($request, 403, 'Inscriptions fermées', 'Les inscriptions sont fermées pour le moment.');
        }

        foreach (self::FEATURES as $prefix => $flag) {
            if (str_starts_with($name, $prefix) && $name !== 'wallet.topup.return' && ! Setting::enabled($flag, true)) {
                return $this->refuse($request, 403, 'Fonctionnalité indisponible', 'Cette fonctionnalité est désactivée pour le moment.');
            }
        }

        if ($user && $user->email && ! $user->hasVerifiedEmail()
            && ! $this->matches($name, self::OPEN_UNVERIFIED)
            && Setting::enabled('require_email_verification', false)) {
            if ($request->expectsJson()) {
                return response()->json(['message' => 'Confirmez votre adresse e-mail pour continuer.', 'verification_required' => true], 403);
            }
            return redirect()->route('verification.notice');
        }

        return $next($request);
    }

    /** Le module portant ce nom de route (ex. « marketplace.* ») est-il activé ? Sert à masquer les liens de navigation. */
    public static function routeEnabled(string $routeName): bool
    {
        $routeName = str_replace('.*', '.', $routeName);
        foreach (self::FEATURES as $prefix => $flag) {
            if (str_starts_with($routeName, $prefix)) return Setting::enabled($flag, true);
        }
        return true;
    }

    private function matches(string $name, array $prefixes): bool
    {
        foreach ($prefixes as $p) {
            if ($name === $p || (str_ends_with($p, '.') && str_starts_with($name, $p))) return true;
        }
        return false;
    }

    private function refuse(Request $request, int $status, string $title, string $message): Response
    {
        if ($request->expectsJson()) return response()->json(['message' => $message], $status);
        return response()->view('errors.unavailable', ['code' => $status, 'title' => $title, 'message' => $message], $status);
    }
}
