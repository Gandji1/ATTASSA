<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class PageSubscription extends Model {
    protected $fillable = ['page_id','user_id','plan','price','currency','status','expires_at'];
    protected $casts = ['expires_at'=>'datetime'];
    public function page() { return $this->belongsTo(Page::class); }
    public function user() { return $this->belongsTo(User::class); }
}
