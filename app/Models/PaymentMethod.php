<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class PaymentMethod extends Model {
    protected $fillable = ['user_id','type','provider','token','last_four','brand','name','phone','email','is_default'];
    protected $hidden = ['token'];
    protected $casts = ['is_default'=>'boolean'];
    public function user() { return $this->belongsTo(User::class); }
}
