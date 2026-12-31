<?php

namespace Tests\Feature;

use App\Models\MarketplaceListing;
use App\Models\Setting;
use App\Models\StickerPack;
use App\Models\User;
use App\Models\Wallet;
use App\Services\Dotation;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class DotationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        Cache::flush();
    }

    private function inscrire(string $tel): User
    {
        auth()->logout();
        $this->post('/register', ['first_name' => 'Awa', 'last_name' => 'Koné', 'phone' => $tel, 'password' => 'abcdefgh1', 'password_confirmation' => 'abcdefgh1'])
            ->assertRedirect(route('feed.index'));

        return User::latest('id')->firstOrFail();
    }

    private function portefeuille(User $u): Wallet { return Wallet::forUser($u)->fresh(); }

    public function test_dotation_a_l_inscription_reglable_par_l_administration(): void
    {
        $premier = $this->inscrire('01 97 44 15 01');
        $this->assertEquals([500, 500], [$this->portefeuille($premier)->balance, $this->portefeuille($premier)->dotation_balance]);
        $this->assertDatabaseHas('platform_revenues', ['source' => 'dotation', 'payee_id' => $premier->id, 'commission' => -500]);
        app(Dotation::class)->attribuer($premier);                       // jamais deux fois
        $this->assertEquals(500, $this->portefeuille($premier)->balance);

        $membre = User::factory()->create();
        $membre->assignRole('user');
        $this->actingAs($membre)->put('/admin/dotation', ['amount' => 9000])->assertForbidden();
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $this->actingAs($admin)->put('/admin/dotation', ['amount' => 0])->assertRedirect();
        $this->actingAs($admin)->get('/admin/dotation')->assertOk()->assertSee('membres dotés');

        $second = $this->inscrire('01 97 44 15 02');                     // à 0 : plus rien
        $this->assertEquals(0, $this->portefeuille($second)->balance);
    }

    public function test_les_membres_deja_inscrits_la_recoivent_une_seule_fois(): void
    {
        $nouveau = $this->inscrire('01 97 44 15 09');                     // déjà dotée à l'inscription
        $ancien = User::factory()->create();
        $banni = User::factory()->create(['is_banned' => true]);
        $migration = require database_path('migrations/2027_02_24_090000_dotation_aux_membres_deja_inscrits.php');

        $migration->up();
        $migration->up();

        $this->assertEquals([500, 500], [$this->portefeuille($ancien)->balance, $this->portefeuille($ancien)->dotation_balance]);
        $this->assertEquals(500, $this->portefeuille($nouveau)->balance);
        $this->assertEquals(0, $this->portefeuille($banni)->balance);
    }

    public function test_la_dotation_se_voit_a_part_de_l_argent_pour_soi_et_pour_qui_la_recoit_en_cadeau(): void
    {
        Setting::set(Dotation::REGLAGE, '200');
        $moi = $this->inscrire('01 97 44 15 07');
        $autre = $this->inscrire('01 97 44 15 08');
        $this->portefeuille($moi)->credit(1000, 'Recharge', 'TOPUP-TEST');

        // Accueil et menus : « Ma dotation » avec son montant, sans l'additionner à l'argent
        $this->actingAs($moi)->get('/')->assertOk()->assertSee('data-carte-dotation', false)->assertSee(route('wallet.dotation'), false)->assertSee("Dotation : 200\u{00A0}F");
        $page = $this->actingAs($moi)->get('/wallet')->assertOk();
        $page->assertSee('data-mon-argent', false)->assertSee('Ma dotation')->assertDontSee('1 200');
        $this->assertEquals([1000, 200], [$this->portefeuille($moi)->partArgent(), $this->portefeuille($moi)->partDotation()]);

        // Offerte : elle arrive comme dotation chez la personne, qui le voit
        $this->actingAs($moi)->postJson('/tips', ['receiver_id' => $autre->id, 'amount' => 100])->assertOk();
        $recu = $this->portefeuille($autre);
        $this->assertEquals(0, $recu->partArgent());
        $this->assertGreaterThan(200, $recu->partDotation());
        $this->actingAs($autre)->get('/wallet/dotation')->assertOk()->assertSee('Cadeau de dotation');
        $this->assertStringContainsString('dotation', $autre->notifications()->latest()->get()->pluck('data.message')->implode(' '));
        $this->assertEquals([1000, 100], [$this->portefeuille($moi)->partArgent(), $this->portefeuille($moi)->partDotation()]);
    }

    public function test_la_dotation_reste_bloquee_meme_offerte_jusqu_aux_seuils(): void
    {
        $moi = $this->inscrire('01 97 44 15 03');
        Setting::set(Dotation::REGLAGE, '0');
        $createur = $this->inscrire('01 97 44 15 04');
        $this->portefeuille($moi)->update(['pin_hash' => bcrypt('1234')]);
        $annonce = MarketplaceListing::create(['user_id' => $createur->id, 'title' => 'Vélo', 'description' => 'Bon état', 'category' => 'other', 'price' => 500, 'status' => 'active']);

        // Ni achat Marketplace ni envoi d'argent avec la dotation
        $this->actingAs($moi)->postJson("/marketplace/{$annonce->id}/pay", ['pin' => '1234'])->assertStatus(400);
        $this->actingAs($moi)->postJson('/wallet/send', ['receiver_identifier' => $createur->username, 'amount' => 100, 'pin' => '1234'])->assertStatus(400);
        $this->assertEquals(500, $this->portefeuille($moi)->balance);

        // Cadeau : la part reçue reste de la dotation ; service d'Attasa : autorisé
        $this->actingAs($moi)->postJson('/tips', ['receiver_id' => $createur->id, 'amount' => 200])->assertSuccessful();
        $recu = $this->portefeuille($createur);
        $this->assertTrue((float) $recu->balance > 0);
        $this->assertEquals($recu->balance, $recu->dotation_balance);
        $pack = StickerPack::where('price', '>', 0)->firstOrFail();
        $this->actingAs($moi)->postJson("/stickers/packs/{$pack->id}/acheter")->assertOk();
        $this->assertEquals(300 - $pack->price, $this->portefeuille($moi)->dotation_balance);

        // De l'argent rechargé s'ajoute : lui seul peut payer un vendeur
        $this->portefeuille($moi)->credit(1000, 'Recharge', 'TOPUP-T');
        $this->actingAs($moi)->postJson("/marketplace/{$annonce->id}/pay", ['pin' => '1234'])->assertOk();
        $this->assertEquals(300 - $pack->price, $this->portefeuille($moi)->dotation_balance);

        // Aux seuils créateur, la dotation devient de l'argent ordinaire
        $this->assertEquals($recu->dotation_balance, app(Dotation::class)->bloquee($createur));
        config(['monetization.creator.follower_min' => 0, 'monetization.creator.follower_min_minutes' => 0]);
        $this->assertEquals(0, app(Dotation::class)->bloquee($createur));
    }

    public function test_une_dotation_non_depensee_n_empeche_pas_de_supprimer_son_compte(): void
    {
        $moi = $this->inscrire('01 97 44 15 05');
        $eraser = app(\App\Services\AccountEraser::class);
        $this->assertSame([], $eraser->blockers($moi));

        $this->actingAs($moi)->deleteJson('/settings/account', ['password' => 'abcdefgh1', 'confirm' => 'SUPPRIMER'])->assertOk();
        $this->assertSoftDeleted($moi);
        $this->assertEquals(0, $this->portefeuille($moi)->balance);
        $this->assertEquals(0, \App\Models\PlatformRevenue::where('source', 'dotation')->sum('commission'));
    }
}
