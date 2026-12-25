<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class SystemAnnouncement extends Model {
    protected $fillable = ['title','content','type','is_active','pin_in_feed','starts_at','ends_at','created_by'];
    protected $casts = ['is_active'=>'boolean','pin_in_feed'=>'boolean','starts_at'=>'datetime','ends_at'=>'datetime'];

    /** La publication du fil créée pour cette annonce (photos, vidéos, réactions, commentaires). */
    public function feedPost() { return $this->hasOne(Post::class, 'attachable_id')->where('attachable_type', self::class); }
    public function creator() { return $this->belongsTo(User::class,'created_by'); }
    /** Membres qui ont masqué l'annonce avec la croix du bandeau. */
    public function dismissals() { return $this->hasMany(AnnouncementDismissal::class, 'announcement_id'); }
    public const TYPES = ['info' => 'Information', 'success' => 'Succès', 'warning' => 'Attention', 'danger' => 'Important'];
    public function scopeActive($q) { return $q->where('is_active',true)->where(fn($q2)=>$q2->whereNull('starts_at')->orWhere('starts_at','<=',now()))->where(fn($q2)=>$q2->whereNull('ends_at')->orWhere('ends_at','>=',now())); }
}
