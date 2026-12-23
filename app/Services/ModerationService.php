<?php
namespace App\Services;

use App\Models\Appeal;
use App\Models\Comment;
use App\Models\Event;
use App\Models\Group;
use App\Models\Job;
use App\Models\MarketplaceListing;
use App\Models\Message;
use App\Models\Page;
use App\Models\Post;
use App\Models\Report;
use App\Models\User;
use App\Models\UserWarning as Warning;
use App\Notifications\AppealDecided;
use App\Notifications\ContentRemoved;
use App\Notifications\ReportResolved;
use App\Notifications\UserBanned;
use App\Notifications\UserWarning;
use App\Support\Audit;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Règles de modération : garde-fous sur les comptes d'administration, sanctions (avertissement, suspension,
 * retrait de contenu), traitement des signalements et des recours — tout est journalisé.
 */
class ModerationService
{
    public const STAFF = ['super-admin', 'admin', 'moderator'];

    // ─── Garde-fous ──────────────────────────────────────────────────────────

    /**
     * Qui peut agir sur qui : jamais sur soi-même ni sur un super-administrateur ;
     * seul un super-administrateur agit sur un administrateur ou un modérateur ;
     * un administrateur agit sur les membres et les modérateurs ; un modérateur sur les membres uniquement.
     */
    public function assertCanActOn(User $actor, User $target): void
    {
        abort_if($actor->id === $target->id, 403, 'Vous ne pouvez pas appliquer cette action à votre propre compte.');
        if ($target->hasRole('super-admin')) abort(403, 'Un super-administrateur ne peut pas être sanctionné.');
        if ($target->hasRole('admin')) abort_unless($actor->hasRole('super-admin'), 403, 'Seul un super-administrateur peut agir sur un administrateur.');
        if ($target->hasRole('moderator')) abort_unless($actor->hasRole(['super-admin', 'admin']), 403, 'Seul un administrateur peut agir sur un modérateur.');
    }

    // ─── Sanctions ──────────────────────────────────────────────────────────

    /** @param int|null $days null = définitif */
    public function ban(User $actor, User $target, string $reason, ?int $days = null, ?Report $report = null): User
    {
        $this->assertCanActOn($actor, $target);
        if ($days === null) abort_unless($actor->hasRole(['super-admin', 'admin']), 403, 'Seul un administrateur peut bannir définitivement.');
        if ($days !== null && $actor->hasRole('moderator') && !$actor->hasRole(['super-admin', 'admin'])) {
            abort_if($days > config('moderation.moderator_max_suspension_days'), 403, 'Durée maximale pour un modérateur : '.config('moderation.moderator_max_suspension_days').' jours.');
        }
        return $this->applyBan($target, $reason, $days, $actor, $report);
    }

    private function applyBan(User $target, string $reason, ?int $days, ?User $actor, ?Report $report = null): User
    {
        $until = $days !== null ? now()->addDays($days) : null;
        $target->update(['is_banned' => true, 'ban_reason' => $reason, 'banned_until' => $until]);
        $this->revokeAccess($target);
        $target->notify(new UserBanned($reason, $until));
        if ($actor) Audit::log('ban', $target, ['reason' => $reason, 'days' => $days, 'report_id' => $report?->id], $actor);
        return $target->fresh();
    }

    /** Coupe l'accès immédiatement : sessions web, jetons d'API et « se souvenir de moi ». */
    public function revokeAccess(User $user): void
    {
        $user->tokens()->delete();
        $user->forceFill(['remember_token' => null])->saveQuietly();
        if (config('session.driver') === 'database') {
            DB::table(config('session.table', 'sessions'))->where('user_id', $user->id)->delete();
        }
    }

    public function unban(User $actor, User $target, string $via = 'unban'): User
    {
        abort_unless($target->is_banned, 422, 'Ce compte n\'est pas suspendu.');
        $target->update(['is_banned' => false, 'ban_reason' => null, 'banned_until' => null]);
        Audit::log($via, $target, [], $actor);
        return $target->fresh();
    }

    /**
     * Avertissement ; chaque multiple du seuil configuré déclenche une suspension automatique.
     */
    public function warn(User $actor, User $target, string $reason, ?Report $report = null): Warning
    {
        $this->assertCanActOn($actor, $target);
        $warning = $target->warnings()->create(['issued_by' => $actor->id, 'reason' => $reason, 'report_id' => $report?->id]);
        $target->notify(new UserWarning($reason));
        Audit::log('warn', $target, ['reason' => $reason, 'report_id' => $report?->id], $actor);

        $threshold = (int) config('moderation.warnings_before_suspension');
        $count = $target->warnings()->count();
        if ($threshold > 0 && $count % $threshold === 0 && !$target->is_banned) {
            $days = (int) config('moderation.auto_suspension_days');
            $this->applyBan($target, "Suspension automatique : {$count} avertissements cumulés", $days, null);
            Audit::log('auto_suspend', $target, ['warnings' => $count, 'days' => $days], $actor);
        }
        return $warning;
    }

    public function destroyUser(User $actor, User $target): void
    {
        abort_unless($actor->hasRole(['super-admin', 'admin']), 403, 'Réservé aux administrateurs.');
        $this->assertCanActOn($actor, $target);
        $this->revokeAccess($target);
        Audit::log('delete_user', $target, ['email' => $target->email, 'username' => $target->username], $actor);
        $target->delete();
    }

    // ─── Signalements ────────────────────────────────────────────────────────

    /** Propriétaire (membre) du contenu signalé. */
    /** Lien vers le contenu signalé (les messages privés n'ont pas de lien : le texte est déjà affiché). */
    public function urlOf($t): ?string
    {
        if ($t === null || $t instanceof Message) return null;
        $has = fn (string $name) => \Illuminate\Support\Facades\Route::has($name);
        try {
            return match (true) {
                $t instanceof User => $has('profile.show') ? route('profile.show', $t->username) : null,
                $t instanceof Post => $has('posts.show') ? route('posts.show', $t) : null,
                $t instanceof Comment => $has('posts.show') && $t->post_id ? route('posts.show', $t->post_id).'#comment-'.$t->id : null,
                $t instanceof \App\Models\Page => $has('pages.show') ? route('pages.show', $t) : null,
                $t instanceof \App\Models\Group => $has('groups.show') ? route('groups.show', $t) : null,
                $t instanceof \App\Models\Event => $has('events.show') ? route('events.show', $t) : null,
                $t instanceof \App\Models\MarketplaceListing => $has('marketplace.show') ? route('marketplace.show', $t) : null,
                $t instanceof \App\Models\Job => $has('jobs.show') ? route('jobs.show', $t) : null,
                $t instanceof \App\Models\Live => $has('lives.show') ? route('lives.show', $t) : null,
                default => null,
            };
        } catch (\Throwable $e) {
            return null;
        }
    }

    public function ownerOf(Report $report): ?User
    {
        $t = $report->reportable;
        return match (true) {
            $t === null => null,
            $t instanceof User => $t,
            $t instanceof Message => $t->sender,
            isset($t->user_id) => User::withTrashed()->find($t->user_id),
            default => null,
        };
    }

    /** Libellé lisible et extrait du contenu signalé, pour la file de modération. */
    public function describe(Report $report): array
    {
        $t = $report->reportable;
        $type = class_basename($report->reportable_type);
        $labels = ['Post' => 'Publication', 'Comment' => 'Commentaire', 'User' => 'Profil', 'Page' => 'Page', 'Group' => 'Groupe', 'Event' => 'Événement',
            'MarketplaceListing' => 'Annonce', 'Message' => 'Message privé', 'Job' => 'Offre d\'emploi', 'Live' => 'Live'];
        $excerpt = match (true) {
            $t === null => null,
            $t instanceof User => $t->full_name.' (@'.$t->username.')',
            $t instanceof Post, $t instanceof Comment => $t->content,
            $t instanceof Message => $t->content,
            isset($t->title) => $t->title,
            isset($t->name) => $t->name,
            default => null,
        };
        $trashed = $t && method_exists($t, 'trashed') && $t->trashed();
        return ['url' => $this->urlOf($t), 'label' => $labels[$type] ?? $type, 'excerpt' => $excerpt ? \Illuminate\Support\Str::limit($excerpt, 220) : null,
            'missing' => $t === null, 'trashed' => $trashed, 'owner' => $this->ownerOf($report)];
    }

    /**
     * Décision sur un signalement ; s'applique à tous les signalements en attente visant le même contenu.
     *
     * @param 'dismiss'|'warn'|'remove'|'suspend' $action
     */
    public function resolve(Report $report, User $actor, string $action, ?string $note = null, ?int $days = null): Report
    {
        abort_unless(in_array($report->status, ['pending', 'reviewed'], true), 422, 'Signalement déjà traité.');
        $target = $report->reportable;
        $owner = $this->ownerOf($report);
        if ($action !== 'dismiss') {
            abort_if($target === null, 422, 'Le contenu signalé n\'existe plus : rejetez le signalement.');
            abort_if($owner === null, 422, 'Auteur introuvable.');
            $this->assertCanActOn($actor, $owner);
        }

        DB::transaction(function () use ($report, $actor, $action, $note, $days, $target, $owner) {
            $reason = Report::REASONS[$report->reason] ?? $report->reason;
            switch ($action) {
                case 'warn':
                    $this->warn($actor, $owner, "Signalement : {$reason}".($note ? " — {$note}" : ''), $report);
                    break;
                case 'remove':
                    abort_if($target instanceof User, 422, 'Un profil ne se supprime pas : suspendez le compte.');
                    $label = $this->removeContent($target);
                    $owner?->notify(new ContentRemoved($report, $label));
                    Audit::log('remove_content', $target, ['report_id' => $report->id, 'type' => $report->reportable_type], $actor);
                    break;
                case 'restrict':
                    // Réponse mesurée : le contenu reste en ligne mais sort de toute diffusion publique.
                    abort_unless($target instanceof \App\Models\Post, 422, 'Seule une publication peut être réservée aux adultes.');
                    $target->forceFill(['is_sensitive' => true, 'sensitive_source' => 'moderation'])->save();
                    $target->reel()->update(['is_sensitive' => true]);
                    Audit::log('restrict_adult', $target, ['report_id' => $report->id], $actor);
                    break;
                case 'suspend':
                    $days = $days === null ? (int) config('moderation.default_suspension_days') : $days;
                    $this->ban($actor, $owner, "Signalement : {$reason}".($note ? " — {$note}" : ''), $days === 0 ? null : $days, $report);
                    break;
            }

            // Tous les signalements ouverts sur le même contenu reçoivent la même issue
            $siblings = Report::where('reportable_type', $report->reportable_type)->where('reportable_id', $report->reportable_id)
                ->whereIn('status', ['pending', 'reviewed'])->get();
            foreach ($siblings as $r) {
                $r->update(['status' => $action === 'dismiss' ? 'dismissed' : 'resolved', 'action_taken' => $action, 'reviewed_by' => $actor->id, 'admin_note' => $note, 'reviewed_at' => now()]);
                $r->reporter?->notify(new ReportResolved($r));
            }
            Audit::log('report_resolved', $report, ['action' => $action, 'note' => $note, 'duplicates' => $siblings->count()], $actor);
        });
        return $report->fresh();
    }

    /** Retire le contenu (suppression logique, restaurable en cas de recours). Renvoie un libellé pour le message à l'auteur. */
    private function removeContent($target): string
    {
        if ($target instanceof Page) { $target->update(['is_published' => false, 'is_banned' => true, 'suspension_reason' => 'Retirée après signalement', 'suspended_at' => now()]); return "Votre page « {$target->name} »"; }
        if ($target instanceof Group) { $target->update(['is_active' => false, 'is_banned' => true, 'suspension_reason' => 'Retiré après signalement', 'suspended_at' => now()]); return "Votre groupe « {$target->name} »"; }
        if ($target instanceof \App\Models\Live) {
            // Un live signalé est coupé immédiatement (salle fermée, spectateurs déconnectés), puis marqué « annulé »
            $wasLive = $target->status === 'live';
            $target->update(['status' => 'cancelled', 'ended_at' => $target->ended_at ?? now()]);
            if ($wasLive) {
                \App\Models\LiveViewer::where('live_id', $target->id)->whereNull('left_at')->update(['left_at' => now()]);
                $target->guests()->whereIn('status', ['invited', 'joined'])->update(['status' => 'left']);
                $target->battles()->where('status', 'active')->get()->each->finish();
                $lk = app(\App\Services\LiveKit\LiveKitService::class);
                $lk->deleteRoom($lk->liveRoom($target->id));
                broadcast(new \App\Events\LiveStateChanged($target, 'ended'));
            }
            return 'Votre live'.($target->title ? " « {$target->title} »" : '');
        }
        $label = match (true) {
            $target instanceof Post => 'Votre publication', $target instanceof Comment => 'Votre commentaire',
            $target instanceof Event => "Votre événement « {$target->title} »", $target instanceof MarketplaceListing => "Votre annonce « {$target->title} »",
            $target instanceof Job => "Votre offre d'emploi « {$target->title} »", $target instanceof Message => 'Votre message',
            default => 'Votre contenu',
        };
        $target->delete();
        return $label;
    }

    /** Rétablit un contenu retiré (recours accepté). */
    private function restoreContent($target): void
    {
        if ($target instanceof Page) { $target->update(['is_published' => true, 'is_banned' => false, 'suspension_reason' => null, 'suspended_at' => null]); return; }
        if ($target instanceof Group) { $target->update(['is_active' => true, 'is_banned' => false, 'suspension_reason' => null, 'suspended_at' => null]); return; }
        if ($target instanceof \App\Models\Live) { if ($target->status === 'cancelled') $target->update(['status' => 'ended']); return; }
        if ($target && method_exists($target, 'trashed') && $target->trashed()) $target->restore();
    }

    // ─── Recours ─────────────────────────────────────────────────────────────

    public function decideAppeal(Appeal $appeal, User $actor, string $decision, ?string $response): Appeal
    {
        abort_unless($appeal->status === 'pending', 422, 'Recours déjà traité.');
        abort_if($appeal->user_id === $actor->id, 403, 'Vous ne pouvez pas traiter votre propre recours.');
        abort_unless(in_array($decision, ['accept', 'reject'], true), 422, 'Décision invalide.');

        DB::transaction(function () use ($appeal, $actor, $decision, $response) {
            if ($decision === 'accept') {
                $user = $appeal->user;
                $report = $appeal->report;
                if ($appeal->type === 'content_removal' && $report) {
                    $this->restoreContent($report->reportable);
                }
                // Une sanction levée : le compte est rétabli (la suspension liée au signalement ou la suspension en cours)
                if ($user->is_banned && in_array($appeal->type, ['ban', 'account_restriction'], true)) {
                    $user->update(['is_banned' => false, 'ban_reason' => null, 'banned_until' => null]);
                }
                if ($appeal->type === 'account_restriction' && $report) {
                    $user->warnings()->where('report_id', $report->id)->delete();
                }
            }
            $appeal->update(['status' => $decision === 'accept' ? 'accepted' : 'rejected', 'admin_response' => $response, 'reviewed_by' => $actor->id, 'reviewed_at' => now()]);
            Audit::log('appeal_decided', $appeal, ['decision' => $decision, 'type' => $appeal->type], $actor);
        });
        $appeal->user->notify(new AppealDecided($appeal));
        return $appeal->fresh();
    }
}
