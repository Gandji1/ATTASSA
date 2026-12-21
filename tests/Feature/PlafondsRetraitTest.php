<?php

namespace Tests\Feature;

use App\Jobs\SendWithdrawalPayout;
use App\Models\PaymentMethod;
use App\Models\PaymentTransaction;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WithdrawalRequest;
use App\Services\FinanceRates;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/** Garde-fous de retrait : plafonds, 24 h glissantes, compte récent, recharges récentes, contrôle admin au-delà du seuil automatique. */
class PlafondsRetraitTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        Cache::flush();
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);   // le plafond testé ici est celui du service, pas du débit de requêtes
        config(['monetization.withdrawal.max' => 200000, 'monetization.withdrawal.daily_max' => 300000, 'monetization.withdrawal.daily_count' => 3,
            'monetization.withdrawal.auto_max' => 100000]);
    }

    private function membre(float $solde = 1000000): array
    {
        $u = User::factory()->create(); $u->assignRole('user');
        $w = Wallet::forUser($u); $w->credit($solde, 'Gains');
        $w->update(['pin_hash' => bcrypt('1234')]);
        $pm = PaymentMethod::create(['user_id' => $u->id, 'type' => 'mobile_money', 'provider' => 'MTN MoMo', 'phone' => '+22997441542', 'name' => 'Mon MoMo']);
        return [$u->fresh(), $pm];
    }

    private function demander(User $u, PaymentMethod $pm, int $montant)
    {
        return $this->actingAs($u)->postJson('/wallet/withdraw', ['amount' => $montant, 'payment_method_id' => $pm->id, 'pin' => '1234']);
    }

    public function test_plafond_par_demande(): void
    {
        [$u, $pm] = $this->membre();
        $this->demander($u, $pm, 200005)->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'maximum par demande'));
        $this->assertSame(0, WithdrawalRequest::count());
        $this->assertEquals(1000000, Wallet::forUser($u)->balance);
        $this->demander($u, $pm, 200000)->assertCreated();
    }

    public function test_plafond_sur_24_heures_et_nombre_de_demandes(): void
    {
        [$u, $pm] = $this->membre();
        $this->demander($u, $pm, 200000)->assertCreated();
        $this->demander($u, $pm, 100005)->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, '24 h'));
        $this->demander($u, $pm, 100000)->assertCreated();
        // un retrait refusé est remboursé : il ne compte plus
        $w = WithdrawalRequest::first();
        $w->update(['status' => 'rejected']);
        $this->demander($u, $pm, 50000)->assertCreated();
        $this->demander($u, $pm, 5000)->assertCreated();
        // 3 demandes actives sur 24 h : la 4e est refusée même pour un petit montant
        $this->demander($u, $pm, 5000)->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'demandes de retrait'));
        // 24 h plus tard, la limite est levée
        WithdrawalRequest::query()->update(['created_at' => now()->subHours(25)]);
        $this->demander($u, $pm, 5000)->assertCreated();
    }

    public function test_compte_recent_ne_peut_pas_retirer(): void
    {
        config(['monetization.withdrawal.new_account_hours' => 48]);
        [$u, $pm] = $this->membre();
        $this->demander($u, $pm, 10000)->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'après la création du compte'));
        $u->forceFill(['created_at' => now()->subHours(49)])->save();
        $this->demander($u->fresh(), $pm, 10000)->assertCreated();
    }

    public function test_recharge_recente_non_retirable_mais_gains_oui(): void
    {
        config(['monetization.withdrawal.topup_hold_hours' => 24]);
        [$u, $pm] = $this->membre(20000);                       // 20 000 de gains
        PaymentTransaction::create(['user_id' => $u->id, 'provider' => 'cinetpay', 'purpose' => 'wallet_topup', 'reference' => 'TOPX1', 'amount' => 15000,
            'currency' => 'XOF', 'status' => 'succeeded', 'credited_at' => now()->subHour()]);
        Wallet::forUser($u)->credit(15000, 'Recharge', 'TOPUP-TOPX1');   // solde 35 000, dont 15 000 bloqués

        $svc = app(\App\Services\WithdrawalService::class);
        $this->assertEquals(15000, $svc->heldBalance($u));
        $this->assertEquals(20000, $svc->withdrawable($u));

        $this->demander($u, $pm, 25000)->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'pas encore retirables'));
        $this->demander($u, $pm, 20000)->assertCreated();

        // après 24 h, la recharge est libérée
        PaymentTransaction::query()->update(['credited_at' => now()->subHours(25)]);
        $this->assertEquals(0, $svc->heldBalance($u));
        $this->demander($u, $pm, 15000)->assertCreated();
    }

    public function test_au_dela_du_seuil_automatique_l_envoi_attend_un_administrateur(): void
    {
        Bus::fake([SendWithdrawalPayout::class]);
        config(['services.cinetpay.api_key' => 'k', 'services.cinetpay.transfer.password' => 'p', 'monetization.withdrawal.auto' => true]);
        [$u, $pm] = $this->membre();
        $this->demander($u, $pm, 100000)->assertCreated();   // égal au seuil : automatique
        Bus::assertDispatched(SendWithdrawalPayout::class, 1);
        $this->demander($u, $pm, 150000)->assertCreated();   // au-dessus : contrôle admin
        Bus::assertDispatched(SendWithdrawalPayout::class, 1);
        $this->assertSame('pending', WithdrawalRequest::latest('id')->first()->status);
    }

    public function test_compte_suspendu_ne_retire_pas(): void
    {
        [$u, $pm] = $this->membre();
        $u->forceFill(['is_banned' => true])->save();
        $this->demander($u->fresh(), $pm, 10000)->assertStatus(403);
    }

    public function test_l_administration_regle_les_plafonds(): void
    {
        $admin = User::factory()->create(); $admin->assignRole('super-admin');
        $this->assertSame(200000, FinanceRates::current()['withdrawal_max']);
        $this->actingAs($admin)->post(route('admin.finance.rates'), array_merge(FinanceRates::current(), ['withdrawal_max' => 50000, 'withdrawal_daily_count' => 1]))->assertRedirect();
        FinanceRates::apply();
        $this->assertSame(50000, (int) config('monetization.withdrawal.max'));
        [$u, $pm] = $this->membre();
        $this->demander($u, $pm, 60000)->assertStatus(422);
        $this->demander($u, $pm, 50000)->assertCreated();
        $this->demander($u, $pm, 5000)->assertStatus(422);
    }
}
