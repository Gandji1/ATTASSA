<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Consentement aux cookies / à la publicité personnalisée.
 *  - users.ad_personalization : choix du membre (null = jamais répondu → traité comme un refus) ;
 *  - cookie_consents : journal des choix, qui sert de preuve du consentement (date, version du texte, choix).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('users', 'ad_personalization')) {
            Schema::table('users', fn (Blueprint $t) => $t->boolean('ad_personalization')->nullable());
        }
        if (! Schema::hasTable('cookie_consents')) {
            Schema::create('cookie_consents', function (Blueprint $t) {
                $t->id();
                $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
                $t->string('visitor_id', 64)->index();
                $t->string('policy_version', 20);
                $t->boolean('ads')->default(false);
                $t->string('ip_hash', 64)->nullable();
                $t->string('user_agent', 255)->nullable();
                $t->timestamp('created_at')->useCurrent();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('cookie_consents');
        if (Schema::hasColumn('users', 'ad_personalization')) {
            Schema::table('users', fn (Blueprint $t) => $t->dropColumn('ad_personalization'));
        }
    }
};
