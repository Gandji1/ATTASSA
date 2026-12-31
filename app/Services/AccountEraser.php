<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Suppression d'un compte (RGPD, art. 17).
 *
 * - Les données personnelles et les contenus du membre sont effacés, fichiers compris.
 * - Les enregistrements financiers (portefeuille, transactions, paiements, retraits, pourboires,
 *   étoiles, gains) et de sécurité (signalements, sanctions, recours, journal) sont CONSERVÉS pour
 *   les obligations comptables et la sécurité de la plateforme, mais rattachés à un compte
 *   anonymisé qui ne contient plus aucune donnée d'identité.
 * - Les pages et groupes dont le membre est propriétaire sont transmis à un autre administrateur,
 *   ou supprimés s'il n'y en a pas.
 */
class AccountEraser
{
    /** Raisons pour lesquelles le compte ne peut pas encore être supprimé (liste vide = suppression possible). */
    public function blockers(User $user): array
    {
        $out = [];

        $w = DB::table('wallets')->where('user_id', $user->id)->first();
        if ($w && ((float) $w->balance - app(Dotation::class)->bloquee($user) > 0 || (float) $w->pending_balance > 0)) {
            $out[] = 'Votre portefeuille contient encore un solde : retirez-le (ou dépensez-le) avant de supprimer votre compte.';
        }
        if (DB::table('withdrawal_requests')->where('user_id', $user->id)->where('status', 'pending')->exists()) {
            $out[] = 'Une demande de retrait est en cours de traitement : attendez son paiement ou son rejet.';
        }
        if (DB::table('ad_campaigns')->where('user_id', $user->id)->where('budget_held', '>', 0)->whereNull('refunded_at')->exists()) {
            $out[] = 'Une campagne publicitaire détient encore un budget : arrêtez-la et attendez le remboursement du solde restant.';
        }
        $unsettled = DB::table('event_guests')
            ->whereIn('event_id', DB::table('events')->where('user_id', $user->id)->select('id'))
            ->where('ticket_paid', true)->whereNull('ticket_settled_at')->whereNull('ticket_refunded_at')->exists();
        if ($unsettled) {
            $out[] = 'Un de vos événements a des billets payés non encore reversés : annulez-le (remboursement) ou attendez son règlement.';
        }
        return $out;
    }

    public function erase(User $user): void
    {
        $files = [];      // fichiers du disque média
        $private = [];    // fichiers du disque privé (CV)

        $origines = [];
        DB::transaction(function () use ($user, &$files, &$private, &$origines) {
            $id = $user->id;

            // ── 1. Pages et groupes : transmission ou suppression ────────────────────────────
            foreach (DB::table('pages')->where('user_id', $id)->get() as $page) {
                $next = DB::table('page_admins')->where('page_id', $page->id)->where('user_id', '!=', $id)
                    ->orderByRaw("case role when 'admin' then 0 else 1 end")->orderBy('id')->first();
                if ($next) {
                    DB::table('pages')->where('id', $page->id)->update(['user_id' => $next->user_id]);
                    DB::table('page_admins')->where('id', $next->id)->update(['role' => 'admin']);
                } else {
                    array_push($files, ...$this->paths([$page->avatar, $page->cover_photo]));
                    DB::table('pages')->where('id', $page->id)->delete();
                }
            }
            foreach (DB::table('groups')->where('user_id', $id)->get() as $group) {
                $next = DB::table('group_members')->where('group_id', $group->id)->where('user_id', '!=', $id)
                    ->where('status', 'approved')
                    ->orderByRaw("case role when 'admin' then 0 when 'moderator' then 1 else 2 end")->orderBy('id')->first();
                if ($next) {
                    DB::table('groups')->where('id', $group->id)->update(['user_id' => $next->user_id]);
                    DB::table('group_members')->where('id', $next->id)->update(['role' => 'admin']);
                } else {
                    array_push($files, ...$this->paths([$group->avatar, $group->cover_photo]));
                    DB::table('groups')->where('id', $group->id)->delete();
                }
            }

            // ── 2. Contenus avec fichiers ────────────────────────────────────────────────────
            $postIds = DB::table('posts')->where('user_id', $id)->pluck('id');
            array_push($files, ...$this->paths(DB::table('post_media')->whereIn('post_id', $postIds)->get(['path', 'thumbnail'])->flatMap(fn ($m) => [$m->path, $m->thumbnail])->all()));
            $origines = DB::table('post_media')->whereIn('post_id', $postIds)->pluck('path_origine')->filter()->all();
            array_push($files, ...$this->paths(DB::table('reels')->where('user_id', $id)->get(['video_path', 'thumbnail'])->flatMap(fn ($m) => [$m->video_path, $m->thumbnail])->all()));
            array_push($files, ...$this->paths(DB::table('stories')->where('user_id', $id)->get(['media_path', 'thumbnail'])->flatMap(fn ($m) => [$m->media_path, $m->thumbnail])->all()));
            array_push($files, ...$this->paths(DB::table('comments')->where('user_id', $id)->pluck('attachment')->all()));
            // Stickers et GIF créés par le membre (les lignes partent avec le compte, les fichiers ici)
            array_push($files, ...array_filter($this->paths(DB::table('stickers')->where('owner_id', $id)->pluck('path')->all()), fn ($p) => ! str_starts_with($p, '/')));
            array_push($files, ...$this->paths(DB::table('lives')->where('user_id', $id)->pluck('thumbnail')->all()));
            array_push($files, ...$this->paths(DB::table('events')->where('user_id', $id)->pluck('cover_photo')->all()));
            array_push($files, ...$this->paths(DB::table('video_playlists')->where('user_id', $id)->pluck('cover')->all()));
            $listingIds = DB::table('marketplace_listings')->where('user_id', $id)->pluck('id');
            array_push($files, ...$this->paths(DB::table('marketplace_images')->whereIn('listing_id', $listingIds)->pluck('path')->all()));
            array_push($files, ...$this->paths([$user->avatar, $user->cover_photo]));
            $private = array_values(array_filter(DB::table('job_applications')->where('user_id', $id)->pluck('cv_path')->all()));

            // Messages envoyés : le contenu est effacé pour tous, la conversation des autres reste lisible.
            $msgFiles = DB::table('messages')->where('sender_id', $id)->pluck('attachment')->all();
            array_push($files, ...$this->paths($msgFiles));
            DB::table('messages')->where('sender_id', $id)->update([
                'is_deleted_for_all' => true, 'content' => null, 'attachment' => null, 'attachment_name' => null,
                'attachment_size' => null, 'gif_url' => null, 'sticker_url' => null,
            ]);

            // ── 3. Comptes de compteurs à corriger après suppression ─────────────────────────
            $touchedPosts = DB::table('comments')->where('user_id', $id)->pluck('post_id')
                ->merge(DB::table('reactions')->where('user_id', $id)->where('reactable_type', 'like', '%Post')->pluck('reactable_id'))
                ->unique()->values();
            $touchedPages = DB::table('page_followers')->where('user_id', $id)->pluck('page_id');
            $touchedGroups = DB::table('group_members')->where('user_id', $id)->pluck('group_id');

            // ── 4. Suppression des données personnelles (les FK en cascade font le reste) ────
            // Les abonnés/abonnements de ce compte disparaissent : on note qui doit être recompté
            $aRecompter = DB::table('follows')->where('follower_id', $id)->pluck('following_id')
                ->merge(DB::table('follows')->where('following_id', $id)->pluck('follower_id'))
                ->unique()->values()->all();

            DB::table('posts')->where('user_id', $id)->delete();          // médias, sondages, commentaires liés (cascade)
            foreach ([
                'comments' => 'user_id', 'reactions' => 'user_id', 'poll_votes' => 'user_id', 'hidden_posts' => 'user_id',
                'saved_posts' => 'user_id', 'saved_videos' => 'user_id', 'watch_histories' => 'user_id',
                'search_histories' => 'user_id', 'reels' => 'user_id', 'stories' => 'user_id', 'story_highlights' => 'user_id',
                'story_views' => 'user_id', 'story_replies' => 'user_id', 'friend_lists' => 'user_id',
                'friendships' => ['sender_id', 'receiver_id'], 'follows' => ['follower_id', 'following_id'],
                'user_blocks' => ['blocker_id', 'blocked_id'], 'muted_users' => ['user_id', 'muted_user_id'],
                'page_followers' => 'user_id', 'page_reviews' => 'user_id', 'page_subscriptions' => 'user_id',
                'page_admins' => 'user_id', 'group_members' => 'user_id', 'group_bans' => 'user_id',
                'event_guests' => 'user_id', 'event_co_organizers' => 'user_id', 'events' => 'user_id',
                'marketplace_saves' => 'user_id', 'marketplace_offers' => 'buyer_id', 'marketplace_listings' => 'user_id',
                'job_applications' => 'user_id', 'jobs_postings' => 'user_id',
                'lives' => 'user_id', 'live_viewers' => 'user_id', 'live_guests' => 'user_id', 'live_messages' => 'user_id',
                'call_participants' => 'user_id', 'message_reactions' => 'user_id', 'message_reads' => 'user_id',
                'message_deletions' => 'user_id', 'conversation_participants' => 'user_id', 'video_playlists' => 'user_id',
                'payment_methods' => 'user_id', 'social_accounts' => 'user_id', 'trusted_devices' => 'user_id',
                'announcement_dismissals' => 'user_id', 'birthday_wishes' => ['sender_id', 'recipient_id'],
                'user_work_education' => 'user_id', 'content_views' => 'user_id', 'ad_events' => 'user_id',
                'sessions' => 'user_id', 'distinctions' => 'user_id',
            ] as $table => $cols) {
                foreach ((array) $cols as $col) {
                    DB::table($table)->where($col, $id)->delete();
                }
            }
            // Compteurs d'abonnés des personnes concernées, remis d'aplomb
            app(\App\Services\FollowService::class)->recalculer($aRecompter);

            DB::table('notifications')->where('notifiable_type', User::class)->where('notifiable_id', $id)->delete();
            DB::table('personal_access_tokens')->where('tokenable_type', User::class)->where('tokenable_id', $id)->delete();
            DB::table('model_has_roles')->where('model_type', User::class)->where('model_id', $id)->delete();
            DB::table('model_has_permissions')->where('model_type', User::class)->where('model_id', $id)->delete();
            if ($user->email) {
                DB::table('password_reset_tokens')->where('email', $user->email)->delete();
            }
            // Journal d'activité conservé, sans adresse IP ni navigateur.
            DB::table('activity_logs')->where('user_id', $id)->update(['ip_address' => null, 'user_agent' => null, 'metadata' => null]);
            // Demandes de vérification : pièces d'identité (disque privé) effacées avec la demande.
            $vr = DB::table('verification_requests')->where('verifiable_type', User::class)->where('verifiable_id', $id);
            foreach ((clone $vr)->pluck('documents') as $json) {
                array_push($private, ...array_values(array_filter(Arr::flatten((array) json_decode((string) $json, true)), 'is_string')));
            }
            $vr->delete();

            // ── 5. Compteurs ─────────────────────────────────────────────────────────────────
            foreach ($touchedPosts->chunk(500) as $chunk) {
                DB::table('posts')->whereIn('id', $chunk)->update([
                    'comments_count'  => DB::raw('(select count(*) from comments c where c.post_id = posts.id and c.deleted_at is null)'),
                    'reactions_count' => DB::raw("(select count(*) from reactions r where r.reactable_id = posts.id and r.reactable_type like '%Post')"),
                ]);
            }
            if ($touchedPages->isNotEmpty()) {
                DB::table('pages')->whereIn('id', $touchedPages)->update(['followers_count' => DB::raw('(select count(*) from page_followers f where f.page_id = pages.id)')]);
            }
            if ($touchedGroups->isNotEmpty()) {
                DB::table('groups')->whereIn('id', $touchedGroups)->update(['members_count' => DB::raw("(select count(*) from group_members m where m.group_id = groups.id and m.status = 'approved')")]);
            }

            // ── 6. Anonymisation du compte (conservé pour les écritures comptables) ──────────
            $user->forceFill([
                'first_name' => 'Compte', 'last_name' => 'supprimé',
                'username' => 'supprime_'.$id.'_'.Str::lower(Str::random(6)),
                'email' => null, 'phone' => null, 'email_verified_at' => null, 'phone_verified_at' => null,
                'password' => null, 'avatar' => null, 'cover_photo' => null, 'bio' => null, 'gender' => null,
                'birth_date' => null, 'relationship_status' => null, 'website' => null, 'current_city' => null,
                'hometown' => null, 'is_verified' => false, 'is_active' => false,
                'two_factor_secret' => null, 'two_factor_recovery_codes' => null, 'two_factor_confirmed_at' => null,
                'two_factor_last_step' => null, 'remember_token' => null, 'notification_preferences' => null,
            ])->save();
            // Il ne reste que de la dotation de bienvenue (sinon la suppression est refusée plus haut)
            app(Dotation::class)->reprendre($user);
            DB::table('wallets')->where('user_id', $id)->update(['pin_hash' => null]);
            $user->delete(); // suppression logique : horodatage deleted_at
        });

        // Fichiers : hors transaction, et une erreur de stockage n'annule jamais l'effacement en base.
        \App\Support\Origines::effacer($origines);
        foreach (array_unique($files) as $path) {
            try { Storage::disk(media_disk())->delete($path); } catch (\Throwable $e) { Log::warning('Suppression de fichier échouée', ['path' => $path, 'error' => $e->getMessage()]); }
        }
        foreach (array_unique($private) as $path) {
            try { Storage::disk(private_disk())->delete($path); } catch (\Throwable $e) { Log::warning('Suppression de fichier privé échouée', ['path' => $path, 'error' => $e->getMessage()]); }
        }
    }

    /** Chemins de fichiers du disque média (les URL complètes externes sont ignorées). */
    private function paths(array $values): array
    {
        return array_values(array_filter($values, fn ($v) => is_string($v) && $v !== '' && ! preg_match('#^(https?:)?//#i', $v)));
    }
}
