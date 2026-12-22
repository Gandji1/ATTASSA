<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Duo, collage (stitch) et « utiliser ce son », façon TikTok.
 *  - sounds : la piste audio d'un reel, réutilisable par d'autres membres (les utilisations se comptent sur les reels : remix_type = sound) ;
 *  - reel_drafts : un montage en cours (assemblage ffmpeg en tâche de fond) ; le reel n'existe qu'une fois le montage prêt ;
 *  - reels : type de dérivé (duet|stitch|sound), son joué, réglages de l'auteur (duo / collage / son séparés).
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::create('sounds', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();                       // auteur du son d'origine
            $t->foreignId('source_reel_id')->nullable()->constrained('reels')->nullOnDelete();
            $t->string('title');
            $t->string('artist')->nullable();
            $t->string('audio_path');
            $t->unsignedInteger('duration')->default(0);
            $t->timestamps();
        });

        Schema::table('reels', function (Blueprint $t) {
            $t->string('remix_type', 12)->nullable();                                          // duet | stitch | sound | null (reel ordinaire ou ancien remix)
            $t->foreignId('sound_id')->nullable()->constrained('sounds')->nullOnDelete();
            $t->boolean('allow_duet')->default(true);
            $t->boolean('allow_stitch')->default(true);
            $t->boolean('allow_sound')->default(true);
            $t->index(['original_reel_id', 'remix_type']);
            $t->index('sound_id');
        });

        Schema::create('reel_drafts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('mode', 12)->default('normal');                                         // normal | duet | stitch | sound
            $t->foreignId('original_reel_id')->nullable()->constrained('reels')->nullOnDelete();
            $t->foreignId('sound_id')->nullable()->constrained('sounds')->nullOnDelete();
            $t->string('clip_path');
            $t->json('params');                                                                 // montage + réglages de publication
            $t->string('status', 12)->default('processing');                                   // processing | done | failed
            $t->string('error')->nullable();
            $t->foreignId('reel_id')->nullable()->constrained('reels')->nullOnDelete();
            $t->timestamps();
            $t->index(['user_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reel_drafts');
        Schema::table('reels', function (Blueprint $t) {
            $t->dropForeign(['sound_id']);
            $t->dropIndex(['original_reel_id', 'remix_type']);
            $t->dropIndex(['sound_id']);
            $t->dropColumn(['remix_type', 'sound_id', 'allow_duet', 'allow_stitch', 'allow_sound']);
        });
        Schema::dropIfExists('sounds');
    }
};
