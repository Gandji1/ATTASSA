<?php

use App\Support\Pays;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Pays des membres (choisi à l'inscription). Pour les comptes existants, il est déduit de l'indicatif du numéro. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('users', 'country')) {
            Schema::table('users', fn (Blueprint $t) => $t->string('country', 2)->nullable()->index());
        }
        DB::table('users')->select('id', 'phone')->whereNull('country')->whereNotNull('phone')->chunkById(500, function ($membres) {
            foreach ($membres as $m) {
                if ($pays = Pays::depuisTelephone($m->phone)) DB::table('users')->where('id', $m->id)->update(['country' => $pays]);
            }
        });
    }

    public function down(): void {}
};
