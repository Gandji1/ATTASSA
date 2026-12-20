<?php

namespace Tests\Feature;

use App\Events\LiveGiftEvent;
use App\Events\LiveReactionEvent;
use App\Events\LiveSignal;
use App\Events\LiveStateChanged;
use App\Models\LiveBadge;
use App\Models\PaymentMethod;
use App\Models\PlatformRevenue;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WithdrawalRequest;
use App\Notifications\WithdrawalProcessed;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * Parcours complet de la rémunération d'un créateur : un fan envoie des cadeaux pendant un live,
 * le créateur reçoit 80 %, la plateforme 20 % (registre), le créateur demande un retrait protégé par PIN,
 * l'administrateur le paie (ou le refuse et le créateur est remboursé). Chaque franc est retrouvable.
 */
class RemunerationLiveBoutEnBoutTest extends TestCase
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
        Http::fake();
    }

    private function parcours(): array
    {
        $host = User::factory()->create(); $host->assignRole('user');
        Wallet::forUser($host)->update(['pin_hash' => bcrypt('4321')]);
        $pm = PaymentMethod::create(['user_id' => $host->id, 'type' => 'mobile_money', 'provider' => 'Wave', 'phone' => '+2250700000000', 'name' => 'Mon Wave']);
        $fan = User::factory()->create(); $fan->assignRole('user');
        Wallet::forUser($fan)->credit(10000, 'Recharge de test');
        $live = $host->lives()->create(['title' => 'Live', 'privacy' => 'public', 'status' => 'live', 'stream_key' => bin2hex(random_bytes(8)),
            'liveable_type' => User::class, 'liveable_id' => $host->id, 'started_at' => now()]);
        return [$host->fresh(), $fan->fresh(), $live, $pm];
    }

    private function solde(User $u): float { return (float) Wallet::forUser($u)->fresh()->balance; }

    public function test_cadeaux_puis_retrait_paye_par_l_admin(): void
    {
        Notification::fake();
        [$host, $fan, $live, $pm] = $this->parcours();

        // 1) le fan envoie 2 × Lion (5 000) + 1 × Cœur (100) = 10 100 > solde 10 000 → refusé, puis 1 Lion + 1 Lion
        $this->actingAs($fan)->postJson("/live/{$live->id}/badges", ['badge_type' => 'lion', 'quantity' => 2])->assertOk()
            ->assertJsonPath('gift.amount', 10000)->assertJsonPath('balance', 0);
        $this->actingAs($fan)->postJson("/live/{$live->id}/badges", ['badge_type' => 'heart', 'quantity' => 1])->assertStatus(400);

        // 2) 80 % pour le créateur, 20 % pour la plateforme, registre cohérent
        $this->assertEquals(8000, $this->solde($host));
        $rev = PlatformRevenue::sole();
        $this->assertEquals([10000, 8000, 2000], [(float) $rev->gross, (float) $rev->payee_amount, (float) $rev->commission]);
        $this->assertEquals(10000, (float) LiveBadge::sum('amount'));


        // 3) à la fin du live, le résumé affiche les gains du créateur
        $this->actingAs($host)->postJson("/live/{$live->id}/end")->assertOk()->assertJsonPath('summary.earned', 8000)->assertJsonPath('summary.commission', 2000);

        // 4) le créateur demande un retrait (PIN obligatoire), son solde est débité immédiatement
        $this->actingAs($host)->postJson('/wallet/withdraw', ['amount' => 8000, 'payment_method_id' => $pm->id, 'pin' => '0000'])->assertStatus(400);
        $this->actingAs($host)->postJson('/wallet/withdraw', ['amount' => 8000, 'payment_method_id' => $pm->id, 'pin' => '4321'])->assertCreated();
        $this->assertEquals(0, $this->solde($host));
        $w = WithdrawalRequest::sole();
        $this->assertSame('pending', $w->status);

        // 5) l'admin paie : statut payé, créateur notifié, pas de double paiement
        $admin = User::factory()->create(); $admin->assignRole('admin');
        $this->actingAs($admin)->post(route('admin.finance.withdrawals.pay', $w), ['payout_reference' => 'WAVE-1'])->assertRedirect();
        $this->assertSame('paid', $w->fresh()->status);
        $this->assertEquals(8000, (float) Wallet::forUser($host)->fresh()->total_withdrawn);
        Notification::assertSentTo($host, WithdrawalProcessed::class);
        $this->actingAs($admin)->post(route('admin.finance.withdrawals.pay', $w))->assertStatus(409);
    }

    public function test_retrait_refuse_le_createur_est_rembourse(): void
    {
        Notification::fake();
        [$host, $fan, $live, $pm] = $this->parcours();
        $this->actingAs($fan)->postJson("/live/{$live->id}/badges", ['badge_type' => 'lion', 'quantity' => 2])->assertOk();
        $this->actingAs($host)->postJson('/wallet/withdraw', ['amount' => 8000, 'payment_method_id' => $pm->id, 'pin' => '4321'])->assertCreated();
        $w = WithdrawalRequest::sole();

        $admin = User::factory()->create(); $admin->assignRole('admin');
        $this->actingAs($admin)->post(route('admin.finance.withdrawals.reject', $w), ['reason' => 'Numéro invalide'])->assertRedirect();
        $this->assertSame('rejected', $w->fresh()->status);
        $this->assertEquals(8000, $this->solde($host));
    }

    public function test_avec_un_solde_vide_le_cadeau_est_refuse_et_rien_n_est_enregistre(): void
    {
        [$host, $fan, $live] = $this->parcours();
        $pauvre = User::factory()->create(); $pauvre->assignRole('user');
        $this->actingAs($pauvre)->postJson("/live/{$live->id}/badges", ['badge_type' => 'confetti', 'quantity' => 1])->assertStatus(400);
        $this->assertSame(0, LiveBadge::count());
    }
}
