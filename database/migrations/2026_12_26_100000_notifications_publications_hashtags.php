<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Hashtags suivis (le membre est prévenu des nouvelles publications qui les utilisent). */
return new class extends Migration {
    public function up(): void
    {
        Schema::create('hashtag_follows', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignId('hashtag_id')->constrained()->cascadeOnDelete();
            $t->timestamps();
            $t->unique(['user_id', 'hashtag_id']);
            $t->index('hashtag_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hashtag_follows');
    }
};
