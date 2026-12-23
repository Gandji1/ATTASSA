<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class AdCampaign extends Model {
    protected $fillable = ['ad_account_id','user_id','name','objective','daily_budget','total_budget','starts_at','ends_at','status','rejection_reason','total_spent','revenue_booked','impressions','clicks','conversions','ctr','cpm','cpc','budget_held','refunded_at'];
    protected $casts = ['starts_at'=>'datetime','ends_at'=>'datetime','daily_budget'=>'decimal:2','total_budget'=>'decimal:2','total_spent'=>'decimal:4','revenue_booked'=>'decimal:4','budget_held'=>'decimal:2','refunded_at'=>'datetime','ctr'=>'decimal:4','cpm'=>'decimal:2','cpc'=>'decimal:2'];
    public function account() { return $this->belongsTo(AdAccount::class,'ad_account_id'); }
    public function user()    { return $this->belongsTo(User::class); }
    public function adSets()  { return $this->hasMany(AdSet::class,'campaign_id'); }
}
