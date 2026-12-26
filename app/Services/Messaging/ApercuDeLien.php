<?php

namespace App\Services\Messaging;

use Illuminate\Support\Facades\Http;

/**
 * Titre et description d'une page dont un membre envoie le lien (comme la carte de WhatsApp).
 * L'adresse vient d'un membre : seules les adresses publiques sont visitées, sans suivre aveuglément les redirections,
 * et aucune image distante n'est chargée chez les destinataires.
 */
class ApercuDeLien
{
    public static function premierLien(?string $texte): ?string
    {
        return $texte && preg_match('~https?://[^\s<>"\']{4,500}~iu', $texte, $m) ? rtrim($m[0], '.,;:!?)]}') : null;
    }

    /** @return array{url:string,title:string,description:string,domain:string}|null */
    public function lire(string $url): ?array
    {
        try {
            $courant = $url;
            for ($saut = 0; $saut < 3; $saut++) {
                $p = parse_url($courant);
                $hote = $p['host'] ?? '';
                $port = $p['port'] ?? (($p['scheme'] ?? '') === 'https' ? 443 : 80);
                if (! in_array($p['scheme'] ?? '', ['http', 'https'], true) || ! in_array($port, [80, 443], true) || isset($p['user'])) return null;
                $ip = $this->adressePublique($hote);
                if (! $ip) return null;

                $r = Http::timeout(5)->connectTimeout(3)->withHeaders(['User-Agent' => 'Mozilla/5.0 (compatible; ApercuDeLien/1.0)', 'Accept' => 'text/html'])
                    ->withOptions(['allow_redirects' => false, 'stream' => true, 'curl' => [CURLOPT_RESOLVE => ["$hote:$port:$ip"]]])
                    ->get($courant);

                if ($r->redirect()) {
                    $suite = $r->header('Location');
                    if (! $suite) return null;
                    $courant = str_starts_with($suite, 'http') ? $suite : $p['scheme'].'://'.$hote.'/'.ltrim($suite, '/');
                    continue;
                }
                if (! $r->successful() || ! str_contains(strtolower($r->header('Content-Type')), 'html')) return null;

                $corps = $r->toPsrResponse()->getBody();
                $html = '';
                while (! $corps->eof() && strlen($html) < 300_000) $html .= $corps->read(16_384);

                return $this->extraire($html, $url, preg_replace('/^www\./', '', $hote));
            }
        } catch (\Throwable) {
            return null;
        }

        return null;
    }

    private function extraire(string $html, string $url, string $domaine): ?array
    {
        $meta = function (string $nom) use ($html): string {
            foreach (['~<meta[^>]+(?:property|name)=["\']'.$nom.'["\'][^>]*content=(["\'])(.*?)\1~is', '~<meta[^>]+content=(["\'])(.*?)\1[^>]*(?:property|name)=["\']'.$nom.'["\']~is'] as $motif) {
                if (preg_match($motif, $html, $m)) return $m[2];
            }

            return '';
        };
        $titre = $meta('og:title') ?: (preg_match('~<title[^>]*>(.*?)</title>~is', $html, $m) ? $m[1] : '');
        $propre = fn (string $s, int $n) => mb_substr(trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(mb_convert_encoding($s, 'UTF-8', 'UTF-8')), ENT_QUOTES | ENT_HTML5, 'UTF-8'))), 0, $n);
        $titre = $propre($titre, 120);

        return $titre === '' ? null : [
            'url' => $url, 'title' => $titre, 'description' => $propre($meta('og:description') ?: $meta('description'), 180), 'domain' => $domaine,
        ];
    }

    /** Une adresse IP publique de cet hôte, ou rien (réseau privé, machine locale, métadonnées…). */
    public function adressePublique(string $hote): ?string
    {
        if ($hote === '') return null;
        $ips = filter_var($hote, FILTER_VALIDATE_IP) ? [$hote] : (gethostbynamel($hote) ?: []);
        foreach ($ips as $ip) {
            if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) return null;
            if (str_starts_with($ip, '127.') || str_starts_with($ip, '0.') || (ip2long($ip) & 0xFFC00000) === (ip2long('100.64.0.0') & 0xFFC00000)) return null;
        }

        return $ips[0] ?? null;
    }
}
