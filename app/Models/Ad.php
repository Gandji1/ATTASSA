<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class Ad extends Model {
    protected $fillable = ['ad_set_id','name','format','headline','body','cta_button','destination_url','media','status','impressions','clicks'];
    protected $casts = ['media'=>'array'];
    public function adSet() { return $this->belongsTo(AdSet::class,'ad_set_id'); }
}
