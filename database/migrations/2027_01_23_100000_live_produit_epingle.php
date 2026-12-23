<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Boutique en direct : l'hôte épingle un de ses articles du Marketplace pendant son live. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('lives', function (Blueprint $table) {
            $table->foreignId('pinned_listing_id')->nullable()->constrained('marketplace_listings')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('lives', function (Blueprint $table) {
            $table->dropConstrainedForeignId('pinned_listing_id');
        });
    }
};
