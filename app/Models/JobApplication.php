<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class JobApplication extends Model {
    protected $fillable = ['job_id','user_id','cover_letter','cv_path','answers','status','recruiter_note','status_changed_at'];
    protected $casts = ['answers'=>'array','status_changed_at'=>'datetime'];
    public function job()       { return $this->belongsTo(Job::class); }
    public function applicant() { return $this->belongsTo(User::class,'user_id'); }
    /** Lien de téléchargement protégé : seuls le candidat et le recruteur y ont accès. */
    public function getCvUrlAttribute(): ?string { return $this->cv_path ? route('jobs.applications.cv', $this) : null; }
}
