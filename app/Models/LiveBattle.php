<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;

/**
 * Match en direct : l'hôte et 1 à 3 invités s'affrontent (duo ou quatuor). Celui qui reçoit le plus de
 * cadeaux pendant la durée gagne. Les camps sont dans live_battle_sides ; les anciennes colonnes
 * host_score / opponent_score restent tenues à jour pour les duels à deux.
 */
class LiveBattle extends Model {
    protected $fillable = ['live_id','opponent_id','status','duration_seconds','starts_at','ends_at','host_score','opponent_score','winner_id','auto_repeat','round','series_id'];
    protected $casts = ['starts_at' => 'datetime', 'ends_at' => 'datetime', 'auto_repeat' => 'boolean', 'round' => 'integer'];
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

    /**
     * Manche suivante d'un match relancé automatiquement : mêmes participants encore sur scène, même durée, après une courte
     * pause qui laisse voir le vainqueur. Null si le match n'est pas à relancer (arrêté, live terminé, plus d'adversaire).
     */
    public function nextRound(): ?self
    {
        if (! $this->auto_repeat || $this->status !== 'ended') return null;
        $live = $this->live()->first();
        if (! $live || $live->status !== 'live') return null;
        $adversaires = $this->sides()->with('user')->where('user_id', '!=', $live->user_id)->orderBy('id')->get()
            ->filter(fn ($s) => $s->user && $live->isGuest($s->user))->pluck('user_id')->values();
        if ($adversaires->isEmpty()) return null;

        $debut = now()->addSeconds((int) config('live.battle.pause'));
        $suite = static::create([
            'live_id' => $live->id, 'opponent_id' => $adversaires->first(), 'status' => 'active', 'duration_seconds' => $this->duration_seconds,
            'starts_at' => $debut, 'ends_at' => $debut->copy()->addSeconds($this->duration_seconds),
            'auto_repeat' => true, 'round' => $this->round + 1, 'series_id' => $this->series_id ?: $this->id,
        ]);
        foreach (collect([$live->user_id])->merge($adversaires) as $uid) $suite->sides()->create(['user_id' => (int) $uid, 'score' => 0]);
        return $suite;
    }

    /** Secondes avant le début de la manche (0 : elle est commencée). */
    public function startsIn(): int { return $this->isActive() && $this->starts_at->isFuture() ? (int) ceil(now()->diffInSeconds($this->starts_at, false)) : 0; }

    public function secondsLeft(): int { return $this->isActive() ? max(0, (int) now()->diffInSeconds($this->ends_at, false)) : 0; }

    public function payload(): array
    {
        $this->loadMissing('opponent', 'live.user');
        $camps = $this->camps();
        $total = max(1, array_sum(array_column($camps, 'score')));
        $camps = array_map(fn ($c) => $c + ['pct' => (int) round($c['score'] / $total * 100)], $camps);
        $gagnant = collect($camps)->firstWhere('id', $this->winner_id);
        // Manches gagnées par chacun depuis le début de la série, et résultat de la manche précédente pendant la pause
        $victoires = $this->series_id
            ? static::where('series_id', $this->series_id)->whereNotNull('winner_id')->selectRaw('winner_id, count(*) as n')->groupBy('winner_id')->pluck('n', 'winner_id')
            : collect();
        $camps = array_map(fn ($c) => $c + ['wins' => (int) ($victoires[$c['id']] ?? 0)], $camps);
        $avant = $this->startsIn() > 0 && $this->series_id ? static::where('series_id', $this->series_id)->where('round', $this->round - 1)->first() : null;
        return [
            'round' => (int) ($this->round ?: 1), 'auto_repeat' => (bool) $this->auto_repeat, 'starts_in' => $this->startsIn(),
            'previous' => $avant ? ['id' => $avant->id, 'winner_id' => $avant->winner_id, 'winner_name' => collect($camps)->firstWhere('id', $avant->winner_id)['name'] ?? null] : null,
            'id' => $this->id, 'status' => $this->status, 'seconds_left' => $this->secondsLeft(), 'duration' => $this->duration_seconds,
            'host' => ['id' => $this->live->user_id, 'name' => $this->live->user->full_name, 'score' => (int) ($camps[0]['score'] ?? 0)],
            'opponent' => ['id' => $this->opponent_id, 'name' => $this->opponent?->full_name, 'avatar' => $this->opponent?->avatar_url, 'score' => (int) $this->opponent_score],
            'sides' => $camps, 'winner_id' => $this->winner_id, 'winner_name' => $gagnant['name'] ?? null,
        ];
    }
}
