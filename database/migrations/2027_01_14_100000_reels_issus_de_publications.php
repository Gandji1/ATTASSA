<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Duo, collage et « utiliser ce son » sur n'importe quelle vidéo de la plateforme : une vidéo d'une publication ordinaire reçoit,
 * à la première création faite à partir d'elle, une fiche « reel » (from_post = vrai) qui sert d'original. Cette fiche n'apparaît pas dans le fil des reels.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reels', function (Blueprint $table) {
            if (! Schema::hasColumn('reels', 'from_post')) {
                $table->boolean('from_post')->default(false);
                $table->index('from_post');
            }
        });
    }

    public function down(): void
    {
        // Volontairement vide : supprimer la colonne ferait réapparaître ces vidéos dans le fil des reels.
    }
};
