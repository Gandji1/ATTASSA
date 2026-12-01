<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
class Job extends Model {
    use SoftDeletes;

    protected $table = 'jobs_postings';
    protected $fillable = ['page_id','user_id','title','description','category','location','is_remote','type','salary_min','salary_max','salary_currency','salary_period','requirements','benefits','expires_at','applications_count','is_active'];
    protected $casts = ['requirements'=>'array','benefits'=>'array','is_remote'=>'boolean','is_active'=>'boolean','expires_at'=>'datetime','salary_min'=>'decimal:2','salary_max'=>'decimal:2'];
    public function page()         { return $this->belongsTo(Page::class); }
    public function poster()       { return $this->belongsTo(User::class,'user_id'); }
    public function applications() { return $this->hasMany(JobApplication::class); }
}
