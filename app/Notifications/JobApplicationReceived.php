<?php
namespace App\Notifications;
use App\Models\JobApplication;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

/** Une nouvelle candidature arrive : le recruteur est prévenu. */
class JobApplicationReceived extends Notification implements ShouldQueue {
    use Queueable;
    public function __construct(public JobApplication $application) {}
    public function via($n): array { return ['database','broadcast']; }
    public function toArray($n): array {
        $a = $this->application->loadMissing('job', 'applicant');
        return ['type'=>'job_application_received','message'=>"{$a->applicant->full_name} a postulé à « {$a->job->title} »",'application_id'=>$a->id,'job_id'=>$a->job_id,'sender_id'=>$a->user_id,'sender_avatar'=>$a->applicant->avatar_url,'url'=>route('jobs.recruiter')];
    }
    public function toBroadcast($n): array { return $this->toArray($n); }
}
