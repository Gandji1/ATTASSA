<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Messages de la plateforme : bienvenue aux nouveaux inscrits, « meilleur membre de la semaine » choisi par le système,
 * et message d'un administrateur à tous les membres. Additive : deux tables et des réglages, sans rien modifier de l'existant.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('distinctions')) {
            Schema::create('distinctions', function (Blueprint $table) {
                $table->id();
                $table->date('published_on')->unique();           // une seule distinction par parution
                $table->foreignId('user_id')->constrained()->cascadeOnDelete();
                $table->unsignedBigInteger('views')->default(0);
                $table->unsignedBigInteger('seconds')->default(0);
                $table->decimal('revenue', 12, 2)->default(0);    // sert au score, jamais affiché aux membres
                $table->decimal('score', 5, 2)->default(0);
                $table->timestamp('visible_from')->nullable();
                $table->timestamp('visible_until')->nullable()->index();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('diffusions')) {
            Schema::create('diffusions', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('sender_id');           // compte au nom duquel le message part
                $table->unsignedBigInteger('author_id')->nullable(); // administrateur qui l'a écrit
                $table->text('content');
                $table->string('country', 2)->nullable();
                $table->boolean('greet')->default(true);
                $table->unsignedInteger('total')->default(0);
                $table->unsignedInteger('sent')->default(0);
                $table->unsignedBigInteger('last_user_id')->default(0);
                $table->timestamp('finished_at')->nullable();
                $table->timestamps();
            });
        }

        $now = now();
        foreach ([
            ['welcome_message_enabled', '1', 'boolean', 'Message de bienvenue'],
            ['welcome_message', '', 'text', 'Texte du message de bienvenue'],
            ['best_member_enabled', '1', 'boolean', 'Meilleur membre de la semaine'],
            ['best_member_day', '3', 'integer', 'Jour de parution (1 = lundi)'],
            ['best_member_hour', '18', 'integer', 'Heure de parution'],
            ['best_member_duration', '6', 'integer', 'Durée d\'affichage (heures)'],
        ] as [$key, $value, $type, $label]) {
            DB::table('settings')->insertOrIgnore([
                'key' => $key, 'value' => $value, 'type' => $type, 'group' => 'automatique', 'label' => $label,
                'created_at' => $now, 'updated_at' => $now,
            ]);
        }
    }

    public function down(): void {}
};
