<?php
namespace App\Notifications;
use App\Models\AdCampaign;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;
class CampaignApproved extends Notification implements ShouldQueue {
    use Queueable;
    public function __construct(public AdCampaign $campaign) {}
    public function via($n): array { return ['database','broadcast']; }
    public function toArray($n): array {
        return ['type'=>'campaign_approved','message'=>"Votre campagne \"{$this->campaign->name}\" est maintenant active",'campaign_id'=>$this->campaign->id,'url'=>'/ads'];
    }
    public function toBroadcast($n): array { return $this->toArray($n); }
}
