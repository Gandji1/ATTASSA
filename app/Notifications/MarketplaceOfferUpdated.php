<?php
namespace App\Notifications;

use App\Models\MarketplaceListing;
use App\Models\MarketplaceOffer;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

/** Évolution d'une offre (réponse du vendeur, réponse de l'acheteur à une contre-offre, annonce plus disponible). */
class MarketplaceOfferUpdated extends Notification implements ShouldQueue
{
    use Queueable;

    public const EVENTS = ['accepted', 'declined', 'countered', 'counter_accepted', 'counter_declined', 'withdrawn', 'unavailable'];

    public function __construct(public MarketplaceListing $listing, public MarketplaceOffer $offer, public User $actor, public string $event) {}

    public function via($n): array { return ['database', 'broadcast']; }

    public function toArray($n): array
    {
        $t = $this->listing->title;
        $fmt = fn ($v) => number_format((float) $v, 0, ',', ' ').' XOF';
        $message = match ($this->event) {
            'accepted'         => "{$this->actor->full_name} a accepté votre offre de {$fmt($this->offer->amount)} pour « {$t} »",
            'declined'         => "{$this->actor->full_name} a refusé votre offre pour « {$t} »",
            'countered'        => "{$this->actor->full_name} vous propose {$fmt($this->offer->counter_amount)} pour « {$t} »",
            'counter_accepted' => "{$this->actor->full_name} a accepté votre contre-offre de {$fmt($this->offer->amount)} pour « {$t} »",
            'counter_declined' => "{$this->actor->full_name} a refusé votre contre-offre pour « {$t} »",
            'withdrawn'        => "{$this->actor->full_name} a retiré son offre pour « {$t} »",
            default            => "« {$t} » n'est plus disponible : votre offre a été clôturée",
        };
        return [
            'type' => 'marketplace_offer_updated', 'event' => $this->event, 'message' => $message,
            'listing_id' => $this->listing->id, 'offer_id' => $this->offer->id,
            'sender_id' => $this->actor->id, 'sender_avatar' => $this->actor->avatar_url,
            'url' => "/marketplace/{$this->listing->id}",
        ];
    }

    public function toBroadcast($n): array { return $this->toArray($n); }
}
