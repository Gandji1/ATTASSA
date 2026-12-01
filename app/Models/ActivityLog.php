<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class ActivityLog extends Model {
    protected $fillable = ['user_id','action','loggable_type','loggable_id','ip_address','user_agent','metadata'];
    protected $casts    = ['metadata'=>'array'];
    public function user()     { return $this->belongsTo(User::class); }
    public function loggable() { return $this->morphTo(); }
}
