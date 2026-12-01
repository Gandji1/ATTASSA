<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class PageAdmin extends Model {
    protected $fillable = ['page_id','user_id','role'];
    public function page() { return $this->belongsTo(Page::class); }
    public function user() { return $this->belongsTo(User::class); }
}
