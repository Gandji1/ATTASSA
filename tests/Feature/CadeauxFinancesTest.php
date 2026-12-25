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
use App\Models\WalletTransaction;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/** Petits cadeaux (10 et 25 XOF) et comptabilité : chaque franc débité est retrouvable (bénéficiaire + commission). */
class CadeauxFinancesTest extends TestCase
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

    private function live(User $host)
    {
        return $host->lives()->create(['title' => 'T', 'privacy' => 'public', 'status' => 'live', 'stream_key' => bin2hex(random_bytes(8)),
            'liveable_type' => User::class, 'liveable_id' => $host->id, 'started_at' => now()]);
    }

    private function riche(float $solde): User
    {
        $u = User::factory()->create();
        if ($solde > 0) Wallet::forUser($u)->credit($solde, 'Recharge de test');
        return $u;
    }

    private function solde(User $u): float { return (float) Wallet::forUser($u)->fresh()->balance; }

    public function test_le_catalogue_propose_des_cadeaux_a_10_et_25_francs_en_premier(): void
    {
        $gifts = config('live.gifts');
        $this->assertSame(10, $gifts['confetti']['price']);
        $this->assertSame(25, $gifts['clap']['price']);
        $prices = array_column($gifts, 'price');
        $sorted = $prices; sort($sorted);
        $this->assertSame($sorted, $prices, 'Le catalogue est classé du moins cher au plus cher');
        $this->assertSame(10, min($prices));

        $fan = $this->riche(100);
        $this->actingAs($fan)->getJson('/live/badges')->assertOk()->assertJsonPath('gifts.confetti.price', 10)->assertJsonPath('balance', 100);
    }

    public function test_un_cadeau_de_10_francs_debite_credite_et_enregistre_la_commission(): void
    {
        $host = $this->riche(0); $fan = $this->riche(100);
        $live = $this->live($host);

        $this->actingAs($fan)->postJson("/live/{$live->id}/badges", ['badge_type' => 'confetti', 'quantity' => 3])->assertOk()
            ->assertJsonPath('gift.amount', 30)->assertJsonPath('balance', 70);

        $this->assertEquals(70, $this->solde($fan));
        $this->assertEquals(24, $this->solde($host), '80 % de 30 XOF');
        $rev = PlatformRevenue::sole();
        $this->assertSame('cadeau_live', $rev->source);
        $this->assertEquals([30, 24, 6], [(float) $rev->gross, (float) $rev->payee_amount, (float) $rev->commission]);
        $this->assertSame($fan->id, $rev->payer_id);
        $this->assertSame($host->id, $rev->payee_id);
        $this->assertEquals(30, (float) LiveBadge::sum('amount'));
    }

    public function test_solde_insuffisant_ne_laisse_aucune_trace_comptable(): void
    {
        $host = $this->riche(0); $fan = $this->riche(20);
        $live = $this->live($host);

        $this->actingAs($fan)->postJson("/live/{$live->id}/badges", ['badge_type' => 'clap'])->assertStatus(400);   // 25 XOF > 20 XOF
        $this->assertSame(0, PlatformRevenue::count());
        $this->assertSame(0, LiveBadge::count());
        $this->assertEquals(20, $this->solde($fan));
        $this->actingAs($fan)->postJson("/live/{$live->id}/badges", ['badge_type' => 'confetti', 'quantity' => 2])->assertOk();   // 20 XOF pile
        $this->assertEquals(0, $this->solde($fan));
    }

    public function test_aucun_franc_ne_se_perd_somme_des_debits_egale_credits_plus_commissions(): void
    {
        $host = $this->riche(0); [$a, $b] = [$this->riche(5000), $this->riche(5000)];
        $live = $this->live($host);
        $this->actingAs($a)->postJson("/live/{$live->id}/badges", ['badge_type' => 'rose', 'quantity' => 7])->assertOk();
        $this->actingAs($b)->postJson("/live/{$live->id}/badges", ['badge_type' => 'clap', 'quantity' => 13])->assertOk();
        $this->actingAs($a)->postJson("/live/{$live->id}/badges", ['badge_type' => 'confetti', 'quantity' => 1])->assertOk();

        $debits  = (float) WalletTransaction::where('type', 'debit')->sum('amount');
        $credits = (float) WalletTransaction::where('type', 'credit')->where('description', 'like', 'Cadeau reçu%')->sum('amount');
        $commission = (float) PlatformRevenue::sum('commission');
        $this->assertEqualsWithDelta($debits, $credits + $commission, 0.001);
        $this->assertEquals(7 * 50 + 13 * 25 + 10, $debits);
        $this->assertEquals(3, PlatformRevenue::count());
    }

    public function test_la_page_finances_de_l_admin_affiche_les_commissions(): void
    {
        $host = $this->riche(0); $fan = $this->riche(1000);
        $this->actingAs($fan)->postJson("/live/{$this->live($host)->id}/badges", ['badge_type' => 'crown'])->assertOk();

        $admin = User::factory()->create(); $admin->assignRole('admin');
        $this->actingAs($admin)->get('/admin/finance')->assertOk()->assertSee('Commissions d')->assertSee('Cadeaux de live')->assertSee('200');
    }

    public function test_l_admin_offre_des_credits_traces_et_comptes_en_depense(): void
    {
        $admin = User::factory()->create(); $admin->assignRole('admin');
        $membre = User::factory()->create(['phone' => '+22997001122']);

        $this->actingAs($admin)->post('/admin/finance/grant', ['member' => '+229 97 00 11 22', 'amount' => 500, 'reason' => 'Test des cadeaux'])->assertRedirect();
        $this->assertEquals(500, $this->solde($membre));
        $this->assertDatabaseHas('platform_revenues', ['source' => 'credit_offert', 'payee_id' => $membre->id, 'commission' => -500]);
        $this->assertDatabaseHas('activity_logs', ['action' => 'admin_wallet_grant']);

        $this->actingAs($admin)->post('/admin/finance/grant', ['member' => 'inconnu@nulle-part.test', 'amount' => 500, 'reason' => 'x'])->assertSessionHasErrors('member');
        $this->assertEquals(500, $this->solde($membre));

        // Les modérateurs et les membres n'ont pas accès à l'argent
        $mod = User::factory()->create(); $mod->assignRole('moderator');
        $this->actingAs($mod)->post('/admin/finance/grant', ['member' => (string) $membre->id, 'amount' => 500, 'reason' => 'x'])->assertForbidden();
        $simple = User::factory()->create(); $simple->assignRole('user');
        $this->actingAs($simple)->post('/admin/finance/grant', ['member' => (string) $membre->id, 'amount' => 500, 'reason' => 'x'])->assertForbidden();
        $this->assertEquals(500, $this->solde($membre));
    }

    private function entrer(User $u, $live): void
    {
        \App\Models\LiveViewer::create(['live_id' => $live->id, 'user_id' => $u->id, 'joined_at' => now()]);
    }

    public function test_l_hote_offre_un_cadeau_a_un_spectateur_present(): void
    {
        $host = $this->riche(1000); $fan = $this->riche(0); $autre = $this->riche(0);
        $live = $this->live($host);
        $this->entrer($fan, $live);

        // L'audience (l'œil) est visible de ceux qui peuvent regarder ce live, et ne contient que les présents
        $this->actingAs($host)->getJson("/live/{$live->id}/audience")->assertOk()->assertJsonCount(1)->assertJsonPath('0.id', $fan->id);
        $this->actingAs($fan)->getJson("/live/{$live->id}/audience")->assertOk()->assertJsonCount(1);
        \App\Models\UserBlock::create(['blocker_id' => $host->id, 'blocked_id' => $autre->id]);
        $this->actingAs($autre)->getJson("/live/{$live->id}/audience")->assertForbidden();

        $r = $this->actingAs($host)->postJson("/live/{$live->id}/badges", ['badge_type' => 'rose', 'quantity' => 2, 'to_user' => $fan->id])->assertOk()
            ->assertJsonPath('gift.from_host', true)->assertJsonPath('gift.recipient_id', $fan->id);

        $this->assertEquals(900, $r->json('balance'));
        $this->assertEquals(900, $this->solde($host));
        $this->assertEquals(80, $this->solde($fan), '80 % de 100 XOF');
        $this->assertEquals(20, (float) PlatformRevenue::sole()->commission);
        $this->assertEquals(0, (float) $live->fresh()->gifts_total, 'Ce n\'est pas un cadeau reçu : ni objectif ni total du live');
        $this->assertSame(1, $fan->notifications()->count());
        Event::assertDispatched(LiveGiftEvent::class, fn ($e) => $e->payload['from_host'] === true && $e->payload['recipient_id'] === $fan->id);
        $this->assertSame([], app(\App\Services\Live\LiveStateService::class)->topGifters($live), 'Les cadeaux de l\'hôte ne figurent pas parmi les meilleurs donateurs');
    }

    public function test_l_hote_ne_peut_pas_offrir_a_un_absent_a_lui_meme_ou_sans_destinataire_ni_sans_solde(): void
    {
        $host = $this->riche(1000); $fan = $this->riche(0); $absent = $this->riche(0); $parti = $this->riche(0);
        $live = $this->live($host);
        $this->entrer($fan, $live);
        \App\Models\LiveViewer::create(['live_id' => $live->id, 'user_id' => $parti->id, 'joined_at' => now()->subMinutes(5), 'left_at' => now()]);

        $this->actingAs($host)->postJson("/live/{$live->id}/badges", ['badge_type' => 'rose'])->assertStatus(422);
        $this->actingAs($host)->postJson("/live/{$live->id}/badges", ['badge_type' => 'rose', 'to_user' => $host->id])->assertStatus(422);
        $this->actingAs($host)->postJson("/live/{$live->id}/badges", ['badge_type' => 'rose', 'to_user' => $absent->id])->assertStatus(422);
        $this->actingAs($host)->postJson("/live/{$live->id}/badges", ['badge_type' => 'rose', 'to_user' => $parti->id])->assertStatus(422);
        $this->assertEquals(1000, $this->solde($host));

        $pauvre = $this->live($this->riche(5));
        $this->entrer($fan, $pauvre);
        $this->actingAs($pauvre->user)->postJson("/live/{$pauvre->id}/badges", ['badge_type' => 'crown', 'to_user' => $fan->id])->assertStatus(400);
        $this->assertSame(0, LiveBadge::count());
    }

    public function test_un_spectateur_ne_peut_pas_se_faire_passer_pour_l_hote_avec_to_user(): void
    {
        $host = $this->riche(0); $fan = $this->riche(1000); $copain = $this->riche(0);
        $live = $this->live($host);
        $this->entrer($copain, $live);
        $this->actingAs($fan)->postJson("/live/{$live->id}/badges", ['badge_type' => 'rose', 'to_user' => $copain->id])->assertOk();
        $this->assertEquals(0, $this->solde($copain));
        $this->assertEquals(40, $this->solde($host), 'Le cadeau va toujours à l\'hôte quand c\'est un spectateur qui l\'envoie');
    }
}
