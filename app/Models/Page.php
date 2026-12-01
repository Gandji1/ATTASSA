<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
class Page extends Model {
    use SoftDeletes;
    protected $fillable = ['user_id','name','slug','category','description','avatar','cover_photo','email','phone','website','address','lat','lng','hours','price_range','action_button','action_button_url','is_verified','is_published','is_banned','followers_count','likes_count','rating','reviews_count','tabs','inbox_conversation_id'];
    protected $casts = ['hours'=>'array','tabs'=>'array','is_verified'=>'boolean','is_published'=>'boolean','is_banned'=>'boolean','lat'=>'decimal:7','lng'=>'decimal:7','rating'=>'decimal:2'];
    public function owner()     { return $this->belongsTo(User::class,'user_id'); }
    public function admins()    { return $this->hasMany(PageAdmin::class); }
    public function followers() { return $this->hasMany(PageFollower::class); }
    public function reviews()   { return $this->hasMany(PageReview::class); }
    public function posts()     { return $this->morphMany(Post::class,'postable'); }
    public function events()    { return $this->morphMany(Event::class,'eventable'); }
    public function lives()     { return $this->morphMany(Live::class,'liveable'); }
    public function jobs()      { return $this->hasMany(Job::class); }
    public function subscriptions(){ return $this->hasMany(PageSubscription::class); }
    public function getAvatarUrlAttribute(): string { return $this->avatar ? asset('storage/'.$this->avatar) : asset('images/default-page.png'); }
    public function getCoverUrlAttribute(): string  { return $this->cover_photo ? asset('storage/'.$this->cover_photo) : asset('images/default-cover.jpg'); }
    public function getRouteKeyName(): string { return 'slug'; }
    public function hasAdmin(int $userId): bool { return $this->admins()->where('user_id',$userId)->exists(); }
    public function userRole(int $userId): ?string { return $this->admins()->where('user_id',$userId)->value('role'); }
}
