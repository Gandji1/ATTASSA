<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;

/**
 * Match en direct : l'hôte et 1 à 3 invités s'affrontent (duo ou quatuor). Celui qui reçoit le plus de
 * cadeaux pendant la durée gagne. Les camps sont dans live_battle_sides ; les anciennes colonnes
 * host_score / opponent_score restent tenues à jour pour les duels à deux.
 */
class LiveBattle extends Model {
    protected $fillable = ['live_id','opponent_id','status','duration_seconds','starts_at','ends_at','host_score','opponent_score','winner_id'];
    protected $casts = ['starts_at' => 'datetime', 'ends_at' => 'datetime'];
    public function live()     { return $this->belongsTo(Live::class); }
    public function opponent() { return $this->belongsTo(User::class, 'opponent_id'); }
    public function sides()    { return $this->hasMany(LiveBattleSide::class, 'battle_id'); }

    /** Les camps du match, dans l'ordre (hôte d'abord), avec leur score. Retombe sur les colonnes d'origine pour les vieux duels. */
    public function camps(): array
    {
        $this->loadMissing('sides.user', 'opponent', 'live.user');
        if ($this->sides->isNotEmpty()) {
            $hote = (int) $this->live->user_id;
            return $this->sides->filter(fn ($s) => $s->user)
                ->sortBy(fn ($s) => $s->user_id === $hote ? 0 : 1)
                ->map(fn ($s) => ['id' => (int) $s->user_id, 'name' => $s->user->full_name, 'avatar' => $s->user->avatar_url, 'score' => (int) $s->score])
                ->values()->all();
        }
        return [
            ['id' => (int) $this->live->user_id, 'name' => $this->live->user->full_name, 'avatar' => $this->live->user->avatar_url, 'score' => (int) $this->host_score],
            ['id' => (int) $this->opponent_id, 'name' => $this->opponent?->full_name, 'avatar' => $this->opponent?->avatar_url, 'score' => (int) $this->opponent_score],
        ];
    }

    public function isActive(): bool { return $this->status === 'active'; }
    public function isDue(): bool { return $this->isActive() && $this->ends_at->lte(now()); }

    /** Clôt le duel : désigne le gagnant (égalité = aucun gagnant). Idempotent. */
    public function finish(): bool
    {
        $done = static::whereKey($this->id)->where('status', 'active')->update(['status' => 'ended']);
        $this->refresh();
        if (! $done) return false;
        // Le gagnant est le camp qui a reçu le plus de cadeaux ; à égalité en tête, personne ne gagne.
        $camps = collect($this->camps())->sortByDesc('score')->values();
        $meilleur = (int) ($camps[0]['score'] ?? 0);
        $exAequo = $camps->where('score', $meilleur)->count() > 1;
        $this->update(['winner_id' => ($exAequo || $meilleur === 0) ? null : $camps[0]['id']]);
        return true;
    }

    public function secondsLeft(): int { return $this->isActive() ? max(0, (int) now()->diffInSeconds($this->ends_at, false)) : 0; }

    public function payload(): array
    {
        $this->loadMissing('opponent', 'live.user');
        $camps = $this->camps();
        $total = max(1, array_sum(array_column($camps, 'score')));
        $camps = array_map(fn ($c) => $c + ['pct' => (int) round($c['score'] / $total * 100)], $camps);
        $gagnant = collect($camps)->firstWhere('id', $this->winner_id);
        return [
            'id' => $this->id, 'status' => $this->status, 'seconds_left' => $this->secondsLeft(), 'duration' => $this->duration_seconds,
            'host' => ['id' => $this->live->user_id, 'name' => $this->live->user->full_name, 'score' => (int) ($camps[0]['score'] ?? 0)],
            'opponent' => ['id' => $this->opponent_id, 'name' => $this->opponent?->full_name, 'avatar' => $this->opponent?->avatar_url, 'score' => (int) $this->opponent_score],
            'sides' => $camps, 'winner_id' => $this->winner_id, 'winner_name' => $gagnant['name'] ?? null,
        ];
    }
}
