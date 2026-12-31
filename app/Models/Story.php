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
        'privacy','views_count','expires_at','privacy_custom','allow_reshare','reshared_story_id',
    ];

    protected $casts = [
        'expires_at' => 'datetime',
        'allow_reshare' => 'boolean',
    ];

    protected $appends = ['media_url', 'created_at_human', 'shared', 'reshared'];
    protected $hidden = ['origine'];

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
        // La barre des stories des autres se met à jour toute seule (aucun contenu ne part : seulement le numéro)
        $signaler = function (Story $story) {
            if ($story->privacy !== 'only_me') \App\Events\FeedUpdated::signaler('story', $story->id, $story->user_id);
        };
        static::created($signaler);
        static::deleted($signaler);
    }

    public function storiable()    { return $this->morphTo(); }
    public function sharedPost()   { return $this->belongsTo(Post::class, 'shared_post_id'); }

    /** Publication partagée dans la story : juste ce qu'il faut pour l'afficher en carte. */
    public function getSharedAttribute(): ?array
    {
        if (! $this->shared_post_id) return null;
        $p = $this->relationLoaded('sharedPost') ? $this->sharedPost : $this->sharedPost()->with('user', 'media')->first();
        if (! $p) return null;
        // Qui n'a pas le droit de voir la publication d'origine n'en reçoit rien (ni texte, ni photo, ni vidéo)
        $viewer = auth()->user();
        if (! ($viewer ? $p->canBeSeenBy($viewer) : Post::publicToAll()->whereKey($p->id)->exists())) {
            return ['id' => $p->id, 'url' => url('/posts/'.$p->id), 'auteur' => null, 'avatar' => null, 'texte' => __('Ce contenu n\'est plus disponible ou vous n\'avez pas l\'autorisation de le voir.'), 'image' => null, 'video' => null];
        }
        $media = $p->media?->first();
        $page = $p->postable_type === Page::class ? $p->postable : null;

        return [
            'id'     => $p->id,
            'url'    => url('/posts/'.$p->id),
            'auteur' => $page?->name ?? $p->user?->full_name ?? $p->user?->first_name,
            'avatar' => $page?->avatar_url ?? $p->user?->avatar_url,
            'texte'  => \Illuminate\Support\Str::limit((string) $p->content, 180),
            // Une vidéo se montre en vidéo (avec son image d'attente), jamais en « image » cassée
            'image'  => match ($media?->type) { 'image' => $media->url, 'video', 'audio' => $media->thumbnail_url !== $media->url ? $media->thumbnail_url : null, default => null },
            'video'  => $media?->type === 'video' ? $media->url : null,
        ];
    }
    /** Statut d'origine d'un repartage (même archivé : le fichier reste le sien). */
    public function origine()      { return $this->belongsTo(self::class, 'reshared_story_id')->withTrashed(); }

    /** « Repartagé de … » : de qui vient ce statut, quand c'est un repartage. */
    public function getResharedAttribute(): ?array
    {
        $auteur = $this->reshared_story_id ? $this->origine?->user : null;

        return $auteur ? ['auteur' => $auteur->full_name, 'mien' => $auteur->id === auth()->id()] : null;
    }

    /** Repartageable par ce membre : statut public d'une autre personne, encore en ligne, et qui l'autorise. */
    public function canBeReshared(User $membre): bool
    {
        return ! $this->reshared_story_id && $this->user_id !== $membre->id && $this->allow_reshare
            && $this->privacy === 'public' && ! $this->isExpired() && ! $this->trashed() && $this->canBeViewedBy($membre);
    }

    public function views()        { return $this->hasMany(StoryView::class); }
    public function replies()      { return $this->hasMany(StoryReply::class); }

    public function getMediaUrlAttribute(): ?string
    {
        $chemin = $this->media_path ?? ($this->reshared_story_id ? $this->origine?->media_path : null);

        return $chemin ? media_url($chemin) : null;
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

        // Un repartage respecte aussi les blocages de la personne qui a fait le statut d'origine
        foreach (array_filter([$this->user_id, $this->reshared_story_id ? $this->origine?->user_id : null]) as $auteur) {
            if ($auteur === $viewer->id) continue;
            $bloque = UserBlock::where(fn ($q) => $q->where('blocker_id', $viewer->id)->where('blocked_id', $auteur))
                ->orWhere(fn ($q) => $q->where('blocker_id', $auteur)->where('blocked_id', $viewer->id))->exists();
            if ($bloque) return false;
        }

        return match ($this->privacy) {
            'public'  => true,
            'friends' => $viewer->friends()->where('users.id', $this->user_id)->exists(),
            default   => false,
        };
    }
}
