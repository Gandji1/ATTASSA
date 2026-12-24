<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class StoryHighlight extends Model {
    protected $fillable = ['user_id','title','cover_image','sort_order'];
    public function user()   { return $this->belongsTo(User::class); }
    public function stories(){ return $this->belongsToMany(Story::class,'story_highlight_items','highlight_id','story_id')->withTrashed()->withTimestamps(); }
    public function getCoverUrlAttribute(): ?string { return $this->cover_image ? media_apercu($this->cover_image, 'vignette') : null; }
}
