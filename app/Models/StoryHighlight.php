<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class StoryHighlight extends Model {
    protected $fillable = ['user_id','title','cover_image','sort_order'];
    public function user()   { return $this->belongsTo(User::class); }
    public function stories(){ return $this->belongsToMany(Story::class,'story_highlight_items'); }
    public function getCoverUrlAttribute(): ?string { return $this->cover_image ? asset('storage/'.$this->cover_image) : null; }
}
