<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Boost flexible : durée en minutes (dès 30 min) et budget minimum abaissé à 25 XOF.
 * Les boosts existants gardent leur durée (jours × 1 440 min). Un ancien minimum de 200 XOF enregistré par l'administration
 * est ramené à 25 XOF (il peut toujours le modifier ensuite dans Finances).
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('post_boosts', fn (Blueprint $t) => $t->unsignedInteger('duration_minutes')->nullable());
        DB::table('post_boosts')->whereNull('duration_minutes')->update(['duration_minutes' => DB::raw('duration_days * 1440')]);

        $row = DB::table('settings')->where('key', 'finance.rates')->first();
        if ($row) {
            $v = json_decode((string) $row->value, true);
            if (is_array($v) && isset($v['boost_min']) && (int) $v['boost_min'] >= 200) {
                $v['boost_min'] = 25;
                DB::table('settings')->where('key', 'finance.rates')->update(['value' => json_encode($v)]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('post_boosts', fn (Blueprint $t) => $t->dropColumn('duration_minutes'));
    }
};
