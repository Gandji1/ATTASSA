<?php

namespace App\Services\Live;

use App\Models\Live;
use App\Services\Messaging\ApercuDeLien;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

/**
 * Un lien collé par l'animateur d'un live : de quel site il vient et comment le montrer aux spectateurs.
 *
 * Rien n'est recopié ni rediffusé par nos serveurs : chaque spectateur lit le contenu avec le lecteur officiel du site
 * (ou directement le fichier). L'adresse vient d'un membre : on ne visite que des adresses publiques (voir ApercuDeLien).
 *
 * `mode` : youtube | facebook | tiktok | vimeo | video | audio | hls | image | iframe | card
 * `sync` : vrai si la lecture, la pause et la position de l'animateur s'appliquent chez les spectateurs.
 */
class LienDiffuse
{
    private const NAVIGATEUR = 'Mozilla/5.0 (Linux; Android 13) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0 Mobile Safari/537.36';
    private const LECTEURS_SYNCHRONES = ['youtube', 'facebook', 'tiktok', 'vimeo', 'video', 'audio', 'hls'];

    public function __construct(private ApercuDeLien $reseau) {}

    /** Ce que reçoivent les pages : l'état enregistré, et le temps écoulé depuis (l'heure des téléphones n'entre pas en jeu). */
    public static function etat(Live $live): ?array
    {
        $lien = $live->lien;
        if (! $lien) return null;
        $lien['elapsed'] = max(0, round(microtime(true) - (float) ($lien['at'] ?? microtime(true)), 2));

        return $lien;
    }

    /** @return array{url:string,mode:string,provider:string,src:?string,title:string,image:?string,vertical:bool,sync:bool,start:int} */
    public function analyser(string $saisie): array
    {
        $url = $this->adresse($saisie);
        $url = $this->deplier($url);
        $p = parse_url($url);
        $hote = preg_replace('/^(www|m|mobile|web)\./', '', strtolower($p['host'] ?? ''));
        $chemin = $p['path'] ?? '/';
        parse_str($p['query'] ?? '', $q);

        $lien = $this->connu($url, $hote, $chemin, $q) ?? $this->fichier($url, $chemin) ?? $this->page($url, $hote);

        return $lien + ['url' => $url, 'provider' => $hote, 'src' => null, 'title' => '', 'image' => null, 'vertical' => false, 'start' => 0,
            'sync' => in_array($lien['mode'], self::LECTEURS_SYNCHRONES, true)];
    }

    // ─── Lecture de l'adresse ─────────────────────────────────────────────

    /** Le texte collé peut contenir autre chose que le lien (« Regarde ça : https://… »). */
    private function adresse(string $saisie): string
    {
        $saisie = trim($saisie);
        if (preg_match('~https?://[^\s<>"\']+~iu', $saisie, $m)) $url = rtrim($m[0], '.,;:!?)]}');
        elseif (preg_match('~^[a-z0-9.-]+\.[a-z]{2,}(/[^\s<>"\']*)?$~i', $saisie)) $url = 'https://'.$saisie;
        else $this->refuser(__('Collez un lien (une adresse qui commence par https://).'));

        $p = parse_url($url);
        $hote = strtolower($p['host'] ?? '');
        if ($hote === '' || isset($p['user']) || ! in_array($p['port'] ?? 443, [80, 443], true) || strlen($url) > 1500 || ! str_contains($hote, '.') || filter_var($hote, FILTER_VALIDATE_IP)) {
            $this->refuser(__('Ce lien ne peut pas être diffusé.'));
        }
        // Les pages du site lui-même ne s'intègrent pas dans un live
        if ($hote === strtolower((string) parse_url((string) config('app.url'), PHP_URL_HOST)) || $hote === strtolower(request()->getHost())) {
            $this->refuser(__('Collez un lien venant d\'un autre site.'));
        }

        // En clair (http), le navigateur refuserait de l'afficher dans une page sécurisée
        return preg_replace('~^http://~i', 'https://', $url);
    }

    /** Liens courts (partage Facebook, TikTok, raccourcisseurs) : on suit la redirection pour connaître la vraie adresse. */
    private function deplier(string $url): string
    {
        $court = '~^https://(www\.|m\.|web\.)?(fb\.watch/|fb\.me/|facebook\.com/share/|vm\.tiktok\.com/|vt\.tiktok\.com/|tiktok\.com/t/|bit\.ly/|t\.co/|tinyurl\.com/|goo\.gl/|is\.gd/|shorturl\.at/|cutt\.ly/|rb\.gy/|on\.soundcloud\.com/|pin\.it/|youtube\.com/attribution_link)~i';
        if (! preg_match($court, $url)) return $url;

        $reponse = $this->visiter($url, corps: false);
        if (! $reponse) return $url;
        $final = $reponse['url'];
        // Facebook renvoie parfois vers sa page de connexion, en gardant la destination dans « next »
        if (str_contains($final, 'facebook.com/login')) {
            parse_str((string) parse_url($final, PHP_URL_QUERY), $q);
            $final = is_string($q['next'] ?? null) && preg_match('~^https://[a-z.]*facebook\.com/~i', $q['next']) ? $q['next'] : $url;
        }

        return $final;
    }

    // ─── Sites connus ─────────────────────────────────────────────────────

    private function connu(string $url, string $hote, string $chemin, array $q): ?array
    {
        $qs = fn (string $k) => is_string($q[$k] ?? null) ? $q[$k] : '';

        if (in_array($hote, ['youtube.com', 'youtu.be', 'music.youtube.com', 'youtube-nocookie.com'], true)) {
            $id = match (true) {
                $hote === 'youtu.be' => trim(strtok(ltrim($chemin, '/'), '/') ?: ''),
                (bool) preg_match('~^/(shorts|live|embed|v)/([\w-]{11})~', $chemin, $m) => $m[2],
                default => $qs('v'),
            };
            if (preg_match('/^[\w-]{11}$/', $id)) {
                $t = $qs('t') ?: $qs('start');
                preg_match('/^(?:(\d+)h)?(?:(\d+)m)?(\d+)?s?$/', $t, $m);
                $debut = $t === '' ? 0 : ((int) ($m[1] ?? 0)) * 3600 + ((int) ($m[2] ?? 0)) * 60 + (int) ($m[3] ?? 0);

                return ['mode' => 'youtube', 'provider' => 'YouTube', 'src' => $id, 'vertical' => str_starts_with($chemin, '/shorts/'), 'start' => $debut]
                    + $this->oembed('https://www.youtube.com/oembed?format=json&url='.rawurlencode('https://www.youtube.com/watch?v='.$id))
                    + ['image' => "https://i.ytimg.com/vi/$id/hqdefault.jpg"];
            }
            if (preg_match('/^[\w-]{10,60}$/', $qs('list'))) return ['mode' => 'iframe', 'provider' => 'YouTube', 'src' => 'https://www.youtube.com/embed/videoseries?list='.$qs('list')];
        }

        if (in_array($hote, ['facebook.com', 'fb.watch', 'fb.com'], true)) {
            $video = $hote === 'fb.watch' || preg_match('~/(videos|reel|reels)/|^/watch|^/video\.php|^/share/(v|r)/~', $chemin);
            $vertical = (bool) preg_match('~/(reel|reels)/|^/share/r/~', $chemin);
            if ($video) return ['mode' => 'facebook', 'provider' => 'Facebook', 'src' => $url, 'vertical' => $vertical];
            if ($chemin !== '/') return ['mode' => 'iframe', 'provider' => 'Facebook', 'src' => 'https://www.facebook.com/plugins/post.php?show_text=true&href='.rawurlencode($url), 'vertical' => true];
        }

        if ($hote === 'instagram.com' && preg_match('~/(p|reel|reels|tv)/([\w-]+)~', $chemin, $m)) {
            $type = $m[1] === 'reels' ? 'reel' : $m[1];

            return ['mode' => 'iframe', 'provider' => 'Instagram', 'src' => "https://www.instagram.com/$type/{$m[2]}/embed/", 'vertical' => true];
        }

        if ($hote === 'tiktok.com' && preg_match('~/(?:video|photo|v|player/v1|embed/v2)/(\d{10,25})~', $chemin, $m)) {
            return ['mode' => 'tiktok', 'provider' => 'TikTok', 'src' => 'https://www.tiktok.com/player/v1/'.$m[1].'?rel=0&controls=1&description=0&music_info=0', 'vertical' => true]
                + $this->oembed('https://www.tiktok.com/oembed?url='.rawurlencode($url));
        }

        if (in_array($hote, ['vimeo.com', 'player.vimeo.com'], true) && preg_match('~/(?:video/)?(\d{6,12})(?:/([0-9a-f]{8,16}))?~', $chemin, $m)) {
            $cle = $m[2] ?? $qs('h');
            $src = 'https://player.vimeo.com/video/'.$m[1].'?playsinline=1'.(preg_match('/^[0-9a-f]{8,16}$/', $cle) ? '&h='.$cle : '');

            return ['mode' => 'vimeo', 'provider' => 'Vimeo', 'src' => $src] + $this->oembed('https://vimeo.com/api/oembed.json?url='.rawurlencode($url));
        }

        if (($hote === 'dailymotion.com' && preg_match('~/(?:video|embed/video)/([a-zA-Z0-9]+)~', $chemin, $m)) || ($hote === 'dai.ly' && preg_match('~^/([a-zA-Z0-9]+)~', $chemin, $m))) {
            return ['mode' => 'iframe', 'provider' => 'Dailymotion', 'src' => 'https://geo.dailymotion.com/player.html?video='.$m[1]];
        }

        if ($hote === 'twitch.tv') {
            $parent = '&parent='.rawurlencode(request()->getHost());
            if (preg_match('~^/videos/(\d+)~', $chemin, $m)) return ['mode' => 'iframe', 'provider' => 'Twitch', 'src' => 'https://player.twitch.tv/?video='.$m[1].$parent];
            if (preg_match('~^/([A-Za-z0-9_]{3,25})/?$~', $chemin, $m)) return ['mode' => 'iframe', 'provider' => 'Twitch', 'src' => 'https://player.twitch.tv/?channel='.$m[1].$parent, 'title' => $m[1]];
        }

        if (in_array($hote, ['twitter.com', 'x.com'], true) && preg_match('~/status/(\d+)~', $chemin, $m)) {
            return ['mode' => 'iframe', 'provider' => 'X', 'src' => 'https://platform.twitter.com/embed/Tweet.html?theme=dark&id='.$m[1], 'vertical' => true];
        }

        if ($hote === 'drive.google.com' && preg_match('~/file/d/([\w-]+)~', $chemin, $m)) {
            return ['mode' => 'iframe', 'provider' => 'Google Drive', 'src' => "https://drive.google.com/file/d/{$m[1]}/preview"];
        }
        if ($hote === 'docs.google.com' && preg_match('~^/(document|spreadsheets|presentation)/d/([\w-]+)~', $chemin, $m)) {
            return ['mode' => 'iframe', 'provider' => 'Google Docs', 'src' => "https://docs.google.com/{$m[1]}/d/{$m[2]}/".($m[1] === 'presentation' ? 'embed' : 'preview')];
        }

        if ($hote === 'open.spotify.com' && preg_match('~/(track|episode|show|album|playlist|artist)/(\w+)~', $chemin, $m)) {
            return ['mode' => 'iframe', 'provider' => 'Spotify', 'src' => "https://open.spotify.com/embed/{$m[1]}/{$m[2]}"];
        }
        if ($hote === 'soundcloud.com' && substr_count(trim($chemin, '/'), '/') >= 1) {
            return ['mode' => 'iframe', 'provider' => 'SoundCloud', 'src' => 'https://w.soundcloud.com/player/?visual=true&url='.rawurlencode($url)];
        }
        if ($hote === 'audiomack.com' && preg_match('~^/([\w-]+)/(song|album|playlist)/([\w-]+)~', $chemin, $m)) {
            return ['mode' => 'iframe', 'provider' => 'Audiomack', 'src' => "https://audiomack.com/embed/{$m[1]}/{$m[2]}/{$m[3]}"];
        }
        if ($hote === 'streamable.com' && preg_match('~^/([a-z0-9]+)/?$~i', $chemin, $m)) {
            return ['mode' => 'iframe', 'provider' => 'Streamable', 'src' => 'https://streamable.com/e/'.$m[1]];
        }

        return null;
    }

    /** Fichier vidéo, son ou image désigné directement par le lien. */
    private function fichier(string $url, string $chemin): ?array
    {
        $ext = strtolower(pathinfo($chemin, PATHINFO_EXTENSION));
        $mode = match (true) {
            in_array($ext, ['mp4', 'webm', 'mov', 'm4v', 'ogv'], true) => 'video',
            in_array($ext, ['mp3', 'm4a', 'aac', 'wav', 'ogg', 'opus', 'flac'], true) => 'audio',
            $ext === 'm3u8' => 'hls',
            in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp'], true) => 'image',
            default => null,
        };

        return $mode ? ['mode' => $mode, 'src' => $url, 'title' => mb_substr(rawurldecode(basename($chemin)), 0, 100)] : null;
    }

    /**
     * Tout autre site : on lit la page pour savoir ce qu'elle propose. Dans l'ordre : le fichier ou le lecteur qu'elle
     * annonce, la page elle-même si elle accepte d'être affichée, sinon une carte avec un bouton « Ouvrir ».
     */
    private function page(string $url, string $hote): array
    {
        $r = $this->visiter($url);
        $nom = preg_replace('/^www\./', '', $hote);
        if (! $r) return ['mode' => 'card', 'title' => $nom];

        $type = strtolower($r['type']);
        if (str_starts_with($type, 'video/')) return ['mode' => 'video', 'src' => $r['url'], 'title' => $nom];
        if (str_starts_with($type, 'audio/')) return ['mode' => 'audio', 'src' => $r['url'], 'title' => $nom];
        if (str_starts_with($type, 'image/')) return ['mode' => 'image', 'src' => $r['url'], 'title' => $nom];
        if (str_contains($type, 'mpegurl')) return ['mode' => 'hls', 'src' => $r['url'], 'title' => $nom];

        $html = $r['body'];
        $meta = function (array $noms) use ($html): string {
            foreach ($noms as $n) {
                $n = preg_quote($n, '~');
                foreach (['~<meta[^>]+(?:property|name)=["\']'.$n.'["\'][^>]*content=(["\'])(.*?)\1~is', '~<meta[^>]+content=(["\'])(.*?)\1[^>]*(?:property|name)=["\']'.$n.'["\']~is'] as $motif) {
                    if (preg_match($motif, $html, $m)) return trim(html_entity_decode($m[2], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                }
            }

            return '';
        };
        $propre = fn (string $s) => mb_substr(trim(preg_replace('/\s+/u', ' ', strip_tags(mb_convert_encoding($s, 'UTF-8', 'UTF-8')))), 0, 120);
        $titre = $propre($meta(['og:title']) ?: (preg_match('~<title[^>]*>(.*?)</title>~is', $html, $m) ? html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8') : '')) ?: $nom;
        $image = $meta(['og:image:secure_url', 'og:image']);
        $commun = ['title' => $titre, 'image' => preg_match('~^https://~i', $image) ? $image : null];

        $video = $meta(['og:video:secure_url', 'og:video:url', 'og:video']);
        $genre = strtolower($meta(['og:video:type']));
        if (preg_match('~^https://~i', $video)) {
            $ext = strtolower(pathinfo((string) parse_url($video, PHP_URL_PATH), PATHINFO_EXTENSION));
            if (str_starts_with($genre, 'video/') || in_array($ext, ['mp4', 'webm'], true)) return ['mode' => 'video', 'src' => $video] + $commun;
            if ($ext === 'm3u8' || str_contains($genre, 'mpegurl')) return ['mode' => 'hls', 'src' => $video] + $commun;
            if ($genre === 'text/html') return ['mode' => 'iframe', 'src' => $video] + $commun;
        }
        $lecteur = $meta(['twitter:player']);
        if (preg_match('~^https://~i', $lecteur)) return ['mode' => 'iframe', 'src' => $lecteur] + $commun;

        if ($r['integrable'] && preg_match('~^https://~i', $r['url'])) return ['mode' => 'iframe', 'src' => $r['url']] + $commun;

        return ['mode' => 'card'] + $commun;
    }

    // ─── Réseau ───────────────────────────────────────────────────────────

    /** Titre d'un contenu par le service officiel du site ; sans réponse, le lien s'affiche quand même. */
    private function oembed(string $adresse): array
    {
        try {
            $r = Http::timeout(4)->connectTimeout(3)->get($adresse);
            $titre = $r->successful() ? mb_substr((string) $r->json('title'), 0, 120) : '';

            return $titre === '' ? [] : ['title' => $titre];
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * Visite une adresse publique en suivant au plus 5 redirections, chacune vérifiée.
     * @return array{url:string,type:string,body:string,integrable:bool}|null
     */
    private function visiter(string $url, bool $corps = true): ?array
    {
        try {
            for ($saut = 0; $saut < 5; $saut++) {
                $p = parse_url($url);
                $hote = $p['host'] ?? '';
                $schema = $p['scheme'] ?? '';
                $port = $p['port'] ?? ($schema === 'https' ? 443 : 80);
                if (! in_array($schema, ['http', 'https'], true) || ! in_array($port, [80, 443], true) || isset($p['user'])) return null;
                $ip = $this->reseau->adressePublique($hote);
                if (! $ip) return null;

                $r = Http::timeout(6)->connectTimeout(3)->withHeaders(['User-Agent' => self::NAVIGATEUR, 'Accept' => 'text/html,*/*;q=0.8', 'Accept-Language' => 'fr'])
                    ->withOptions(['allow_redirects' => false, 'stream' => true, 'curl' => [CURLOPT_RESOLVE => ["$hote:$port:$ip"]]])
                    ->get($url);

                if ($r->redirect()) {
                    $suite = $r->header('Location');
                    if (! $suite) return null;
                    $url = match (true) {
                        (bool) preg_match('~^https?://~i', $suite) => $suite,
                        str_starts_with($suite, '//') => $schema.':'.$suite,
                        default => $schema.'://'.$hote.'/'.ltrim($suite, '/'),
                    };
                    continue;
                }

                $type = (string) $r->header('Content-Type');
                $texte = '';
                if ($corps && $r->successful() && str_contains(strtolower($type), 'html')) {
                    $flux = $r->toPsrResponse()->getBody();
                    while (! $flux->eof() && strlen($texte) < 500_000) $texte .= $flux->read(16_384);
                }
                $cadre = trim((string) $r->header('X-Frame-Options'));
                $csp = (string) $r->header('Content-Security-Policy');
                $interdit = $cadre !== '' || (preg_match('~frame-ancestors\s+([^;]+)~i', $csp, $m) && ! in_array('*', preg_split('/\s+/', trim($m[1])), true));

                // Même une page qui refuse de répondre correctement garde une adresse exploitable (liens courts)
                if (! $r->successful() && $corps) return null;

                return ['url' => $url, 'type' => $type, 'body' => $texte, 'integrable' => ! $interdit && str_contains(strtolower($type), 'html')];
            }
        } catch (\Throwable) {
            return null;
        }

        return null;
    }

    private function refuser(string $message): never
    {
        throw ValidationException::withMessages(['url' => $message]);
    }
}
