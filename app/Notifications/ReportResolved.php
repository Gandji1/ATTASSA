<?php
namespace App\Notifications;
use App\Models\Report;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

/** Le signalant est informé de l'issue de son signalement. */
class ReportResolved extends Notification implements ShouldQueue
{
    use Queueable;
    public function __construct(public Report $report) {}
    public function via($n): array { return ['database']; }
    public function toArray($n): array
    {
        $msg = $this->report->action_taken === 'dismiss'
            ? 'Après examen, votre signalement n\'a pas conduit à une sanction. Merci de votre vigilance.'
            : 'Merci : votre signalement a été examiné et une mesure a été prise.';
        return ['type' => 'report_resolved', 'message' => $msg, 'report_id' => $this->report->id, 'url' => '/reports/mine'];
    }
}
