<?php
namespace App\Providers;

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Blade;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Une seule instance par requête : les annonces d'une même publication se regroupent
        $this->app->scoped(\App\Services\Direct\CompteursDirects::class);
    }

    public function boot(): void
    {
        // Disques « hybrides » : volume du serveur + stockage en ligne (voir App\Support\DisqueHybride)
        \Illuminate\Support\Facades\Storage::extend('hybride', function ($app, array $config) {
            $adaptateur = new \App\Support\DisqueHybride(
                $config['racine'], $config['distant'], (bool) $config['serveur_dabord'],
                (int) config('filesystems.volume_place_minimale'),
            );

            return new \Illuminate\Filesystem\FilesystemAdapter(
                new \League\Flysystem\Filesystem($adaptateur), $adaptateur, $config,
            );
        });

        // Taux de commission réglés par l'administration (les valeurs du .env sont les valeurs par défaut)
        \App\Services\FinanceRates::apply();
        \Illuminate\Support\Facades\Queue::before(fn () => \App\Services\FinanceRates::apply());
        \App\Services\SiteConfig::apply();
        \Illuminate\Support\Facades\Queue::before(fn () => \App\Services\SiteConfig::apply());

        // Les listes de publicités candidates sont gardées 30 s en cache : tout changement d'état les invalide aussitôt
        foreach ([\App\Models\Ad::class, \App\Models\AdSet::class, \App\Models\AdCampaign::class, \App\Models\PostBoost::class] as $model) {
            $model::saved(function ($m) { if ($m->wasRecentlyCreated || $m->wasChanged(['status', 'budget_held', 'starts_at', 'ends_at', 'placements', 'audience'])) \App\Services\Ads\AdService::bumpCandidates(); });
            $model::deleted(fn () => \App\Services\Ads\AdService::bumpCandidates());
        }

        // Fil d'actualité : annonces, offres d'emploi, avis et événements publiés sont repris dans le fil ; leur modification
        // met la carte à jour, leur suppression (ou archivage / fermeture / passage en privé) la retire.
        $annonces = fn () => app(\App\Services\FeedAnnouncementService::class);
        foreach ([\App\Models\MarketplaceListing::class, \App\Models\Job::class, \App\Models\PageReview::class, \App\Models\Event::class] as $model) {
            $model::saved(function ($m) use ($annonces) {
                if ($m->wasRecentlyCreated || ! $m->wasChanged(['title', 'description', 'comment', 'rating', 'status', 'is_active', 'privacy', 'expires_at', 'is_cancelled', 'group_id', 'eventable_id'])) return;
                if (\App\Models\Post::where('attachable_type', $m::class)->where('attachable_id', $m->getKey())->exists()) $annonces()->publishSafely($m);
            });
            $model::deleted(fn ($m) => $annonces()->retract($m));
        }

        // HTTPS en production
        if ($this->app->environment('production')) {
            URL::forceScheme('https');
        }

        // Fournisseur « Se connecter avec Apple » (non inclus dans Socialite de base)
        \Illuminate\Support\Facades\Event::listen(\SocialiteProviders\Manager\SocialiteWasCalled::class, \SocialiteProviders\Apple\AppleExtendSocialite::class.'@handle');

        // Pagination Tailwind
        Paginator::useTailwind();

        // Policies
        Gate::policy(\App\Models\Post::class,  \App\Policies\PostPolicy::class);
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Notifications\Events\NotificationSending::class, \App\Listeners\HonorNotificationPreferences::class);
        // DeliverNotificationChannels (NotificationSent) est enregistré par la découverte automatique des écouteurs de app/Listeners
        $this->app->bind(\App\Services\Push\PushTransport::class, \App\Services\Push\MinishlinkTransport::class);
        Gate::policy(\App\Models\Comment::class, \App\Policies\CommentPolicy::class);
        Gate::policy(\App\Models\Page::class, \App\Policies\PagePolicy::class);
        Gate::policy(\App\Models\Event::class, \App\Policies\EventPolicy::class);

        // Gates admin
        Gate::define('admin', fn($u) => $u->hasRole(['super-admin','admin']));
        Gate::define('moderator', fn($u) => $u->hasRole(['super-admin','admin','moderator']));

        // Limitation de débit. Clé : membre connecté, sinon adresse IP.
        $par = fn (Request $r) => $r->user()?->id ?: $r->ip();

        RateLimiter::for('global',  fn (Request $r) => Limit::perMinute(300)->by($par($r)));
        RateLimiter::for('guest',   fn (Request $r) => Limit::perMinute(60)->by($r->ip()));
        RateLimiter::for('api',     fn (Request $r) => Limit::perMinute(120)->by($par($r)));
        RateLimiter::for('posts',   fn (Request $r) => Limit::perHour(30)->by($par($r)));
        RateLimiter::for('comments', fn (Request $r) => Limit::perMinute(30)->by($par($r)));
        RateLimiter::for('messages', fn (Request $r) => Limit::perMinute(60)->by($par($r)));
        RateLimiter::for('uploads', fn (Request $r) => Limit::perHour(60)->by($par($r)));
        RateLimiter::for('social',  fn (Request $r) => Limit::perHour(100)->by($par($r)));
        RateLimiter::for('reports', fn (Request $r) => Limit::perHour(20)->by($par($r)));
        RateLimiter::for('ads', fn (Request $r) => Limit::perMinute(240)->by($r->user()?->id ?: $r->ip()));
        RateLimiter::for('calls', fn (Request $r) => Limit::perMinute(30)->by($r->user()?->id ?: $r->ip()));
        RateLimiter::for('live-react', fn (Request $r) => Limit::perMinute(240)->by($r->user()?->id ?: $r->ip()));
        RateLimiter::for('live-gift', fn (Request $r) => Limit::perMinute(40)->by($r->user()?->id ?: $r->ip()));
        RateLimiter::for('live-rec', fn (Request $r) => Limit::perMinute(60)->by($r->user()?->id ?: $r->ip()));
        RateLimiter::for('live-preview', fn (Request $r) => Limit::perMinute(40)->by($r->user()?->id ?: $r->ip()));
        RateLimiter::for('live-snapshot', fn (Request $r) => Limit::perMinute(30)->by($r->user()?->id ?: $r->ip()));
        RateLimiter::for('pixel', fn (Request $r) => Limit::perMinute(240)->by($r->ip().'|'.$r->route('pixelId')));
        RateLimiter::for('webhooks', fn (Request $r) => Limit::perMinute(120)->by($r->ip()));
        RateLimiter::for('search',  fn (Request $r) => Limit::perMinute(60)->by($par($r)));

        // Connexion : par identifiant ET par adresse IP (un attaquant qui change d'identifiant reste limité).
        RateLimiter::for('login', fn (Request $r) => [
            Limit::perMinute(5)->by(mb_strtolower((string) $r->input('login')).'|'.$r->ip()),
            Limit::perMinute(20)->by('ip:'.$r->ip()),
        ]);
        RateLimiter::for('register',       fn (Request $r) => Limit::perHour(10)->by($r->ip()));
        RateLimiter::for('password-reset', fn (Request $r) => Limit::perHour(5)->by(mb_strtolower((string) $r->input('email')).'|'.$r->ip()));
        RateLimiter::for('two-factor',     fn (Request $r) => Limit::perMinute(5)->by($r->session()->get('2fa_user_id', $r->ip())));

        // Portefeuille : le code PIN n'a que 4 chiffres, il faut empêcher de l'essayer en masse.
        RateLimiter::for('wallet', fn (Request $r) => [
            Limit::perMinute(5)->by('w:'.$par($r)),
            Limit::perHour(40)->by('wh:'.$par($r)),
        ]);

        // Blade directives
        Blade::directive('money', fn($e) => "<?php echo number_format({$e},0,',',' ').' XOF' ?>");

        // Password reset URL
        ResetPassword::createUrlUsing(fn($user, $token) =>
            url("/reset-password/{$token}?email=".urlencode($user->email))
        );
    }
}
