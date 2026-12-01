<?php
namespace App\Notifications;
use App\Models\AdCampaign;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;
class CampaignRejected extends Notification implements ShouldQueue {
    use Queueable;
    public function __construct(public AdCampaign $campaign, public string $reason) {}
    public function via($n): array { return ['database','broadcast']; }
    public function toArray($n): array {
        return ['type'=>'campaign_rejected','message'=>"Votre campagne \"{$this->campaign->name}\" a été rejetée : {$this->reason}",'campaign_id'=>$this->campaign->id,'url'=>'/ads'];
    }
    public function toBroadcast($n): array { return $this->toArray($n); }
}
