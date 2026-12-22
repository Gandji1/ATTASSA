<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Process\Process;

/**
 * Contrôle de mise en ligne : vérifie, avec les vraies variables du conteneur, que chaque service dont
 * l'application dépend répond. À lancer après chaque changement de variables ou de service.
 *   php artisan app:preflight            (dans Coolify : attasa-entrypoint php artisan app:preflight)
 *   php artisan app:preflight --json     (sortie machine)
 *   php artisan app:preflight --strict   (les avertissements font aussi échouer)
 * Code de sortie 1 s'il reste un point BLOQUANT (✗).
 */
class Preflight extends Command
{
    protected $signature = 'app:preflight {--json : sortie JSON} {--strict : les avertissements font échouer} {--skip-network : ne contacte pas Reverb/LiveKit/CinetPay}';
    protected $description = 'Contrôle de mise en ligne : base, Redis, stockage, e-mail, Reverb, planificateur, paiements, appels';

    /** @var array<int, array{group:string,name:string,status:string,detail:string}> */
    private array $rows = [];

    private function add(string $group, string $name, string $status, string $detail = ''): void
    {
        $this->rows[] = compact('group', 'name', 'status', 'detail');
    }
    private function good(string $g, string $n, string $d = ''): void   { $this->add($g, $n, 'ok', $d); }
    private function caution(string $g, string $n, string $d): void       { $this->add($g, $n, 'warn', $d); }
    private function bad(string $g, string $n, string $d): void       { $this->add($g, $n, 'fail', $d); }
    private function info_(string $g, string $n, string $d): void      { $this->add($g, $n, 'info', $d); }

    public function handle(): int
    {
        $this->rows = [];   // la commande peut être rappelée dans le même processus
        $prod = app()->isProduction();

        $this->application($prod);
        $this->database();
        $this->redisAndCache();
        $this->queueAndScheduler();
        $this->storage($prod);
        $this->mail($prod);
        $this->realtime();
        $this->integrations();
        $this->operations();

        $fails = collect($this->rows)->where('status', 'fail')->count();
        $warns = collect($this->rows)->where('status', 'warn')->count();

        if ($this->option('json')) {
            $this->line(json_encode(['rows' => $this->rows, 'failures' => $fails, 'warnings' => $warns], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
        } else {
            $icons = ['ok' => '<fg=green>✓</>', 'warn' => '<fg=yellow>⚠</>', 'fail' => '<fg=red>✗</>', 'info' => '<fg=gray>·</>'];
            $group = null;
            foreach ($this->rows as $r) {
                if ($r['group'] !== $group) {
                    $group = $r['group'];
                    $this->newLine();
                    $this->line("<options=bold>{$group}</>");
                }
                $this->line(sprintf('  %s %s%s', $icons[$r['status']], $r['name'], $r['detail'] !== '' ? " — {$r['detail']}" : ''));
            }
            $this->newLine();
            $this->line($fails ? "<fg=red>{$fails} point(s) bloquant(s)</>, {$warns} avertissement(s)." : "<fg=green>Aucun point bloquant</>, {$warns} avertissement(s).");
        }

        return ($fails || ($this->option('strict') && $warns)) ? self::FAILURE : self::SUCCESS;
    }

    // ── Application ──────────────────────────────────────────────────────────────────────────
    private function application(bool $prod): void
    {
        $g = 'Application';
        config('app.key') ? $this->good($g, 'APP_KEY définie') : $this->bad($g, 'APP_KEY', 'vide : php artisan key:generate --show, identique sur les 4 services');
        $prod ? $this->good($g, 'APP_ENV=production') : $this->caution($g, 'APP_ENV', 'vaut « '.app()->environment().' » (production attendu en ligne)');
        config('app.debug') ? ($prod ? $this->bad($g, 'APP_DEBUG', 'activé en production : les erreurs exposent le code et les secrets') : $this->caution($g, 'APP_DEBUG', 'activé')) : $this->good($g, 'APP_DEBUG désactivé');
        $url = (string) config('app.url');
        str_starts_with($url, 'https://') ? $this->good($g, 'APP_URL en HTTPS', $url) : ($prod ? $this->bad($g, 'APP_URL', "« {$url} » : https:// requis (liens signés, OAuth, cookies)") : $this->caution($g, 'APP_URL', $url));
        $prod && ! config('session.secure') ? $this->caution($g, 'SESSION_SECURE_COOKIE', 'désactivé : cookies de session transmissibles en HTTP') : null;
        config('services.wallet.fake_topup') && $prod ? $this->bad($g, 'WALLET_FAKE_TOPUP', 'recharge simulée active en production') : null;
        config('app.timezone') === 'UTC' ? $this->caution($g, 'APP_TIMEZONE', 'UTC : les tâches « à 8 h » s\'exécuteront à 8 h UTC') : $this->good($g, 'Fuseau horaire', config('app.timezone'));
    }

    // ── Base de données ──────────────────────────────────────────────────────────────────────
    private function database(): void
    {
        $g = 'Base de données';
        $c = config('database.default');
        $cfg = config("database.connections.{$c}");
        $driver = $cfg['driver'] ?? '?';
        $driver === 'pgsql' ? $this->good($g, 'Pilote PostgreSQL') : $this->caution($g, 'Pilote', "{$driver} : la production est prévue pour PostgreSQL (Neon)");

        try {
            $t = microtime(true);
            $version = DB::selectOne('select version() as v')->v ?? '?';
            $this->good($g, 'Connexion', sprintf('%s (%d ms)', trim(explode(' on ', $version)[0]), (microtime(true) - $t) * 1000));
        } catch (\Throwable $e) {
            $this->bad($g, 'Connexion', self::short($e->getMessage()));
            return;
        }

        $host = (string) ($cfg['host'] ?? '');
        $isNeon = str_contains($host, 'neon.tech');
        if ($isNeon) {
            ($cfg['sslmode'] ?? '') === 'require' ? $this->good($g, 'SSL Neon', 'sslmode=require') : $this->bad($g, 'SSL Neon', 'DB_SSLMODE=require obligatoire sur Neon');
            if (str_contains($host, '-pooler')) {
                config('backup.db_host') ? $this->good($g, 'Hôte direct pour migrations/sauvegardes', config('backup.db_host')) : $this->bad($g, 'DB_MIGRATION_HOST', 'absent : les migrations et pg_dump doivent passer par l\'hôte direct (sans -pooler)');
            } else {
                $this->caution($g, 'Pooler Neon', 'hôte direct utilisé pour le trafic web : préférez l\'hôte « -pooler » (plus de connexions simultanées)');
            }
        }

        try {
            if (! Schema::hasTable('migrations')) {
                $this->bad($g, 'Migrations', 'aucune table : lancer php artisan migrate --force');
            } else {
                $ran = DB::table('migrations')->pluck('migration')->all();
                $files = collect(glob(database_path('migrations/*.php')))->map(fn ($f) => basename($f, '.php'));
                $pending = $files->diff($ran)->count();
                $pending === 0 ? $this->good($g, 'Migrations à jour', count($ran).' appliquées') : $this->bad($g, 'Migrations', "{$pending} en attente : php artisan migrate --force");
            }
            $roles = Schema::hasTable('roles') ? DB::table('roles')->count() : 0;
            $roles > 0 ? $this->good($g, 'Rôles créés', "{$roles}") : $this->bad($g, 'Rôles', 'absents : php artisan db:seed --class=RolesSeeder --force');
            $settings = Schema::hasTable('settings') ? DB::table('settings')->count() : 0;
            $settings > 0 ? $this->good($g, 'Réglages du site', "{$settings}") : $this->bad($g, 'Réglages', 'absents : php artisan db:seed --class=SettingsSeeder --force');
            $admins = Schema::hasTable('model_has_roles') ? User::role(['super-admin', 'admin'])->count() : 0;
            $admins > 0 ? $this->good($g, 'Compte administrateur', "{$admins}") : $this->caution($g, 'Compte administrateur', 'aucun : définir ADMIN_PASSWORD (12 car. min.) puis db:seed --class=AdminUserSeeder --force');
        } catch (\Throwable $e) {
            $this->bad($g, 'Lecture du schéma', self::short($e->getMessage()));
        }
    }

    // ── Redis, cache, sessions ───────────────────────────────────────────────────────────────
    private function redisAndCache(): void
    {
        $g = 'Redis, cache et sessions';
        $uses = collect([config('cache.default'), config('session.driver'), config('queue.default')])->contains('redis');
        if ($uses) {
            try {
                $t = microtime(true);
                $pong = Redis::connection('default')->ping();
                $this->good($g, 'Redis répond', sprintf('%d ms', (microtime(true) - $t) * 1000));
            } catch (\Throwable $e) {
                $this->bad($g, 'Redis', self::short($e->getMessage()).' (REDIS_HOST / REDIS_PASSWORD)');
            }
        } else {
            $this->info_($g, 'Redis', 'non utilisé (cache/sessions/file ne sont pas en redis)');
        }

        try {
            $k = 'preflight:'.bin2hex(random_bytes(4));
            Cache::put($k, 'ok', 30);
            Cache::get($k) === 'ok' ? $this->good($g, 'Cache lecture/écriture', config('cache.default')) : $this->bad($g, 'Cache', 'valeur relue différente');
            Cache::forget($k);
            // onOneServer() (tâches planifiées) exige un cache à verrous partagé entre les services.
            in_array(config('cache.default'), ['redis', 'database', 'memcached', 'dynamodb'], true)
                ? $this->good($g, 'Verrous partagés (onOneServer)', config('cache.default'))
                : $this->caution($g, 'Verrous', 'cache « '.config('cache.default').' » non partagé entre services : tâches planifiées possiblement doublées');
        } catch (\Throwable $e) {
            $this->bad($g, 'Cache', self::short($e->getMessage()));
        }

        $driver = config('session.driver');
        in_array($driver, ['redis', 'database'], true) ? $this->good($g, 'Sessions partagées', $driver) : $this->caution($g, 'Sessions', "« {$driver} » : non partagées entre instances web et perdues à chaque déploiement");
    }

    // ── File d'attente et planificateur ──────────────────────────────────────────────────────
    private function queueAndScheduler(): void
    {
        $g = 'File d\'attente et planificateur';
        $q = config('queue.default');
        if ($q === 'sync') {
            $this->caution($g, 'File d\'attente', 'sync : e-mails et notifications bloquent la requête (utiliser redis en production)');
        } else {
            try {
                $size = \Illuminate\Support\Facades\Queue::size();
                $this->good($g, 'File « '.$q.' » accessible', "{$size} tâche(s) en attente");
                $size > 500 ? $this->caution($g, 'File engorgée', 'le service « queue » tourne-t-il ?') : null;
            } catch (\Throwable $e) {
                $this->bad($g, 'File d\'attente', self::short($e->getMessage()));
            }
        }
        try {
            $failed = Schema::hasTable('failed_jobs') ? DB::table('failed_jobs')->count() : 0;
            $failed === 0 ? $this->good($g, 'Aucune tâche échouée') : $this->caution($g, 'Tâches échouées', "{$failed} : php artisan queue:failed");
        } catch (\Throwable) {}

        $beat = Cache::get('scheduler:heartbeat');
        if (! $beat) {
            $this->caution($g, 'Planificateur', 'aucun battement : le service « scheduler » tourne-t-il ? (attendre 1 minute après son démarrage)');
        } else {
            $age = (int) abs(now()->diffInSeconds(\Illuminate\Support\Carbon::parse($beat)));
            $age < 180 ? $this->good($g, 'Planificateur actif', "dernier battement il y a {$age} s") : $this->bad($g, 'Planificateur', "arrêté depuis {$age} s : relancer le service « scheduler »");
        }
    }

    // ── Stockage des fichiers ────────────────────────────────────────────────────────────────
    private function storage(bool $prod): void
    {
        $g = 'Stockage des fichiers';
        foreach (['média' => media_disk(), 'privé' => private_disk()] as $label => $disk) {
            $driver = config("filesystems.disks.{$disk}.driver");
            if ($prod && $driver === 'local') {
                $this->caution($g, "Disque {$label} (« {$disk} »)", 'local : effacé à chaque déploiement du conteneur, utiliser R2/S3');
            }
            try {
                $path = 'preflight/'.bin2hex(random_bytes(4)).'.txt';
                Storage::disk($disk)->put($path, 'ok');
                $read = Storage::disk($disk)->get($path);
                Storage::disk($disk)->delete($path);
                $read === 'ok' ? $this->good($g, "Disque {$label} « {$disk} »", "écriture, lecture, suppression ({$driver})") : $this->bad($g, "Disque {$label}", 'relecture différente');
            } catch (\Throwable $e) {
                $this->bad($g, "Disque {$label} « {$disk} »", self::short($e->getMessage()).' (AWS_* ?)');
            }
        }
        if (media_disk() === private_disk() && $prod) {
            $this->bad($g, 'Séparation public/privé', 'MEDIA_DISK et PRIVATE_DISK identiques : les CV et pièces d\'identité seraient publics');
        }
        // Traitement des médias : images (GD + WebP) et vidéos (ffmpeg)
        $gd = extension_loaded('gd') ? gd_info() : [];
        ! empty($gd['JPEG Support']) && ! empty($gd['PNG Support']) && ! empty($gd['WebP Support'])
            ? $this->good($g, 'Traitement des images', 'GD avec JPEG, PNG et WebP')
            : $this->bad($g, 'Traitement des images', 'extension GD (avec JPEG, PNG, WebP) absente : les photos ne pourraient pas être redimensionnées');
        if (config('media.video.transcode')) {
            app(\App\Services\VideoProcessor::class)->available()
                ? $this->good($g, 'Traitement des vidéos', 'ffmpeg et ffprobe disponibles (file « media » : QUEUE_NAMES doit l\'inclure)')
                : $this->caution($g, 'Traitement des vidéos', 'ffmpeg/ffprobe introuvables : les vidéos sont publiées telles quelles, sans aperçu ni conversion');
        } else {
            $this->info_($g, 'Traitement des vidéos', 'désactivé (VIDEO_TRANSCODE=false)');
        }
        $url = media_url('preflight.txt');
        $this->info_($g, 'URL publique des médias', (string) $url);
        if ($prod && $url && ! str_starts_with($url, 'https://')) {
            $this->caution($g, 'URL des médias', 'pas en HTTPS : contenu mixte bloqué par les navigateurs (AWS_URL)');
        }
    }

    // ── E-mail ───────────────────────────────────────────────────────────────────────────────
    private function mail(bool $prod): void
    {
        $g = 'E-mail';
        $m = config('mail.default');
        if (in_array($m, ['log', 'array'], true)) {
            $prod ? $this->bad($g, 'Transport « '.$m.' »', 'personne ne reçoit l\'e-mail de vérification ni de réinitialisation') : $this->caution($g, 'Transport', $m);
        } else {
            $this->good($g, 'Transport', $m);
        }
        if ($m === 'resend' || $m === 'failover') {
            config('services.resend.key') ?: $this->bad($g, 'RESEND_API_KEY', 'vide');
        }
        if ($m === 'smtp' && ! config('mail.mailers.smtp.username')) {
            $this->caution($g, 'SMTP', 'MAIL_USERNAME vide');
        }
        $from = (string) config('mail.from.address');
        str_contains($from, 'example') || $from === '' ? $this->caution($g, 'Expéditeur', "« {$from} » : adresse d'un domaine vérifié chez le fournisseur requise") : $this->good($g, 'Expéditeur', $from);
    }

    // ── Temps réel ───────────────────────────────────────────────────────────────────────────
    private function realtime(): void
    {
        $g = 'Temps réel (Reverb)';
        if (config('broadcasting.default') !== 'reverb') {
            $this->caution($g, 'BROADCAST_CONNECTION', 'vaut « '.config('broadcasting.default').' » : messagerie instantanée désactivée');
            return;
        }
        $rv = config('broadcasting.connections.reverb');
        foreach (['key' => 'REVERB_APP_KEY', 'secret' => 'REVERB_APP_SECRET', 'app_id' => 'REVERB_APP_ID'] as $k => $env) {
            empty($rv[$k]) ? $this->bad($g, $env, 'vide') : null;
        }
        if (empty($rv['key']) || empty($rv['secret']) || empty($rv['app_id'])) return;
        $this->good($g, 'Clés Reverb définies');

        $o = $rv['options'];
        $client = ($rv['client']['host'] ?? null) ?: $o['host'];
        app()->isProduction() && in_array($client, ['localhost', '127.0.0.1', '0.0.0.0'], true)
            ? $this->bad($g, 'Adresse publique', "« {$client} » : les navigateurs ne peuvent pas s'y connecter (REVERB_HOST/REVERB_CLIENT_HOST)")
            : $this->info_($g, 'Navigateur → Reverb', sprintf('%s://%s:%s', ($rv['client']['scheme'] ?? null) ?: $o['scheme'], $client, ($rv['client']['port'] ?? null) ?: $o['port']));
        $this->info_($g, 'Serveur web → Reverb', sprintf('%s://%s:%s', $o['scheme'], $o['host'], $o['port']));

        if ($this->option('skip-network')) return;
        try {
            $r = Http::timeout(5)->get(sprintf('%s://%s:%s/up', $o['scheme'], $o['host'], $o['port']));
            $r->successful() ? $this->good($g, 'Service Reverb joignable', 'HTTP '.$r->status()) : $this->bad($g, 'Service Reverb', 'HTTP '.$r->status().' (le service « reverb » tourne-t-il ?)');
        } catch (\Throwable $e) {
            $this->bad($g, 'Service Reverb', self::short($e->getMessage()));
        }
    }

    // ── Services tiers ───────────────────────────────────────────────────────────────────────
    private function integrations(): void
    {
        $g = 'Services tiers';
        // Notifications push (Web Push / VAPID)
        $pub = (string) config('webpush.public_key'); $priv = (string) config('webpush.private_key');
        if ($pub !== '' && $priv !== '') {
            $this->good($g, 'Notifications push', 'clés VAPID présentes');
        } elseif ($pub !== '' || $priv !== '') {
            $this->bad($g, 'Notifications push', 'VAPID_PUBLIC_KEY et VAPID_PRIVATE_KEY doivent être renseignées ensemble');
        } else {
            $this->caution($g, 'Notifications push', 'désactivées (aucune clé VAPID) : générer avec « php artisan webpush:keys » pour les activer');
        }
        // Applications installables (page /installer)
        $dl = array_filter(config('installers.downloads'));
        $fp = config('installers.android.fingerprints');
        if (! $dl) {
            $this->caution($g, 'Applications installables', 'aucun lien de téléchargement : la page /installer annonce « bientôt disponible » (INSTALLERS_GITHUB_REPO ou INSTALLER_*_URL)');
        } elseif ((isset($dl['android']) || isset($dl['play'])) && ! $fp) {
            $this->caution($g, 'Application Android', 'ANDROID_SHA256_FINGERPRINTS vide : Android affichera une barre d\'adresse (voir installers/README.md)');
        } else {
            $this->good($g, 'Applications installables', count($dl).' lien(s) configuré(s)'.($fp ? ', empreinte Android déclarée' : ''));
        }
        // Passerelles de paiement administrées (FedaPay, KKiaPay, PayDunya, CinetPay en base)
        $router = app(\App\Services\Payments\PaymentRouter::class);
        try {
            $actifs = [];
            foreach (\App\Services\Payments\ProviderCatalog::keys() as $k) {
                if ($router->active($k, 'topup')) $actifs[] = \App\Services\Payments\ProviderCatalog::label($k).($router->active($k, 'payout') ? ' (+retraits)' : '');
            }
            $actifs ? $this->good($g, 'Passerelles de paiement', implode(', ', $actifs))
                    : $this->caution($g, 'Passerelles de paiement', 'aucune active : saisir les clés dans Administration → Passerelles de paiement');
        } catch (\Throwable $e) {
            $this->caution($g, 'Passerelles de paiement', 'état illisible : '.$e->getMessage());
        }
        $cp = config('services.cinetpay');
        $set = array_filter([$cp['api_key'] ?? null, $cp['site_id'] ?? null, $cp['secret_key'] ?? null]);
        if (count($set) === 3) {
            $this->good($g, 'CinetPay configuré', 'site '.$cp['site_id']);
            $this->info_($g, 'Webhook CinetPay à déclarer', rtrim(config('app.url'), '/').'/webhooks/cinetpay');
        } elseif ($set) {
            $this->bad($g, 'CinetPay', 'configuration incomplète (API_KEY, SITE_ID, SECRET_KEY : les trois sont requises)');
        } else {
            $this->caution($g, 'CinetPay', 'non configuré : la recharge du portefeuille répond « indisponible »');
        }

        $lk = config('services.livekit');
        $set = array_filter([$lk['url'] ?? null, $lk['api_key'] ?? null, $lk['api_secret'] ?? null]);
        if (count($set) === 3) {
            str_starts_with((string) $lk['url'], 'wss://') || str_starts_with((string) $lk['url'], 'ws://')
                ? $this->good($g, 'LiveKit configuré', $lk['url'])
                : $this->bad($g, 'LIVEKIT_URL', 'doit commencer par wss:// (adresse WebSocket)');
            $this->info_($g, 'Webhook LiveKit à déclarer', rtrim(config('app.url'), '/').'/webhooks/livekit');
            if (! $this->option('skip-network')) {
                $api = $lk['api_url'] ?: preg_replace(['#^wss://#', '#^ws://#'], ['https://', 'http://'], (string) $lk['url']);
                try {
                    // L'adresse racine d'un serveur LiveKit répond « OK » : preuve que le serveur est joignable.
                    $r = Http::timeout(5)->get(rtrim($api, '/').'/');
                    $r->status() < 500 ? $this->good($g, 'Serveur LiveKit joignable', 'HTTP '.$r->status()) : $this->bad($g, 'Serveur LiveKit', 'HTTP '.$r->status());
                } catch (\Throwable $e) {
                    $this->bad($g, 'Serveur LiveKit', self::short($e->getMessage()));
                }
            }
        } elseif ($set) {
            $this->bad($g, 'LiveKit', 'configuration incomplète (LIVEKIT_URL, API_KEY, API_SECRET)');
        } else {
            $this->caution($g, 'LiveKit', 'non configuré : lives et appels répondent « indisponible »');
        }

        foreach (['google' => 'Google', 'apple' => 'Apple'] as $k => $label) {
            $cfg = config("services.{$k}");
            $configured = $k === 'google' ? ! empty($cfg['client_id']) && ! empty($cfg['client_secret'])
                : ! empty($cfg['client_id']) && (! empty($cfg['client_secret']) || (! empty($cfg['key_id']) && ! empty($cfg['team_id']) && ! empty($cfg['private_key'])));
            $configured ? $this->good($g, "Connexion {$label}", 'retour : '.($cfg['redirect'] ?? '?')) : $this->info_($g, "Connexion {$label}", 'non configurée (bouton masqué)');
        }
        config('sentry.dsn') ? $this->good($g, 'Sentry', 'actif') : $this->info_($g, 'Sentry', 'inactif (SENTRY_LARAVEL_DSN vide)');
    }

    // ── Exploitation ─────────────────────────────────────────────────────────────────────────
    private function operations(): void
    {
        $g = 'Exploitation';
        $p = Process::fromShellCommandline('command -v pg_dump');
        $p->run();
        if (config('backup.enabled')) {
            $p->isSuccessful() ? $this->good($g, 'Sauvegarde nocturne', 'active, pg_dump présent') : $this->bad($g, 'Sauvegarde nocturne', 'activée mais pg_dump est introuvable dans l\'image');
        } else {
            app()->isProduction() ? $this->caution($g, 'Sauvegarde nocturne', 'désactivée (BACKUP_ENABLED=false)') : $this->info_($g, 'Sauvegarde nocturne', 'désactivée');
        }
        is_file(base_path('bootstrap/cache/config.php')) ? $this->good($g, 'Configuration en cache') : (app()->isProduction() ? $this->caution($g, 'Configuration', 'non mise en cache : php artisan optimize') : null);
    }

    /** Message d'erreur sur une ligne. */
    private static function short(string $m): string
    {
        return \Illuminate\Support\Str::limit(trim(preg_replace('/\s+/', ' ', $m)), 220);
    }
}
