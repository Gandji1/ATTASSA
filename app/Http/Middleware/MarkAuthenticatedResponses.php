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
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        if ($request->user()) {
            $response->headers->set('X-Attasa-Auth', '1');
        }
        return $response;
    }
}
