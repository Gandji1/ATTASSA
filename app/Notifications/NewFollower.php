<?php
namespace App\Notifications;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;
class NewFollower extends Notification implements ShouldQueue {
    use Queueable;
    /** $mutuel : l'abonnement est devenu réciproque, les deux personnes sont maintenant amies. */
    public function __construct(public User $follower, public bool $mutuel = false) {}
    public function via($n): array { return ['database','broadcast']; }
    public function toArray($n): array {
        $message = $this->mutuel
            ? "{$this->follower->full_name} s'est abonné(e) à vous en retour : vous êtes maintenant amis"
            : "{$this->follower->full_name} s'est abonné(e) à vous";
        return ['type'=>'new_follower','message'=>$message,'sender_id'=>$this->follower->id,'sender_name'=>$this->follower->full_name,'sender_avatar'=>$this->follower->avatar_url,'url'=>"/{$this->follower->username}"];
    }
    public function toBroadcast($n): array { return $this->toArray($n); }
}
