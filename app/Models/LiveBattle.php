<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;

/** Duel entre l'hôte et un invité : le plus gros cumul de cadeaux reçus pendant la durée gagne. */
class LiveBattle extends Model {
    protected $fillable = ['live_id','opponent_id','status','duration_seconds','starts_at','ends_at','host_score','opponent_score','winner_id'];
    protected $casts = ['starts_at' => 'datetime', 'ends_at' => 'datetime'];
    public function live()     { return $this->belongsTo(Live::class); }
    public function opponent() { return $this->belongsTo(User::class, 'opponent_id'); }

    public function isActive(): bool { return $this->status === 'active'; }
    public function isDue(): bool { return $this->isActive() && $this->ends_at->lte(now()); }

    /** Clôt le duel : désigne le gagnant (égalité = aucun gagnant). Idempotent. */
    public function finish(): bool
    {
        $done = static::whereKey($this->id)->where('status', 'active')->update(['status' => 'ended']);
        $this->refresh();
        if (! $done) return false;
        $winner = $this->host_score === $this->opponent_score ? null : ($this->host_score > $this->opponent_score ? $this->live->user_id : $this->opponent_id);
        $this->update(['winner_id' => $winner]);
        return true;
    }

    public function secondsLeft(): int { return $this->isActive() ? max(0, (int) now()->diffInSeconds($this->ends_at, false)) : 0; }

    public function payload(): array
    {
        $this->loadMissing('opponent', 'live.user');
        return [
            'id' => $this->id, 'status' => $this->status, 'seconds_left' => $this->secondsLeft(), 'duration' => $this->duration_seconds,
            'host' => ['id' => $this->live->user_id, 'name' => $this->live->user->full_name, 'score' => $this->host_score],
            'opponent' => ['id' => $this->opponent_id, 'name' => $this->opponent->full_name, 'avatar' => $this->opponent->avatar_url, 'score' => $this->opponent_score],
            'winner_id' => $this->winner_id,
        ];
    }
}
