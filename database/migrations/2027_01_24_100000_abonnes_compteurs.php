<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Les abonnés deviennent le mécanisme unique : on compte les abonnés et les abonnements de chaque
 * personne, et l'amitié n'est plus qu'un abonnement réciproque.
 *
 * Reprise de l'existant, sans rien perdre :
 *   - chaque amitié acceptée devient un abonnement dans les deux sens (les deux restent amis) ;
 *   - chaque demande d'ami en attente devient un abonnement simple de celui qui l'a envoyée
 *     (si l'autre s'abonne en retour, ils deviennent amis tout seuls) ;
 *   - les demandes en attente ou refusées disparaissent : il n'y a plus de demandes.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('users', 'followers_count')) {
            Schema::table('users', function (Blueprint $table) {
                $table->unsignedBigInteger('followers_count')->default(0)->after('is_active');
                $table->unsignedBigInteger('following_count')->default(0)->after('followers_count');
                $table->index('followers_count');
            });
        }

        // 1. Amitiés acceptées -> abonnements mutuels ; demandes en attente -> abonnement simple
        $paires = [];
        DB::table('friendships')->whereIn('status', ['accepted', 'pending'])
            ->orderBy('id')->select('sender_id', 'receiver_id', 'status')
            ->chunk(500, function ($lignes) use (&$paires) {
                foreach ($lignes as $f) {
                    $paires[] = [$f->sender_id, $f->receiver_id];
                    if ($f->status === 'accepted') {
                        $paires[] = [$f->receiver_id, $f->sender_id];
                    }
                }
            });

        $maintenant = now();
        foreach (array_chunk($paires, 500) as $lot) {
            DB::table('follows')->insertOrIgnore(array_map(fn ($p) => [
                'follower_id' => $p[0], 'following_id' => $p[1],
                'created_at' => $maintenant, 'updated_at' => $maintenant,
            ], $lot));
        }

        // 2. Plus de demandes : seules les amitiés réellement nouées restent
        DB::table('friendships')->where('status', '!=', 'accepted')->delete();

        // 3. Compteurs
        $this->recalculer();
    }

    /** Recalcule les deux compteurs pour tout le monde, par lots. */
    private function recalculer(): void
    {
        $abonnes      = DB::table('follows')->select('following_id', DB::raw('count(*) as n'))->groupBy('following_id')->pluck('n', 'following_id');
        $abonnements  = DB::table('follows')->select('follower_id', DB::raw('count(*) as n'))->groupBy('follower_id')->pluck('n', 'follower_id');

        DB::table('users')->update(['followers_count' => 0, 'following_count' => 0]);
        foreach ($abonnes as $id => $n) {
            DB::table('users')->where('id', $id)->update(['followers_count' => $n]);
        }
        foreach ($abonnements as $id => $n) {
            DB::table('users')->where('id', $id)->update(['following_count' => $n]);
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('users', 'followers_count')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropIndex(['followers_count']);
                $table->dropColumn(['followers_count', 'following_count']);
            });
        }
    }
};
