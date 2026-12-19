<?php
namespace App\Notifications;
use App\Models\Group;
use App\Models\GroupBan;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

class GroupBanned extends Notification implements ShouldQueue
{
    use Queueable;
    public function __construct(public Group $group, public GroupBan $ban) {}
    public function via($n): array { return ['database']; }
    public function toArray($n): array
    {
        $duree = $this->ban->banned_until ? 'jusqu\'au '.$this->ban->banned_until->format('d/m/Y') : 'définitivement';
        return ['type' => 'group_banned', 'message' => "Vous avez été exclu du groupe « {$this->group->name} » {$duree}."
            .($this->ban->reason ? " Motif : {$this->ban->reason}" : ''), 'group_id' => $this->group->id, 'url' => '/groups'];
    }
}
