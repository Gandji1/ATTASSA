<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Les annonces Marketplace acceptent désormais une vidéo courte en plus des photos.
 * La table des médias d'une annonce doit donc distinguer image et vidéo, porter une
 * image d'aperçu et la durée retenue.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('marketplace_images', function (Blueprint $table) {
            $table->string('type', 10)->default('image')->after('listing_id');
            $table->string('thumbnail')->nullable()->after('path');
            $table->unsignedSmallInteger('duration')->nullable()->after('thumbnail');
        });
    }

    public function down(): void
    {
        Schema::table('marketplace_images', function (Blueprint $table) {
            $table->dropColumn(['type', 'thumbnail', 'duration']);
        });
    }
};
