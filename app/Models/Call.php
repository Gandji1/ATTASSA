<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class Call extends Model {
    protected $fillable = ['conversation_id','initiator_id','type','status','started_at','ended_at','duration','is_room','room_link_token'];
    protected $casts = ['started_at'=>'datetime','ended_at'=>'datetime','is_room'=>'boolean'];
    /** Chaque appel terminé, manqué ou refusé s'inscrit dans la discussion. */
    protected static function booted(): void
    {
        static::updated(function (Call $call) {
            if ($call->wasChanged('status')) rescue(fn () => app(\App\Services\Messaging\Messagerie::class)->journalAppel($call));
        });
    }

    public function conversation()   { return $this->belongsTo(Conversation::class); }
    public function initiator()      { return $this->belongsTo(User::class,'initiator_id'); }
    public function participants()   { return $this->hasMany(CallParticipant::class); }
    public function getDurationFormattedAttribute(): string {
        if(!$this->duration) return '0:00';
        return gmdate($this->duration >= 3600 ? 'H:i:s' : 'i:s', $this->duration);
    }
}
