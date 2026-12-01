<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class StoryView extends Model {
    protected $fillable = ['story_id','user_id','viewed_at'];
    protected $casts = ['viewed_at'=>'datetime'];
    public $timestamps = false;
    public function story() { return $this->belongsTo(Story::class); }
    public function user()  { return $this->belongsTo(User::class); }
}
