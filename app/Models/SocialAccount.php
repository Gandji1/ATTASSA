<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class SocialAccount extends Model {
    protected $fillable = ['user_id','provider','provider_id','token','refresh_token','token_expires_at'];
    protected $hidden = ['token','refresh_token'];
    protected $casts = ['token_expires_at'=>'datetime'];
    public function user() { return $this->belongsTo(User::class); }
}
