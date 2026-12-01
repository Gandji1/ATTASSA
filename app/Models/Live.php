<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class Live extends Model {
    protected $fillable = ['user_id','liveable_type','liveable_id','title','description','thumbnail','stream_key','stream_url','playback_url','status','privacy','scheduled_at','started_at','ended_at','recording_path','peak_viewers','total_viewers','reactions_count','allow_comments','allow_reactions','is_multi'];
    protected $casts = ['scheduled_at'=>'datetime','started_at'=>'datetime','ended_at'=>'datetime','allow_comments'=>'boolean','allow_reactions'=>'boolean','is_multi'=>'boolean'];
    public function user()     { return $this->belongsTo(User::class); }
    public function liveable() { return $this->morphTo(); }
    public function guests()   { return $this->hasMany(LiveGuest::class); }
    public function messages() { return $this->hasMany(LiveMessage::class)->orderBy('created_at'); }
    public function viewers()  { return $this->hasMany(LiveViewer::class); }
    public function badges()   { return $this->hasMany(LiveBadge::class); }
    public function getThumbnailUrlAttribute(): ?string { return $this->thumbnail ? asset('storage/'.$this->thumbnail) : null; }
    public function isLive(): bool { return $this->status === 'live'; }
}
