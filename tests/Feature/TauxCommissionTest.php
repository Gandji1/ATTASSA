<?php

namespace Tests\Feature;

use App\Events\LiveGiftEvent;
use App\Events\LiveReactionEvent;
use App\Events\LiveSignal;
use App\Events\LiveStateChanged;
use App\Models\LiveBadge;
use App\Models\PlatformRevenue;
use App\Models\User;
use App\Models\Wallet;
use App\Services\FinanceRates;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/** L'administration règle les commissions ; le gain net de l'hôte est crédité tout de suite et visible au bilan du live. */
class TauxCommissionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        Cache::flush();
        config(['services.livekit' => ['url' => 'wss://lk.test', 'api_url' => null, 'api_key' => 'APItestkey',
            'api_secret' => 'secret-de-test-assez-long-pour-hs256-0123456789', 'token_ttl' => 7200, 'call_room_max' => 12]]);
        Event::fake([LiveStateChanged::class, LiveSignal::class, LiveGiftEvent::class, LiveReactionEvent::class, \App\Events\LiveMessageEvent::class]);
        \Illuminate\Support\Facades\Http::fake();
    }

    private function admin(): User { $u = User::factory()->create(); $u->assignRole('admin'); return $u; }
    private function live(User $host) { return $host->lives()->create(['title' => 'T', 'privacy' => 'public', 'status' => 'live', 'stream_key' => bin2hex(random_bytes(8)), 'liveable_type' => User::class, 'liveable_id' => $host->id, 'started_at' => now()]); }
    private function solde(User $u): float { return (float) Wallet::forUser($u)->fresh()->balance; }

    private function taux(array $over = []): array
    {
        return array_merge(['live_gift' => 20, 'stars' => 20, 'page_subscription' => 15, 'event_ticket' => 5, 'tip' => 5, 'withdrawal_fee' => 0, 'withdrawal_min' => 5000], $over);
    }

    public function test_un_administrateur_change_la_commission_des_cadeaux_et_elle_s_applique_aussitot(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->post('/admin/finance/rates', $this->taux(['live_gift' => 30]))->assertSessionHasNoErrors()->assertRedirect();
        $this->assertEquals(30, FinanceRates::current()['live_gift']);

        $host = User::factory()->create(); $fan = User::factory()->create();
        Wallet::forUser($fan)->credit(1000, 'Recharge');
        $live = $this->live($host);
        FinanceRates::apply();   // ce que fait chaque nouvelle requête
        $this->actingAs($fan)->postJson("/live/{$live->id}/badges", ['badge_type' => 'rose'])->assertOk();   // rose = 50 XOF
        $this->assertEqualsWithDelta(35.0, $this->solde($host), 0.01);                       // 70 % de 50
        $this->assertEqualsWithDelta(15.0, (float) PlatformRevenue::where('source', 'cadeau_live')->sum('commission'), 0.01);
        $this->assertEqualsWithDelta(35.0, (float) LiveBadge::first()->creator_amount, 0.01);
    }

    public function test_le_bilan_du_live_donne_le_gain_net_et_la_commission(): void
    {
        $host = User::factory()->create(); $fan = User::factory()->create();
        Wallet::forUser($fan)->credit(1000, 'Recharge');
        $live = $this->live($host);
        $this->actingAs($fan)->postJson("/live/{$live->id}/badges", ['badge_type' => 'rose'])->assertOk();
        $s = app(\App\Services\Live\LiveStateService::class)->summary($live->fresh());
        $this->assertEqualsWithDelta(50.0, $s['gifts_total'], 0.01);
        $this->assertEqualsWithDelta(40.0, $s['earned'], 0.01);
        $this->assertEqualsWithDelta(10.0, $s['commission'], 0.01);
        $this->assertEquals(20.0, $s['commission_percent']);
        $this->assertEqualsWithDelta($s['earned'], $this->solde($host), 0.01, 'le gain affiché est exactement ce qui est dans le portefeuille');
    }

    public function test_les_retraits_suivent_le_minimum_et_les_frais_regles_par_l_administration(): void
    {
        $this->actingAs($this->admin())->post('/admin/finance/rates', $this->taux(['withdrawal_min' => 2000, 'withdrawal_fee' => 2]))->assertSessionHasNoErrors();
        FinanceRates::apply();
        $this->assertSame(2000, (int) config('monetization.withdrawal.min'));
        $this->assertEquals(2.0, (float) config('monetization.withdrawal.fee_percent'));
    }

    public function test_les_taux_aberrants_sont_refuses_et_un_membre_ordinaire_ne_peut_rien_changer(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->post('/admin/finance/rates', $this->taux(['live_gift' => 95]))->assertSessionHasErrors('live_gift');
        $this->actingAs($admin)->post('/admin/finance/rates', $this->taux(['tip' => -1]))->assertSessionHasErrors('tip');
        $membre = User::factory()->create(); $membre->assignRole('user');
        $this->actingAs($membre)->post('/admin/finance/rates', $this->taux())->assertForbidden();
        $this->assertEquals(20, FinanceRates::current()['live_gift']);
    }

    public function test_la_page_finances_affiche_les_taux_et_la_tresorerie(): void
    {
        $this->actingAs($this->admin())->get('/admin/finance')->assertOk()->assertSee('Taux de commission et retraits')->assertSee('Trésorerie');
    }
}
