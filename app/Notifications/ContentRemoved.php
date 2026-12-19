<?php
namespace App\Notifications;
use App\Models\Report;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

/** Un contenu du membre a été retiré ou son espace suspendu après signalement : lien direct vers le recours. */
class ContentRemoved extends Notification implements ShouldQueue
{
    use Queueable;
    public function __construct(public Report $report, public string $label) {}
    public function via($n): array { return ['database', 'broadcast']; }
    public function toArray($n): array
    {
        $motif = \App\Models\Report::REASONS[$this->report->reason] ?? $this->report->reason;
        return ['type' => 'content_removed', 'message' => "{$this->label} a été retiré(e) (motif : {$motif}). Vous pouvez contester cette décision.",
            'report_id' => $this->report->id, 'url' => route('appeals.index', ['report' => $this->report->id])];
    }
    public function toBroadcast($n): array { return $this->toArray($n); }
}
