<?php
namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * Mesure chaque requête web : en-tête `Server-Timing` (visible dans les outils du navigateur) et, au-delà du seuil
 * `app.slow_request_ms`, une ligne « [lent] » dans les journaux du conteneur avec le nombre de requêtes SQL et leur durée
 * cumulée. C'est ce qui permet de savoir PRÉCISÉMENT où le temps passe en production (base distante, requêtes en trop…).
 */
class RequestTiming
{
    public function handle(Request $request, Closure $next): Response
    {
        $start = microtime(true);
        $queries = 0; $dbMs = 0.0;
        DB::listen(function ($q) use (&$queries, &$dbMs) { $queries++; $dbMs += $q->time; });

        /** @var Response $response */
        $response = $next($request);

        $totalMs = (microtime(true) - $start) * 1000;
        $response->headers->set('Server-Timing', sprintf('app;dur=%.0f, db;dur=%.0f;desc="%d requêtes"', $totalMs, $dbMs, $queries));

        $seuil = (int) config('app.slow_request_ms', 600);
        if ($seuil > 0 && $totalMs >= $seuil && ! $request->is('up', 'fpm-*', 'broadcasting/*')) {
            error_log(sprintf('[lent] %s %s -> %d en %.0f ms (SQL : %d requêtes, %.0f ms ; route : %s)',
                $request->method(), $request->path(), $response->getStatusCode(), $totalMs, $queries, $dbMs, $request->route()?->getName() ?? '-'));
        }
        // Échantillon (1 requête sur 20) pour suivre la vitesse réelle, et recopie unique du résultat de la sonde de latence du planificateur
        if ($seuil > 0 && ! $request->is('up', 'fpm-*', 'broadcasting/*')) {
            if ($totalMs < $seuil && ! app()->runningUnitTests() && random_int(1, 20) === 1) {
                error_log(sprintf('[req] %s %s -> %d en %.0f ms (SQL : %d requêtes, %.0f ms)', $request->method(), $request->path(), $response->getStatusCode(), $totalMs, $queries, $dbMs));
            }
            try {
                $sonde = Cache::get('perf:latency:last');
                if ($sonde && Cache::add('perf:latency:logged:'.md5($sonde), 1, 7200)) error_log($sonde);
            } catch (\Throwable) { /* mesure facultative */ }
        }
        return $response;
    }
}
