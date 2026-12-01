<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class AdSet extends Model {
    protected $fillable = ['campaign_id','name','audience','placements','daily_budget','starts_at','ends_at','status','bid_strategy','bid_amount'];
    protected $casts = ['audience'=>'array','placements'=>'array','starts_at'=>'datetime','ends_at'=>'datetime','daily_budget'=>'decimal:2','bid_amount'=>'decimal:2'];
    public function campaign() { return $this->belongsTo(AdCampaign::class,'campaign_id'); }
    public function ads()      { return $this->hasMany(Ad::class,'ad_set_id'); }
}
