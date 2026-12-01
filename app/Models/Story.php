<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Story extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'user_id','storiable_type','storiable_id',
        'type','media_path','text_content','background_color','text_color',
        'privacy','views_count','expires_at',
    ];

    protected $casts = [
        'expires_at' => 'datetime',
    ];

    public function user()         { return $this->belongsTo(User::class); }
    public function storiable()    { return $this->morphTo(); }
    public function views()        { return $this->hasMany(StoryView::class); }
    public function replies()      { return $this->hasMany(StoryReply::class); }

    public function getMediaUrlAttribute(): ?string
    {
        return $this->media_path ? asset('storage/'.$this->media_path) : null;
    }

    public function getCreatedAtHumanAttribute(): string
    {
        return $this->created_at?->diffForHumans() ?? '';
    }

    public function hasBeenViewedBy(int $userId): bool
    {
        return $this->views()->where('user_id', $userId)->exists();
    }

    public function isExpired(): bool
    {
        return $this->expires_at && $this->expires_at->isPast();
    }
}
