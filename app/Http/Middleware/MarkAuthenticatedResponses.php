<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Signale au service worker les réponses destinées à un membre connecté (en-tête X-Attasa-Auth).
 * Le mode hors ligne ne conserve QUE ces pages-là : une page de visiteur (connexion, pages légales) n'est jamais stockée
 * comme « contenu personnel », et le service worker n'a pas à deviner l'état de la session.
 */
class MarkAuthenticatedResponses
{
    /** Pages ouvertes sans compte, qui ne contiennent que du contenu public. */
    private const PAGES_VISITEUR = ['feed.index', 'profile.show', 'visiteur.more', 'visiteur.search', 'visiteur.marketplace', 'visiteur.videos', 'hashtags.show', 'pages.index', 'pages.show', 'lives.index',
        'posts.show', 'marketplace.show', 'events.index', 'events.show', 'jobs.index', 'jobs.show', 'groups.index', 'groups.show'];

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        if ($request->user()) {
            $response->headers->set('X-Attasa-Auth', '1');
        } elseif ($response->getStatusCode() === 200 && in_array($request->route()?->getName(), self::PAGES_VISITEUR, true)) {
            // Parcours d'un visiteur (contenu public seulement) : consultable hors ligne lui aussi
            $response->headers->set('X-Attasa-Guest', '1');
        }
        return $response;
    }
}
