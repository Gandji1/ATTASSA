<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/** La taille maximale d'une vidéo passe de 300 à 1000 Mo (elle est recodée ensuite). Un réglage choisi par l'administrateur est respecté. */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('settings')->where('key', 'max_video_size_mb')->where('value', '300')->update(['value' => '1000']);
        try { Cache::forget('setting_max_video_size_mb'); } catch (\Throwable $e) { report($e); }
    }

    public function down(): void {}
};
