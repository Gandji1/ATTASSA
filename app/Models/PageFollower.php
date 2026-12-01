<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class PageFollower extends Model {
    protected $fillable = ['page_id','user_id','notifications_on'];
    protected $casts = ['notifications_on'=>'boolean'];
    public function page() { return $this->belongsTo(Page::class); }
    public function user() { return $this->belongsTo(User::class); }
}
