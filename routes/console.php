<?php

use App\Jobs\BirthdayReminderJob;
use App\Jobs\ProcessEphemeralMessagesJob;
use App\Jobs\ProcessExpiredStoriesJob;
use Illuminate\Support\Facades\Schedule;

/*
|--------------------------------------------------------------------------
| Tâches planifiées
|--------------------------------------------------------------------------
| Laravel 11+ ne lit plus app/Console/Kernel.php : tout se déclare ici.
| En production, un processus doit exécuter `php artisan schedule:work`
| (ou `schedule:run` chaque minute) : voir README, section Déploiement.
*/

// Stories expirées → archive privée (chaque heure)
Schedule::job(new ProcessExpiredStoriesJob)->hourly()->name('stories-expirees')->withoutOverlapping()->onOneServer();

// Messages éphémères expirés (toutes les 5 minutes)
Schedule::job(new ProcessEphemeralMessagesJob)->everyFiveMinutes()->name('messages-ephemeres')->withoutOverlapping()->onOneServer();

// Rappels d'anniversaires (chaque jour à 8 h, heure de l'application)
Schedule::job(new BirthdayReminderJob)->dailyAt('08:00')->name('anniversaires')->onOneServer();

// Rappels d'événements (J-7 et J-1)
Schedule::command('events:send-reminders --days=7')->dailyAt('09:00')->name('rappels-evenements-j7')->onOneServer();
Schedule::command('events:send-reminders --days=1')->dailyAt('09:00')->name('rappels-evenements-j1')->onOneServer();

// Entretien : tâches échouées et lots anciens (hebdomadaire)
Schedule::command('queue:prune-failed --hours=336')->weekly()->onOneServer();
Schedule::command('queue:prune-batches --hours=48 --unfinished=72')->daily()->onOneServer();

// Nettoyage des tags de cache orphelins : uniquement avec le cache Redis
Schedule::command('cache:prune-stale-tags')->weekly()->onOneServer()
    ->when(fn () => config('cache.default') === 'redis');

// Publicité : clôture et remboursement des budgets non dépensés (chaque heure)
Schedule::command('interests:refresh')->dailyAt('03:30')->name('interets-membres')->withoutOverlapping()->onOneServer();
Schedule::command('ads:settle')->everyFiveMinutes()->name('pub-cloture')->withoutOverlapping()->onOneServer();

// Gains créateurs : versement quotidien des vues valides
Schedule::command('creator:accrue')->dailyAt('03:30')->name('gains-createurs')->withoutOverlapping()->onOneServer();

// Appels : sonneries restées sans réponse → « manqué » (chaque minute)
// Mesure de latence base/Redis (visible dans les journaux du conteneur planificateur)
Schedule::command('perf:latency')->everyTenMinutes()->name('mesure-latence')->withoutOverlapping()->onOneServer();

// Classement du fil : les scores se mettent aussi à jour à chaque interaction, ceci rattrape le reste
Schedule::command('feed:rank')->everyFiveMinutes()->name('classement-fil')->withoutOverlapping()->onOneServer();

Schedule::command('lives:replays-entretien')->everyFiveMinutes()->name('rediffusions-entretien')->withoutOverlapping()->onOneServer();
// Vidéos publiées avant la version légère : recodées quelques-unes à la fois (file « media »)
Schedule::command('videos:alleger --lot=3')->everyFiveMinutes()->name('videos-allegees')->withoutOverlapping()->onOneServer();
// Copies « qualité d'origine » encore en ligne : déplacées sur le disque du serveur (ne fait rien ensuite)
Schedule::command('videos:deplacer-origines')->everyFiveMinutes()->name('origines-sur-serveur')->withoutOverlapping(120)->onOneServer();

// Neon plein : ses fichiers les plus anciens rejoignent le serveur (voir DechargerNeon)
Schedule::command('stockage:decharger')->hourlyAt(23)->name('decharge-neon')->withoutOverlapping(180)->onOneServer();
Schedule::command('calls:expire')->everyMinute()->name('appels-manques')->withoutOverlapping()->onOneServer();

// Abonnements de pages : renouvellement des échéances du jour, expiration des autres (chaque jour à 3 h)
Schedule::command('pages:renew-subscriptions')->dailyAt('03:00')->name('abonnements-pages')->withoutOverlapping()->onOneServer();

// Billets d'événements : reversement aux organisateurs une fois l'événement commencé (chaque heure)
Schedule::command('events:settle-tickets')->hourly()->name('billets-evenements')->withoutOverlapping()->onOneServer();

// Tendances : hashtags les plus utilisés sur les dernières 24 h (chaque heure)
Schedule::command('hashtags:trending')->hourly()->name('tendances')->withoutOverlapping()->onOneServer();

// Meilleur membre de la semaine : publié par le système au jour et à l'heure réglés (mercredi 18 h par défaut)
Schedule::command('membres:meilleur')->everyFifteenMinutes()->name('meilleur-membre')->withoutOverlapping()->onOneServer();

// Sauvegarde de la base chaque nuit (copie indépendante de Neon, sur le disque privé). Désactivable : BACKUP_ENABLED=false.
Schedule::command('db:backup --keep='.config('backup.keep'))->dailyAt('02:15')->name('sauvegarde-base')->onOneServer()
    ->when(fn () => (bool) config('backup.enabled'));

// Battement du planificateur : lu par `app:preflight` pour vérifier que le service « scheduler » tourne.
Schedule::call(fn () => \Illuminate\Support\Facades\Cache::put('scheduler:heartbeat', now()->toIso8601String(), 600))
    ->everyMinute()->name('battement-planificateur');

// Ventes sécurisées Marketplace : libération automatique après délai, remboursement si rien n'est remis, rappels aux vendeurs
Schedule::command('marketplace:settle-orders')->hourly()->name('ventes-securisees')->withoutOverlapping()->onOneServer();

// Retraits Mobile Money : contrôle du statut chez CinetPay toutes les 10 minutes (filet de sécurité de la notification)
Schedule::command('withdrawals:sync')->everyTenMinutes()->name('retraits-sync')->withoutOverlapping()->onOneServer();

// Montages de reels (duo, collage, son) : un montage « en cours » depuis plus de 2 h (travailleur perdu) est clos en échec
// et sa vidéo brute effacée ; les montages terminés ou échoués sont oubliés après une semaine.
Schedule::call(function () {
    $disk = \Illuminate\Support\Facades\Storage::disk(media_disk());
    \App\Models\ReelDraft::where('status', 'processing')->where('created_at', '<', now()->subHours(2))->each(function ($d) use ($disk) {
        try { $disk->delete($d->clip_path); } catch (\Throwable) {}
        foreach ((array) ($d->params['overlays'] ?? []) as $ov) { try { $disk->delete($ov['path'] ?? ''); } catch (\Throwable) {} }
        $d->update(['status' => 'failed', 'error' => 'le montage a pris trop de temps, réessayez.']);
    });
    \App\Models\ReelDraft::where('status', '!=', 'processing')->where('updated_at', '<', now()->subDays(7))->delete();
})->hourly()->name('montages-reels-entretien')->onOneServer();
