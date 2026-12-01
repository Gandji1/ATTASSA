<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class MessageRead extends Model {
    protected $fillable = ['message_id','user_id','read_at'];
    protected $casts = ['read_at'=>'datetime'];
    public $timestamps = false;
    public function message() { return $this->belongsTo(Message::class); }
    public function user()    { return $this->belongsTo(User::class); }
}
