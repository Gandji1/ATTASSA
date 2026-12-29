<?php

namespace App\Console\Commands;

use App\Events\LiveStateChanged;
use App\Http\Controllers\LiveReplayController;
use App\Models\Live;
use App\Models\LiveViewer;
use App\Services\LiveKit\LiveKitService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

class LivesReplaysEntretien extends Command
{
    protected $signature = 'lives:replays-entretien';
    protected $description = 'Clôt les lives abandonnés par leur hôte, relance les assemblages en attente et supprime les rediffusions trop anciennes';

    public function handle(): int
    {
        // 1. Hôte disparu (onglet fermé, batterie) : plus de morceau depuis N minutes → le live est clos, la rediffusion est assemblée
        $minutes = (int) config('live.replay.stale_minutes', 10);
        $stale = now()->subMinutes($minutes);
        $video = app(LiveKitService::class);
        Live::where('status', 'live')->where('record', true)->whereNotNull('rec_key')->where('rec_last_at', '<', $stale)->get()->each(function (Live $l) use ($video) {
            if ($video->inRoom($video->liveRoom($l->id), $l->user_id) === true) return;   // toujours là
            $l->update(['status' => 'ended', 'ended_at' => $l->rec_last_at ?? now()]);
            $this->line("Live #{$l->id} clos (hôte absent)");
        });

        // 1 bis. Même sans enregistrement : un live dont l'hôte n'est plus dans la salle vidéo depuis N minutes est clos
        Live::where('status', 'live')->get()->each(function (Live $l) use ($video, $minutes) {
            $cle = "live:{$l->id}:hote-absent";
            if ($video->inRoom($video->liveRoom($l->id), $l->user_id) !== false) { Cache::forget($cle); return; }
            $depuis = Cache::get($cle);
            if (! $depuis) { Cache::put($cle, now()->getTimestamp(), now()->addDay()); return; }
            if (now()->getTimestamp() - $depuis < ($minutes - 1) * 60) return;

            $l->update(['status' => 'ended', 'ended_at' => now()]);
            LiveViewer::where('live_id', $l->id)->whereNull('left_at')->update(['left_at' => now()]);
            $l->guests()->whereIn('status', ['invited', 'joined'])->update(['status' => 'left']);
            $video->deleteRoom($video->liveRoom($l->id));
            broadcast(new LiveStateChanged($l, 'ended'));
            Cache::forget($cle);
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
