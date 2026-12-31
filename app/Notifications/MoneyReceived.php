<?php
namespace App\Notifications;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

class MoneyReceived extends Notification implements ShouldQueue
{
    use Queueable;

    /** Part de la somme qui provient d'une dotation (déclarée hors constructeur : les envois déjà en file restent lisibles). */
    public float $dotation = 0.0;

    public function deDotation(float $part): static
    {
        $this->dotation = $part;

        return $this;
    }

    public function __construct(
        public User $sender,
        public float $amount,
        public string $type = 'transfer', // transfer, tip, stars
        public ?int $count = null,
    ) {}

    public function via($n): array { return ['database']; }

    /** Pourboires et étoiles = revenus créateur ; virements = transactions. */
    public function preferenceKey(): string { return in_array($this->type, ['tip', 'stars', 'page_subscription', 'event_ticket'], true) ? 'creator_earnings' : 'payments'; }

    public function toArray($n): array
    {
        $msg = match($this->type) {
            'live_gift' => "🎁 {$this->sender->full_name} vous a offert un cadeau pendant son live : +" . number_format($this->amount, 0, ',', ' ') . ' XOF',
            'tip'    => "💰 {$this->sender->full_name} vous a envoyé un pourboire de " . number_format($this->amount, 0, ',', ' ') . " XOF",
            'stars'  => "⭐ {$this->sender->full_name} vous a envoyé {$this->count} étoile(s) — " . number_format($this->amount, 0, ',', ' ') . " XOF",
            'event_ticket' => "🎟️ Billet vendu pour votre événement ({$this->sender->full_name}) : +" . number_format($this->amount, 0, ',', ' ') . ' XOF',
            'page_subscription' => "📰 {$this->sender->full_name} s'est abonné(e) à votre page : +" . number_format($this->amount, 0, ',', ' ') . " XOF",
            default  => "💳 {$this->sender->full_name} vous a envoyé " . number_format($this->amount, 0, ',', ' ') . " XOF",
        };
        if ($this->dotation > 0) {
            $msg .= $this->dotation >= $this->amount ? ' · 🎁 Provient d\'une dotation' : ' · 🎁 dont '.number_format($this->dotation, 0, ',', ' ').' XOF de dotation';
        }

        return [
            'type'          => 'money_received',
            'message'       => $msg,
            'sender_id'     => $this->sender->id,
            'sender_name'   => $this->sender->full_name,
            'sender_avatar' => $this->sender->avatar_url,
            'amount'        => $this->amount,
            'url'           => '/wallet',
        ];
    }
}
