<?php

namespace App\Services\Ads;

use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Ciblage d'un boost ou d'une campagne : lieu (pays, région, ville), catégorie de personnes, centres d'intérêt, genre, âge.
 *
 * Règle : dans une même rubrique, il suffit de correspondre à l'un des choix (Bénin OU Togo) ; entre rubriques, toutes doivent
 * correspondre (Bénin ET étudiants ET football). Tout ciblage n'atteint que les membres qui ont accepté la publicité
 * personnalisée ; sans ciblage, tout le monde peut voir la publication.
 */
class AudienceTargeting
{
    public const KEYS = ['gender', 'age_min', 'age_max', 'cities', 'countries', 'regions', 'categories', 'interests'];

    /** Normalisation : minuscules, sans accents, espaces simples (« Sèmè-Podji » → « seme-podji »). */
    public static function norm(?string $s): string
    {
        return trim(preg_replace('/\s+/', ' ', Str::lower(Str::ascii((string) $s))));
    }

    /** Options affichées dans le formulaire de boost. */
    public static function options(): array
    {
        $c = config('targeting');
        return [
            'interests'  => collect($c['interests'])->map(fn ($v, $k) => ['key' => $k, 'label' => $v[0]])->values()->all(),
            'countries'  => collect($c['countries'])->map(fn ($v, $k) => ['key' => $k, 'label' => $v[0]])->values()->all(),
            'regions'    => collect($c['regions'])->map(fn ($v, $k) => ['key' => $k, 'label' => $v[0]])->values()->all(),
            'categories' => collect($c['categories'])->map(fn ($v, $k) => ['key' => $k, 'label' => $v[0], 'hint' => $v[1]])->values()->all(),
        ];
    }

    /** Ne garde que des valeurs valides ; aucune valeur = tout le monde (null). */
    public static function clean(?array $a): ?array
    {
        if (! $a) return null;
        $c = config('targeting');
        $out = [];
        if (in_array($a['gender'] ?? null, ['male', 'female'], true)) $out['gender'] = $a['gender'];
        foreach (['age_min', 'age_max'] as $k) {
            if (isset($a[$k]) && is_numeric($a[$k]) && (int) $a[$k] >= 13 && (int) $a[$k] <= 90) $out[$k] = (int) $a[$k];
        }
        if (isset($out['age_min'], $out['age_max']) && $out['age_min'] > $out['age_max']) [$out['age_min'], $out['age_max']] = [$out['age_max'], $out['age_min']];
        $villes = array_values(array_filter(array_map(fn ($v) => trim(strip_tags((string) $v)), (array) ($a['cities'] ?? []))));
        if ($villes) $out['cities'] = array_slice(array_values(array_unique($villes)), 0, 10);
        foreach (['countries' => 'countries', 'regions' => 'regions', 'categories' => 'categories', 'interests' => 'interests'] as $k => $catalog) {
            $vals = array_values(array_unique(array_filter((array) ($a[$k] ?? []), fn ($v) => is_string($v) && isset($c[$catalog][$v]))));
            if ($vals) $out[$k] = array_slice($vals, 0, $k === 'interests' ? 12 : 20);
        }
        return $out ?: null;
    }

    /** Le ciblage restreint-il l'audience ? */
    public static function isTargeted(?array $a): bool
    {
        if (! $a) return false;
        if (! empty($a['gender']) && $a['gender'] !== 'all') return true;
        foreach (['age_min', 'age_max'] as $k) if (! empty($a[$k])) return true;
        foreach (['cities', 'countries', 'regions', 'categories', 'interests'] as $k) {
            if (array_filter((array) ($a[$k] ?? []), fn ($v) => trim((string) $v) !== '')) return true;
        }
        return false;
    }

    /** Résumé lisible : « Bénin · Football · Étudiants · 18–30 ans ». */
    public static function summary(?array $a): string
    {
        if (! self::isTargeted($a)) return 'Tout le monde';
        $c = config('targeting');
        $p = [];
        foreach ((array) ($a['countries'] ?? []) as $k) if (isset($c['countries'][$k])) $p[] = $c['countries'][$k][0];
        foreach ((array) ($a['regions'] ?? []) as $k) if (isset($c['regions'][$k])) $p[] = $c['regions'][$k][0];
        foreach ((array) ($a['cities'] ?? []) as $v) if (trim((string) $v) !== '') $p[] = $v;
        foreach ((array) ($a['categories'] ?? []) as $k) if (isset($c['categories'][$k])) $p[] = $c['categories'][$k][0];
        foreach ((array) ($a['interests'] ?? []) as $k) if (isset($c['interests'][$k])) $p[] = $c['interests'][$k][0];
        if (! empty($a['gender']) && $a['gender'] !== 'all') $p[] = $a['gender'] === 'female' ? 'Femmes' : 'Hommes';
        if (! empty($a['age_min']) || ! empty($a['age_max'])) $p[] = ($a['age_min'] ?? '13').'–'.($a['age_max'] ?? '90+').' ans';
        return implode(' · ', $p);
    }

    // ─── Profils des membres ────────────────────────────────────────────────────────────────

    /** Profil de ciblage d'un membre (mis en cache 10 min : appelé à chaque diffusion). */
    public function profile(User $u): array
    {
        return Cache::remember('audience-profile:'.$u->id, 600, fn () => $this->profilesFor(collect([$u]))[$u->id]);
    }

    /**
     * Profils de plusieurs membres en quelques requêtes groupées.
     * @param Collection<int, User> $users
     * @return array<int, array>
     */
    public function profilesFor(Collection $users): array
    {
        $ids = $users->pluck('id')->all();
        if (! $ids) return [];
        $c = config('targeting');
        $since = now()->subDays(30);
        $edu = DB::table('user_work_education')->whereIn('user_id', $ids)->where('type', 'education')
            ->where(fn ($q) => $q->where('is_current', true)->orWhereNull('end_date')->orWhere('end_date', '>=', now()->toDateString()))->distinct()->pluck('user_id')->flip();
        $work = DB::table('user_work_education')->whereIn('user_id', $ids)->where('type', 'work')->where('is_current', true)->distinct()->pluck('user_id')->flip();
        $pages = DB::table('pages')->whereIn('user_id', $ids)->whereNull('deleted_at')->distinct()->pluck('user_id')->flip();
        $sellers = DB::table('marketplace_listings')->whereIn('user_id', $ids)->distinct()->pluck('user_id')->flip();
        $applicants = DB::table('job_applications')->whereIn('user_id', $ids)->distinct()->pluck('user_id')->flip();
        $posters = DB::table('posts')->whereIn('user_id', $ids)->where('created_at', '>=', $since)->groupBy('user_id')->havingRaw('count(*) >= 4')->pluck('user_id')->flip();
        $inferred = DB::table('user_interests')->whereIn('user_id', $ids)->where('score', '>=', (int) $c['inferred_min_score'])->get()->groupBy('user_id');

        $out = [];
        foreach ($users as $u) {
            $phone = preg_replace('/\D+/', '', (string) $u->phone);
            $country = null; $best = 0;
            foreach ($c['countries'] as $code => [$name, $dial]) {
                if ($phone !== '' && str_starts_with($phone, $dial) && strlen($dial) > $best) { $country = $code; $best = strlen($dial); }
            }
            $city = self::norm($u->current_city);
            $regions = self::regionsDe($u->current_city);
            $rel = self::norm($u->relationship_status);
            $flags = [
                'students'      => isset($edu[$u->id]),
                'workers'       => isset($work[$u->id]),
                'entrepreneurs' => isset($pages[$u->id]) || isset($sellers[$u->id]),
                'creators'      => isset($posters[$u->id]),
                'single'        => str_starts_with($rel, 'celibataire'),
                'couples'       => (bool) preg_match('/^(en couple|fiance|marie)/', $rel),
                'job_seekers'   => isset($applicants[$u->id]),
                'new_members'   => $u->created_at && $u->created_at->gte($since),
            ];
            $declared = array_values(array_filter((array) $u->interests, fn ($k) => isset($c['interests'][$k])));
            $guessed = isset($inferred[$u->id]) ? $inferred[$u->id]->pluck('interest')->all() : [];
            $out[$u->id] = [
                'consent'   => $u->ad_personalization === true,
                'gender'    => $u->gender,
                'age'       => $u->birth_date ? $u->birth_date->age : null,
                'country'   => $country,
                'city'      => $city,
                'regions'   => $regions,
                'categories' => array_keys(array_filter($flags)),
                'interests' => array_values(array_unique(array_merge($declared, $guessed))),
            ];
        }
        return $out;
    }

    /** Régions (clés de config/targeting.php) reconnues d'après la ville du profil. @return list<string> */
    public static function regionsDe(?string $ville): array
    {
        $city = self::norm($ville);
        $regions = [];
        if ($city === '') return $regions;
        foreach (config('targeting.regions') as $key => [$label, $cities]) {
            foreach ($cities as $t) {
                $t = self::norm($t);
                if ($city === $t || preg_match('/(^|[^a-z])'.preg_quote($t, '/').'($|[^a-z])/', $city)) { $regions[] = $key; break; }
            }
        }

        return $regions;
    }

    // ─── Correspondance ─────────────────────────────────────────────────────────────────────

    public function matches(?array $a, User $viewer): bool
    {
        if (! self::isTargeted($a)) return true;
        return self::matchProfile($a, $this->profile($viewer));
    }

    public static function matchProfile(array $a, array $p): bool
    {
        if (! $p['consent']) return false;   // le ciblage utilise des données personnelles : seulement avec le consentement du membre
        if (! empty($a['gender']) && $a['gender'] !== 'all' && $p['gender'] !== $a['gender']) return false;
        if (! empty($a['age_min']) && ($p['age'] === null || $p['age'] < (int) $a['age_min'])) return false;
        if (! empty($a['age_max']) && ($p['age'] === null || $p['age'] > (int) $a['age_max'])) return false;
        if (! empty($a['countries']) && ! in_array($p['country'], (array) $a['countries'], true)) return false;
        if (! empty($a['regions']) && ! array_intersect((array) $a['regions'], $p['regions'])) return false;
        $villes = array_values(array_filter(array_map([self::class, 'norm'], (array) ($a['cities'] ?? []))));
        if ($villes && ! in_array($p['city'], $villes, true)) return false;
        if (! empty($a['categories']) && ! array_intersect((array) $a['categories'], $p['categories'])) return false;
        if (! empty($a['interests']) && ! array_intersect((array) $a['interests'], $p['interests'])) return false;
        return true;
    }

    /**
     * Taille de l'audience : membres actifs, membres ciblables (ont accepté la publicité personnalisée) et correspondants.
     * Au-delà de 20 000 membres ciblables, on échantillonne et on extrapole.
     */
    public function estimate(?array $a): array
    {
        $base = User::query()->where('is_active', true)->where('is_banned', false);
        $total = (clone $base)->count();
        if (! self::isTargeted($a)) return ['total' => $total, 'targetable' => (clone $base)->where('ad_personalization', true)->count(), 'match' => $total, 'targeted' => false];
        $targetable = (clone $base)->where('ad_personalization', true);
        $nTargetable = (clone $targetable)->count();
        $cap = 20000; $match = 0; $seen = 0;
        $targetable->select(['id', 'phone', 'gender', 'birth_date', 'current_city', 'relationship_status', 'interests', 'ad_personalization', 'created_at'])
            ->orderBy('id')->limit($cap)->chunkById(1000, function ($chunk) use ($a, &$match, &$seen) {
                foreach ($this->profilesFor($chunk) as $p) { $seen++; if (self::matchProfile($a, $p)) $match++; }
            });
        if ($nTargetable > $cap && $seen > 0) $match = (int) round($match / $seen * $nTargetable);
        return ['total' => $total, 'targetable' => $nTargetable, 'match' => $match, 'targeted' => true];
    }
}
