<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class LiveGuest extends Model {
    protected $fillable = ['live_id','user_id','status','joined_at','mic_locked','cam_locked'];
    protected $casts = ['joined_at'=>'datetime','mic_locked'=>'boolean','cam_locked'=>'boolean'];
    protected static function booted(): void
    {
        // Une nouvelle invitation ou demande repart de zéro : les coupures d'une précédente montée sur scène ne suivent pas
        static::saving(function (LiveGuest $g) {
            if ($g->isDirty('status') && in_array($g->status, ['invited', 'requested'], true)) { $g->mic_locked = false; $g->cam_locked = false; }
        });
    }
    /** Sources que cet invité a le droit d'émettre (jeton LiveKit) : on retire celles que l'hôte ou un modérateur a verrouillées. */
    public function publishSources(): array
    {
        return array_values(array_filter([$this->cam_locked ? null : 'camera', $this->mic_locked ? null : 'microphone']));
    }
    public function live() { return $this->belongsTo(Live::class); }
    public function user() { return $this->belongsTo(User::class); }
}
