<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class PostBoost extends Model {
    protected $fillable = ['post_id','user_id','campaign_id','budget','currency','duration_days','audience','status','starts_at','ends_at','reach','impressions'];
    protected $casts = ['budget'=>'decimal:2','audience'=>'array','starts_at'=>'datetime','ends_at'=>'datetime'];
    public function post()     { return $this->belongsTo(Post::class); }
    public function user()     { return $this->belongsTo(User::class); }
    public function campaign() { return $this->belongsTo(AdCampaign::class); }
}
