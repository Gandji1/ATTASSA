<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Une vidéo faite à partir d'une vidéo elle-même dérivée compte pour la vidéo principale : « root_reel_id » la désigne.
 * Additive : les anciennes lignes sont complétées en remontant la chaîne des originaux.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('reels', 'root_reel_id')) {
            Schema::table('reels', fn (Blueprint $t) => $t->unsignedBigInteger('root_reel_id')->nullable()->index());
        }
        $parents = DB::table('reels')->whereNotNull('original_reel_id')->orderBy('id')->pluck('original_reel_id', 'id');
        foreach ($parents as $id => $parent) {
            $vus = [$id => true];
            while (isset($parents[$parent]) && ! isset($vus[$parent])) { $vus[$parent] = true; $parent = $parents[$parent]; }
            DB::table('reels')->where('id', $id)->update(['root_reel_id' => $parent]);
        }
    }

    public function down(): void {}
};
