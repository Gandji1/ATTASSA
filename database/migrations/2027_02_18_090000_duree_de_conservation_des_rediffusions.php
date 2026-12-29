<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * La conservation des enregistrements passe à 7 jours pour les nouveaux lives. Ceux qui existaient déjà gardent les
     * 30 jours annoncés à leur hôte : rien n'est effacé par surprise. (null = durée réglée dans config/live.php)
     *
     * Colonne abandonnée le jour même : le propriétaire a demandé 7 jours pour tous les lives, anciens compris. Elle n'est
     * plus lue (elle reste en base, les migrations ne retirent rien).
     */
    public function up(): void
    {
        if (! Schema::hasTable('lives') || Schema::hasColumn('lives', 'replay_keep_days')) return;
        Schema::table('lives', fn (Blueprint $table) => $table->unsignedSmallInteger('replay_keep_days')->nullable());
        if (Schema::hasColumn('lives', 'replay_status')) {
            DB::table('lives')->where('status', 'ended')->whereIn('replay_status', ['recording', 'processing', 'ready'])->update(['replay_keep_days' => 30]);
        }
    }

    public function down(): void {}
};
