<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class CreatorEarning extends Model {
    protected $fillable = ['user_id','source','accrued_on','views','rate_per_1000','amount'];
    protected $casts = ['accrued_on'=>'date','amount'=>'decimal:2','rate_per_1000'=>'decimal:2'];
    public function user() { return $this->belongsTo(User::class); }
}
