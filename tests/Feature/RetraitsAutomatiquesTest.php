<?php

namespace Tests\Feature;

use App\Jobs\SendWithdrawalPayout;
use App\Models\PaymentMethod;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WithdrawalRequest;
use App\Notifications\WithdrawalProcessed;
use App\Services\Payments\CinetPayTransferGateway;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * Retraits Mobile Money envoyés automatiquement par CinetPay Transfert (réponses de CinetPay simulées) :
 * envoi unique, statut vérifié côté serveur, remboursement si l'opérateur refuse, repli manuel si l'envoi échoue.
 */
class RetraitsAutomatiquesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        Cache::flush();
        config(['services.cinetpay.api_key' => 'apikey-test', 'services.cinetpay.transfer.password' => 'mdp-transfert',
            'services.cinetpay.transfer.base_url' => 'https://transfer.test/v1', 'monetization.withdrawal.auto' => true]);
    }

    private function membre(string $phone = '+2290197441542', float $solde = 20000): array
    {
        $u = User::factory()->create(); $u->assignRole('user');
        Wallet::forUser($u)->credit($solde, 'Gains')->save ?? null;
        Wallet::forUser($u)->update(['pin_hash' => bcrypt('1234')]);
        $pm = PaymentMethod::create(['user_id' => $u->id, 'type' => 'mobile_money', 'provider' => 'MTN MoMo', 'phone' => $phone, 'name' => 'Mon MoMo']);
        return [$u->fresh(), $pm];
    }

    private function demander(User $u, PaymentMethod $pm, int $montant = 8000)
    {
        return $this->actingAs($u)->postJson('/wallet/withdraw', ['amount' => $montant, 'payment_method_id' => $pm->id, 'pin' => '1234']);
    }

    private function fakeCinetPay(string $traitement = 'PENDING', int $codeEnvoi = 0, ?string $check = null): void
    {
        Http::fake([
            'transfer.test/v1/auth/login' => Http::response(['code' => 0, 'message' => 'OPERATION_SUCCES', 'data' => ['token' => 'tok123']]),
            'transfer.test/v1/transfer/contact*' => Http::response(['code' => 0, 'data' => [[['code' => 0, 'status' => 'OPERATION_SUCCES']]]]),
            'transfer.test/v1/transfer/money/send/contact*' => Http::response(['code' => 0, 'data' => [[['code' => $codeEnvoi, 'status' => $codeEnvoi ? 'INSUFFICIENT_BALANCE' : 'OPERATION_SUCCES', 'transaction_id' => 'CP-TR-1', 'treatment_status' => $traitement]]]]),
            'transfer.test/v1/transfer/check/money*' => Http::response(['code' => 0, 'data' => [['transaction_id' => 'CP-TR-1', 'treatment_status' => $check ?? $traitement]]]),
        ]);
    }

    public function test_le_numero_est_decoupe_en_indicatif_et_numero_local(): void
    {
        $this->assertSame(['229', '0197441542'], CinetPayTransferGateway::splitPhone('+2290197441542'));
        $this->assertSame(['225', '0707070707'], CinetPayTransferGateway::splitPhone('+225 07 07 07 07 07'));
        $this->assertNull(CinetPayTransferGateway::splitPhone('+33612345678'), 'pays non pris en charge');
        $this->assertNull(CinetPayTransferGateway::splitPhone('123'));
    }

    public function test_un_retrait_mobile_money_part_automatiquement_et_est_paye_apres_verification(): void
    {
        Notification::fake();
        $this->fakeCinetPay('PENDING', check: 'VAL');
        [$u, $pm] = $this->membre();

        $this->demander($u, $pm)->assertCreated();   // file synchrone en test : l'envoi a déjà eu lieu

        $w = WithdrawalRequest::sole();
        $this->assertSame('processing', $w->status);
        $this->assertSame('CP-TR-1', $w->payout_reference);
        Http::assertSent(fn ($r) => str_contains($r->url(), '/transfer/money/send/contact') && str_contains(urldecode($r->body()), '"client_transaction_id":"'.$w->reference.'"')
            && str_contains(urldecode($r->body()), '"amount":8000') && str_contains(urldecode($r->body()), '"prefix":"229"') && str_contains(urldecode($r->body()), '"phone":"0197441542"'));

        // CinetPay notifie : on relit le statut chez CinetPay (VAL) puis on solde
        $this->post('/webhooks/cinetpay-transfer', ['client_transaction_id' => $w->reference, 'treatment_status' => 'VAL'])->assertOk();
        $this->assertSame('paid', $w->fresh()->status);
        $this->assertEquals(8000, (float) Wallet::forUser($u)->fresh()->total_withdrawn);
        $this->assertEquals(12000, (float) Wallet::forUser($u)->fresh()->balance);
        Notification::assertSentTo($u, WithdrawalProcessed::class);

        // notification reçue deux fois : aucun effet
        $this->post('/webhooks/cinetpay-transfer', ['client_transaction_id' => $w->reference])->assertOk();
        $this->assertEquals(8000, (float) Wallet::forUser($u)->fresh()->total_withdrawn);
    }

    public function test_la_notification_seule_ne_suffit_pas_le_statut_vient_de_la_verification(): void
    {
        $this->fakeCinetPay('PENDING', check: 'PENDING');
        [$u, $pm] = $this->membre();
        $this->demander($u, $pm)->assertCreated();
        $w = WithdrawalRequest::sole();

        // un faux « VAL » envoyé par un tiers : CinetPay répond toujours PENDING → rien ne change
        $this->post('/webhooks/cinetpay-transfer', ['client_transaction_id' => $w->reference, 'treatment_status' => 'VAL'])->assertOk();
        $this->assertSame('processing', $w->fresh()->status);
        $this->assertEquals(0, (float) Wallet::forUser($u)->fresh()->total_withdrawn);
    }

    public function test_si_l_operateur_refuse_le_membre_est_rembourse(): void
    {
        Notification::fake();
        $this->fakeCinetPay('PENDING', check: 'REJ');
        [$u, $pm] = $this->membre();
        $this->demander($u, $pm)->assertCreated();
        $w = WithdrawalRequest::sole();
        $this->assertEquals(12000, (float) Wallet::forUser($u)->fresh()->balance);

        $this->artisan('withdrawals:sync')->assertSuccessful();   // le contrôle périodique voit le refus
        $this->assertSame('processing', $w->fresh()->status, 'trop récent : pas encore contrôlé');
        $w->forceFill(['updated_at' => now()->subMinutes(5)])->saveQuietly();
        $this->artisan('withdrawals:sync')->assertSuccessful();

        $this->assertSame('rejected', $w->fresh()->status);
        $this->assertEquals(20000, (float) Wallet::forUser($u)->fresh()->balance, 'remboursement intégral');
        Notification::assertSentTo($u, WithdrawalProcessed::class);
    }

    public function test_refus_immediat_de_cinetpay_le_retrait_reste_a_traiter_avec_la_raison(): void
    {
        $this->fakeCinetPay(codeEnvoi: 602);   // solde de transfert insuffisant
        [$u, $pm] = $this->membre();
        $this->demander($u, $pm)->assertCreated();

        $w = WithdrawalRequest::sole();
        $this->assertSame('pending', $w->status);
        $this->assertStringContainsString('602', $w->payout_error);
        $this->assertEquals(12000, (float) Wallet::forUser($u)->fresh()->balance, 'l\'argent n\'est ni perdu ni rendu : un admin décide');

        // l'admin peut encore payer à la main ou refuser
        $admin = User::factory()->create(); $admin->assignRole('admin');
        $this->actingAs($admin)->post(route('admin.finance.withdrawals.pay', $w), ['payout_reference' => 'MANUEL-1'])->assertRedirect();
        $this->assertSame('paid', $w->fresh()->status);
        $this->assertNull($w->fresh()->payout_error);
    }

    public function test_sans_mot_de_passe_de_transfert_tout_reste_manuel(): void
    {
        Bus::fake();
        config(['services.cinetpay.transfer.password' => null]);
        [$u, $pm] = $this->membre();
        $this->demander($u, $pm)->assertCreated();
        Bus::assertNotDispatched(SendWithdrawalPayout::class);
        $this->assertSame('pending', WithdrawalRequest::sole()->status);
    }

    public function test_numero_d_un_pays_non_pris_en_charge_reste_manuel(): void
    {
        Bus::fake();
        [$u, $pm] = $this->membre('+33612345678');
        $this->demander($u, $pm)->assertCreated();
        Bus::assertNotDispatched(SendWithdrawalPayout::class);
    }

    public function test_un_retrait_n_est_jamais_envoye_deux_fois(): void
    {
        $this->fakeCinetPay('PENDING');
        [$u, $pm] = $this->membre();
        $this->demander($u, $pm)->assertCreated();
        $w = WithdrawalRequest::sole();

        SendWithdrawalPayout::dispatchSync($w->id);
        SendWithdrawalPayout::dispatchSync($w->id);
        Http::assertSentCount(3);   // connexion + contact + envoi, une seule fois
    }

    public function test_le_montant_doit_etre_un_multiple_de_5(): void
    {
        [$u, $pm] = $this->membre();
        $this->demander($u, $pm, 8003)->assertStatus(422);
        $this->assertSame(0, WithdrawalRequest::count());
    }

    public function test_la_notification_pour_un_retrait_inconnu_ou_sans_configuration_repond_200(): void
    {
        $this->post('/webhooks/cinetpay-transfer', ['client_transaction_id' => 'INCONNU'])->assertOk();
        $this->post('/webhooks/cinetpay-transfer')->assertOk();
    }
}
