<?php

namespace Tests\Feature;

use App\Models\Comment;
use App\Models\Friendship;
use App\Models\Post;
use App\Models\Reaction;
use App\Models\User;
use App\Services\Ranking\CommentHeat;
use App\Services\Ranking\EngagementRanker;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/** Classement du fil : les publications aimées/commentées/qui étonnent remontent ; les commentaires vifs sont mis en avant. */
class ClassementFilTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void { parent::setUp(); $this->seed(RolesSeeder::class); Cache::flush(); }

    private function membre(): User { $u = User::factory()->create(); $u->assignRole('user'); return $u; }

    private function publier(User $u, array $a = []): Post
    {
        return Post::create(array_merge(['user_id' => $u->id, 'content' => 'Publication '.uniqid(), 'type' => 'text', 'privacy' => 'public'], $a));
    }

    private function aimer(Post $p, int $n, string $type = 'like'): void
    {
        for ($i = 0; $i < $n; $i++) Reaction::create(['user_id' => $this->membre()->id, 'reactable_type' => Post::class, 'reactable_id' => $p->id, 'type' => $type]);
    }

    private function ids($user): array
    {
        return collect($this->actingAs($user)->getJson('/feed/more?page=1')->assertOk()->json('data'))->pluck('id')->filter(fn ($i) => $i !== 'ad')->values()->all();
    }

    public function test_une_publication_sans_aucune_reaction_nest_ni_controversee_ni_surprenante(): void
    {
        // Régression : « LEAST(1.0, NULL) » vaut 1.0 sous PostgreSQL. Une publication
        // que personne n'avait touchée recevait donc controverse = 1 et surprise = 1,
        // soit le maximum, ce qui gonflait son score de 2,3×. Sous MySQL, la même
        // expression valait NULL et l'écriture échouait.
        $post = $this->publier($this->membre());

        app(\App\Services\Ranking\EngagementRanker::class)->refresh([$post->id]);

        $post->refresh();
        $this->assertEquals(0.0, (float) $post->controversy, 'Sans réaction, la controverse doit être nulle.');
        $this->assertEquals(0.0, (float) $post->surprise, 'Sans réaction, la surprise doit être nulle.');
        $this->assertNotNull($post->hot_score);
    }

    public function test_une_publication_tres_aimee_passe_devant_une_plus_recente_sans_reaction(): void
    {
        $moi = $this->membre(); $ami = $this->membre();
        Friendship::create(['sender_id' => $moi->id, 'receiver_id' => $ami->id, 'status' => 'accepted']);
        $populaire = $this->publier($ami, ['published_at' => now()->subHours(5)]);
        $recent = $this->publier($ami, ['published_at' => now()->subMinutes(10)]);
        $this->aimer($populaire, 30);
        app(EngagementRanker::class)->refresh([$populaire->id, $recent->id]);

        $this->assertSame([$populaire->id, $recent->id], $this->ids($moi));
    }

    public function test_tendances_et_nouveautes_s_entrelacent_et_le_deja_vu_recule(): void
    {
        $moi = $this->membre(); $ami = $this->membre();
        Friendship::create(['sender_id' => $moi->id, 'receiver_id' => $ami->id, 'status' => 'accepted']);
        // Très aimée il y a cinq jours, d'un ami : elle repasse devant trois publications neuves sans réaction
        $virale = $this->publier($ami, ['published_at' => now()->subDays(5)]);
        $neuves = collect([3, 2, 1])->map(fn ($h) => $this->publier($ami, ['published_at' => now()->subHours($h)])->id);
        // Et la virale d'un inconnu, plus vieille que la fenêtre ordinaire de découverte, reste proposée
        $inconnue = $this->publier($this->membre(), ['created_at' => now()->subDays(10), 'published_at' => now()->subDays(10)]);
        $this->aimer($virale, 12, 'love'); $this->aimer($inconnue, 6, 'haha');
        app(EngagementRanker::class)->refresh([$virale->id, $inconnue->id, ...$neuves]);

        $this->assertSame([$virale->id, $neuves[2], $inconnue->id, $neuves[1], $neuves[0]], $this->ids($moi));

        // Vue il y a plus de dix minutes : à la visite suivante elle cède la première place
        \Illuminate\Support\Facades\DB::table('content_views')->delete();
        \Illuminate\Support\Facades\DB::table('content_views')->insert(['viewable_type' => Post::class, 'viewable_id' => $virale->id, 'user_id' => $moi->id,
            'view_date' => now()->toDateString(), 'created_at' => now()->subHour()]);
        $ids = $this->ids($moi);
        $this->assertSame($inconnue->id, $ids[0]);
        $this->assertContains($virale->id, $ids, 'Elle recule mais ne disparaît pas');
    }

    public function test_rires_en_commentaire_comptent_et_les_gestes_de_l_auteur_non(): void
    {
        $auteur = $this->membre();
        $drole = $this->publier($auteur); $plate = $this->publier($auteur); $seule = $this->publier($auteur);
        foreach (['MDR 😂', 'Trop drôle', 'Incroyable'] as $t) $drole->allComments()->create(['user_id' => $this->membre()->id, 'content' => $t]);
        foreach (['Bonjour', 'Merci', 'Bien'] as $t) $plate->allComments()->create(['user_id' => $this->membre()->id, 'content' => $t]);
        Reaction::create(['user_id' => $auteur->id, 'reactable_type' => Post::class, 'reactable_id' => $seule->id, 'type' => 'love']);
        foreach (range(1, 5) as $i) $seule->allComments()->create(['user_id' => $auteur->id, 'content' => 'haha '.$i]);
        app(EngagementRanker::class)->refresh([$drole->id, $plate->id, $seule->id]);

        $this->assertGreaterThan($plate->fresh()->hot_score, $drole->fresh()->hot_score);
        $this->assertEquals(0.0, (float) $seule->fresh()->hot_score);
    }

    public function test_sans_interaction_le_fil_reste_du_plus_recent_au_plus_ancien(): void
    {
        $moi = $this->membre(); $ami = $this->membre();
        Friendship::create(['sender_id' => $moi->id, 'receiver_id' => $ami->id, 'status' => 'accepted']);
        $vieux = $this->publier($ami, ['published_at' => now()->subHours(8)]);
        $neuf = $this->publier($ami, ['published_at' => now()->subHour()]);
        $this->assertSame([$neuf->id, $vieux->id], $this->ids($moi));
    }

    public function test_ma_publication_toute_fraiche_est_en_tete(): void
    {
        $moi = $this->membre(); $ami = $this->membre();
        Friendship::create(['sender_id' => $moi->id, 'receiver_id' => $ami->id, 'status' => 'accepted']);
        $ami1 = $this->publier($ami, ['published_at' => now()->subMinutes(30)]);
        $this->aimer($ami1, 5); app(EngagementRanker::class)->refresh([$ami1->id]);
        $mienne = $this->publier($moi, ['published_at' => now()]);
        $this->assertSame($mienne->id, $this->ids($moi)[0]);
    }

    public function test_une_publication_publique_populaire_d_un_inconnu_est_proposee_mais_pas_une_publication_ordinaire_ou_privee(): void
    {
        $moi = $this->membre(); $inconnu = $this->membre();
        $ancien = ['created_at' => now()->subDays(2), 'published_at' => now()->subDays(2)];   // hors de la fenêtre d'exposition des publications neuves
        $buzz = $this->publier($inconnu, $ancien); $calme = $this->publier($inconnu, $ancien); $prive = $this->publier($inconnu, $ancien + ['privacy' => 'friends']);
        $this->aimer($buzz, 20); $this->aimer($prive, 20);
        app(EngagementRanker::class)->refresh([$buzz->id, $calme->id, $prive->id]);

        $ids = $this->ids($moi);
        $this->assertContains($buzz->id, $ids);
        $this->assertNotContains($calme->id, $ids);
        $this->assertNotContains($prive->id, $ids, 'La confidentialité prime toujours sur le classement');
    }

    public function test_un_auteur_bloque_ou_masque_n_est_jamais_propose_en_decouverte(): void
    {
        $moi = $this->membre(); $inconnu = $this->membre();
        \App\Models\UserBlock::create(['blocker_id' => $moi->id, 'blocked_id' => $inconnu->id]);
        $p = $this->publier($inconnu); $this->aimer($p, 20); app(EngagementRanker::class)->refresh([$p->id]);
        $this->assertNotContains($p->id, $this->ids($moi));
    }

    public function test_les_reactions_qui_surprennent_et_les_commentaires_vifs_augmentent_le_score(): void
    {
        $a = $this->membre();
        $neutre = $this->publier($a); $etonnant = $this->publier($a); $clash = $this->publier($a);
        $this->aimer($neutre, 10, 'like'); $this->aimer($etonnant, 10, 'wow'); $this->aimer($clash, 10, 'like');
        foreach (['Quelle arnaque, c\'est nul !!', 'Honte, vous mentez', 'Faux, n\'importe quoi'] as $t) {
            $clash->allComments()->create(['user_id' => $this->membre()->id, 'content' => $t, 'heat' => CommentHeat::score($t)]);
        }
        foreach (['Bravo', 'Super', 'Merci'] as $t) {
            $neutre->allComments()->create(['user_id' => $this->membre()->id, 'content' => $t, 'heat' => CommentHeat::score($t)]);
        }
        app(EngagementRanker::class)->refresh([$neutre->id, $etonnant->id, $clash->id]);
        [$n, $e, $c] = [$neutre->fresh(), $etonnant->fresh(), $clash->fresh()];

        $this->assertGreaterThan(0.3, $c->controversy);
        $this->assertEquals(0, $n->controversy);
        $this->assertGreaterThan(0.5, $e->surprise);
        $this->assertGreaterThan($n->hot_score, $c->hot_score, 'À engagement égal, ce qui fait réagir passe devant');
        $this->assertGreaterThan($neutre->fresh()->hot_score - 20, $e->hot_score);
    }

    public function test_la_chaleur_d_un_commentaire(): void
    {
        $this->assertSame(0.0, CommentHeat::score('Merci pour ce partage 🙏'));
        $this->assertSame(0.0, CommentHeat::score(null));
        $this->assertGreaterThanOrEqual(0.5, CommentHeat::score('Quelle arnaque, c\'est vraiment nul !!'));
        $this->assertGreaterThanOrEqual(0.5, CommentHeat::score('C\'EST UNE HONTE TOTALE'));
        $this->assertLessThan(0.5, CommentHeat::score('Je ne suis pas convaincu'));
    }

    public function test_commenter_et_reagir_mettent_le_score_a_jour_et_un_commentaire_vif_avec_reponse_passe_en_premier(): void
    {
        $moi = $this->membre(); $auteur = $this->membre(); $autre = $this->membre();
        $p = $this->publier($auteur);

        $this->actingAs($moi)->postJson("/posts/{$p->id}/comments", ['content' => 'Quelle arnaque, vraiment nul !!'])->assertCreated();
        $chaud = Comment::where('post_id', $p->id)->first();
        $this->assertGreaterThanOrEqual(0.5, $chaud->heat);
        $this->actingAs($autre)->postJson("/posts/{$p->id}/comments", ['content' => 'Merci'])->assertCreated();
        $this->actingAs($autre)->postJson("/posts/{$p->id}/comments", ['content' => 'Je réponds', 'parent_id' => $chaud->id])->assertCreated();
        $this->actingAs($autre)->postJson("/posts/{$p->id}/comments", ['content' => 'Un dernier commentaire neutre'])->assertCreated();

        $liste = $this->actingAs($moi)->getJson("/posts/{$p->id}/comments")->assertOk()->json('data');
        $this->assertSame($chaud->id, $liste[0]['id']);
        $this->assertTrue($liste[0]['is_hot']);
        $this->assertGreaterThan(0, $p->fresh()->hot_score, 'Le score est recalculé après le commentaire');
    }
}
