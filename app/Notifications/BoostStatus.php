<?php
namespace App\Notifications;

use App\Models\PostBoost;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

/** Avancement d'un boost : démarré, terminé (avec résultats), arrêté, refusé. */
class BoostStatus extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public PostBoost $boost, public string $event, public float $refunded = 0) {}

    public function via($n): array { return ['database', 'broadcast']; }

    public function toArray($n): array
    {
        $b = $this->boost;
        $fmt = fn ($v) => number_format((float) $v, 0, ',', ' ');
        $msg = match ($this->event) {
            'started'   => "🚀 Votre boost est en ligne : jusqu'à ".$fmt((float) $b->budget_held / max((float) config('monetization.ads.cpm'), 1) * 1000)." personnes pendant {$b->durationLabel()}.",
            'topped_up' => "➕ Boost rechargé : ".$fmt($b->budget_held)." XOF au total et une diffusion jusqu'au ".($b->ends_at ? $b->ends_at->timezone(config('app.timezone'))->format('d/m/Y à H:i') : 'terme prévu').'.',
            'finished'  => "📊 Boost terminé : {$fmt($b->reach)} personne(s) atteinte(s), {$fmt($b->clicks)} clic(s), {$fmt($b->spent)} XOF dépensés".($this->refunded > 0 ? ", {$fmt($this->refunded)} XOF remboursés." : '.'),
            'cancelled' => "Boost arrêté : {$fmt($b->reach)} personne(s) atteinte(s)".($this->refunded > 0 ? ", {$fmt($this->refunded)} XOF remboursés sur votre portefeuille." : '.'),
            'rejected'  => 'Votre boost a été refusé'.($b->rejection_reason ? ' : '.$b->rejection_reason : '.').($this->refunded > 0 ? " Le budget ({$fmt($this->refunded)} XOF) vous est remboursé." : ''),
            default     => 'Mise à jour de votre boost.',
        };
        return ['type' => 'boost_'.$this->event, 'message' => $msg, 'boost_id' => $b->id, 'post_id' => $b->post_id, 'url' => '/ads/boosts'];
    }

    public function toBroadcast($n): array { return $this->toArray($n); }
}
