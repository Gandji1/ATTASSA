<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
class Event extends Model {
    use SoftDeletes;
    protected $fillable = ['user_id','eventable_type','eventable_id','title','slug','description','cover_photo','type','privacy','location_name','location_address','location_lat','location_lng','online_link','starts_at','ends_at','timezone','is_recurring','recurrence_rule','is_paid','ticket_price','ticket_currency','ticket_quantity','ticket_url','going_count','interested_count','invited_count','is_cancelled'];
    protected $casts = ['starts_at'=>'datetime','ends_at'=>'datetime','is_recurring'=>'boolean','is_paid'=>'boolean','is_cancelled'=>'boolean','ticket_price'=>'decimal:2','location_lat'=>'decimal:7','location_lng'=>'decimal:7'];
    public function organizer()     { return $this->belongsTo(User::class,'user_id'); }
    public function eventable()     { return $this->morphTo(); }
    public function guests()        { return $this->hasMany(EventGuest::class); }
    public function coOrganizers()  { return $this->hasMany(EventCoOrganizer::class); }
    public function posts()         { return $this->morphMany(Post::class,'postable'); }
    public function getRouteKeyName(): string { return 'slug'; }
    public function getCoverUrlAttribute(): ?string { return $this->cover_photo ? asset('storage/'.$this->cover_photo) : asset('images/default-event.jpg'); }
    public function userStatus(int $userId): ?string { return $this->guests()->where('user_id',$userId)->value('status'); }
    public function isGoing(int $userId): bool { return $this->guests()->where('user_id',$userId)->where('status','going')->exists(); }

    public function scopePublic($query) { return $query->where('privacy', 'public'); }
}
