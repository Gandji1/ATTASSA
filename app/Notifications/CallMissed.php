<?php
namespace App\Notifications;
use App\Models\Call;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class CallMissed extends Notification {
    use Queueable;
    public function __construct(public Call $call) {}
    public function via($n): array { return ['database']; }
    public function toArray($n): array {
        $i = $this->call->initiator;
        $type = $this->call->type === 'video' ? 'vidéo' : 'audio';
        return ['type'=>'call_missed','message'=>"Appel {$type} manqué de {$i->full_name}",'sender_id'=>$i->id,'sender_avatar'=>$i->avatar_url,
            'url'=>$this->call->conversation_id ? '/messages/'.$this->call->conversation_id : '/messages'];
    }
}
