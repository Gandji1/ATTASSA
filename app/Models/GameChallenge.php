<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class GameChallenge extends Model
{
    protected $fillable = ['game','challenger_id','opponent_id','status','external_id','challenger_url','opponent_url','time_minutes','increment_seconds','expires_at','responded_at'];
    protected $attributes = ['game' => 'chess', 'status' => 'pending', 'increment_seconds' => 0];
    protected $casts = ['expires_at' => 'datetime', 'responded_at' => 'datetime'];

    public function challenger() { return $this->belongsTo(User::class, 'challenger_id'); }
    public function opponent()   { return $this->belongsTo(User::class, 'opponent_id'); }

    public function isExpired(): bool { return $this->expires_at->isPast(); }

    /** Statut affiché : un défi en attente dont la date est passée est « expiré ». */
    public function effectiveStatus(): string
    {
        return $this->status === 'pending' && $this->isExpired() ? 'expired' : $this->status;
    }

    public function label(): string
    {
        return $this->time_minutes.' min'.($this->increment_seconds ? ' + '.$this->increment_seconds.' s' : '');
    }
}
