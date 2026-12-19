<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class PageSubscription extends Model {
    protected $fillable = ['page_id','user_id','plan','price','currency','status','expires_at','auto_renew','renewed_count','starts_at','cancelled_at'];
    protected $casts = ['expires_at'=>'datetime','starts_at'=>'datetime','cancelled_at'=>'datetime','auto_renew'=>'boolean','price'=>'decimal:2'];
    public function page() { return $this->belongsTo(Page::class); }
    public function user() { return $this->belongsTo(User::class); }
    public function isActive(): bool { return $this->status === 'active' && $this->expires_at->isFuture(); }
}
