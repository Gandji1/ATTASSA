<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PollOption extends Model
{
    protected $fillable = ['poll_id','text','votes_count','sort_order'];
    protected $casts    = ['votes_count'=>'integer','sort_order'=>'integer'];

    public function poll()  { return $this->belongsTo(Poll::class); }
    public function votes() { return $this->hasMany(PollVote::class,'poll_option_id'); }
}
