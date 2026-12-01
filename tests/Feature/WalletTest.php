<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Wallet;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Protège les corrections de sécurité du portefeuille :
 * recharge sans paiement, double dépense, crédit perdu.
 */
class WalletTest extends TestCase
{
    use RefreshDatabase;

    private function membre(float $solde = 0): User
    {
        $this->seed(RolesSeeder::class);
        $u = User::factory()->create();
        $u->assignRole('user');
        Wallet::forUser($u)->credit(max($solde, 0.01), 'Approvisionnement de test');
        if ($solde <= 0) {
            Wallet::whereKey($u->wallet->id)->update(['balance' => 0]);
        }
        return $u->fresh();
    }

    public function test_la_recharge_est_refusee_sans_prestataire_de_paiement(): void
    {
        $u = $this->membre(1000);

        // WALLET_FAKE_TOPUP vaut false dans phpunit.xml : refus attendu.
        $this->actingAs($u)
            ->postJson('/wallet/topup', ['amount' => 100000, 'payment_method_id' => 1])
            ->assertStatus(503);

        $this->assertEquals(1000, (float) Wallet::forUser($u)->balance);
    }

    public function test_un_debit_superieur_au_solde_est_refuse(): void
    {
        $u = $this->membre(500);

        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        Wallet::forUser($u)->debit(600, 'Tentative');
    }

    public function test_le_solde_est_inchange_apres_un_debit_refuse(): void
    {
        $u = $this->membre(500);

        try {
            Wallet::forUser($u)->debit(600, 'Tentative');
        } catch (\Throwable) {
            // attendu
        }

        $this->assertEquals(500, (float) Wallet::forUser($u)->balance);
    }

    public function test_un_transfert_deplace_exactement_le_montant(): void
    {
        $envoyeur = $this->membre(1000);
        $receveur = $this->membre(0);

        Wallet::transfer(
            Wallet::forUser($envoyeur), Wallet::forUser($receveur),
            300, 240, 'Envoi', 'Réception', 'TEST-1'
        );

        $this->assertEquals(700, (float) Wallet::forUser($envoyeur)->balance);
        $this->assertEquals(240, (float) Wallet::forUser($receveur)->balance);
    }

    public function test_un_transfert_est_annule_si_le_debit_echoue(): void
    {
        $envoyeur = $this->membre(100);
        $receveur = $this->membre(0);

        try {
            Wallet::transfer(
                Wallet::forUser($envoyeur), Wallet::forUser($receveur),
                999999, 999999, 'Envoi', 'Réception', 'TEST-2'
            );
        } catch (\Throwable) {
            // attendu
        }

        $this->assertEquals(100, (float) Wallet::forUser($envoyeur)->balance);
        $this->assertEquals(0, (float) Wallet::forUser($receveur)->balance);
    }

    public function test_le_credit_cree_le_portefeuille_absent(): void
    {
        $this->seed(RolesSeeder::class);
        $u = User::factory()->create();

        $this->assertNull($u->wallet);
        Wallet::forUser($u)->credit(250, 'Premier crédit');

        $this->assertEquals(250, (float) Wallet::forUser($u->fresh())->balance);
    }

    public function test_chaque_mouvement_laisse_une_trace(): void
    {
        $u = $this->membre(1000);
        Wallet::forUser($u)->debit(400, 'Achat de test', 'REF-9');

        $this->assertDatabaseHas('wallet_transactions', [
            'type'          => 'debit',
            'amount'        => 400,
            'balance_after' => 600,
            'reference'     => 'REF-9',
        ]);
    }

    public function test_un_montant_negatif_est_refuse(): void
    {
        $u = $this->membre(1000);

        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        Wallet::forUser($u)->credit(-500, 'Fraude');
    }
}
