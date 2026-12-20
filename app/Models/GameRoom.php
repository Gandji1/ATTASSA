<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Salle de jeu à deux : l'hôte invite un ami (course ou football), les deux se retrouvent en temps réel. */
class GameRoom extends Model
{
    public const GAMES = ['race' => 'Course de voitures', 'football' => 'Football'];

    protected $fillable = ['game', 'host_id', 'guest_id', 'status', 'settings', 'results', 'winner_id', 'expires_at', 'started_at', 'finished_at'];
    protected $casts = ['settings' => 'array', 'results' => 'array', 'expires_at' => 'datetime', 'started_at' => 'datetime', 'finished_at' => 'datetime'];

    public function host()   { return $this->belongsTo(User::class, 'host_id'); }
    public function guest()  { return $this->belongsTo(User::class, 'guest_id'); }
    public function winner() { return $this->belongsTo(User::class, 'winner_id'); }

    public function name(): string { return self::GAMES[$this->game] ?? $this->game; }
    public function icon(): string { return $this->game === 'race' ? '🏎️' : '⚽'; }

    public function hasPlayer(int $userId): bool { return in_array($userId, [$this->host_id, $this->guest_id], true); }
    public function opponentOf(int $userId): ?User { return $userId === $this->host_id ? $this->guest : ($userId === $this->guest_id ? $this->host : null); }

    /** Une invitation qui n'a pas été acceptée à temps est « expirée ». */
    public function effectiveStatus(): string
    {
        return $this->status === 'waiting' && $this->expires_at->isPast() ? 'expired' : $this->status;
    }
}
