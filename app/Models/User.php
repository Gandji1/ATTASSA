<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable, SoftDeletes, HasRoles;

    /** Les e-mails système passent par la file d'attente (voir VerifyEmailQueued). */
    public function sendEmailVerificationNotification(): void
    {
        $this->notify(new \App\Notifications\VerifyEmailQueued);
    }

    public function sendPasswordResetNotification($token): void
    {
        $this->notify(new \App\Notifications\ResetPasswordQueued($token));
    }

    protected $fillable = [
        'first_name','last_name','username','email','phone','country','password',
        'avatar','cover_photo','bio','gender','birth_date','relationship_status',
        'website','current_city','hometown','language','theme','profile_frame',
        'is_verified','is_active','is_banned','ban_reason','banned_until',
        'account_type','two_factor_secret','two_factor_recovery_codes','two_factor_confirmed_at',
        'privacy_profile','privacy_friends','privacy_posts_default','privacy_search_email','privacy_search_phone',
        'interests','adult_opt_in','adult_confirmed_at','data_saver','who_can_add_friends','show_online_status','show_read_receipts','last_seen_at','notification_preferences',
        'reel_allow_duet','reel_allow_stitch','reel_allow_sound','reel_allow_video_reply',
    ];

    protected $hidden = ['password','remember_token','two_factor_secret','two_factor_recovery_codes'];

    public function pushSubscriptions() { return $this->hasMany(PushSubscription::class); }

    protected $casts = [
        'email_verified_at'         => 'datetime',
        'phone_verified_at'         => 'datetime',
        'two_factor_confirmed_at'   => 'datetime',
        'birth_date'                => 'date',
        'last_seen_at'              => 'datetime',
        'banned_until'              => 'datetime',
        'ad_personalization'        => 'boolean',
        'interests'                 => 'array',
        'adult_opt_in'              => 'boolean',
        'data_saver'                => 'boolean',
        'adult_confirmed_at'        => 'datetime',
        'is_verified'               => 'boolean',
        'is_active'                 => 'boolean',
        'is_banned'                 => 'boolean',
        'show_online_status'        => 'boolean',
        'show_read_receipts'        => 'boolean',
        'reel_allow_duet'           => 'boolean',
        'reel_allow_video_reply'    => 'boolean',
        'reel_allow_stitch'         => 'boolean',
        'reel_allow_sound'          => 'boolean',
        'two_factor_recovery_codes' => 'array',
        'notification_preferences' => 'array',
    ];

    // ─── Accessors ────────────────────────────────────────────────────────────
    public function getFullNameAttribute(): string { return "{$this->first_name} {$this->last_name}"; }

    /** Photo de profil à la taille où elle s'affiche (256 px) : une photo de 512 px coûterait quatre fois plus de données. */
    public function getAvatarUrlAttribute(): string
    {
        if (!$this->avatar) return asset('images/default-avatar.svg');
        if (str_starts_with($this->avatar, 'http')) return $this->avatar;
        return media_apercu($this->avatar, 'avatar') ?? media_url($this->avatar) ?? '';
    }

    /** Photo de profil en taille d'origine (téléchargement, affichage plein écran). */
    public function getAvatarCompletUrlAttribute(): string
    {
        if (!$this->avatar) return asset('images/default-avatar.svg');
        if (str_starts_with($this->avatar, 'http')) return $this->avatar;
        return media_url($this->avatar) ?? '';
    }

    public function getCoverUrlAttribute(): string
    {
        return $this->cover_photo ? (media_apercu($this->cover_photo, 'moyen') ?? media_url($this->cover_photo)) : asset('images/default-cover.svg');
    }

    public function getProfileUrlAttribute(): string
    {
        return route('profile.show', $this->username ?? $this->id);
    }

    public function getIsOnlineAttribute(): bool
    {
        return $this->show_online_status && $this->last_seen_at?->gt(now()->subMinutes(5));
    }

    public function getTwoFactorEnabledAttribute(): bool { return (bool) $this->two_factor_confirmed_at; }

    // ─── Contenu ──────────────────────────────────────────────────────────────
    public function posts()            { return $this->hasMany(Post::class); }
    public function sentMessages()     { return $this->hasMany(Message::class, 'sender_id'); }
    public function stories()          { return $this->hasMany(Story::class); }
    public function storyHighlights()  { return $this->hasMany(StoryHighlight::class); }
    public function reels()            { return $this->hasMany(Reel::class); }
    public function lives()            { return $this->hasMany(Live::class); }
    public function savedPosts()       { return $this->hasMany(SavedPost::class); }
    public function hiddenPosts()      { return $this->hasMany(HiddenPost::class); }
    public function searchHistory()    { return $this->hasMany(SearchHistory::class); }
    public function activityLogs()     { return $this->hasMany(ActivityLog::class); }
    public function reports()          { return $this->hasMany(Report::class, 'reporter_id'); }

    // ─── Social ───────────────────────────────────────────────────────────────
    public function socialAccounts()   { return $this->hasMany(SocialAccount::class); }
    public function trustedDevices()   { return $this->hasMany(TrustedDevice::class); }
    /**
     * Membres dont c'est l'anniversaire à la date donnée (insensible au fuseau : on compare mois et jour).
     * Les nés un 29 février fêtent le 28 février les années non bissextiles.
     */
    public function scopeBirthdayOn($query, \Carbon\CarbonInterface $date)
    {
        return $query->whereNotNull('birth_date')->where(function ($q) use ($date) {
            $q->where(fn ($w) => $w->whereMonth('birth_date', $date->month)->whereDay('birth_date', $date->day));
            if ($date->month === 2 && $date->day === 28 && ! $date->isLeapYear()) {
                $q->orWhere(fn ($w) => $w->whereMonth('birth_date', 2)->whereDay('birth_date', 29));
            }
        });
    }

    public function isBirthdayOn(\Carbon\CarbonInterface $date): bool
    {
        if (! $this->birth_date) return false;
        $b = $this->birth_date;
        if ($b->month === $date->month && $b->day === $date->day) return true;
        return $b->month === 2 && $b->day === 29 && $date->month === 2 && $date->day === 28 && ! $date->isLeapYear();
    }

    public function birthdayWishesReceived() { return $this->hasMany(BirthdayWish::class, 'recipient_id'); }
    public function workEducation()    { return $this->hasMany(UserWorkEducation::class); }
    public function friendLists()      { return $this->hasMany(FriendList::class); }
    public function warnings()         { return $this->hasMany(UserWarning::class); }

    // ─── Amis ─────────────────────────────────────────────────────────────────
    public function sentFriendRequests()     { return $this->hasMany(Friendship::class, 'sender_id'); }
    public function receivedFriendRequests() { return $this->hasMany(Friendship::class, 'receiver_id'); }

    /**
     * Amis acceptés (dans les deux sens).
     * Corrigé : l'ancienne version faisait un UNION de deux belongsToMany aux
     * colonnes pivot différentes -> erreur SQL 1222 (Cardinality violation).
     * Retourne un Builder : ->pluck('users.id'), ->get(), ->count(), ->with() fonctionnent.
     */
    public function friends()
    {
        $id = $this->getKey();
        return User::query()->where(function ($q) use ($id) {
            $q->whereIn('users.id', fn ($s) => $s->select('receiver_id')->from('friendships')
                    ->where('sender_id', $id)->where('status', 'accepted'))
              ->orWhereIn('users.id', fn ($s) => $s->select('sender_id')->from('friendships')
                    ->where('receiver_id', $id)->where('status', 'accepted'));
        });
    }

    public function following() { return $this->belongsToMany(User::class, 'follows', 'follower_id', 'following_id'); }
    public function followers() { return $this->belongsToMany(User::class, 'follows', 'following_id', 'follower_id'); }

    /** Suis-je abonné à cette personne ? */
    public function isFollowing(User $autre): bool
    {
        return \App\Models\Follow::where(['follower_id' => $this->id, 'following_id' => $autre->id])->exists();
    }

    public function blockedUsers() { return $this->hasMany(UserBlock::class, 'blocker_id'); }
    public function blockedBy()    { return $this->hasMany(UserBlock::class, 'blocked_id'); }
    public function restrictions() { return $this->hasMany(UserRestriction::class); }
    public function mutedUsers()   { return $this->hasMany(MutedUser::class); }

    /** Blocage dans l'un ou l'autre sens. */
    public function isBlockedWith(User $other): bool
    {
        return UserBlock::where(fn ($q) => $q->where('blocker_id', $this->id)->where('blocked_id', $other->id))
            ->orWhere(fn ($q) => $q->where('blocker_id', $other->id)->where('blocked_id', $this->id))->exists();
    }

    /** Le compte $other est-il restreint par moi ? (ses commentaires ne sont visibles que de lui et de moi) */
    public function hasRestricted(User $other): bool
    {
        return UserRestriction::where('user_id', $this->id)->where('restricted_id', $other->id)->exists();
    }

    /**
     * Ce que $viewer peut voir de mon profil.
     * @return array{profile: bool, friends: bool}
     */
    /**
     * Membres trouvables par $viewer avec le texte $q : comptes actifs, non bannis, hors blocages (dans les deux sens).
     * Nom / pseudo : toujours. E-mail ou téléphone exacts : seulement si la personne l'autorise
     * (privacy_search_email / privacy_search_phone : tout le monde, amis uniquement, personne).
     */
    public function scopeSearchableBy($query, User $viewer, string $q)
    {
        $like = '%'.addcslashes($q, '%_\\').'%';
        $digits = preg_replace('/\D+/', '', $q);
        $isEmail = filter_var($q, FILTER_VALIDATE_EMAIL) !== false;
        $isPhone = ! $isEmail && strlen($digits) >= 8 && preg_match('/^[+\d][\d\s().-]{6,}$/', $q);
        $friends = static::friendIdsOf($viewer->id);

        return $query->where('users.is_active', true)->where('users.is_banned', false)
            ->whereNotIn('users.id', fn ($b) => $b->select('blocked_id')->from('user_blocks')->where('blocker_id', $viewer->id))
            ->whereNotIn('users.id', fn ($b) => $b->select('blocker_id')->from('user_blocks')->where('blocked_id', $viewer->id))
            ->where(function ($w) use ($like, $q, $isEmail, $isPhone, $digits, $friends) {
                $w->whereLike('users.first_name', $like)->orWhereLike('users.last_name', $like)->orWhereLike('users.username', $like)
                  ->orWhereRaw("LOWER(CONCAT(users.first_name, ' ', users.last_name)) LIKE ?", [mb_strtolower($like)]);
                if ($isEmail) {
                    $w->orWhere(fn ($e) => $e->whereRaw('LOWER(users.email) = ?', [mb_strtolower($q)])
                        ->where(fn ($p) => $p->where('users.privacy_search_email', 'everyone')
                            ->orWhere(fn ($f) => $f->where('users.privacy_search_email', 'friends')->whereIn('users.id', $friends))));
                }
                if ($isPhone) {
                    $w->orWhere(fn ($e) => $e->whereRaw("REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(users.phone, ' ', ''), '-', ''), '+', ''), '(', ''), ')', '') = ?", [$digits])
                        ->where(fn ($p) => $p->where('users.privacy_search_phone', 'everyone')
                            ->orWhere(fn ($f) => $f->where('users.privacy_search_phone', 'friends')->whereIn('users.id', $friends))));
                }
            });
    }

    /** Sous-requête : identifiants des amis acceptés de $id. */
    public static function friendIdsOf(int $id): \Closure
    {
        return fn ($q) => $q->select('receiver_id')->from('friendships')->where('sender_id', $id)->where('status', 'accepted')
            ->union(\Illuminate\Support\Facades\DB::table('friendships')->select('sender_id')->where('receiver_id', $id)->where('status', 'accepted'));
    }

    public function visibleTo(User $viewer): array
    {
        if ($viewer->id === $this->id || $viewer->hasRole(['super-admin', 'admin', 'moderator'])) {
            return ['profile' => true, 'friends' => true];
        }
        if ($this->isBlockedWith($viewer)) {
            return ['profile' => false, 'friends' => false];
        }
        $isFriend = $this->isFriendWith($viewer);
        $allow = fn (?string $level) => match ($level ?? 'public') {
            'only_me' => false,
            'friends' => $isFriend,
            default   => true,
        };
        return ['profile' => $allow($this->privacy_profile), 'friends' => $allow($this->privacy_friends)];
    }

    /** Amis d'amis : au moins un ami en commun. */
    public function hasMutualFriendWith(User $other): bool
    {
        return $this->friends()->whereIn('users.id', $other->friends()->select('users.id'))->exists();
    }

    // ─── Messagerie ───────────────────────────────────────────────────────────
    public function conversations()
    {
        return $this->belongsToMany(Conversation::class, 'conversation_participants')
            ->withPivot('role','is_muted','is_archived','last_read_at','joined_at','left_at','pinned_at','muted_until','is_favorite','marked_unread','cleared_upto','hidden_at')
            ->wherePivotNull('left_at')   // une conversation quittée n'apparaît plus
            ->withTimestamps();
    }

    // ─── Pages & Groupes ──────────────────────────────────────────────────────
    public function pages()            { return $this->hasMany(Page::class); }
    public function followedPages()    { return $this->belongsToMany(Page::class, 'page_followers', 'user_id', 'page_id'); }
    public function groups()           { return $this->hasMany(Group::class); }
    public function groupMemberships() { return $this->hasMany(GroupMember::class); }
    public function events()           { return $this->hasMany(Event::class); }

    // ─── Marketplace ──────────────────────────────────────────────────────────
    public function marketplaceListings() { return $this->hasMany(MarketplaceListing::class); }

    // ─── Monétisation ─────────────────────────────────────────────────────────
    public function wallet()           { return $this->hasOne(Wallet::class); }
    public function adAccount()        { return $this->hasOne(AdAccount::class); }
    public function creatorProgram()   { return $this->hasOne(CreatorProgram::class); }

    // ─── Helpers ─────────────────────────────────────────────────────────────
    public function isFriendWith(User $user): bool
    {
        // Les deux sens, mais UNIQUEMENT les amitiés acceptées (le where status doit s'appliquer aux deux branches)
        return Friendship::where('status', 'accepted')
            ->where(fn ($q) => $q
                ->where(fn ($a) => $a->where('sender_id', $this->id)->where('receiver_id', $user->id))
                ->orWhere(fn ($b) => $b->where('sender_id', $user->id)->where('receiver_id', $this->id)))
            ->exists();
    }

    public function hasBlockedUser(User $user): bool
    {
        return UserBlock::where('blocker_id',$this->id)->where('blocked_id',$user->id)->exists();
    }

    public function touchLastSeen(): void
    {
        $this->update(['last_seen_at' => now()]);
    }

    public function paymentMethods() { return $this->hasMany(PaymentMethod::class); }
    public function withdrawalRequests() { return $this->hasMany(WithdrawalRequest::class); }
    public function sentStars()      { return $this->hasMany(Star::class, 'sender_id'); }
    public function receivedStars()  { return $this->hasMany(Star::class, 'receiver_id'); }
    public function sentTips()       { return $this->hasMany(Tip::class, 'sender_id'); }
    public function receivedTips()   { return $this->hasMany(Tip::class, 'receiver_id'); }
    public function verificationRequest() { return $this->hasOne(VerificationRequest::class); }

}
