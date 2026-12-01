<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class LiveMessage extends Model {
    protected $fillable = ['live_id','user_id','content','is_pinned','is_highlighted'];
    protected $casts = ['is_pinned'=>'boolean','is_highlighted'=>'boolean'];
    public function live() { return $this->belongsTo(Live::class); }
    public function user() { return $this->belongsTo(User::class); }
}
