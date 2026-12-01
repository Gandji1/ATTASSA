<?php
namespace App\Notifications;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;
class UserWarning extends Notification implements ShouldQueue {
    use Queueable;
    public function __construct(public string $reason) {}
    public function via($n): array { return ['database','broadcast']; }
    public function toArray($n): array {
        return ['type'=>'user_warning','message'=>"Avertissement administratif : {$this->reason}",'url'=>'/settings'];
    }
    public function toBroadcast($n): array { return $this->toArray($n); }
}
