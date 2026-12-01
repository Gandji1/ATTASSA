<?php
namespace App\Notifications;
use App\Models\MarketplaceListing;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;
class MarketplaceOffer extends Notification implements ShouldQueue {
    use Queueable;
    public function __construct(public MarketplaceListing $listing, public User $buyer, public float $amount) {}
    public function via($n): array { return ['database','broadcast']; }
    public function toArray($n): array {
        return ['type'=>'marketplace_offer','message'=>"{$this->buyer->full_name} propose ".number_format($this->amount,0,',',' ')." XOF pour \"{$this->listing->title}\"",'listing_id'=>$this->listing->id,'sender_id'=>$this->buyer->id,'sender_avatar'=>$this->buyer->avatar_url,'url'=>"/marketplace/{$this->listing->id}"];
    }
    public function toBroadcast($n): array { return $this->toArray($n); }
}
