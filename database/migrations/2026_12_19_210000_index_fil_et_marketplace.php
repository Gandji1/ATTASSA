<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Le fil lit « publications publiques récentes ou remarquées » et le Marketplace trie par fraîcheur : index dédiés. */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('posts', function (Blueprint $t) {
            if (! Schema::hasIndex('posts', 'posts_fil_decouverte_idx')) $t->index(['privacy', 'created_at'], 'posts_fil_decouverte_idx');
            if (! Schema::hasIndex('posts', 'posts_hot_score_idx')) $t->index('hot_score', 'posts_hot_score_idx');
        });
        Schema::table('marketplace_listings', function (Blueprint $t) {
            if (! Schema::hasIndex('marketplace_listings', 'market_statut_cree_idx')) $t->index(['status', 'created_at'], 'market_statut_cree_idx');
        });
    }

    public function down(): void
    {
        Schema::table('posts', function (Blueprint $t) { $t->dropIndex('posts_fil_decouverte_idx'); $t->dropIndex('posts_hot_score_idx'); });
        Schema::table('marketplace_listings', fn (Blueprint $t) => $t->dropIndex('market_statut_cree_idx'));
    }
};
