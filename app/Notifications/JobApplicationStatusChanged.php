<?php
namespace App\Notifications;
use App\Models\JobApplication;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;
class JobApplicationStatusChanged extends Notification implements ShouldQueue {
    use Queueable;
    public function __construct(public JobApplication $application) {}
    public function via($n): array { return ['database','broadcast']; }
    public function toArray($n): array {
        $labels = ['viewed'=>'Vue','shortlisted'=>'Présélectionné','interview'=>'Entretien','rejected'=>'Non retenue','hired'=>'Retenue'];
        $label = $labels[$this->application->status] ?? $this->application->status;
        return ['type'=>'job_application_status','message'=>"Candidature \"{$this->application->job->title}\" : {$label}",'application_id'=>$this->application->id,'url'=>route('jobs.applications')];
    }
    public function toBroadcast($n): array { return $this->toArray($n); }
}
