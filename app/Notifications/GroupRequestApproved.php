<?php
namespace App\Notifications;
use App\Models\Group;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;
class GroupRequestApproved extends Notification implements ShouldQueue {
    use Queueable;
    public function __construct(public Group $group) {}
    public function via($n): array { return ['database','broadcast']; }
    public function toArray($n): array {
        return ['type'=>'group_request_approved','message'=>"Votre demande pour rejoindre \"{$this->group->name}\" a été acceptée",'group_id'=>$this->group->id,'url'=>"/groups/{$this->group->slug}"];
    }
    public function toBroadcast($n): array { return $this->toArray($n); }
}
