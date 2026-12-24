<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Post extends Model {
    use HasFactory, SoftDeletes, \App\Models\Concerns\ScopesPostVisibility;
    protected $fillable = [
        'user_id','postable_type','postable_id','content','type','category','privacy',
        'privacy_custom','background_color','feeling','feeling_emoji','activity',
        'location_name','location_lat','location_lng','link_url','link_title',
        'link_description','link_image','shared_post_id','shared_message',
        'is_pinned','is_sponsored','comments_disabled','reactions_disabled','allow_download',
        'tagged_with','tagged_users','attachable_type','attachable_id','views_count','guest_views_count','shares_count','published_at','edited_at','subscribers_only','group_section_id',
    ];
    protected $casts = [
        'privacy_custom'=>'array','tagged_users'=>'array','is_pinned'=>'boolean',
        'is_sponsored'=>'boolean','is_sensitive'=>'boolean','subscribers_only'=>'boolean','comments_disabled'=>'boolean','reactions_disabled'=>'boolean','allow_download'=>'boolean',
        'published_at'=>'datetime','featured_until'=>'datetime','edited_at'=>'datetime','location_lat'=>'decimal:7','location_lng'=>'decimal:7',
    ];

    protected static function booted(): void
    {
        // Par défaut, une publication appartient au profil de son auteur.
        // Sans cela, PostgreSQL (et MySQL en mode strict) refuse l'insertion.
        static::creating(function (Post $post) {
            if (empty($post->postable_type) || empty($post->postable_id)) {
                $post->postable_type = User::class;
                $post->postable_id   = $post->user_id;
            }
        });
    }

    public function user()       { return $this->belongsTo(User::class); }
    public function postable()   { return $this->morphTo(); }
    /** Objet publié dans le fil (annonce, offre d'emploi, avis de page, événement). */
    public function attachable() { return $this->morphTo(); }
    public function media()      { return $this->hasMany(PostMedia::class)->orderBy('sort_order'); }
    public function comments()   { return $this->hasMany(Comment::class)->whereNull('parent_id')->orderBy('created_at','desc'); }
    public function allComments(){ return $this->hasMany(Comment::class); }
    public function reactions()  { return $this->morphMany(Reaction::class,'reactable'); }
    public function poll()       { return $this->hasOne(Poll::class); }
    public function sharedPost() { return $this->belongsTo(Post::class,'shared_post_id'); }
    public function savedBy()    { return $this->hasMany(SavedPost::class); }
    public function boost()      { return $this->hasOne(PostBoost::class); }
    public function hashtags()   { return $this->morphToMany(Hashtag::class,'hashtaggable'); }
    public function reel()       { return $this->hasOne(Reel::class); }
    public function audiences()  { return $this->hasMany(PostAudience::class); }

    public function reactionCountByType(): array {
        return $this->reactions()->selectRaw('type,COUNT(*) as count')
            ->groupBy('type')->pluck('count','type')->toArray();
    }
    public function userReaction(int $userId): ?string {
        return $this->reactions()->where('user_id',$userId)->value('type');
    }
    public function incrementViews(): void { $this->increment('views_count'); }

    /** Vues affichées : membres + visiteurs. Les gains des créateurs ne reposent que sur views_count (membres). */
    public function getTotalViewsAttribute(): int { return (int) $this->views_count + (int) $this->guest_views_count; }

    public function scopeWithMyReaction($query, int $userId)
    {
        return $query->addSelect([
            'my_reaction' => \App\Models\Reaction::select('type')
                ->whereColumn('reactable_id', 'posts.id')
                ->where('reactable_type', 'App\\Models\\Post')
                ->where('user_id', $userId)
                ->limit(1),
            'is_saved' => \App\Models\SavedPost::selectRaw('true')
                ->whereColumn('post_id', 'posts.id')
                ->where('user_id', $userId)
                ->limit(1),
        ]);
    }

    /** Compteurs et « ma réaction » en une requête (évite 3 requêtes par carte). */
    public function scopeForViewer($query, User $viewer)
    {
        return $query->select('posts.*')->withMyReaction($viewer->id)->withCount(['reactions', 'allComments']);
    }

    public function getMyReactionForUser(int $userId): ?string
    {
        return $this->reactions()->where('user_id', $userId)->value('type');
    }

}
