<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
class Page extends Model {
    use SoftDeletes;

    /** Capacités de chaque rôle d'équipe (le propriétaire est toujours « admin »). */
    public const ROLE_CAPS = [
        'admin'      => ['edit', 'publish', 'moderate', 'insights', 'ads', 'team', 'subscribers'],
        'editor'     => ['edit', 'publish', 'insights'],
        'moderator'  => ['moderate', 'insights'],
        'advertiser' => ['ads', 'insights'],
        'analyst'    => ['insights'],
    ];

    /** Jours des horaires d'ouverture, dans l'ordre d'affichage. */
    public const DAYS = ['mon' => 'Lundi', 'tue' => 'Mardi', 'wed' => 'Mercredi', 'thu' => 'Jeudi', 'fri' => 'Vendredi', 'sat' => 'Samedi', 'sun' => 'Dimanche'];

    protected $fillable = ['user_id','name','slug','category','description','avatar','cover_photo','email','phone','website','address','lat','lng','hours','price_range','action_button','action_button_url','is_verified','is_published','is_banned','followers_count','likes_count','rating','reviews_count','tabs','inbox_conversation_id','subscription_price','suspension_reason','suspended_at'];
    protected $casts = ['suspended_at'=>'datetime','hours'=>'array','tabs'=>'array','is_verified'=>'boolean','is_published'=>'boolean','is_banned'=>'boolean','lat'=>'decimal:7','lng'=>'decimal:7','rating'=>'decimal:2','subscription_price'=>'decimal:2'];
    public function owner()     { return $this->belongsTo(User::class,'user_id'); }
    public function admins()    { return $this->hasMany(PageAdmin::class); }
    public function followers() { return $this->hasMany(PageFollower::class); }
    public function reviews()   { return $this->hasMany(PageReview::class); }
    public function posts()     { return $this->morphMany(Post::class,'postable'); }
    public function events()    { return $this->morphMany(Event::class,'eventable'); }
    public function lives()     { return $this->morphMany(Live::class,'liveable'); }
    public function jobs()      { return $this->hasMany(Job::class); }
    public function subscriptions(){ return $this->hasMany(PageSubscription::class); }
    public function getAvatarUrlAttribute(): string { return $this->avatar ? media_apercu($this->avatar, 'avatar') : asset('images/default-page.svg'); }
    public function getCoverUrlAttribute(): string  { return $this->cover_photo ? media_apercu($this->cover_photo, 'moyen') : asset('images/default-cover.svg'); }
    public function getRouteKeyName(): string { return 'slug'; }
    public function hasAdmin(int $userId): bool { return $this->userRole($userId) !== null; }

    /** Rôle d'équipe de l'utilisateur ; le propriétaire est administrateur même sans ligne dans page_admins. */
    public function userRole(int $userId): ?string
    {
        $role = $this->admins()->where('user_id',$userId)->value('role');
        return $role ?? ($this->user_id === $userId ? 'admin' : null);
    }

    public function userCan(int $userId, string $capability): bool
    {
        $role = $this->userRole($userId);
        return $role !== null && in_array($capability, self::ROLE_CAPS[$role] ?? [], true);
    }

    public function hasPaidSubscription(): bool { return (float) $this->subscription_price > 0; }

    public function activeSubscriptionFor(int $userId): ?PageSubscription
    {
        return $this->subscriptions()->where('user_id', $userId)->where('status', 'active')->where('expires_at', '>', now())->first();
    }

    /** Recalcule note moyenne et nombre d'avis depuis la table des avis (source de vérité). */
    public function refreshRating(): void
    {
        $agg = $this->reviews()->selectRaw('COUNT(*) as n, AVG(rating) as avg')->first();
        $this->forceFill(['reviews_count' => (int) $agg->n, 'rating' => $agg->n ? round((float) $agg->avg, 2) : 0])->save();
    }

    public function refreshFollowersCount(): void
    {
        $this->forceFill(['followers_count' => $this->followers()->count()])->save();
    }
}
