<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class StoryReply extends Model {
    protected $fillable = ['story_id','user_id','message_id'];
    public function story()   { return $this->belongsTo(Story::class); }
    public function user()    { return $this->belongsTo(User::class); }
    public function message() { return $this->belongsTo(Message::class); }
}
