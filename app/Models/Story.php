<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Story extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'user_id','storiable_type','storiable_id','shared_post_id',
        'type','media_path','text_content','background_color','text_color',
        'privacy','views_count','expires_at','privacy_custom',
    ];

    protected $casts = [
        'expires_at' => 'datetime',
    ];

    protected $appends = ['media_url', 'created_at_human', 'shared'];

    public function user()         { return $this->belongsTo(User::class); }
    protected static function booted(): void
    {
        // Par défaut, une story appartient au profil de son auteur.
        static::creating(function (Story $story) {
            if (empty($story->storiable_type) || empty($story->storiable_id)) {
                $story->storiable_type = User::class;
                $story->storiable_id   = $story->user_id;
            }
        });
    }

    public function storiable()    { return $this->morphTo(); }
    public function sharedPost()   { return $this->belongsTo(Post::class, 'shared_post_id'); }

    /** Publication partagée dans la story : juste ce qu'il faut pour l'afficher en carte. */
    public function getSharedAttribute(): ?array
    {
        if (! $this->shared_post_id) return null;
        $p = $this->relationLoaded('sharedPost') ? $this->sharedPost : $this->sharedPost()->with('user', 'media')->first();
        if (! $p) return null;

        return [
            'id'     => $p->id,
            'url'    => url('/posts/'.$p->id),
            'auteur' => $p->user?->full_name ?? $p->user?->first_name,
            'avatar' => $p->user?->avatar_url,
            'texte'  => \Illuminate\Support\Str::limit((string) $p->content, 180),
            'image'  => $p->media?->first()?->url,
        ];
    }
    public function views()        { return $this->hasMany(StoryView::class); }
    public function replies()      { return $this->hasMany(StoryReply::class); }

    public function getMediaUrlAttribute(): ?string
    {
        return $this->media_path ? media_url($this->media_path) : null;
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

    /** Une story est visible par son auteur, par tous si publique, par ses amis si « amis » ; jamais si expirée (sauf auteur). */
    public function canBeViewedBy(User $viewer): bool
    {
        if ($viewer->id === $this->user_id) return true;
        if ($this->isExpired() || $this->trashed()) return false;

        $bloque = UserBlock::where(fn ($q) => $q->where('blocker_id', $viewer->id)->where('blocked_id', $this->user_id))
            ->orWhere(fn ($q) => $q->where('blocker_id', $this->user_id)->where('blocked_id', $viewer->id))->exists();
        if ($bloque) return false;

        return match ($this->privacy) {
            'public'  => true,
            'friends' => $viewer->friends()->where('users.id', $this->user_id)->exists(),
            default   => false,
        };
    }
}
