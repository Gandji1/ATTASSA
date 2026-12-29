<?php

namespace App\Console\Commands;

use App\Http\Controllers\LiveReplayController;
use App\Models\Live;
use Illuminate\Console\Command;

class LivesReplaysEntretien extends Command
{
    protected $signature = 'lives:replays-entretien';
    protected $description = 'Clôt les lives enregistrés abandonnés par leur hôte, relance les assemblages en attente et supprime les rediffusions trop anciennes';

    public function handle(): int
    {
        // 1. Hôte disparu (onglet fermé, batterie) : plus de morceau depuis N minutes → le live est clos, la rediffusion est assemblée
        $stale = now()->subMinutes((int) config('live.replay.stale_minutes', 10));
        Live::where('status', 'live')->whereNotNull('rec_key')->where('rec_last_at', '<', $stale)->get()->each(function (Live $l) {
            $l->update(['status' => 'ended', 'ended_at' => $l->rec_last_at ?? now()]);
            $this->line("Live #{$l->id} clos (hôte absent)");
        });

        // 2. Live terminé dont l'assemblage n'a pas été lancé (file redémarrée…) : on le relance
        Live::where('status', 'ended')->where('replay_status', 'recording')->whereNotNull('rec_key')
            ->where('updated_at', '<', now()->subMinutes(5))->pluck('id')->each(function ($id) {
                \App\Jobs\AssembleLiveReplayJob::dispatch($id);
                $this->line("Assemblage relancé pour le live #{$id}");
            });

        // 3. Assemblage bloqué depuis plus d'une heure : on le déclare échoué
        Live::where('replay_status', 'processing')->where('updated_at', '<', now()->subHour())->update(['replay_status' => 'failed']);

        // 4. Conservation limitée
        // Aussi les assemblages en échec : leurs morceaux occupent le serveur sans pouvoir être regardés
        $days = (int) config('live.replay.retention_days', 7);
        if ($days > 0) {
            Live::whereIn('replay_status', ['ready', 'failed'])->where('ended_at', '<', now()->subDays($days))->lazyById()->each(function (Live $l) {
                LiveReplayController::purge($l, 'expired');
                $this->line("Rediffusion du live #{$l->id} supprimée (ancienneté)");
            });
        }
        return self::SUCCESS;
    }
}
