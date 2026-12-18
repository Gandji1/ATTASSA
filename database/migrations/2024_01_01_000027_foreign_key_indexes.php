<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * PostgreSQL n'indexe pas automatiquement les clés étrangères (MySQL le fait).
 * Sans index, chaque suppression ou filtre par ces colonnes parcourt toute la table :
 * profil d'un membre, ses pages/groupes/lives, ses retraits, la suppression d'un compte, etc.
 * Migration idempotente : une colonne déjà indexée en tête est ignorée.
 */
return new class extends Migration
{
    private array $columns = [
        ['ad_accounts', 'user_id'],
        ['ad_campaigns', 'ad_account_id'],
        ['ad_events', 'user_id'],
        ['ad_pixels', 'ad_account_id'],
        ['ad_sets', 'campaign_id'],
        ['ads', 'ad_set_id'],
        ['announcement_dismissals', 'announcement_id'],
        ['appeals', 'report_id'],
        ['appeals', 'reviewed_by'],
        ['call_participants', 'user_id'],
        ['calls', 'conversation_id'],
        ['calls', 'initiator_id'],
        ['comments', 'parent_id'],
        ['content_views', 'user_id'],
        ['conversations', 'created_by'],
        ['event_co_organizers', 'user_id'],
        ['event_guests', 'invited_by'],
        ['friend_list_members', 'user_id'],
        ['group_announcements', 'pinned_by'],
        ['group_announcements', 'post_id'],
        ['group_bans', 'banned_by'],
        ['group_bans', 'user_id'],
        ['group_members', 'invited_by'],
        ['group_sections', 'group_id'],
        ['groups', 'linked_page_id'],
        ['groups', 'user_id'],
        ['hidden_posts', 'post_id'],
        ['job_applications', 'user_id'],
        ['live_badges', 'receiver_id'],
        ['live_badges', 'sender_id'],
        ['live_guests', 'user_id'],
        ['live_messages', 'user_id'],
        ['live_viewers', 'user_id'],
        ['lives', 'user_id'],
        ['marketplace_images', 'listing_id'],
        ['marketplace_listings', 'sold_to_id'],
        ['marketplace_offers', 'conversation_id'],
        ['marketplace_saves', 'listing_id'],
        ['message_deletions', 'user_id'],
        ['message_reactions', 'user_id'],
        ['messages', 'forwarded_from_id'],
        ['messages', 'reply_to_id'],
        ['muted_users', 'muted_user_id'],
        ['page_admins', 'user_id'],
        ['page_followers', 'user_id'],
        ['page_reviews', 'user_id'],
        ['page_subscriptions', 'user_id'],
        ['pages', 'inbox_conversation_id'],
        ['pages', 'user_id'],
        ['payment_methods', 'user_id'],
        ['pinned_messages', 'message_id'],
        ['pinned_messages', 'pinned_by'],
        ['playlist_videos', 'post_id'],
        ['poll_options', 'poll_id'],
        ['poll_votes', 'user_id'],
        ['polls', 'post_id'],
        ['post_audiences', 'friend_list_id'],
        ['post_boosts', 'campaign_id'],
        ['post_boosts', 'post_id'],
        ['post_boosts', 'user_id'],
        ['posts', 'group_section_id'],
        ['posts', 'shared_post_id'],
        ['reels', 'post_id'],
        ['reports', 'reporter_id'],
        ['reports', 'reviewed_by'],
        ['saved_posts', 'post_id'],
        ['saved_videos', 'post_id'],
        ['sessions', 'user_id'],
        ['social_accounts', 'user_id'],
        ['stars', 'sender_id'],
        ['story_highlight_items', 'story_id'],
        ['story_highlights', 'user_id'],
        ['story_replies', 'message_id'],
        ['story_replies', 'story_id'],
        ['story_replies', 'user_id'],
        ['story_views', 'user_id'],
        ['system_announcements', 'created_by'],
        ['tips', 'receiver_id'],
        ['tips', 'sender_id'],
        ['trusted_devices', 'user_id'],
        ['user_blocks', 'blocked_id'],
        ['user_restrictions', 'restricted_id'],
        ['user_warnings', 'issued_by'],
        ['user_warnings', 'report_id'],
        ['user_warnings', 'user_id'],
        ['verification_requests', 'reviewed_by'],
        ['video_playlists', 'page_id'],
        ['watch_histories', 'post_id'],
        ['withdrawal_requests', 'payment_method_id'],
        ['withdrawal_requests', 'reviewed_by'],
        ['withdrawal_requests', 'user_id'],
    ];

    private function name(string $table, string $column): string
    {
        return "{$table}_{$column}_idx";
    }

    public function up(): void
    {
        foreach ($this->columns as [$table, $column]) {
            if (! Schema::hasTable($table) || ! Schema::hasColumn($table, $column)) {
                continue;
            }
            if ($this->alreadyIndexed($table, $column)) {
                continue;
            }
            Schema::table($table, fn (Blueprint $t) => $t->index($column, $this->name($table, $column)));
        }
    }

    public function down(): void
    {
        foreach ($this->columns as [$table, $column]) {
            if (Schema::hasTable($table) && Schema::hasIndex($table, $this->name($table, $column))) {
                Schema::table($table, fn (Blueprint $t) => $t->dropIndex($this->name($table, $column)));
            }
        }
    }

    /** Vrai si un index existant commence déjà par cette colonne. */
    private function alreadyIndexed(string $table, string $column): bool
    {
        foreach (Schema::getIndexes($table) as $index) {
            if (($index['columns'][0] ?? null) === $column) {
                return true;
            }
        }
        return false;
    }
};
