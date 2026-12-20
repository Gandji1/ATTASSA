<?php

use App\Support\MentionGroups;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Mentions de groupe (@amis, @abonnes, @public…) : une publication « mentionnant tout le monde » est mise à la une
 * pendant quelques heures (colonne featured_until). Les pseudos réservés par ces mots sont libérés.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('posts', function (Blueprint $table) {
            $table->timestamp('featured_until')->nullable()->index();
        });

        // Un membre qui s'appelait déjà « public » ou « amis » garde son compte, sous un pseudo différent.
        foreach (DB::table('users')->whereIn('username', MentionGroups::RESERVED)->get(['id', 'username']) as $u) {
            $nouveau = $u->username.'.membre';
            $i = 1;
            while (DB::table('users')->where('username', $nouveau)->exists()) {
                $nouveau = $u->username.'.membre'.$i++;
            }
            DB::table('users')->where('id', $u->id)->update(['username' => $nouveau]);
        }
    }

    public function down(): void
    {
        Schema::table('posts', function (Blueprint $table) {
            $table->dropColumn('featured_until');
        });
    }
};
