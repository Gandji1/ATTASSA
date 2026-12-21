<?php

namespace Tests\Feature;

use App\Models\Friendship;
use App\Models\Post;
use App\Models\User;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/** Compteur de vues : toute publication, membres et visiteurs, une vue par personne et par jour, jamais celle de l'auteur. */
class VuesPublicationsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        Cache::flush();
    }

    private function publi(User $u, string $type = 'text', string $privacy = 'public'): Post
    {
        return Post::factory()->create(['user_id' => $u->id, 'type' => $type, 'privacy' => $privacy, 'postable_type' => User::class, 'postable_id' => $u->id, 'content' => 'Bonjour '.$type]);
    }

    public function test_une_vue_par_membre_et_par_jour_pour_tous_les_types_et_jamais_celle_de_l_auteur(): void
    {
        $auteur = User::factory()->create(); $a = User::factory()->create(); $b = User::factory()->create();
        foreach (['text', 'image', 'video', 'audio'] as $type) {
            $p = $this->publi($auteur, $type);
            $this->actingAs($a)->postJson("/posts/{$p->id}/view")->assertOk()->assertJson(['counted' => true, 'views' => 1]);
            $this->actingAs($a)->postJson("/posts/{$p->id}/view")->assertOk()->assertJson(['counted' => false, 'views' => 1]);
            $this->actingAs($auteur)->postJson("/posts/{$p->id}/view")->assertOk()->assertJson(['counted' => false, 'views' => 1]);
            $this->actingAs($b)->postJson("/posts/{$p->id}/view")->assertOk()->assertJson(['counted' => true, 'views' => 2]);
            $this->assertSame(2, $p->fresh()->views_count, $type);
        }
    }

    public function test_un_visiteur_sans_compte_est_compte_a_part_une_fois_par_jour_sans_toucher_les_gains(): void
    {
        $auteur = User::factory()->create(); $p = $this->publi($auteur, 'video');
        auth()->logout();
        $this->withServerVariables(['REMOTE_ADDR' => '10.1.1.1'])->postJson("/posts/{$p->id}/view")->assertOk()->assertJson(['counted' => true, 'views' => 1]);
        $this->withServerVariables(['REMOTE_ADDR' => '10.1.1.1'])->postJson("/posts/{$p->id}/view")->assertOk()->assertJson(['counted' => false, 'views' => 1]);
        $this->withServerVariables(['REMOTE_ADDR' => '10.2.2.2'])->postJson("/posts/{$p->id}/view")->assertOk()->assertJson(['counted' => true, 'views' => 2]);
        $p->refresh();
        $this->assertSame(0, (int) $p->views_count, 'les gains des créateurs ne reposent que sur les vues de membres');
        $this->assertSame(2, (int) $p->guest_views_count);
        $this->assertSame(2, $p->total_views);
    }

    public function test_seules_les_publications_visibles_sont_comptees(): void
    {
        $auteur = User::factory()->create(); $etranger = User::factory()->create(); $ami = User::factory()->create();
        Friendship::create(['sender_id' => $ami->id, 'receiver_id' => $auteur->id, 'status' => 'accepted']);
        $amis = $this->publi($auteur, 'text', 'friends');
        $this->actingAs($etranger)->postJson("/posts/{$amis->id}/view")->assertForbidden();
        $this->actingAs($ami)->postJson("/posts/{$amis->id}/view")->assertOk()->assertJson(['counted' => true]);
        auth()->logout();
        $this->postJson("/posts/{$amis->id}/view")->assertForbidden();
        $this->assertSame(1, $amis->fresh()->total_views);
    }

    public function test_les_vues_arrivent_par_lots_avec_les_totaux_a_jour(): void
    {
        $auteur = User::factory()->create(); $fan = User::factory()->create();
        $p1 = $this->publi($auteur, 'text'); $p2 = $this->publi($auteur, 'image'); $prive = $this->publi($auteur, 'text', 'only_me');
        $r = $this->actingAs($fan)->postJson('/posts/views', ['ids' => [$p1->id, $p2->id, $prive->id, 'x', 999999]])->assertOk();
        $r->assertJsonPath('views.'.$p1->id, 1)->assertJsonPath('views.'.$p2->id, 1);
        $this->assertArrayNotHasKey((string) $prive->id, $r->json('views'));
        $this->assertSame(0, $prive->fresh()->total_views);
        // Lot rejoué : rien n'est compté deux fois
        $this->actingAs($fan)->postJson('/posts/views', ['ids' => [$p1->id]])->assertOk()->assertJsonPath('views.'.$p1->id, 1);
        // Un lot ne dépasse pas 30 publications
        $ids = collect(range(1, 40))->map(fn () => $this->publi($auteur)->id)->all();
        $this->assertCount(30, $this->actingAs($fan)->postJson('/posts/views', ['ids' => $ids])->json('views'));
    }

    public function test_l_oeil_et_le_nombre_de_vues_sont_affiches_sur_chaque_publication(): void
    {
        $auteur = User::factory()->create(); $fan = User::factory()->create();
        $p = $this->publi($auteur, 'text');
        $p->forceFill(['views_count' => 12, 'guest_views_count' => 30])->save();
        $this->get('/')->assertOk()->assertSee('data-view-post="'.$p->id.'"', false)->assertSee('data-views', false)->assertSee('>42<', false);
        $this->actingAs($fan)->get('/'.$auteur->username)->assertOk()->assertSee('data-views', false)->assertSee('>42<', false);
        // Sur sa propre publication, l'auteur voit le compteur mais son navigateur ne l'envoie pas
        $this->actingAs($auteur)->get('/'.$auteur->username)->assertOk()->assertSee('data-mine="1"', false)->assertSee('>42<', false);
    }
}
