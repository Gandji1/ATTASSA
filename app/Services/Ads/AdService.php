<?php
namespace App\Services\Ads;

use App\Models\Ad;
use App\Models\AdAccount;
use App\Models\AdCampaign;
use App\Models\AdSet;
use App\Models\Post;
use App\Models\PostBoost;
use App\Models\User;
use App\Models\Wallet;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Publicité prépayée : le budget est retenu sur le portefeuille à la création,
 * consommé à l'impression (CPM) ou au clic (CPC), et le reste est remboursé à la clôture.
 * Une annonce n'est facturée qu'une fois par membre, par jour et par type d'événement.
 */
class AdService
{

    /**
     * Objectif de la campagne, comme sur Facebook : il ne change pas le prix, il oriente la diffusion
     * (qui voit la publication en premier) et le bouton proposé sous la publication sponsorisée.
     */
    public const OBJECTIFS = [
        'reach'     => ['Être vu par le plus de monde', 'La publication est montrée au plus grand nombre de personnes possible.'],
        'engagement' => ['Faire réagir et commenter', 'Montrée en priorité à ceux qui réagissent et commentent souvent.'],
        'messages'  => ['Recevoir des messages', 'Montrée à ceux qui écrivent volontiers ; pensez au bouton WhatsApp.'],
        'traffic'   => ['Faire venir sur mon profil ou ma page', 'Montrée à ceux qui ouvrent les profils et les pages.'],
        'sales'     => ['Vendre un produit', 'Montrée à ceux qui achètent et discutent sur Marketplace.'],
        'followers' => ['Gagner des abonnés', 'Montrée à ceux qui s\'abonnent facilement aux créateurs.'],
    ];
    /* ───────────── Création et cycle de vie ───────────── */

    public function createCampaign(User $user, array $data, array $adSetData, array $adData): AdCampaign
    {
        $budget = (float) $data['total_budget'];
        abort_if($budget < (float) config('monetization.ads.min_budget'), 422, 'Budget total minimum : '.number_format(config('monetization.ads.min_budget'), 0, ',', ' ').' XOF.');

        return DB::transaction(function () use ($user, $data, $adSetData, $adData, $budget) {
            $account = $user->adAccount ?? AdAccount::create(['user_id' => $user->id, 'name' => $user->full_name.' - Compte publicitaire']);
            abort_if($account->status === 'disabled', 403, 'Votre compte publicitaire est désactivé.');
            abort_if($account->spending_limit && ((float) $account->total_spent + $budget) > (float) $account->spending_limit, 422, 'Ce budget dépasse la limite de dépenses de votre compte.');

            $campaign = $account->campaigns()->create([
                ...$data,
                'user_id'     => $user->id,
                'status'      => 'pending_review',
                'budget_held' => $budget,
            ]);
            // Débit atomique : refus net si le solde est insuffisant.
            Wallet::forUser($user)->debit($budget, 'Budget publicitaire « '.$campaign->name.' »', 'ADHOLD-C'.$campaign->id);
            $this->inscrireRecette('ad', $campaign->refresh());       // encaissé tout de suite : l'argent a quitté le portefeuille

            $adSet = $campaign->adSets()->create($adSetData);
            $adSet->ads()->create($adData);

            return $campaign;
        });
    }

    /**
     * Crée un boost en libre-service. Le budget (minimum `boost_min_budget`, 25 XOF par défaut ; durée dès 30 minutes) est retenu sur le portefeuille ;
     * le boost démarre AUSSITÔT si les contrôles automatiques passent (publication publique, publiée, non signalée,
     * texte sans mot interdit, auteur non suspendu, pas déjà boostée) — sinon il attend l'examen d'un administrateur.
     * Ce qui n'est pas dépensé est remboursé à la fin, à l'arrêt ou au refus.
     */
    public function createBoost(User $user, Post $post, float $budget, int $minutes, ?array $audience, ?string $whatsappNumber = null, ?string $whatsappMessage = null, ?int $listingId = null, ?string $objective = null, ?int $reachGoal = null): PostBoost
    {
        $min = (float) config('monetization.ads.boost_min_budget');
        abort_if($budget < $min, 422, 'Budget minimum : '.number_format($min, 0, ',', ' ').' XOF.');
        abort_if($post->privacy !== 'public', 422, 'Seule une publication publique peut être boostée.');
        // Un contenu réservé aux adultes n'est jamais diffusé publiquement : le booster serait contradictoire.
        abort_if((bool) $post->is_sensitive, 422, "Une publication réservée aux adultes ne peut pas être boostée : elle n'est jamais diffusée publiquement.");
        abort_if($post->published_at && $post->published_at->isFuture(), 422, 'Cette publication n\'est pas encore parue.');
        // Un boost tourne déjà sur cette publication ? On ne refuse pas : c'est du commerce. Le nouveau paiement
        // s'ajoute au budget retenu et la nouvelle durée s'ajoute au temps qui reste (24 h restantes + 48 h = 72 h).
        $enCours = PostBoost::where('post_id', $post->id)->whereIn('status', ['active', 'paused', 'pending_review'])
            ->orderByDesc('id')->first();
        if ($enCours) {
            return $this->rechargerBoost($user, $enCours, $budget, $minutes, $audience, $whatsappNumber, $whatsappMessage, $objective, $reachGoal);
        }
        $minutes = max((int) config('monetization.ads.boost_min_minutes', 30), min($minutes, (int) config('monetization.ads.boost_max_days', 30) * 1440));
        $days = max(1, (int) ceil($minutes / 1440));
        $audience = $this->cleanAudience($audience);

        $boost = DB::transaction(function () use ($user, $post, $budget, $days, $minutes, $audience, $whatsappNumber, $whatsappMessage, $listingId, $objective, $reachGoal) {
            $boost = PostBoost::create([
                'post_id' => $post->id, 'listing_id' => $listingId, 'user_id' => $user->id, 'budget' => $budget, 'budget_held' => $budget,
                'duration_days' => $days, 'duration_minutes' => $minutes, 'audience' => $audience, 'objective' => $objective, 'reach_goal' => $reachGoal, 'whatsapp_number' => $whatsappNumber, 'whatsapp_message' => $whatsappMessage, 'currency' => config('monetization.currency'), 'status' => 'pending_review',
            ]);
            Wallet::forUser($user)->debit($budget, 'Boost de publication #'.$post->id, 'ADHOLD-B'.$boost->id);
            $this->inscrireRecette('boost', $boost);                  // encaissé tout de suite : l'argent a quitté le portefeuille
            return $boost;
        });

        if ($this->passesAutomaticChecks($user, $post)) {
            $boost = $this->approveBoost($boost, auto: true);
            try { $user->notify(new \App\Notifications\BoostStatus($boost, 'started')); } catch (\Throwable $e) { report($e); }
        }
        return $boost;
    }

    /**
     * Rechargement d'un boost en cours : l'annonceur paie à nouveau, le budget s'ajoute au budget retenu et la durée
     * s'ajoute au temps qui reste. Rien ne s'arrête, rien n'est à refaire : la diffusion continue sans interruption.
     * Exemple : 48 h lancées, il en reste 24 ; l'annonceur ajoute 48 h → la fin est repoussée de 48 h, soit 72 h en tout.
     */
    public function rechargerBoost(User $user, PostBoost $boost, float $budget, int $minutes, ?array $audience = null,
                                   ?string $whatsappNumber = null, ?string $whatsappMessage = null,
                                   ?string $objective = null, ?int $reachGoal = null): PostBoost
    {
        $min = (float) config('monetization.ads.boost_min_budget');
        abort_if($budget < $min, 422, 'Budget minimum : '.number_format($min, 0, ',', ' ').' XOF.');
        abort_unless($boost->user_id === $user->id, 403, 'Seul l\'annonceur peut recharger son boost.');
        $minutes = max((int) config('monetization.ads.boost_min_minutes', 30), min($minutes, (int) config('monetization.ads.boost_max_days', 30) * 1440));
        $audience = $this->cleanAudience($audience);

        $boost = DB::transaction(function () use ($user, $boost, $budget, $minutes, $audience, $whatsappNumber, $whatsappMessage, $objective, $reachGoal) {
            $b = PostBoost::whereKey($boost->id)->lockForUpdate()->firstOrFail();
            abort_unless(in_array($b->status, ['active', 'paused', 'pending_review'], true), 409, 'Ce boost est terminé : lancez-en un nouveau.');

            $n = (int) $b->topups_count + 1;
            Wallet::forUser($user)->debit($budget, 'Boost de publication #'.$b->post_id.' — rechargement '.$n, 'ADHOLD-B'.$b->id.'-R'.$n);

            $total = (int) $b->durationMinutes() + $minutes;
            $champs = [
                'budget'           => round((float) $b->budget + $budget, 2),
                'budget_held'      => round((float) $b->budget_held + $budget, 2),
                'duration_minutes' => $total,
                'duration_days'    => max(1, (int) ceil($total / 1440)),
                'topups_count'     => $n,
            ];
            // La fin est repoussée d'autant : le temps déjà couru n'est pas perdu, le nouveau temps vient s'y ajouter.
            if ($b->ends_at) $champs['ends_at'] = $b->ends_at->copy()->addMinutes($minutes);
            // L'annonceur peut corriger son ciblage, son objectif ou son WhatsApp au passage ; sans valeur, rien ne change.
            if ($audience !== null)       $champs['audience'] = $audience;
            if ($objective !== null)      $champs['objective'] = $objective;
            if ($reachGoal !== null)      $champs['reach_goal'] = (int) $b->reach_goal + $reachGoal;
            if ($whatsappNumber !== null) { $champs['whatsapp_number'] = $whatsappNumber; $champs['whatsapp_message'] = $whatsappMessage; }
            $b->forceFill($champs)->save();

            $this->inscrireRecette('boost', $b->refresh());   // le rechargement est une recette, tout de suite et en entier
            return $b;
        });

        try { $user->notify(new \App\Notifications\BoostStatus($boost, 'topped_up')); } catch (\Throwable $e) { report($e); }
        return $boost;
    }

    /** Contrôles automatiques avant diffusion immédiate. */
    public function passesAutomaticChecks(User $user, Post $post): bool
    {
        if (! config('monetization.ads.boost_auto_approve')) return false;
        if ($user->is_banned || $user->is_active === false) return false;
        if (\App\Models\Report::where('reportable_type', Post::class)->where('reportable_id', $post->id)->whereIn('status', ['pending', 'resolved'])->exists()) return false;
        // Texte : aucun mot de la liste interdite (le filtre remplace les mots ; s'il a changé quelque chose, on fait examiner).
        $texte = (string) $post->content;
        if ($texte !== '' && app(\App\Services\WordFilterService::class)->apply($texte) !== $texte) return false;
        return true;
    }

    /** Ciblage : on ne garde que des valeurs valides ; aucune valeur = tout le monde (voir AudienceTargeting). */
    private function cleanAudience(?array $a): ?array
    {
        return AudienceTargeting::clean($a);
    }

    public function approveCampaign(AdCampaign $campaign): AdCampaign
    {
        abort_unless($campaign->status === 'pending_review', 409, 'Cette campagne n\'est plus en attente.');
        $campaign->update(['status' => 'active']);
        return $campaign;
    }

    public function approveBoost(PostBoost $boost, bool $auto = false): PostBoost
    {
        abort_unless($boost->status === 'pending_review', 409, 'Ce boost n\'est plus en attente.');
        $boost->update(['status' => 'active', 'starts_at' => now(), 'ends_at' => now()->addMinutes($boost->durationMinutes()), 'auto_approved' => $auto]);
        $this->marquerSponsorise($boost, true);
        return $boost;
    }

    /**
     * Une publication (et l'annonce liée) porte la mention « Sponsorisé » tant que son boost tourne.
     * Elle la perd dès que le boost s'arrête, est mis en pause, refusé ou terminé.
     */
    private function marquerSponsorise(PostBoost $boost, bool $actif): void
    {
        Post::withTrashed()->whereKey($boost->post_id)->update(['is_sponsored' => $actif]);
        if ($boost->listing_id) {
            \App\Models\MarketplaceListing::withTrashed()->whereKey($boost->listing_id)->update(['is_sponsored' => $actif]);
        }
    }

    /** Pause / reprise par l'annonceur. La durée passée en pause est rendue (la fin est repoussée d'autant). */
    public function changeBoostStatus(PostBoost $boost, string $action): PostBoost
    {
        return DB::transaction(function () use ($boost, $action) {
            $b = PostBoost::whereKey($boost->id)->lockForUpdate()->firstOrFail();
            if ($action === 'pause') {
                abort_unless($b->status === 'active', 409, 'Seul un boost actif peut être mis en pause.');
                $b->update(['status' => 'paused', 'paused_at' => now()]);
                $this->marquerSponsorise($b, false);
            } elseif ($action === 'resume') {
                abort_unless($b->status === 'paused', 409, 'Seul un boost en pause peut reprendre.');
                $b->update(['status' => 'active', 'ends_at' => $b->ends_at->copy()->addSeconds(max(0, (int) $b->paused_at->diffInSeconds(now()))), 'paused_at' => null]);
                $this->marquerSponsorise($b, true);
            } else {
                abort(422, 'Action inconnue.');
            }
            return $b;
        });
    }

    /** Arrêt par un administrateur (contenu contraire aux règles) : le reliquat est remboursé. */
    public function stopBoostByAdmin(PostBoost $boost, string $reason): PostBoost
    {
        abort_unless(in_array($boost->status, ['active', 'paused', 'pending_review'], true), 409, 'Ce boost est déjà terminé.');
        $boost->update(['rejection_reason' => $reason]);
        return $this->closeBoost($boost, 'rejected');
    }

    public function rejectCampaign(AdCampaign $campaign, string $reason): AdCampaign
    {
        abort_unless($campaign->status === 'pending_review', 409, 'Cette campagne n\'est plus en attente.');
        $campaign->update(['status' => 'rejected', 'rejection_reason' => $reason]);
        return $this->closeCampaign($campaign, 'rejected');
    }

    public function rejectBoost(PostBoost $boost, string $reason): PostBoost
    {
        abort_unless($boost->status === 'pending_review', 409, 'Ce boost n\'est plus en attente.');
        $boost->update(['status' => 'rejected', 'rejection_reason' => $reason]);
        return $this->closeBoost($boost, 'rejected');
    }

    /** Pause / reprise / annulation par l'annonceur. */
    public function changeCampaignStatus(AdCampaign $campaign, string $action): AdCampaign
    {
        if ($action === 'cancel') {
            abort_unless(in_array($campaign->status, ['active', 'paused', 'pending_review'], true), 409, 'Campagne déjà terminée.');
            return $this->closeCampaign($campaign, 'cancelled');
        }
        if ($action === 'pause') {
            abort_unless($campaign->status === 'active', 409, 'Seule une campagne active peut être mise en pause.');
            $campaign->update(['status' => 'paused']);
        } elseif ($action === 'resume') {
            abort_unless($campaign->status === 'paused', 409, 'Seule une campagne en pause peut reprendre.');
            $campaign->update(['status' => 'active']);
        }
        return $campaign;
    }

    public function cancelBoost(PostBoost $boost): PostBoost
    {
        abort_unless(in_array($boost->status, ['active', 'paused', 'pending_review'], true), 409, 'Boost déjà terminé.');
        return $this->closeBoost($boost, 'cancelled');
    }

    /** Clôture une campagne et rembourse ce qui n'a pas été dépensé (une seule fois). */
    public function closeCampaign(AdCampaign $campaign, string $status = 'completed'): AdCampaign
    {
        return DB::transaction(function () use ($campaign, $status) {
            $c = AdCampaign::whereKey($campaign->id)->lockForUpdate()->firstOrFail();
            $reste = round(max((float) $c->budget_held - (float) $c->total_spent, 0), 2);

            if (!$c->refunded_at) {
                if ($reste > 0) {
                    $portefeuille = Wallet::forUser($c->user);
                    $portefeuille->credit($reste, 'Remboursement budget publicitaire « '.$c->name.' »', 'ADREFUND-C'.$c->id,
                        $portefeuille->dotationDepensee('ADHOLD-C'.$c->id));
                }
                $c->refunded_at = now();
            }
            if ($c->status !== 'rejected' || $status === 'rejected') {
                $c->status = $status;
            }
            $c->save();
            $this->inscrireRecette('ad', $c);
            return $c;
        });
    }

    public function closeBoost(PostBoost $boost, string $status = 'completed'): PostBoost
    {
        return DB::transaction(function () use ($boost, $status) {
            $b = PostBoost::whereKey($boost->id)->lockForUpdate()->firstOrFail();
            $reste = round(max((float) $b->budget_held - (float) $b->spent, 0), 2);

            if (!$b->refunded_at) {
                if ($reste > 0) {
                    $portefeuille = Wallet::forUser($b->user);
                    $portefeuille->credit($reste, 'Remboursement boost #'.$b->id, 'ADREFUND-B'.$b->id,
                        $portefeuille->dotationDepensee('ADHOLD-B'.$b->id, 'ADHOLD-B'.$b->id.'-R'));
                }
                $b->refunded_at = now();
            }
            $b->status = $status;
            $b->save();
            $this->marquerSponsorise($b, false);
            $this->inscrireRecette('boost', $b);          // ce qui a été réellement dépensé est une recette
            DB::afterCommit(function () use ($b, $status, $reste) {
                try { $b->user?->notify(new \App\Notifications\BoostStatus($b, $status === 'completed' ? 'finished' : $status, $reste)); } catch (\Throwable $e) { report($e); }
            });
            return $b;
        });
    }

    /**
     * Tient l'écriture comptable d'un boost ou d'une campagne : UNE seule ligne par boost, repérée par sa
     * référence et complétée au fil du temps, jamais dupliquée.
     *   payé par le membre         = budget retenu sur son portefeuille, encaissé dès le lancement
     *   gardé par la plateforme    = ce qui a été réellement consommé en affichages
     *   rendu au membre            = le reliquat, une fois le boost terminé et remboursé
     * Appelée au lancement, à chaque passage de `ads:settle` et à la clôture. Renvoie ce que la consommation
     * a gagné depuis le dernier passage.
     */
    public function inscrireRecette(string $kind, $parent): float
    {
        $pub      = $kind === 'ad';
        $depense  = (float) ($pub ? $parent->total_spent : $parent->spent);
        $encaisse = (float) $parent->budget_held;
        $delta    = round($depense - (float) $parent->revenue_booked, 4);

        // Décision du propriétaire : le boost démarre dès le paiement, sans validation, donc ce que l'annonceur
        // paie est une recette TOUT DE SUITE et en entier. Si le boost est arrêté avant d'avoir tout diffusé,
        // la part rendue (référence ADREFUND-) vient en déduction de cette recette, pas l'inverse.
        $rendu = $parent->refunded_at ? round(max(0, $encaisse - $depense), 2) : 0.0;

        $montants = [
            'gross'        => round($encaisse, 2),
            'payee_amount' => $rendu,
            'commission'   => round($encaisse - $rendu, 2),
        ];
        $source    = $pub ? 'publicite' : 'boost_publication';
        $reference = ($pub ? 'ADS-C' : 'BOOST-B').$parent->id;

        // Ne rien réécrire si la ligne dit déjà exactement cela (passage toutes les cinq minutes d'`ads:settle`).
        $ligne = \App\Models\PlatformRevenue::where('source', $source)->where('reference', $reference)->first();
        if ($ligne && abs((float) $ligne->gross - $montants['gross']) < 0.005
                   && abs((float) $ligne->commission - $montants['commission']) < 0.005
                   && abs((float) $ligne->payee_amount - $montants['payee_amount']) < 0.005) {
            if ($delta > 0) { $parent->forceFill(['revenue_booked' => $depense])->save(); }
            return 0.0;
        }

        \App\Models\PlatformRevenue::inscrire($source, $reference, $montants, $parent->user_id, null);
        $parent->forceFill(['revenue_booked' => $depense])->save();
        return max(0.0, $delta);
    }

    /** Tâche planifiée : ferme les campagnes échues ou épuisées et rend le reliquat. */
    public function settleFinished(): int
    {
        $n = 0;
        AdCampaign::whereIn('status', ['active', 'paused'])
            ->where(fn ($q) => $q->where('ends_at', '<=', now())->orWhereColumn('total_spent', '>=', 'budget_held'))
            ->each(function ($c) use (&$n) { $this->closeCampaign($c); $n++; });

        PostBoost::whereIn('status', ['active', 'paused'])
            ->where(fn ($q) => $q->where('ends_at', '<=', now())->orWhereColumn('spent', '>=', 'budget_held'))
            ->each(function ($b) use (&$n) { $this->closeBoost($b); $n++; });

        // Recettes non encore inscrites, quel que soit l'état : les boosts en cours sont vus au fil de l'eau,
        // et ceux déjà terminés avant la mise en service de ce registre sont rattrapés au premier passage.
        PostBoost::whereColumn('spent', '>', 'revenue_booked')
            ->each(fn ($b) => $this->inscrireRecette('boost', $b));
        AdCampaign::whereColumn('total_spent', '>', 'revenue_booked')
            ->each(fn ($c) => $this->inscrireRecette('ad', $c));

        return $n;
    }

    /* ───────────── Diffusion ───────────── */

    /**
     * Choisit au plus un élément sponsorisé pour ce membre : une annonce ou une publication boostée.
     * @return array{kind: string, subject: string, ad?: Ad, boost?: PostBoost, post?: Post}|null
     */
    public function pickForFeed(User $viewer): ?array
    {
        $candidats = [];

        // Annonces et boosts candidats : lus une fois toutes les 30 s pour TOUS les membres (chaque requête SQL coûte un aller-retour
        // vers la base distante) puis filtrés en mémoire ; le budget reste revérifié, verrou à l'appui, à chaque impression facturée.
        $ads = Cache::remember(self::candidatesKey('feed-ads'), 30, fn () => Ad::where('status', 'active')
            ->whereHas('adSet', fn ($q) => $q->where('status', 'active')
                ->whereHas('campaign', fn ($c) => $c->where('status', 'active')
                    ->where('starts_at', '<=', now())
                    ->where(fn ($e) => $e->whereNull('ends_at')->orWhere('ends_at', '>', now()))
                    ->whereColumn('total_spent', '<', 'budget_held')))
            ->with('adSet.campaign')->inRandomOrder()->limit(60)->get())->shuffle();

        foreach ($ads as $ad) {
            $campagne = $ad->adSet->campaign;
            if ($campagne->user_id === $viewer->id) continue;
            $placements = $ad->adSet->placements;
            if (!empty($placements) && !in_array('feed', $placements, true)) continue;
            if (!$this->matchesAudience($ad->adSet->audience, $viewer)) continue;
            if ($this->dailyCapReached($campagne->daily_budget, 'campaign_id', $campagne->id)) continue;
            $candidats[] = ['kind' => 'ad', 'subject' => 'ad:'.$ad->id, 'ad' => $ad, 'weight' => max($this->rate($ad->adSet, $campagne), 1)];
        }

        $boosts = Cache::remember(self::candidatesKey('feed-boosts'), 30, fn () => PostBoost::where('status', 'active')
            ->where('starts_at', '<=', now())->where('ends_at', '>', now())
            ->whereColumn('spent', '<', 'budget_held')
            ->with('post.user', 'post.media')->inRandomOrder()->limit(30)->get())->shuffle();

        foreach ($boosts as $boost) {
            if ($boost->user_id === $viewer->id) continue;
            if (!$boost->post || $boost->post->trashed() || $boost->post->privacy !== 'public') continue;
            if (!$this->matchesAudience($boost->audience, $viewer)) continue;
            if ($this->blocked($viewer, $boost->post->user_id)) continue;
            $dailyCap = (float) $boost->budget / max($boost->durationMinutes() / 1440, 1) * 1.5;   // étale la dépense sur la durée
            if ($this->dailyCapReached($dailyCap, 'boost_id', $boost->id)) continue;
            $candidats[] = ['kind' => 'boost', 'subject' => 'boost:'.$boost->id, 'boost' => $boost, 'post' => $boost->post, 'weight' => (float) config('monetization.ads.cpm')];
        }

        if (!$candidats) return null;

        // Privilégie ce que le membre n'a pas vu récemment (jeton de diffusion posé il y a moins d'une heure) : zéro requête SQL.
        $neufs = array_values(array_filter($candidats, fn ($c) => !Cache::has($this->servedKey($viewer->id, $c['subject']))));
        $pool = $neufs ?: $candidats;

        // Tirage pondéré par l'enchère.
        $total = array_sum(array_column($pool, 'weight'));
        $tirage = mt_rand() / mt_getrandmax() * $total;
        $choix = end($pool);
        foreach ($pool as $c) {
            $tirage -= $c['weight'];
            if ($tirage <= 0) { $choix = $c; break; }
        }

        // Jeton de diffusion : sans lui, ni impression ni clic ne sont acceptés (empêche de vider le budget d'autrui à l'aveugle).
        Cache::put($this->servedKey($viewer->id, $choix['subject']), true, now()->addMinutes(60));
        unset($choix['weight']);
        return $choix;
    }

    /** Clé des listes de candidats : le numéro de version change dès qu'une annonce, une campagne ou un boost change d'état. */
    public static function candidatesKey(string $name): string
    {
        return "ads:{$name}:v".Cache::get('ads:candidates:version', 1);
    }

    public static function bumpCandidates(): void
    {
        Cache::add('ads:candidates:version', 1);
        Cache::increment('ads:candidates:version');
    }

    /** Une vidéo est « populaire » quand son score d'engagement ou son nombre de vues atteint le seuil réglé. */
    public function isPopularVideo(Post $video): bool
    {
        return (float) $video->hot_score >= (float) config('monetization.ads.video_min_hot')
            || (int) $video->views_count >= (int) config('monetization.ads.video_min_views');
    }

    /**
     * Publicité à diffuser AVANT une vidéo populaire (Watch) ou entre deux reels : annonces au format vidéo dont l'emplacement
     * `video` (ou aucun emplacement précisé) est accepté. Jamais sur sa propre vidéo ni plus d'une fois par `video_gap_seconds`.
     * @return array{kind: string, subject: string, ad: Ad}|null
     */
    public function pickForVideo(User $viewer, ?Post $video = null, string $placement = 'video'): ?array
    {
        if ($video && ($video->user_id === $viewer->id || ! $this->isPopularVideo($video))) return null;
        $gap = (int) config('monetization.ads.video_gap_seconds');
        if ($gap > 0 && Cache::has("videoad:gap:{$viewer->id}")) return null;

        $ads = Ad::where('status', 'active')->whereIn('format', ['video', 'reel'])
            ->whereHas('adSet', fn ($q) => $q->where('status', 'active')
                ->whereHas('campaign', fn ($c) => $c->where('status', 'active')
                    ->where('starts_at', '<=', now())
                    ->where(fn ($e) => $e->whereNull('ends_at')->orWhere('ends_at', '>', now()))
                    ->whereColumn('total_spent', '<', 'budget_held')
                    ->where('user_id', '!=', $viewer->id)))
            ->with('adSet.campaign')->inRandomOrder()->limit(30)->get();

        $pool = [];
        foreach ($ads as $ad) {
            $media = $ad->media[0] ?? null;
            if (! $media || ! preg_match('/\.(mp4|webm)$/i', $media)) continue;
            $placements = $ad->adSet->placements;
            if (! empty($placements) && ! in_array($placement, $placements, true) && ! in_array('video', $placements, true)) continue;
            $campagne = $ad->adSet->campaign;
            if (! $this->matchesAudience($ad->adSet->audience, $viewer)) continue;
            if ($this->dailyCapReached($campagne->daily_budget, 'campaign_id', $campagne->id)) continue;
            $pool[] = ['kind' => 'ad', 'subject' => 'ad:'.$ad->id, 'ad' => $ad, 'weight' => max($this->rate($ad->adSet, $campagne), 1)];
        }
        if (! $pool) return null;

        $total = array_sum(array_column($pool, 'weight'));
        $tirage = mt_rand() / mt_getrandmax() * $total;
        $choix = end($pool);
        foreach ($pool as $c) { $tirage -= $c['weight']; if ($tirage <= 0) { $choix = $c; break; } }

        Cache::put($this->servedKey($viewer->id, $choix['subject']), true, now()->addMinutes(60));
        if ($gap > 0) Cache::put("videoad:gap:{$viewer->id}", 1, $gap);
        unset($choix['weight']);
        return $choix;
    }

    /* ───────────── Mesure et facturation ───────────── */

    public function recordImpression(string $kind, int $id, User $viewer): bool
    {
        return $this->record($kind, $id, $viewer, 'impression');
    }

    public function recordClick(string $kind, int $id, User $viewer): bool
    {
        return $this->record($kind, $id, $viewer, 'click');
    }

    public function servedKey(int $userId, string $subject): string
    {
        return "ad_served:{$userId}:{$subject}";
    }

    private function record(string $kind, int $id, User $viewer, string $type): bool
    {
        abort_unless(in_array($kind, ['ad', 'boost'], true), 404);
        $subject = $kind.':'.$id;

        if (!Cache::has($this->servedKey($viewer->id, $subject))) {
            return false;   // jamais diffusée à ce membre
        }

        return DB::transaction(function () use ($kind, $id, $viewer, $type, $subject) {
            if ($kind === 'ad') {
                $ad = Ad::with('adSet')->find($id);
                if (!$ad) return false;
                $campaign = AdCampaign::whereKey($ad->adSet->campaign_id)->lockForUpdate()->first();
                if (!$campaign || $campaign->status !== 'active' || $campaign->user_id === $viewer->id) return false;
                $remaining = (float) $campaign->budget_held - (float) $campaign->total_spent;
                $cost = $this->costFor($type, $campaign->objective, $this->rate($ad->adSet, $campaign));
                $dailyCap = $campaign->daily_budget;
                $statFk = ['campaign_id' => $campaign->id];
            } else {
                $boost = PostBoost::whereKey($id)->lockForUpdate()->first();
                if (!$boost || $boost->status !== 'active' || $boost->user_id === $viewer->id) return false;
                $remaining = (float) $boost->budget_held - (float) $boost->spent;
                $cost = $type === 'impression' ? (float) config('monetization.ads.cpm') / 1000 : 0.0;
                $dailyCap = (float) $boost->budget / max($boost->durationMinutes() / 1440, 1) * 1.5;
                $statFk = ['boost_id' => $boost->id];
            }

            if ($remaining <= 0) return false;
            if ($cost > 0 && $this->dailyCapReached($dailyCap, key($statFk), current($statFk))) return false;
            $cost = min($cost, $remaining);

            // Déduplication : si l'événement existe déjà aujourd'hui pour ce membre, rien n'est facturé.
            $insere = DB::table('ad_events')->insertOrIgnore([
                'subject_key' => $subject, 'user_id' => $viewer->id, 'type' => $type,
                'event_date' => now()->toDateString(), 'cost' => $cost, 'created_at' => now(), 'updated_at' => now(),
            ]);
            if ($insere === 0) return false;

            $this->applyCounters($kind, $kind === 'ad' ? $campaign : $boost, $kind === 'ad' ? $ad : null, $type, $cost, $subject, $statFk, $viewer);
            return true;
        });
    }

    private function applyCounters(string $kind, $parent, ?Ad $ad, string $type, float $cost, string $subject, array $statFk, User $viewer): void
    {
        $col = $type === 'impression' ? 'impressions' : 'clicks';

        $parent->increment($col);
        if ($kind === 'ad') {
            $ad->increment($col);
            $parent->increment('total_spent', $cost);
            AdAccount::whereKey($parent->ad_account_id)->increment('total_spent', $cost);
            $parent->refresh();
            $parent->update([
                'ctr' => $parent->impressions ? round($parent->clicks / $parent->impressions, 4) : 0,
                'cpm' => $parent->impressions ? round((float) $parent->total_spent / $parent->impressions * 1000, 2) : 0,
                'cpc' => $parent->clicks ? round((float) $parent->total_spent / $parent->clicks, 2) : 0,
            ]);
        } else {
            $parent->increment('spent', $cost);
            AdAccount::where('user_id', $parent->user_id)->increment('total_spent', $cost);
            if ($type === 'impression') {
                // Portée : membres distincts ayant vu le boost au moins une fois.
                $deja = DB::table('ad_events')->where('subject_key', $subject)->where('user_id', $viewer->id)->where('type', 'impression')->count();
                if ($deja <= 1) $parent->increment('reach');
            }
        }

        $today = now()->toDateString();
        DB::table('ad_daily_stats')->insertOrIgnore([
            'subject_key' => $subject, 'stat_date' => $today, ...$statFk, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('ad_daily_stats')->where('subject_key', $subject)->where('stat_date', $today)->update([
            $col => DB::raw($col.' + 1'), 'spent' => DB::raw('spent + '.$cost), 'updated_at' => now(),
        ]);

        // Budget épuisé : on ferme tout de suite (le reliquat éventuel est remboursé).
        $parent->refresh();
        $epuise = $kind === 'ad' ? (float) $parent->total_spent >= (float) $parent->budget_held : (float) $parent->spent >= (float) $parent->budget_held;
        if ($epuise) {
            $kind === 'ad' ? $this->closeCampaign($parent) : $this->closeBoost($parent);
        }
    }

    /* ───────────── Outils ───────────── */

    /** CPM pour notoriété/portée/vidéo (par 1000 impressions), CPC pour les autres objectifs. */
    private function costFor(string $type, string $objective, float $rate): float
    {
        $cpm = in_array($objective, config('monetization.ads.cpm_objectives'), true);
        return match (true) {
            $type === 'impression' && $cpm   => $rate / 1000,
            $type === 'click' && !$cpm       => $rate,
            default                          => 0.0,
        };
    }

    private function rate(AdSet $set, AdCampaign $campaign): float
    {
        if ($set->bid_amount) return (float) $set->bid_amount;
        return (float) (in_array($campaign->objective, config('monetization.ads.cpm_objectives'), true)
            ? config('monetization.ads.cpm') : config('monetization.ads.cpc'));
    }

    private function dailyCapReached(?float $cap, string $fk, int $id): bool
    {
        if (!$cap) return false;
        $depense = (float) DB::table('ad_daily_stats')->where($fk, $id)->where('stat_date', now()->toDateString())->sum('spent');
        return $depense >= (float) $cap;
    }

    private function blocked(User $viewer, int $authorId): bool
    {
        return DB::table('user_blocks')->where(fn ($q) => $q->where('blocker_id', $viewer->id)->where('blocked_id', $authorId))
            ->orWhere(fn ($q) => $q->where('blocker_id', $authorId)->where('blocked_id', $viewer->id))->exists();
    }

    /** Ciblage : genre, tranche d'âge, villes. Un champ absent ne filtre rien. */
    private function matchesAudience(?array $a, User $viewer): bool
    {
        return app(AudienceTargeting::class)->matches($a, $viewer);
    }
}
