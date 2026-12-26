<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Messagerie : accusés de distribution, messages importants, sondages, modification, réglages par membre.
 * Tout s'ajoute à côté de l'existant ; rien n'est modifié ni retiré.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->colonnes('messages', [
            'meta'      => fn (Blueprint $t) => $t->json('meta')->nullable(),
            'edited_at' => fn (Blueprint $t) => $t->timestamp('edited_at')->nullable(),
            'client_id' => fn (Blueprint $t) => $t->string('client_id', 64)->nullable()->index(),
        ]);
        $this->colonnes('conversations', [
            'ephemeral_seconds' => fn (Blueprint $t) => $t->unsignedInteger('ephemeral_seconds')->nullable(),
            'admins_only'       => fn (Blueprint $t) => $t->boolean('admins_only')->default(false),
        ]);
        $this->colonnes('conversation_participants', [
            'delivered_upto' => fn (Blueprint $t) => $t->unsignedBigInteger('delivered_upto')->default(0),
            'cleared_upto'   => fn (Blueprint $t) => $t->unsignedBigInteger('cleared_upto')->default(0),
            'hidden_at'      => fn (Blueprint $t) => $t->timestamp('hidden_at')->nullable(),
            'pinned_at'      => fn (Blueprint $t) => $t->timestamp('pinned_at')->nullable(),
            'muted_until'    => fn (Blueprint $t) => $t->timestamp('muted_until')->nullable(),
            'is_favorite'    => fn (Blueprint $t) => $t->boolean('is_favorite')->default(false),
            'marked_unread'  => fn (Blueprint $t) => $t->boolean('marked_unread')->default(false),
        ]);

        if (! Schema::hasTable('message_deliveries')) {
            Schema::create('message_deliveries', function (Blueprint $t) {
                $t->id();
                $t->foreignId('message_id')->constrained()->cascadeOnDelete();
                $t->foreignId('user_id')->constrained()->cascadeOnDelete();
                $t->timestamp('delivered_at')->nullable();
                $t->timestamp('played_at')->nullable();   // message vocal écouté
                $t->timestamp('opened_at')->nullable();   // photo ou vidéo à vue unique ouverte
                $t->unique(['message_id', 'user_id']);
                $t->index('user_id');
            });
        }
        if (! Schema::hasTable('message_stars')) {
            Schema::create('message_stars', function (Blueprint $t) {
                $t->id();
                $t->foreignId('message_id')->constrained()->cascadeOnDelete();
                $t->foreignId('user_id')->constrained()->cascadeOnDelete();
                $t->timestamps();
                $t->unique(['message_id', 'user_id']);
                $t->index('user_id');
            });
        }
        if (! Schema::hasTable('message_poll_votes')) {
            Schema::create('message_poll_votes', function (Blueprint $t) {
                $t->id();
                $t->foreignId('message_id')->constrained()->cascadeOnDelete();
                $t->foreignId('user_id')->constrained()->cascadeOnDelete();
                $t->unsignedTinyInteger('option');
                $t->timestamps();
                $t->unique(['message_id', 'user_id', 'option']);
            });
        }
    }

    public function down(): void {}

    private function colonnes(string $table, array $colonnes): void
    {
        foreach ($colonnes as $nom => $ajouter) {
            if (! Schema::hasColumn($table, $nom)) Schema::table($table, $ajouter);
        }
    }
};
