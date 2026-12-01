<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class AdAccount extends Model {
    protected $fillable = ['user_id','name','currency','spending_limit','total_spent','status'];
    protected $casts = ['spending_limit'=>'decimal:2','total_spent'=>'decimal:2'];
    public function user()      { return $this->belongsTo(User::class); }
    public function campaigns() { return $this->hasMany(AdCampaign::class); }
    public function pixels()    { return $this->hasMany(AdPixel::class); }
    public function paymentMethods() { return $this->user->paymentMethods(); }
}
