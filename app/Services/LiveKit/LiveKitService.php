<?php

namespace App\Services\LiveKit;

use App\Models\User;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Intégration LiveKit : émission des jetons d'accès (JWT HS256), vérification des
 * webhooks et appels à l'API serveur (RoomService / Twirp).
 *
 * Aucune donnée média ne transite par Laravel : le navigateur se connecte directement
 * au serveur LiveKit avec le jeton émis ici.
 */
class LiveKitService
{
    public function isConfigured(): bool
    {
        return filled(config('services.livekit.url'))
            && filled(config('services.livekit.api_key'))
            && filled(config('services.livekit.api_secret'));
    }

    public function url(): string
    {
        return (string) config('services.livekit.url');
    }

    public function liveRoom(int $liveId): string { return 'live-'.$liveId; }
    public function callRoom(int $callId): string { return 'call-'.$callId; }

    public function identity(User|int $user): string
    {
        return 'u'.($user instanceof User ? $user->id : $user);
    }

    /** Seconde identité de l'animateur : l'application Android qui diffuse l'écran du téléphone (« u42:screen »). */
    public function identiteEcran(User|int $user): string
    {
        return $this->identity($user).':screen';
    }

    /**
     * Jeton de l'application Android qui partage l'écran : elle émet l'écran et le son, ne reçoit rien,
     * et n'est comptée ni comme spectateur ni comme personne sur scène.
     */
    public function screenToken(User $user, string $room, int $ttl = 21600): string
    {
        $this->assertConfigured();
        $now = time();

        return JWT::encode([
            'iss'   => config('services.livekit.api_key'),
            'sub'   => $this->identiteEcran($user),
            'name'  => $user->full_name,
            'nbf'   => $now,
            'exp'   => $now + $ttl,
            'jti'   => $this->identiteEcran($user),
            'video' => ['room' => $room, 'roomJoin' => true, 'canSubscribe' => false, 'canPublish' => true, 'canPublishData' => false,
                'canPublishSources' => ['screen_share', 'screen_share_audio', 'microphone']],
        ], (string) config('services.livekit.api_secret'), 'HS256');
    }

    /** Arrête le partage lancé depuis le téléphone. */
    public function arreterEcran(string $room, User|int $user): bool
    {
        return $this->twirp('RemoveParticipant', ['room' => $room, 'identity' => $this->identiteEcran($user)], ['roomAdmin' => true, 'room' => $room]);
    }

    /** Retrouve l'id utilisateur depuis une identité LiveKit ("u42"). */
    public function userIdFromIdentity(?string $identity): ?int
    {
        return $identity !== null && preg_match('/^u(\d+)$/', $identity, $m) ? (int) $m[1] : null;
    }

    /**
     * @param  bool  $canPublish  true = peut émettre audio/vidéo (hôte, invité, participant d'appel)
     */
    public function token(User $user, string $room, bool $canPublish, bool $roomAdmin = false, ?int $ttl = null, ?array $sources = null): string
    {
        $this->assertConfigured();
        $now = time();
        $ttl ??= (int) config('services.livekit.token_ttl', 7200);

        $video = [
            'room'           => $room,
            'roomJoin'       => true,
            'canSubscribe'   => true,
            // Le chat passe par Laravel (modération, blocages) : jamais de canal de données pour un spectateur.
            'canPublishData' => $canPublish,
        ];
        $video['canPublish'] = $canPublish;
        if (! $canPublish) {
            $video['canPublishSources'] = [];
        } elseif ($sources !== null) {
            // Invité dont le micro et/ou la caméra ont été verrouillés par l'hôte ou un modérateur : seules les sources permises
            $video['canPublishSources'] = array_values($sources);
        }
        if ($roomAdmin) {
            $video['roomAdmin'] = true;
        }

        return JWT::encode([
            'iss'      => config('services.livekit.api_key'),
            'sub'      => $this->identity($user),
            'name'     => $user->full_name,
            'nbf'      => $now,
            'exp'      => $now + $ttl,
            'jti'      => $this->identity($user),
            'metadata' => json_encode(['user_id' => $user->id, 'username' => $user->username, 'avatar' => $user->avatar_url]),
            'video'    => $video,
        ], (string) config('services.livekit.api_secret'), 'HS256');
    }

    /**
     * Jeton « salle d'attente » d'une personne appelée qui n'a pas encore décroché : elle entre pour établir la liaison,
     * mais ne peut ni émettre ni recevoir de son ou d'image. admettre() ouvre ces droits au décrochage.
     */
    public function waitingToken(User $user, string $room): string
    {
        $this->assertConfigured();
        $now = time();

        return JWT::encode([
            'iss'   => config('services.livekit.api_key'),
            'sub'   => $this->identity($user),
            'name'  => $user->full_name,
            'nbf'   => $now,
            'exp'   => $now + 120,
            'jti'   => $this->identity($user),
            'video' => ['room' => $room, 'roomJoin' => true, 'canSubscribe' => false, 'canPublish' => false, 'canPublishData' => true, 'canPublishSources' => []],
        ], (string) config('services.livekit.api_secret'), 'HS256');
    }

    /** La personne a décroché : sa présence dans la salle d'attente devient une participation complète. */
    public function admettre(string $room, User|int $user): bool
    {
        return $this->twirp('UpdateParticipant', [
            'room' => $room, 'identity' => $this->identity($user),
            'permission' => ['canSubscribe' => true, 'canPublish' => true, 'canPublishData' => true],
        ], ['roomAdmin' => true, 'room' => $room]);
    }

    /** La personne est-elle (encore) dans la salle ? Faux si le serveur vidéo ne répond pas. */
    public function present(string $room, User|int $user): bool
    {
        if (! $this->isConfigured()) {
            return false;
        }
        $identity = $this->identity($user);
        $info = $this->twirpJson('GetParticipant', ['room' => $room, 'identity' => $identity], ['roomAdmin' => true, 'room' => $room]);

        return ($info['identity'] ?? null) === $identity;
    }

    /** La personne est-elle dans la salle ? null quand le serveur vidéo ne sait pas répondre (on ne conclut rien). */
    public function inRoom(string $room, User|int $user): ?bool
    {
        if (! $this->isConfigured()) {
            return null;
        }
        $rooms = $this->twirpJson('ListRooms', ['names' => [$room]], ['roomList' => true]);
        if (! isset($rooms['rooms'])) {
            return null;
        }
        if (! $rooms['rooms']) {
            return false;
        }
        $list = $this->twirpJson('ListParticipants', ['room' => $room], ['roomAdmin' => true, 'room' => $room]);
        if (! isset($list['participants'])) {
            return null;
        }

        // Un animateur qui montre son téléphone est là par l'application, même si la page du live a été fermée par Android
        return (bool) array_intersect([$this->identity($user), $this->identiteEcran($user)], array_column($list['participants'], 'identity'));
    }

    /** Identifiants des membres présents dans la salle ; null quand le serveur vidéo ne sait pas répondre. */
    public function membresPresents(string $room): ?array
    {
        if (! $this->isConfigured()) {
            return null;
        }
        $rooms = $this->twirpJson('ListRooms', ['names' => [$room]], ['roomList' => true]);
        if (! isset($rooms['rooms'])) {
            return null;
        }
        if (! $rooms['rooms']) {
            return [];
        }
        $list = $this->twirpJson('ListParticipants', ['room' => $room], ['roomAdmin' => true, 'room' => $room]);
        if (! isset($list['participants'])) {
            return null;
        }

        return array_values(array_unique(array_filter(array_map(fn ($p) => $this->userIdFromIdentity($p['identity'] ?? null), $list['participants']))));
    }

    /**
     * Jeton d'un VISITEUR sans compte : il regarde et écoute, c'est tout (ni caméra, ni micro, ni canal de données).
     * Identité « g… » aléatoire : elle n'est jamais confondue avec un membre (« u42 »).
     */
    public function guestToken(string $room, ?int $ttl = null, bool $hidden = false): string
    {
        $this->assertConfigured();
        $now = time();
        $identity = 'g'.bin2hex(random_bytes(8));

        return JWT::encode([
            'iss'   => config('services.livekit.api_key'),
            'sub'   => $identity,
            'name'  => 'Visiteur',
            'nbf'   => $now,
            'exp'   => $now + ($ttl ?? 3600),
            'jti'   => $identity,
            // « hidden » : l'écoute depuis le fil ne s'annonce pas aux personnes du live
            'video' => ['room' => $room, 'roomJoin' => true, 'canSubscribe' => true, 'canPublish' => false, 'canPublishData' => false, 'canPublishSources' => []] + ($hidden ? ['hidden' => true] : []),
        ], (string) config('services.livekit.api_secret'), 'HS256');
    }

    /**
     * Vérifie un webhook LiveKit : l'en-tête Authorization contient un JWT signé avec le secret
     * d'API dont le claim "sha256" est le hash base64 du corps brut.
     */
    public function verifyWebhook(string $body, ?string $authorization): bool
    {
        if (! $this->isConfigured() || blank($authorization)) {
            return false;
        }
        $jwt = trim(preg_replace('/^Bearer\s+/i', '', $authorization));
        try {
            $claims = (array) JWT::decode($jwt, new Key((string) config('services.livekit.api_secret'), 'HS256'));
        } catch (\Throwable) {
            return false;
        }
        if (($claims['iss'] ?? null) !== config('services.livekit.api_key')) {
            return false;
        }

        return isset($claims['sha256']) && hash_equals(base64_encode(hash('sha256', $body, true)), (string) $claims['sha256']);
    }

    /** Ferme la salle : tous les participants sont déconnectés. Retourne false (et journalise) en cas d'échec. */
    public function deleteRoom(string $room): bool
    {
        return $this->twirp('DeleteRoom', ['room' => $room], ['roomCreate' => true]);
    }

    public function removeParticipant(string $room, User|int $user): bool
    {
        return $this->twirp('RemoveParticipant', ['room' => $room, 'identity' => $this->identity($user)], ['roomAdmin' => true, 'room' => $room]);
    }

    /**
     * Coupe (ou rétablit) le micro ou la caméra d'un participant, côté serveur : l'interface de l'invité ne peut pas l'ignorer.
     * $kind : 'mic' ou 'cam'. Retourne false si le serveur vidéo ne répond pas ou si la personne n'émet pas ce flux.
     */
    public function muteMedia(string $room, User|int $user, string $kind, bool $muted = true): bool
    {
        if (! $this->isConfigured()) {
            return false;
        }
        $identity = $this->identity($user);
        $info = $this->twirpJson('GetParticipant', ['room' => $room, 'identity' => $identity], ['roomAdmin' => true, 'room' => $room]);
        if (! is_array($info)) {
            return false;
        }
        // type LiveKit : 0 = audio, 1 = vidéo (sérialisé en texte « AUDIO » / « VIDEO » ou en nombre selon la version)
        $want = $kind === 'mic' ? ['AUDIO', 0] : ['VIDEO', 1];
        $done = false;
        foreach ((array) ($info['tracks'] ?? []) as $t) {
            $type = $t['type'] ?? 0;
            if (! in_array($type, $want, true) || empty($t['sid'])) {
                continue;
            }
            // Le partage d'écran n'est pas la caméra
            if ($kind === 'cam' && in_array($t['source'] ?? '', ['SCREEN_SHARE', 'SCREEN_SHARE_AUDIO', 3, 4], true)) {
                continue;
            }
            $done = $this->twirp('MutePublishedTrack', ['room' => $room, 'identity' => $identity, 'track_sid' => $t['sid'], 'muted' => $muted], ['roomAdmin' => true, 'room' => $room]) || $done;
        }

        return $done;
    }

    /**
     * Fixe ce qu'un invité a le droit d'émettre ('camera', 'microphone'), côté serveur : une source retirée est coupée tout de suite
     * et l'invité ne peut plus la rallumer tant qu'elle n'est pas rendue.
     */
    public function setPublishSources(string $room, User|int $user, array $sources): bool
    {
        $names = ['camera' => 'CAMERA', 'microphone' => 'MICROPHONE'];
        // Tout est permis : liste vide (= aucune restriction côté LiveKit)
        $allowed = count(array_intersect($sources, array_keys($names))) === count($names) ? [] : $sources;
        return $this->twirp('UpdateParticipant', [
            'room' => $room, 'identity' => $this->identity($user),
            'permission' => [
                'canSubscribe' => true, 'canPublish' => true, 'canPublishData' => true,
                'canPublishSources' => array_values(array_filter(array_map(fn ($s) => $names[$s] ?? null, $allowed))),
            ],
        ], ['roomAdmin' => true, 'room' => $room]);
    }

    /** Comme twirp(), mais renvoie le corps JSON (ou null en cas d'échec). */
    private function twirpJson(string $method, array $payload, array $grant): ?array
    {
        $now = time();
        $jwt = JWT::encode(['iss' => config('services.livekit.api_key'), 'nbf' => $now, 'exp' => $now + 60, 'video' => $grant], (string) config('services.livekit.api_secret'), 'HS256');
        try {
            $res = Http::withToken($jwt)->acceptJson()->timeout(8)->post(rtrim($this->apiUrl(), '/').'/twirp/livekit.RoomService/'.$method, $payload);
        } catch (\Throwable $e) {
            Log::warning('LiveKit '.$method.' injoignable', ['error' => $e->getMessage()]);
            return null;
        }
        if (! $res->successful()) {
            Log::warning('LiveKit '.$method.' refusé', ['status' => $res->status(), 'body' => $res->body()]);
            return null;
        }

        return (array) $res->json();
    }

    private function twirp(string $method, array $payload, array $grant): bool
    {
        if (! $this->isConfigured()) {
            return false;
        }
        $now = time();
        $jwt = JWT::encode([
            'iss' => config('services.livekit.api_key'),
            'nbf' => $now,
            'exp' => $now + 60,
            'video' => $grant,
        ], (string) config('services.livekit.api_secret'), 'HS256');

        try {
            $res = Http::withToken($jwt)->acceptJson()->timeout(8)
                ->post(rtrim($this->apiUrl(), '/').'/twirp/livekit.RoomService/'.$method, $payload);
        } catch (\Throwable $e) {
            Log::warning('LiveKit '.$method.' injoignable', ['error' => $e->getMessage()]);
            return false;
        }
        // 404 "not_found" : la salle n'existe plus (déjà vide) — résultat voulu.
        if ($res->successful() || $res->status() === 404) {
            return true;
        }
        Log::warning('LiveKit '.$method.' refusé', ['status' => $res->status(), 'body' => $res->body()]);

        return false;
    }

    private function apiUrl(): string
    {
        $api = config('services.livekit.api_url');
        if (filled($api)) {
            return $api;
        }

        return preg_replace(['#^wss://#i', '#^ws://#i'], ['https://', 'http://'], $this->url());
    }

    private function assertConfigured(): void
    {
        if (! $this->isConfigured()) {
            throw new LiveKitNotConfigured('LiveKit n\'est pas configuré (LIVEKIT_URL, LIVEKIT_API_KEY, LIVEKIT_API_SECRET).');
        }
    }
}
