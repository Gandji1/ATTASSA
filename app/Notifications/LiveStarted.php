<?php
namespace App\Notifications;
use App\Models\Live;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

/** « X est en direct » — envoyée aux amis et abonnés autorisés à voir le live (catégorie « lives »). */
class LiveStarted extends Notification implements ShouldQueue {
    use Queueable;
    public function __construct(public Live $live) {}
    public function via($n): array { return ['database','broadcast']; }
    public function toArray($n): array {
        $host = $this->live->user;
        $titre = $this->live->title ? ' : '.$this->live->title : '';
        return ['type'=>'live_started','message'=>"{$host->full_name} est en direct{$titre}",'live_id'=>$this->live->id,'sender_id'=>$host->id,'sender_avatar'=>$host->avatar_url,'url'=>"/live/{$this->live->id}"];
    }
    public function toBroadcast($n): array { return $this->toArray($n); }
}
