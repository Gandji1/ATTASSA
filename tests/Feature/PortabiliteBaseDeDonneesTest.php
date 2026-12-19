<?php

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\Post;
use App\Models\User;
use App\Models\Wallet;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Garde-fous du portage MySQL -> PostgreSQL (Neon).
 * Chaque test reproduit un plantage constaté sur PostgreSQL : colonnes
 * obligatoires non renseignées, SQL spécifique à MySQL, noms de colonnes
 * incohérents entre migrations et code.
 */
class PortabiliteBaseDeDonneesTest extends TestCase
{
    use RefreshDatabase;

    private User $moi;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        $this->moi = User::factory()->create(['username' => 'moi.test']);
        $this->moi->assignRole('user');
    }

    private function autre(): User
    {
        $u = User::factory()->create();
        $u->assignRole('user');
        return $u;
    }

    public function test_une_publication_appartient_par_defaut_au_profil_de_son_auteur(): void
    {
        $post = Post::factory()->create(['user_id' => $this->moi->id]);

        $this->assertSame(User::class, $post->postable_type);
        $this->assertSame($this->moi->id, (int) $post->postable_id);
    }

    public function test_une_story_se_publie_sans_cible_explicite(): void
    {
        $this->actingAs($this->moi)
            ->postJson('/stories', ['type' => 'text', 'text_content' => 'Salut'])
            ->assertCreated();

        $this->assertDatabaseHas('stories', ['user_id' => $this->moi->id, 'storiable_type' => User::class]);
    }

    public function test_un_pourboire_sans_publication_ciblee_est_enregistre(): void
    {
        $destinataire = $this->autre();
        Wallet::forUser($this->moi)->credit(5000, 'test');

        $this->actingAs($this->moi)
            ->postJson('/tips', ['receiver_id' => $destinataire->id, 'amount' => 1000])
            ->assertOk();

        $this->assertDatabaseHas('tips', ['sender_id' => $this->moi->id, 'receiver_id' => $destinataire->id]);
    }

    public function test_le_profil_s_ouvre_par_nom_d_utilisateur_et_par_identifiant(): void
    {
        $this->actingAs($this->moi)->get('/moi.test')->assertOk();
        $this->actingAs($this->moi)->get('/'.$this->moi->id)->assertOk();
    }

    public function test_la_page_anniversaires_repond(): void
    {
        $ami = $this->autre();
        $ami->update(['birth_date' => now()->addDays(10)->subYears(30)->toDateString()]);

        $this->actingAs($this->moi)->get('/birthdays')->assertOk();
    }

    public function test_les_recherches_sont_insensibles_a_la_casse(): void
    {
        User::factory()->create(['first_name' => 'Mariam', 'username' => 'mariam.k']);

        $this->actingAs($this->moi)->get('/search?q=MARIAM&type=people')
            ->assertOk()->assertSee('Mariam');
        $this->actingAs($this->moi)->get('/search')->assertOk();
    }

    public function test_restreindre_un_membre_fonctionne(): void
    {
        $autre = $this->autre();

        $this->actingAs($this->moi)->postJson("/users/{$autre->id}/restrict")->assertOk();
        $this->assertDatabaseHas('user_restrictions', ['user_id' => $this->moi->id, 'restricted_id' => $autre->id]);
        $this->actingAs($this->moi)->postJson("/users/{$autre->id}/unrestrict")->assertOk();
        $this->assertDatabaseMissing('user_restrictions', ['user_id' => $this->moi->id]);
    }

    public function test_un_moyen_de_paiement_s_enregistre(): void
    {
        $this->actingAs($this->moi)
            ->postJson('/payment-methods', ['type' => 'mobile_money', 'provider' => 'orange_money', 'phone' => '+2250700000000'])
            ->assertCreated();
    }

    public function test_les_reglages_d_une_conversation_modifient_le_participant_et_non_l_utilisateur(): void
    {
        $autre = $this->autre();
        $conv  = Conversation::create(['type' => 'private', 'created_by' => $this->moi->id]);
        $conv->participants()->attach([$this->moi->id, $autre->id]);

        $this->actingAs($this->moi)->postJson("/conversations/{$conv->id}/mute")->assertOk();
        $this->actingAs($this->moi)->postJson("/conversations/{$conv->id}/archive")->assertOk();
        $this->actingAs($this->moi)->get("/messages/{$conv->id}")->assertOk();

        $pivot = DB::table('conversation_participants')
            ->where('conversation_id', $conv->id)->where('user_id', $this->moi->id)->first();
        $this->assertTrue((bool) $pivot->is_muted);
        $this->assertTrue((bool) $pivot->is_archived);
        $this->assertNotNull($pivot->last_read_at);
        // L'autre participant n'est pas touché.
        $this->assertFalse((bool) DB::table('conversation_participants')
            ->where('conversation_id', $conv->id)->where('user_id', $autre->id)->value('is_muted'));
    }

    public function test_aucune_page_sans_parametre_ne_plante(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('super-admin');
        $this->actingAs($admin);

        $plantees = [];
        foreach (Route::getRoutes() as $route) {
            $uri = $route->uri();
            if (!in_array('GET', $route->methods()) || str_contains($uri, '{')) continue;
            // OAuth, déconnexion et export sortent vers l'extérieur ou changent l'état.
            if (preg_match('#^(auth/|logout|settings/export|storage|up$)#', $uri)) continue;

            $reponse = $this->get('/'.ltrim($uri, '/'));
            if ($reponse->getStatusCode() >= 500) {
                $plantees[] = $reponse->getStatusCode().' /'.$uri.' : '.($reponse->exception?->getMessage() ?? '');
            }
        }

        $this->assertSame([], $plantees, "Pages en erreur :\n".implode("\n", $plantees));
    }
}
