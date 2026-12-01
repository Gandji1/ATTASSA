<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class JobApplication extends Model {
    protected $fillable = ['job_id','user_id','cover_letter','cv_path','answers','status'];
    protected $casts = ['answers'=>'array'];
    public function job()       { return $this->belongsTo(Job::class); }
    public function applicant() { return $this->belongsTo(User::class,'user_id'); }
    public function getCvUrlAttribute(): ?string { return $this->cv_path ? asset('storage/'.$this->cv_path) : null; }
}
