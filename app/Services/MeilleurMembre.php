<?php

namespace App\Services;

use App\Models\Distinction;
use App\Models\Live;
use App\Models\Post;
use App\Models\Setting;
use App\Models\SystemAnnouncement;
use App\Models\User;
use App\Notifications\MeilleurDeLaSemaine;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * « Meilleur membre de la semaine », choisi et publié par le système, sans intervention.
 *
 * Trois critères, sur les sept jours qui précèdent le jour de parution : les vues reçues (membres connectés),
 * les minutes regardées ou écoutées (membres connectés) et le revenu tiré des publications et des lives
 * (cadeaux, pourboires, étoiles, gains créateur). Chacun est rapporté au meilleur de la semaine sur ce critère
 * (0 à 100), et la moyenne donne le score. Un critère que personne n'a rempli ne compte pas.
 *
 * Seules les publications publiques comptent (ni contenu adulte, ni annonces de la plateforme) ;
 * l'équipe (administrateurs, modérateurs) et les comptes bannis ou désactivés ne concourent pas.
 */
class MeilleurMembre
{
    /** Parution la plus récente (jour et heure réglés par l'administration) et sa fin d'affichage. */
    public function fenetre(): array
    {
        $jour  = min(7, max(1, (int) Setting::get('best_member_day', 3)));
        $heure = min(23, max(0, (int) Setting::get('best_member_hour', 18)));
        $duree = min(72, max(1, (int) Setting::get('best_member_duration', 6)));

        for ($i = 0; $i <= 7; $i++) {
            $debut = now()->subDays($i)->setTime($heure, 0);
            if ($debut->isoWeekday() === $jour && $debut->lte(now())) break;
        }

        return [$debut, $debut->copy()->addHours($duree)];
    }

    /** Publie la distinction si l'on est dans la fenêtre et qu'elle n'existe pas encore. */
    public function publier(): ?Distinction
    {
        if (! Setting::enabled('best_member_enabled', true)) return null;

        [$debut, $fin] = $this->fenetre();
        if (now()->gte($fin) || Distinction::whereDate('published_on', $debut->toDateString())->exists()) return null;

        $jour = $debut->copy()->startOfDay();
        $premier = $this->classement($jour->copy()->subDays(7), $jour)->first();
        if (! $premier) return null;                 // semaine sans aucune activité : rien à célébrer

        $distinction = Distinction::firstOrCreate(['published_on' => $debut->toDateString()], [
            'user_id' => $premier['user_id'], 'views' => $premier['views'], 'seconds' => $premier['seconds'],
            'revenue' => $premier['revenue'], 'score' => $premier['score'],
            'visible_from' => $debut, 'visible_until' => $fin,
        ]);

        if ($distinction->wasRecentlyCreated) {
            try {
                $distinction->user->notify(new MeilleurDeLaSemaine($distinction));
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return $distinction;
    }

    /** La distinction à montrer en ce moment à cette personne (null hors de la fenêtre ou en cas de blocage). */
    public function aAfficher(?User $viewer): ?Distinction
    {
        if (! Setting::enabled('best_member_enabled', true)) return null;

        $d = Distinction::with('user')->where('visible_from', '<=', now())->where('visible_until', '>', now())
            ->latest('visible_from')->first();
        if (! $d || ! $d->user || ! $d->user->is_active || $d->user->is_banned) return null;
        if ($viewer && $viewer->id !== $d->user_id && $viewer->isBlockedWith($d->user)) return null;

        return $d;
    }

    /**
     * Classement entre $de (inclus) et $a (exclu).
     * @return Collection<int, array{user_id:int, views:int, seconds:int, revenue:float, score:float}>
     */
    public function classement(CarbonInterface $de, CarbonInterface $a): Collection
    {
        $publiques = fn () => Post::query()->publicToAll()
            ->where(fn ($q) => $q->whereNull('posts.attachable_type')->orWhere('posts.attachable_type', '!=', SystemAnnouncement::class))
            ->select('posts.id');
        $jours = [$de->toDateString(), $a->toDateString()];

        // Vues : une par spectateur, par contenu et par jour (un reel et sa publication ne comptent qu'une fois)
        $vuesPubs = DB::table('content_views as v')->join('posts as p', 'p.id', '=', 'v.viewable_id')
            ->where('v.viewable_type', 'post')->whereIn('p.id', $publiques())
            ->where('v.view_date', '>=', $jours[0])->where('v.view_date', '<', $jours[1])
            ->selectRaw('p.user_id as owner, 0 as genre, p.id as contenu, v.user_id as viewer, v.view_date as jour');
        $vuesReels = DB::table('content_views as v')->join('reels as r', 'r.id', '=', 'v.viewable_id')
            ->where('v.viewable_type', 'reel')
            ->where(fn ($q) => $q->whereNull('r.post_id')->orWhereIn('r.post_id', $publiques()))
            ->where('v.view_date', '>=', $jours[0])->where('v.view_date', '<', $jours[1])
            ->selectRaw('r.user_id as owner, case when r.post_id is null then 1 else 0 end as genre, coalesce(r.post_id, r.id) as contenu, v.user_id as viewer, v.view_date as jour');
        $vues = DB::query()->fromSub($vuesPubs->union($vuesReels), 'u')
            ->selectRaw('owner, count(*) as n')->groupBy('owner')->pluck('n', 'owner');

        // Temps regardé ou écouté par les membres : publications, puis rediffusions de lives publics
        $secondes = DB::table('media_watch_stats')->whereIn('post_id', $publiques())
            ->where('day', '>=', $jours[0])->where('day', '<', $jours[1])
            ->selectRaw('owner_id, sum(member_seconds) as n')->groupBy('owner_id')->pluck('n', 'owner_id')->all();
        $lives = DB::table('live_watch_stats')->whereIn('live_id', Live::query()->where('privacy', 'public')->select('id'))
            ->where('day', '>=', $jours[0])->where('day', '<', $jours[1])
            ->selectRaw('owner_id, sum(member_seconds) as n')->groupBy('owner_id')->pluck('n', 'owner_id');
        foreach ($lives as $id => $n) $secondes[$id] = ($secondes[$id] ?? 0) + $n;

        // Il faut avoir été vu ou écouté pour concourir : l'argent seul ne suffit pas
        $ids = collect($vues->keys())->merge(array_keys(array_filter($secondes)))->unique();
        if ($ids->isEmpty()) return collect();

        $concurrents = User::query()->whereIn('id', $ids)->where('is_active', true)->where('is_banned', false)
            ->where(fn ($q) => $q->whereNull('banned_until')->orWhere('banned_until', '<=', now()))
            ->whereDoesntHave('roles', fn ($r) => $r->whereIn('name', ['super-admin', 'admin', 'moderator']))
            ->pluck('id');
        if ($concurrents->isEmpty()) return collect();

        $revenus = DB::table('wallet_transactions as t')->join('wallets as w', 'w.id', '=', 't.wallet_id')
            ->whereIn('w.user_id', $concurrents)->where('t.type', 'credit')->where('t.status', 'completed')
            ->where(fn ($q) => $q->where('t.reference', 'like', 'BADGE-%')->orWhere('t.reference', 'like', 'TIP-%')
                ->orWhere('t.reference', 'like', 'STAR-%')->orWhere('t.reference', 'like', 'CREATOR-%'))
            ->where('t.created_at', '>=', $de)->where('t.created_at', '<', $a)
            ->selectRaw('w.user_id, sum(t.amount) as n')->groupBy('w.user_id')->pluck('n', 'user_id');

        $lignes = $concurrents->map(fn ($id) => [
            'user_id' => (int) $id,
            'views'   => (int) ($vues[$id] ?? 0),
            'seconds' => (int) ($secondes[$id] ?? 0),
            'revenue' => (float) ($revenus[$id] ?? 0),
        ]);
        $maxima = collect(['views', 'seconds', 'revenue'])->mapWithKeys(fn ($c) => [$c => $lignes->max($c)])->filter(fn ($m) => $m > 0);

        return $lignes->map(function ($l) use ($maxima) {
            $l['score'] = round($maxima->map(fn ($max, $c) => $l[$c] / $max)->avg() * 100, 2);
            return $l;
        })->sortBy([['score', 'desc'], ['views', 'desc'], ['seconds', 'desc'], ['user_id', 'asc']])->values();
    }
}
