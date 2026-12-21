<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // Vues des visiteurs sans compte : comptées à part pour ne jamais entrer dans le calcul des gains des créateurs
        Schema::table('posts', function (Blueprint $t) {
            $t->unsignedBigInteger('guest_views_count')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('posts', function (Blueprint $t) { $t->dropColumn('guest_views_count'); });
    }
};
