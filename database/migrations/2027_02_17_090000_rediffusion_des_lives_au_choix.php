<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Un live n'est plus rediffusé de lui-même : l'enregistrement reste à son hôte tant qu'il n'a pas choisi de le publier.
     * Les rediffusions déjà en ligne avant ce changement restent publiées (leur hôte peut les retirer).
     */
    public function up(): void
    {
        if (! Schema::hasTable('lives') || Schema::hasColumn('lives', 'replay_public')) return;
        Schema::table('lives', fn (Blueprint $table) => $table->boolean('replay_public')->default(false));
        if (Schema::hasColumn('lives', 'replay_status')) {
            DB::table('lives')->where('status', 'ended')->whereIn('replay_status', ['recording', 'processing', 'ready'])->update(['replay_public' => true]);
        }
    }

    public function down(): void {}
};
