<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Wallet;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Page Finances : cohérence des comptes, filtres et export des transactions, retraits traités. */
class AdminFinancesRevueTest extends TestCase
{
    use RefreshDatabase;

    private function compte(string $role): User
    {
        $this->seed(RolesSeeder::class);
        $u = User::factory()->create();
        $u->assignRole($role);
        return $u;
    }

    public function test_comptes_coherents_puis_ecart_detecte(): void
    {
        $admin = $this->compte('admin'); $membre = User::factory()->create();
        Wallet::forUser($membre)->credit(5000, 'Recharge de test');
        $this->actingAs($admin)->get('/admin/finance')->assertOk()->assertSee('Comptes cohérents');

        // Solde modifié sans transaction : l'écart doit apparaître avec le membre concerné
        DB::table('wallets')->where('user_id', $membre->id)->update(['balance' => DB::raw('balance + 700')]);
        $this->actingAs($admin)->get('/admin/finance')->assertOk()->assertSee('Écart de')->assertSee($membre->full_name);
    }

    public function test_filtres_et_export_csv_des_transactions(): void
    {
        $admin = $this->compte('admin'); $a = User::factory()->create(['first_name' => 'Zoulikatou']); $b = User::factory()->create(['first_name' => 'Barnabe']);
        Wallet::forUser($a)->credit(1000, 'Cadeau reçu');
        Wallet::forUser($b)->credit(2000, 'Recharge CinetPay');
        Wallet::forUser($b)->debit(500, 'Envoi à un ami');

        $html = $this->actingAs($admin)->get('/admin/finance?q=Zoulikatou')->assertOk()->getContent();
        $this->assertStringContainsString('Cadeau reçu', $html);
        $this->assertStringNotContainsString('Envoi à un ami', $html);
        $d = $this->actingAs($admin)->get('/admin/finance?type=debit')->getContent();
        $this->assertStringContainsString('Envoi à un ami', $d);
        $this->assertStringNotContainsString('Recharge CinetPay', $d);

        $csv = $this->actingAs($admin)->get('/admin/finance/transactions?type=debit');
        $csv->assertOk();
        $this->assertStringContainsString('text/csv', $csv->headers->get('Content-Type'));
        $c = $csv->streamedContent();
        $this->assertStringContainsString('Envoi à un ami', $c);
        $this->assertStringContainsString('-500', $c);
        $this->assertStringNotContainsString('Cadeau reçu', $c);
        $this->assertDatabaseHas('activity_logs', ['action' => 'admin_finance_export']);
        $this->actingAs($this->compte('moderator'))->get('/admin/finance/transactions')->assertForbidden();
    }

    public function test_changement_de_taux_lisible_dans_le_journal(): void
    {
        $admin = $this->compte('admin');
        $rates = \App\Services\FinanceRates::current();
        $post = array_merge($rates, ['tip' => 12]);
        $this->actingAs($admin)->post('/admin/finance/rates', $post)->assertRedirect();
        $this->actingAs($admin)->get('/admin/audit')->assertOk()->assertSee('Taux et tarifs modifiés')->assertSee('Pourboires (part d\'Attasa %)')->assertSee('→ 12', false);
    }
}
