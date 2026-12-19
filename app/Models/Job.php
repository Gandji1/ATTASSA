<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Job extends Model {
    use SoftDeletes;

    protected $table = 'jobs_postings';
    protected $fillable = ['page_id','user_id','title','description','category','location','is_remote','type','salary_min','salary_max','salary_currency','salary_period','requirements','benefits','expires_at','applications_count','is_active'];
    protected $casts = ['requirements'=>'array','benefits'=>'array','is_remote'=>'boolean','is_active'=>'boolean','expires_at'=>'datetime','salary_min'=>'decimal:2','salary_max'=>'decimal:2'];
    public function page()         { return $this->belongsTo(Page::class); }
    public function poster()       { return $this->belongsTo(User::class,'user_id'); }
    public function applications() { return $this->hasMany(JobApplication::class); }

    /** Offre ouverte aux candidatures : active et non expirée. */
    public function isOpen(): bool
    {
        return $this->is_active && ($this->expires_at === null || $this->expires_at->isFuture());
    }

    /** Recruteurs : l'équipe de la page qui peut publier (propriétaire, administrateur, éditeur) ; un ex-membre perd l'accès. */
    public function canBeManagedBy(?User $user): bool
    {
        if (!$user) return false;
        return ($this->page && $this->page->userCan($user->id, 'publish'))
            || $user->hasRole(['super-admin', 'admin']);
    }

    public function scopeOpen(Builder $q): Builder
    {
        return $q->where('jobs_postings.is_active', true)
            ->where(fn ($e) => $e->whereNull('jobs_postings.expires_at')->orWhere('jobs_postings.expires_at', '>', now()));
    }

    /** Offres dont la page est publiée et non bannie, hors blocages entre le candidat et l'auteur. */
    public function scopeVisibleTo(Builder $q, User $viewer): Builder
    {
        $id = $viewer->id;
        return $q->whereIn('jobs_postings.page_id', Page::query()->where('is_published', true)->where('is_banned', false)->select('id'))
            ->whereNotIn('jobs_postings.user_id', fn ($b) => $b->select('blocked_id')->from('user_blocks')->where('blocker_id', $id))
            ->whereNotIn('jobs_postings.user_id', fn ($b) => $b->select('blocker_id')->from('user_blocks')->where('blocked_id', $id));
    }

    /** Offres que $user peut gérer (pages dont il est propriétaire, administrateur ou éditeur). */
    public function scopeManagedBy(Builder $q, User $user): Builder
    {
        return $q->where(fn ($w) => $w->whereIn('jobs_postings.page_id', Page::where('user_id', $user->id)->select('id'))
            ->orWhereIn('jobs_postings.page_id', PageAdmin::where('user_id', $user->id)->whereIn('role', ['admin', 'editor'])->select('page_id')));
    }
}
