<?php
namespace App\Notifications;

use App\Models\ReelDraft;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/** Le montage d'un reel (duo, collage, son, effets) est terminé — ou a échoué. */
class ReelDraftFinished extends Notification
{
    use Queueable;
    public function __construct(public ReelDraft $draft) {}
    public function via($n): array { return ['database']; }
    public function preferenceKey(): string { return 'shares'; }
    public function toArray($n): array
    {
        $ok = $this->draft->status === 'done' && $this->draft->reel_id;
        return [
            'type' => $ok ? 'reel_ready' : 'reel_failed',
            'message' => $ok ? 'Votre reel est prêt et publié.' : 'Le montage de votre reel a échoué : '.($this->draft->error ?: 'réessayez avec une autre vidéo.'),
            'url' => $ok ? '/reels/'.$this->draft->reel_id : '/reels?tab=mine',
        ];
    }
}
