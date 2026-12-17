<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Poll extends Model
{
    protected $fillable = ['post_id','question','ends_at','multiple_choice'];
    protected $casts    = ['ends_at' => 'datetime', 'multiple_choice' => 'boolean'];

    public function post()    { return $this->belongsTo(Post::class); }
    public function options() { return $this->hasMany(PollOption::class)->orderBy('sort_order'); }
    public function votes()   { return $this->hasMany(PollVote::class); }

    public function isExpired(): bool
    {
        return $this->ends_at && $this->ends_at->isPast();
    }

    public function toArray(): array
    {
        $arr = parent::toArray();
        $arr['is_expired'] = $this->isExpired();
        return $arr;
    }
}
