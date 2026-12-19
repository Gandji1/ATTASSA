<?php

namespace Tests\Feature;

use App\Models\PaymentMethod;
use App\Models\User;
use App\Models\UserBlock;
use App\Models\Wallet;
use App\Models\WithdrawalRequest;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/** Moyens de réception (Mobile Money / banque), envoi d'argent entre membres et verrouillage du PIN. */
class AttasaPayFinitionsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
    }

    private function membre(float $solde = 0, ?string $pin = null): User
    {
        $u = User::factory()->create();
        $u->assignRole('user');
        $w = Wallet::forUser($u);
        if ($solde > 0) $w->credit($solde, 'Approvisionnement de test');
        if ($pin) $w->update(['pin_hash' => bcrypt($pin)]);
        return $u->fresh();
    }

    // ---- Moyens de paiement ----

    public function test_mobile_money_valide_est_normalise_et_le_premier_devient_par_defaut(): void
    {
        $u = $this->membre();
        $this->actingAs($u)->postJson('/payment-methods', ['type' => 'mobile_money', 'provider' => 'wave', 'phone' => '+225 07 00 00 00 00', 'name' => 'Awa'])
            ->assertCreated()->assertJsonPath('phone', '+2250700000000')->assertJsonPath('label', 'Wave')->assertJsonPath('is_default', true);
    }

    public function test_la_page_n_affiche_plus_de_formulaire_de_carte_et_masque_les_numeros(): void
    {
        $u = $this->membre();
        PaymentMethod::create(['user_id' => $u->id, 'type' => 'bank', 'provider' => 'Banque Test', 'name' => 'Awa K', 'account_number' => 'CI93CI0080111301134291200589']);
        $html = $this->actingAs($u)->get('/payment-methods')->assertOk()->getContent();
        $this->assertStringNotContainsString('Stripe', $html);
        $this->assertStringNotContainsString('Numéro de carte', $html);
        $this->assertStringContainsString('••••0589', $html);
        $this->assertStringNotContainsString('CI93CI0080111301134291200589', $html);
    }

    public function test_une_carte_ou_un_champ_de_carte_est_refuse(): void
    {
        $u = $this->membre();
        $this->actingAs($u)->postJson('/payment-methods', ['type' => 'card', 'last_four' => '4242', 'brand' => 'visa', 'token' => 'tok_x'])->assertStatus(422);
        $this->assertDatabaseCount('payment_methods', 0);
        // Les champs de carte envoyés en plus d'un Mobile Money valide sont ignorés.
        $this->actingAs($u)->postJson('/payment-methods', ['type' => 'mobile_money', 'provider' => 'wave', 'phone' => '0700000000', 'token' => 'tok_x', 'last_four' => '4242'])->assertCreated();
        $pm = PaymentMethod::first();
        $this->assertNull($pm->token);
        $this->assertNull($pm->last_four);
    }

    public function test_validation_telephone_operateur_et_doublons(): void
    {
        $u = $this->membre();
        $this->actingAs($u)->postJson('/payment-methods', ['type' => 'mobile_money', 'provider' => 'inconnu', 'phone' => '0700000000'])->assertStatus(422);
        $this->actingAs($u)->postJson('/payment-methods', ['type' => 'mobile_money', 'provider' => 'wave', 'phone' => 'abc'])->assertStatus(422);
        $this->actingAs($u)->postJson('/payment-methods', ['type' => 'mobile_money', 'provider' => 'wave', 'phone' => '1234567890123456789'])->assertStatus(422);
        $this->actingAs($u)->postJson('/payment-methods', ['type' => 'mobile_money', 'provider' => 'wave', 'phone' => '0700000000'])->assertCreated();
        $this->actingAs($u)->postJson('/payment-methods', ['type' => 'mobile_money', 'provider' => 'wave', 'phone' => '07 00 00 00 00'])->assertStatus(422);
    }

    public function test_compte_bancaire_chiffre_en_base_et_visible_de_l_admin_seulement_pour_un_retrait_en_attente(): void
    {
        $u = $this->membre(20000, '1234');
        $this->actingAs($u)->postJson('/payment-methods', ['type' => 'bank', 'provider' => 'Banque Test', 'name' => 'Awa Kone', 'account_number' => 'ci93 0080 1113 0113'])
            ->assertCreated()->assertJsonMissingPath('account_number');
        $pm = PaymentMethod::first();
        $this->assertSame('CI93008011130113', $pm->account_number);
        $brut = \DB::table('payment_methods')->where('id', $pm->id)->value('account_number');
        $this->assertStringNotContainsString('CI93008011130113', $brut);

        $this->actingAs($u)->postJson('/wallet/withdraw', ['amount' => 8000, 'payment_method_id' => $pm->id, 'pin' => '1234'])->assertCreated();
        $admin = User::factory()->create(); $admin->assignRole('admin');
        $this->actingAs($admin)->get('/admin/finance')->assertOk()->assertSee('CI93008011130113');

        // Pendant un retrait en cours, le moyen de paiement ne peut pas être supprimé.
        $this->actingAs($u)->deleteJson("/payment-methods/{$pm->id}")->assertStatus(422);
        WithdrawalRequest::query()->update(['status' => 'rejected']);
        $this->actingAs($u)->deleteJson("/payment-methods/{$pm->id}")->assertOk();
    }

    public function test_limite_de_moyens_et_defaut_unique(): void
    {
        $u = $this->membre();
        foreach (range(1, 5) as $i) {
            $this->actingAs($u)->postJson('/payment-methods', ['type' => 'mobile_money', 'provider' => 'wave', 'phone' => '070000000'.$i])->assertCreated();
            Cache::flush();
        }
        $this->actingAs($u)->postJson('/payment-methods', ['type' => 'mobile_money', 'provider' => 'wave', 'phone' => '0799999999'])->assertStatus(422);
        $second = $u->paymentMethods()->where('is_default', false)->first();
        $this->actingAs($u)->postJson("/payment-methods/{$second->id}/default")->assertOk();
        $this->assertSame(1, $u->paymentMethods()->where('is_default', true)->count());
        $this->assertTrue($second->fresh()->is_default);
        // La méthode par défaut ne se supprime pas tant qu'il y en a d'autres.
        $this->actingAs($u)->deleteJson("/payment-methods/{$second->id}")->assertStatus(422);
        // Un autre membre ne peut ni la supprimer ni la modifier.
        $autre = $this->membre();
        $this->actingAs($autre)->deleteJson("/payment-methods/{$second->id}")->assertForbidden();
    }

    // ---- Envoi d'argent ----

    public function test_envoi_par_email_telephone_ou_pseudo(): void
    {
        $a = $this->membre(10000, '1234');
        $b = User::factory()->create(['phone' => '+22507111111']);
        foreach ([$b->email, '+22507111111', '@'.$b->username] as $ident) {
            Cache::flush();
            $this->actingAs($a)->postJson('/wallet/send', ['receiver_identifier' => $ident, 'amount' => 1000, 'pin' => '1234'])->assertOk()->assertJsonPath('success', true);
        }
        $this->assertEquals(3000, Wallet::forUser($b)->fresh()->balance);
        $this->assertEquals(7000, $a->wallet->fresh()->balance);
    }

    public function test_envoi_refuse_solde_insuffisant_soi_meme_inconnu_bloque_et_montants_hors_limites(): void
    {
        $a = $this->membre(1000, '1234');
        $b = User::factory()->create();
        $post = fn (array $d) => $this->actingAs($a)->postJson('/wallet/send', $d + ['pin' => '1234']);
        $cas = [
            ['receiver_identifier' => $b->email, 'amount' => 5000, 'expect' => 400],           // solde insuffisant
            ['receiver_identifier' => $a->email, 'amount' => 500, 'expect' => 422],            // à soi-même
            ['receiver_identifier' => 'personne@nulle.part', 'amount' => 500, 'expect' => 422], // inconnu
            ['receiver_identifier' => $b->email, 'amount' => 50, 'expect' => 422],             // sous le minimum
            ['receiver_identifier' => $b->email, 'amount' => 600000, 'expect' => 422],         // au-dessus du maximum
            ['receiver_identifier' => $b->email, 'amount' => 100.5, 'expect' => 422],          // non entier
        ];
        foreach ($cas as $c) {
            Cache::flush();
            $expect = $c['expect']; unset($c['expect']);
            $post($c)->assertStatus($expect);
        }
        UserBlock::create(['blocker_id' => $b->id, 'blocked_id' => $a->id]);
        Cache::flush();
        $post(['receiver_identifier' => $b->email, 'amount' => 500])->assertForbidden();
        $this->assertEquals(1000, $a->wallet->fresh()->balance);
        $this->assertEquals(0, Wallet::forUser($b)->fresh()->balance);
    }

    public function test_envoi_refuse_vers_un_compte_banni_ou_desactive_et_sans_pin(): void
    {
        $a = $this->membre(1000, '1234');
        $banni = User::factory()->create(['is_banned' => true]);
        $this->actingAs($a)->postJson('/wallet/send', ['receiver_identifier' => $banni->email, 'amount' => 500, 'pin' => '1234'])->assertStatus(422);
        Cache::flush();
        $sansPin = $this->membre(1000);
        $b = User::factory()->create();
        $this->actingAs($sansPin)->postJson('/wallet/send', ['receiver_identifier' => $b->email, 'amount' => 500, 'pin' => '1234'])->assertStatus(422);
    }

    // ---- PIN ----

    public function test_le_pin_se_verrouille_apres_cinq_erreurs_puis_se_deverrouille_avec_le_temps(): void
    {
        $a = $this->membre(5000, '1234');
        $b = User::factory()->create();
        $envoi = fn (string $pin) => $this->actingAs($a)->postJson('/wallet/send', ['receiver_identifier' => $b->email, 'amount' => 500, 'pin' => $pin]);

        $envoi('0000')->assertStatus(400)->assertJsonFragment(['message' => 'PIN incorrect. 4 essai(s) restant(s).']);
        $envoi('0001')->assertStatus(400);
        $envoi('0002')->assertStatus(400);
        $envoi('0003')->assertStatus(400);
        $envoi('0004')->assertStatus(423);
        Cache::flush(); // le limiteur de débit ne doit pas masquer le verrouillage durable en base
        // Même avec le bon PIN, le portefeuille reste verrouillé : l'argent ne bouge pas.
        $envoi('1234')->assertStatus(423);
        $this->assertEquals(5000, $a->wallet->fresh()->balance);

        $this->travel(31)->minutes();
        Cache::flush();
        $envoi('1234')->assertOk();
        $this->assertSame(0, (int) $a->wallet->fresh()->pin_attempts);
    }

    public function test_un_pin_correct_remet_le_compteur_a_zero(): void
    {
        $a = $this->membre(5000, '1234');
        $b = User::factory()->create();
        $this->actingAs($a)->postJson('/wallet/send', ['receiver_identifier' => $b->email, 'amount' => 500, 'pin' => '9999'])->assertStatus(400);
        $this->assertSame(1, (int) $a->wallet->fresh()->pin_attempts);
        $this->actingAs($a)->postJson('/wallet/send', ['receiver_identifier' => $b->email, 'amount' => 500, 'pin' => '1234'])->assertOk();
        $this->assertSame(0, (int) $a->wallet->fresh()->pin_attempts);
    }

    public function test_definir_puis_changer_le_pin_exige_le_mot_de_passe(): void
    {
        $u = User::factory()->create(['password' => bcrypt('MotDePasse!1')]);
        $u->assignRole('user');
        // Premier réglage : aucun mot de passe demandé, mais 4 chiffres exactement et confirmation.
        $this->actingAs($u)->postJson('/wallet/pin', ['pin' => 'abcd', 'pin_confirmation' => 'abcd'])->assertStatus(422);
        $this->actingAs($u)->postJson('/wallet/pin', ['pin' => '1234', 'pin_confirmation' => '4321'])->assertStatus(422);
        $this->actingAs($u)->postJson('/wallet/pin', ['pin' => '1234', 'pin_confirmation' => '1234'])->assertOk();
        Cache::flush(); // le limiteur (5/min) est testé ailleurs
        // Changement : mot de passe obligatoire.
        $this->actingAs($u)->postJson('/wallet/pin', ['pin' => '5678', 'pin_confirmation' => '5678'])->assertStatus(422);
        $this->actingAs($u)->postJson('/wallet/pin', ['pin' => '5678', 'pin_confirmation' => '5678', 'password' => 'mauvais'])->assertStatus(422);
        $this->assertTrue($u->wallet->fresh()->checkPin('1234'));
        $this->actingAs($u)->postJson('/wallet/pin', ['pin' => '5678', 'pin_confirmation' => '5678', 'password' => 'MotDePasse!1'])->assertOk();
        $this->assertTrue($u->wallet->fresh()->checkPin('5678'));
    }

    public function test_changer_le_pin_leve_le_verrouillage(): void
    {
        $u = User::factory()->create(['password' => bcrypt('MotDePasse!1')]);
        $u->assignRole('user');
        $w = Wallet::forUser($u);
        $w->update(['pin_hash' => bcrypt('1234'), 'pin_attempts' => 3, 'pin_locked_until' => now()->addMinutes(20)]);
        $this->actingAs($u)->postJson('/wallet/pin', ['pin' => '4321', 'pin_confirmation' => '4321', 'password' => 'MotDePasse!1'])->assertOk();
        $w = $w->fresh();
        $this->assertNull($w->pin_locked_until);
        $this->assertSame(0, (int) $w->pin_attempts);
    }

    public function test_la_page_portefeuille_s_affiche_avec_et_sans_pin(): void
    {
        $sans = $this->membre();
        $this->actingAs($sans)->get('/wallet')->assertOk()->assertSee('Choisir mon code PIN');
        $avec = $this->membre(0, '1234');
        $this->actingAs($avec)->get('/wallet')->assertOk()->assertSee('Changer mon code PIN');
    }
}
