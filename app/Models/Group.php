<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
class Group extends Model {
    use SoftDeletes;
    protected $fillable = ['user_id','name','slug','privacy','description','avatar','cover_photo','category','location','rules','questions','approval','is_active','is_banned','members_count','posts_count','linked_page_id','suspension_reason','suspended_at'];
    protected $casts = ['suspended_at'=>'datetime','rules'=>'array','questions'=>'array','is_active'=>'boolean','is_banned'=>'boolean'];
    public function owner()        { return $this->belongsTo(User::class,'user_id'); }
    public function members()      { return $this->hasMany(GroupMember::class); }
    public function approvedMembers(){ return $this->hasMany(GroupMember::class)->where('status','approved'); }
    public function sections()     { return $this->hasMany(GroupSection::class)->orderBy('sort_order'); }
    public function announcements(){ return $this->hasMany(GroupAnnouncement::class); }
    public function bans()         { return $this->hasMany(GroupBan::class); }
    public function posts()        { return $this->morphMany(Post::class,'postable'); }
    public function events()       { return $this->morphMany(Event::class,'eventable'); }
    public function lives()        { return $this->morphMany(Live::class,'liveable'); }
    public function linkedPage()   { return $this->belongsTo(Page::class,'linked_page_id'); }
    public function getAvatarUrlAttribute(): string { return $this->avatar ? media_apercu($this->avatar, 'avatar') : asset('images/default-group.svg'); }
    public function getCoverUrlAttribute(): string  { return $this->cover_photo ? media_apercu($this->cover_photo, 'moyen') : asset('images/default-cover.svg'); }
    public function getRouteKeyName(): string { return 'slug'; }
    public function userRole(int $userId): ?string { return $this->members()->where('user_id',$userId)->where('status','approved')->value('role'); }
    public function isMember(int $userId): bool { return $this->approvedMembers()->where('user_id',$userId)->exists(); }

    /** Interdiction en cours (définitive ou jusqu'à une date future). */
    public function activeBan(int $userId): ?GroupBan
    {
        return $this->bans()->where('user_id', $userId)
            ->where(fn ($q) => $q->whereNull('banned_until')->orWhere('banned_until', '>', now()))->first();
    }
    public function isBanned(int $userId): bool { return $this->activeBan($userId) !== null; }
    public function isStaff(int $userId): bool { return in_array($this->userRole($userId), ['admin', 'moderator'], true); }

    public function scopePublic($query) { return $query->where('privacy', 'public'); }

    /** « En ligne » = actif depuis moins de 5 minutes, et la personne n'a pas masqué son statut (même règle que User::is_online). */
    public const ONLINE_MINUTES = 5;

    public function onlineMembersQuery()
    {
        return User::query()->where('users.show_online_status', true)
            ->where('users.last_seen_at', '>=', now()->subMinutes(self::ONLINE_MINUTES))
            ->whereIn('users.id', $this->approvedMembers()->select('group_members.user_id'));
    }

    /** Membres connectés en ce moment (gardé 30 s en cache : le groupe peut compter des milliers de membres). */
    public function onlineMembersCount(): int
    {
        return (int) \Illuminate\Support\Facades\Cache::remember('group-online-'.$this->id, 30, fn () => $this->onlineMembersQuery()->count());
    }
}
