<?php
namespace App\Services\Games;

use Illuminate\Support\Facades\Http;

/**
 * Défi ouvert Lichess (https://lichess.org/api#tag/Challenges/operation/challengeOpen) :
 * aucune clé ni compte requis. On obtient une adresse pour chaque couleur ; les deux joueurs
 * jouent sur lichess.org (lecteur, règles, anti-triche et classement sont les leurs).
 */
class LichessClient
{
    /** @return array{id: string, white_url: string, black_url: string} */
    public function openChallenge(int $minutes, int $incrementSeconds, int $expiresInSeconds = 86400): array
    {
        $reponse = Http::timeout(15)->asForm()->acceptJson()->post(rtrim(config('services.lichess.base_url'), '/').'/api/challenge/open', [
            'rated'            => 'false',
            'variant'          => 'standard',
            'clock.limit'      => $minutes * 60,
            'clock.increment'  => $incrementSeconds,
            'expiresInSeconds' => $expiresInSeconds,
        ]);

        $corps = $reponse->json();
        // Réponse réelle vérifiée : {id, url, urlWhite, urlBlack, status, ...} (l'id est à la racine)
        $id    = $corps['id'] ?? null;
        $white = $corps['urlWhite'] ?? null;
        $black = $corps['urlBlack'] ?? null;

        if (!$reponse->successful() || !$id || !$this->isLichessUrl($white) || !$this->isLichessUrl($black)) {
            throw new \RuntimeException('Lichess n\'a pas créé la partie (HTTP '.$reponse->status().').');
        }

        return ['id' => (string) $id, 'white_url' => $white, 'black_url' => $black];
    }

    /** On ne redirige jamais vers une adresse qui ne serait pas celle de Lichess. */
    private function isLichessUrl(?string $url): bool
    {
        return is_string($url) && preg_match('#^https://([a-z0-9-]+\.)?lichess\.org/#i', $url) === 1;
    }
}
