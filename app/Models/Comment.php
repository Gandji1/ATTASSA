<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
class Comment extends Model {
    use SoftDeletes;
    protected $fillable = ['post_id','user_id','parent_id','content','attachment','attachment_type','gif_url','sticker_url','mentioned_users','is_pinned','replies_count','edited_at','heat'];
    protected $casts = ['mentioned_users'=>'array','is_pinned'=>'boolean','edited_at'=>'datetime'];
    protected static function booted(): void
    {
        $signaler = function (Comment $c) {
            if ($c->post_id) app(\App\Services\Direct\CompteursDirects::class)->signaler((int) $c->post_id);
        };
        static::created($signaler);
        static::deleted($signaler);
    }
    public function user()     { return $this->belongsTo(User::class); }
    public function post()     { return $this->belongsTo(Post::class); }
    public function parent()   { return $this->belongsTo(Comment::class,'parent_id'); }
    public function replies()  { return $this->hasMany(Comment::class,'parent_id')->orderBy('created_at'); }
    public function reactions(){ return $this->morphMany(Reaction::class,'reactable'); }

    /**
     * Commentaires que $viewer peut voir : jamais ceux d'un compte bloqué (dans les deux sens) ;
     * ceux d'un compte restreint par l'auteur de la publication ne sont visibles que de lui-même et de ce dernier.
     */
    public function scopeWithMyReaction($query, int $userId)
    {
        return $query->select('comments.*')->addSelect(['my_reaction' => Reaction::select('type')
            ->whereColumn('reactable_id', 'comments.id')->where('reactable_type', self::class)->where('user_id', $userId)->limit(1)]);
    }

    public function scopeVisibleTo($query, User $viewer, Post $post)
    {
        $id = $viewer->id;
        $query->whereNotIn('comments.user_id', fn ($q) => $q->select('blocked_id')->from('user_blocks')->where('blocker_id', $id))
              ->whereNotIn('comments.user_id', fn ($q) => $q->select('blocker_id')->from('user_blocks')->where('blocked_id', $id));
        if ($viewer->id !== $post->user_id && ! $viewer->hasRole(['super-admin', 'admin', 'moderator'])) {
            $query->where(fn ($q) => $q->where('comments.user_id', $id)
                ->orWhereNotIn('comments.user_id', fn ($r) => $r->select('restricted_id')->from('user_restrictions')->where('user_id', $post->user_id)));
        }
        return $query;
    }
}
