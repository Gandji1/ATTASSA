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
    public function register(): void {}

    public function boot(): void
    {
        // HTTPS en production
        if ($this->app->environment('production')) {
            URL::forceScheme('https');
        }

        // Pagination Tailwind
        Paginator::useTailwind();

        // Policies
        Gate::policy(\App\Models\Post::class,  \App\Policies\PostPolicy::class);
        Gate::policy(\App\Models\Event::class, \App\Policies\EventPolicy::class);

        // Gates admin
        Gate::define('admin', fn($u) => $u->hasRole(['super-admin','admin']));
        Gate::define('moderator', fn($u) => $u->hasRole(['super-admin','admin','moderator']));

        // Rate limiters
        RateLimiter::for('api',      fn(Request $r) => Limit::perMinute(120)->by($r->user()?->id ?: $r->ip()));
        RateLimiter::for('posts',    fn(Request $r) => Limit::perHour(30)->by($r->user()?->id ?: $r->ip()));
        RateLimiter::for('messages', fn(Request $r) => Limit::perMinute(60)->by($r->user()?->id ?: $r->ip()));
        RateLimiter::for('login',    fn(Request $r) => Limit::perMinute(5)->by($r->string('email')->lower()));

        // Blade directives
        Blade::directive('money', fn($e) => "<?php echo number_format({$e},0,',',' ').' XOF' ?>");

        // Password reset URL
        ResetPassword::createUrlUsing(fn($user, $token) =>
            url("/reset-password/{$token}?email=".urlencode($user->email))
        );
    }
}
