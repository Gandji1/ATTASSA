<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class CreatorProgram extends Model {
    protected $fillable = ['user_id','status','eligibility_met','approved_at','total_earnings','reel_views_paid','watch_views_paid','followers_paid'];
    protected $casts = ['eligibility_met'=>'array','approved_at'=>'date','total_earnings'=>'decimal:2'];
    public function user() { return $this->belongsTo(User::class); }
}
