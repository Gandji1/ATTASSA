<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class AdPixel extends Model {
    protected $fillable = ['ad_account_id','name','pixel_id','token','events_count','last_event_at'];
    protected $hidden = ['token'];
    protected $casts = ['last_event_at'=>'datetime'];
    public function account() { return $this->belongsTo(AdAccount::class,'ad_account_id'); }
}
