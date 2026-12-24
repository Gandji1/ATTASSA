<?php

namespace Tests\Feature;

use App\Models\PaymentMethod;
use App\Models\PaymentTransaction;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WithdrawalRequest;
use App\Notifications\WithdrawalProcessed;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** Recharge CinetPay (vérification serveur à serveur, idempotente) et retraits validés par un administrateur. */
class PaiementsRetraitsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        config(['services.cinetpay.api_key' => 'cle', 'services.cinetpay.site_id' => '123456',
                'services.cinetpay.base_url' => 'https://api-checkout.cinetpay.com/v2']);
    }

    private function membre(float $solde = 0, string $role = 'user'): User
    {
        $u = User::factory()->create();
        $u->assignRole($role);
        if ($solde > 0) {
            Wallet::forUser($u)->credit($solde, 'Approvisionnement de test');
        }
        return $u->fresh();
    }

    private function fakeInit(): void
    {
        Http::fake(['*/payment' => Http::response(['code' => '201', 'message' => 'CREATED',
            'data' => ['payment_url' => 'https://checkout.cinetpay.test/pay/abc', 'payment_token' => 'tok']])]);
    }

    private function fakeCheck(string $code, string $status, $amount = 1000, string $currency = 'XOF'): void
    {
        Http::fake(['*/payment/check' => Http::response(['code' => $code, 'message' => $status,
            'data' => ['status' => $status, 'amount' => (string) $amount, 'currency' => $currency, 'payment_method' => 'OMCI']])]);
    }

    private function recharge(User $u, int $montant = 1000): PaymentTransaction
    {
        $this->fakeInit();
        $this->actingAs($u)->postJson('/wallet/topup', ['amount' => $montant])
            ->assertCreated()->assertJsonPath('payment_url', 'https://checkout.cinetpay.test/pay/abc');
        return PaymentTransaction::firstOrFail();
    }

    // ───── Recharge ─────

    public function test_la_recharge_cree_une_transaction_en_attente_sans_crediter(): void
    {
        $u  = $this->membre(0);
        $tx = $this->recharge($u);

        $this->assertSame('pending', $tx->status);
        $this->assertEquals(1000, (float) $tx->amount);
        $this->assertEquals(0, (float) Wallet::forUser($u)->balance);
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/payment') && $r['transaction_id'] === $tx->reference
            && $r['amount'] === 1000 && str_contains($r['notify_url'], '/webhooks/cinetpay'));
    }

    public function test_montants_invalides_refuses(): void
    {
        $u = $this->membre();
        $this->fakeInit();
        foreach ([50, 1003, 999999999] as $m) {
            $this->actingAs($u)->postJson('/wallet/topup', ['amount' => $m])->assertStatus(422);
        }
        $this->assertSame(0, PaymentTransaction::count());
    }

    public function test_sans_identifiants_cinetpay_la_recharge_est_indisponible(): void
    {
        config(['services.cinetpay.api_key' => null]);
        $this->actingAs($this->membre())->postJson('/wallet/topup', ['amount' => 1000])->assertStatus(503);
    }

    public function test_cinetpay_hors_service_ne_cree_aucun_credit(): void
    {
        Http::fake(['*' => Http::response(['code' => '500', 'description' => 'KO'], 500)]);
        $u = $this->membre();
        $this->actingAs($u)->postJson('/wallet/topup', ['amount' => 1000])->assertStatus(502);
        $this->assertSame('failed', PaymentTransaction::first()->status);
        $this->assertEquals(0, (float) Wallet::forUser($u)->balance);
    }

    public function test_la_notification_credite_une_seule_fois(): void
    {
        $u  = $this->membre(0);
        $tx = $this->recharge($u);

        $this->fakeCheck('00', 'ACCEPTED');
        // CinetPay peut notifier plusieurs fois, en GET comme en POST.
        $this->post('/webhooks/cinetpay?reference='.$tx->reference)->assertOk();
        $this->get('/webhooks/cinetpay?reference='.$tx->reference)->assertOk();
        $this->post('/webhooks/cinetpay', ['cpm_trans_id' => $tx->reference])->assertOk();

        $this->assertEquals(1000, (float) Wallet::forUser($u)->balance);
        $this->assertSame('succeeded', $tx->fresh()->status);
        $this->assertSame(1, \App\Models\WalletTransaction::where('reference', 'TOPUP-'.$tx->reference)->count());
    }

    public function test_une_notification_falsifiee_ne_credite_rien_si_cinetpay_dit_en_attente(): void
    {
        $u  = $this->membre(0);
        $tx = $this->recharge($u);

        $this->fakeCheck('662', 'WAITING_FOR_CUSTOMER');
        $this->post('/webhooks/cinetpay?reference='.$tx->reference, ['cpm_result' => '00', 'cpm_amount' => '1000'])->assertOk();

        $this->assertEquals(0, (float) Wallet::forUser($u)->balance);
        $this->assertSame('pending', $tx->fresh()->status);
    }

    public function test_un_montant_confirme_different_n_est_pas_credite(): void
    {
        $u  = $this->membre(0);
        $tx = $this->recharge($u);

        $this->fakeCheck('00', 'ACCEPTED', 5);
        $this->post('/webhooks/cinetpay?reference='.$tx->reference)->assertOk();

        $this->assertEquals(0, (float) Wallet::forUser($u)->balance);
        $this->assertSame('AMOUNT_MISMATCH', $tx->fresh()->provider_status);
    }

    public function test_un_paiement_refuse_est_marque_echoue(): void
    {
        $u  = $this->membre(0);
        $tx = $this->recharge($u);

        $this->fakeCheck('600', 'REFUSED');
        $this->post('/webhooks/cinetpay?reference='.$tx->reference)->assertOk();

        $this->assertSame('failed', $tx->fresh()->status);
        $this->assertEquals(0, (float) Wallet::forUser($u)->balance);
    }

    public function test_notification_pour_reference_inconnue_repond_200_sans_effet(): void
    {
        Http::fake();
        $this->post('/webhooks/cinetpay?reference=INCONNU')->assertOk();
        Http::assertNothingSent();
    }

    public function test_erreur_reseau_pendant_la_verification_demande_un_nouvel_appel(): void
    {
        $u  = $this->membre(0);
        $tx = $this->recharge($u);

        Http::fake(['*' => Http::response('boom', 500)]);
        $this->post('/webhooks/cinetpay?reference='.$tx->reference)->assertStatus(500);
        $this->assertEquals(0, (float) Wallet::forUser($u)->balance);
        $this->assertSame('pending', $tx->fresh()->status);
    }

    public function test_le_retour_client_credite_et_redirige(): void
    {
        $u  = $this->membre(0);
        $tx = $this->recharge($u);

        $this->fakeCheck('00', 'ACCEPTED');
        $this->actingAs($u)->post('/wallet/topup/return?reference='.$tx->reference)
            ->assertRedirect(route('wallet.index'))->assertSessionHas('success');
        $this->assertEquals(1000, (float) Wallet::forUser($u)->balance);
    }

    public function test_on_ne_peut_pas_regler_le_paiement_d_un_autre_membre(): void
    {
        $a  = $this->membre(0);
        $b  = $this->membre(0);
        $tx = $this->recharge($a);

        // Le paiement d'autrui n'est jamais réglé : on est renvoyé au portefeuille, rien n'est crédité
        $this->actingAs($b)->get('/wallet/topup/return?reference='.$tx->reference)
            ->assertRedirect(route('wallet.index'))->assertSessionHas('error');
        $this->assertEquals(0, (float) Wallet::forUser($b)->balance);
        $this->assertEquals(0, (float) Wallet::forUser($a)->balance);
        $this->assertSame('pending', $tx->fresh()->status);
    }

    // ───── Retraits ─────

    private function memberWithMethod(float $solde): array
    {
        $u = $this->membre($solde);
        Wallet::forUser($u)->update(['pin_hash' => bcrypt('1234')]);
        $pm = PaymentMethod::create(['user_id' => $u->id, 'type' => 'mobile_money', 'provider' => 'Orange Money', 'phone' => '+2250700000000', 'name' => 'Mon OM']);
        return [$u->fresh(), $pm];
    }

    public function test_la_demande_de_retrait_debite_et_cree_une_demande_en_attente(): void
    {
        [$u, $pm] = $this->memberWithMethod(20000);

        $this->actingAs($u)->postJson('/wallet/withdraw', ['amount' => 8000, 'payment_method_id' => $pm->id, 'pin' => '1234'])
            ->assertCreated()->assertJsonPath('balance', '12000.00');

        $w = WithdrawalRequest::firstOrFail();
        $this->assertSame('pending', $w->status);
        $this->assertEquals(8000, (float) $w->net_amount);
        $this->assertSame('+2250700000000', $w->destination['phone']);
    }

    public function test_retrait_refuse_pin_faux_solde_insuffisant_montant_minimum_ou_moyen_d_autrui(): void
    {
        [$u, $pm] = $this->memberWithMethod(20000);
        [, $autrePm] = $this->memberWithMethod(0);

        $this->actingAs($u)->postJson('/wallet/withdraw', ['amount' => 8000, 'payment_method_id' => $pm->id, 'pin' => '0000'])->assertStatus(400);
        $this->actingAs($u)->postJson('/wallet/withdraw', ['amount' => 50000, 'payment_method_id' => $pm->id, 'pin' => '1234'])->assertStatus(400);
        $this->actingAs($u)->postJson('/wallet/withdraw', ['amount' => 1000, 'payment_method_id' => $pm->id, 'pin' => '1234'])->assertStatus(422);
        $this->actingAs($u)->postJson('/wallet/withdraw', ['amount' => 8000, 'payment_method_id' => $autrePm->id, 'pin' => '1234'])->assertNotFound();

        $this->assertSame(0, WithdrawalRequest::count());
        $this->assertEquals(20000, (float) Wallet::forUser($u)->balance);
    }

    public function test_un_admin_marque_le_retrait_paye_et_le_membre_est_notifie(): void
    {
        Notification::fake();
        [$u, $pm] = $this->memberWithMethod(20000);
        $this->actingAs($u)->postJson('/wallet/withdraw', ['amount' => 8000, 'payment_method_id' => $pm->id, 'pin' => '1234'])->assertCreated();
        $w = WithdrawalRequest::firstOrFail();

        $admin = $this->membre(0, 'admin');
        $this->actingAs($admin)->post(route('admin.finance.withdrawals.pay', $w), ['payout_reference' => 'OM-778'])->assertRedirect();
        $this->actingAs($admin)->post(route('admin.finance.withdrawals.pay', $w))->assertStatus(409);   // pas de double traitement

        $this->assertSame('paid', $w->fresh()->status);
        $this->assertSame('OM-778', $w->fresh()->payout_reference);
        $this->assertEquals(12000, (float) Wallet::forUser($u)->balance);
        $this->assertEquals(8000, (float) $u->wallet->fresh()->total_withdrawn);
        Notification::assertSentTo($u, WithdrawalProcessed::class);
    }

    public function test_un_refus_rembourse_integralement_une_seule_fois(): void
    {
        [$u, $pm] = $this->memberWithMethod(20000);
        $this->actingAs($u)->postJson('/wallet/withdraw', ['amount' => 8000, 'payment_method_id' => $pm->id, 'pin' => '1234'])->assertCreated();
        $w = WithdrawalRequest::firstOrFail();

        $admin = $this->membre(0, 'super-admin');
        $this->actingAs($admin)->post(route('admin.finance.withdrawals.reject', $w), ['reason' => 'Numéro invalide'])->assertRedirect();
        $this->actingAs($admin)->post(route('admin.finance.withdrawals.reject', $w), ['reason' => 'Encore'])->assertStatus(409);
        $this->actingAs($admin)->post(route('admin.finance.withdrawals.pay', $w))->assertStatus(409);

        $this->assertSame('rejected', $w->fresh()->status);
        $this->assertEquals(20000, (float) Wallet::forUser($u)->balance);
    }

    public function test_seuls_les_administrateurs_gerent_les_retraits(): void
    {
        [$u, $pm] = $this->memberWithMethod(20000);
        $this->actingAs($u)->postJson('/wallet/withdraw', ['amount' => 8000, 'payment_method_id' => $pm->id, 'pin' => '1234'])->assertCreated();
        $w = WithdrawalRequest::firstOrFail();

        $this->actingAs($u)->post(route('admin.finance.withdrawals.pay', $w))->assertForbidden();
        $this->actingAs($this->membre(0, 'moderator'))->post(route('admin.finance.withdrawals.pay', $w))->assertForbidden();
        $this->actingAs($this->membre(0, 'moderator'))->get('/admin/finance')->assertForbidden();
        $this->actingAs($this->membre(0, 'admin'))->get('/admin/finance')->assertOk()->assertSee('Retraits à traiter');
        $this->assertSame('pending', $w->fresh()->status);
    }

    public function test_la_page_portefeuille_s_affiche(): void
    {
        [$u] = $this->memberWithMethod(100);
        $this->actingAs($u)->get('/wallet')->assertOk()->assertSee('Demander un retrait');
    }
}
