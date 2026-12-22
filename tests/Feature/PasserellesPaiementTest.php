<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\PaymentMethod;
use App\Models\PaymentProvider;
use App\Models\PaymentTransaction;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WithdrawalRequest;
use App\Notifications\WithdrawalProcessed;
use App\Services\Payments\PaymentRouter;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** Passerelles de paiement administrées (FedaPay, PayDunya, KKiaPay, CinetPay) : routage, recharges, retraits, notifications, administration. Réponses des prestataires simulées. */
class PasserellesPaiementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
        config(['monetization.withdrawal.auto' => true]);
        PaymentProvider::flush();
    }

    /** Remplace les réponses simulées (sinon les anciennes gagnent) et repart d'un historique d'appels vide. */
    private function fake(array $reponses = []): void
    {
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::fake($reponses);
    }

    private function fournisseur(string $key, array $creds, array $extra = []): PaymentProvider
    {
        return PaymentProvider::create(array_merge(['key' => $key, 'enabled' => true, 'mode' => 'live', 'credentials' => $creds, 'priority' => 100], $extra));
    }

    private function fedapay(array $extra = []): PaymentProvider
    {
        return $this->fournisseur('fedapay', ['secret_key' => 'sk_live_SECRET1234', 'webhook_secret' => 'wh_secret'], $extra);
    }

    private function membre(string $phone = '+2290197441542', float $solde = 0): User
    {
        $u = User::factory()->create(['phone' => $phone]);
        $u->assignRole('user');
        if ($solde > 0) Wallet::forUser($u)->credit($solde, 'Approvisionnement de test');
        return $u->fresh();
    }

    private function admin(): User
    {
        $u = User::factory()->create(); $u->assignRole('admin');
        return $u;
    }

    // ───── Administration ─────

    public function test_la_page_est_reservee_aux_administrateurs(): void
    {
        $this->actingAs($this->membre())->get('/admin/payment-providers')->assertForbidden();
        $this->actingAs($this->admin())->get('/admin/payment-providers')->assertOk()->assertSee('data-server-ip', false)->assertSee('FedaPay')->assertSee('KKiaPay')->assertSee('PayDunya')->assertSee('CinetPay');
    }

    public function test_les_cles_sont_chiffrees_masquees_et_jamais_journalisees(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->put('/admin/payment-providers/fedapay', [
            'enabled' => 1, 'mode' => 'live', 'priority' => 1, 'topup_enabled' => 1, 'payout_enabled' => 1,
            'credentials' => ['secret_key' => 'sk_live_SECRET1234', 'webhook_secret' => 'wh_topsecret'],
        ])->assertRedirect()->assertSessionHas('success');

        $brut = DB::table('payment_providers')->where('key', 'fedapay')->value('credentials');
        $this->assertStringNotContainsString('SECRET1234', $brut, 'la clé est chiffrée en base');
        $this->assertSame('sk_live_SECRET1234', PaymentProvider::credential('fedapay', 'secret_key'));

        // jamais réaffichée en clair, seulement masquée
        $page = $this->actingAs($admin)->get('/admin/payment-providers')->assertOk();
        $page->assertDontSee('sk_live_SECRET1234', false)->assertDontSee('wh_topsecret', false)->assertSee('1234');

        // champ vide = clé conservée ; un « •••• » recopié n'écrase rien
        $this->actingAs($admin)->put('/admin/payment-providers/fedapay', ['enabled' => 1, 'mode' => 'live', 'priority' => 1, 'topup_enabled' => 1,
            'credentials' => ['secret_key' => '', 'webhook_secret' => '••••••••1234']])->assertRedirect();
        PaymentProvider::flush();
        $this->assertSame('sk_live_SECRET1234', PaymentProvider::credential('fedapay', 'secret_key'));
        $this->assertSame('wh_topsecret', PaymentProvider::credential('fedapay', 'webhook_secret'));

        // le journal d'audit nomme les champs modifiés, jamais leurs valeurs
        $journal = json_encode(ActivityLog::where('action', 'admin_payment_provider_update')->get()->pluck('metadata')->all());
        $this->assertStringContainsString('secret_key', $journal);
        $this->assertStringNotContainsString('SECRET1234', $journal);
        $this->assertStringNotContainsString('topsecret', $journal);
    }

    public function test_on_ne_peut_pas_activer_un_prestataire_sans_ses_cles(): void
    {
        $this->actingAs($this->admin())->put('/admin/payment-providers/paydunya', ['enabled' => 1, 'mode' => 'live', 'priority' => 5, 'topup_enabled' => 1])
            ->assertSessionHasErrors('credentials');
        $this->assertFalse(PaymentProvider::where('key', 'paydunya')->where('enabled', true)->exists());
        $this->actingAs($this->admin())->put('/admin/payment-providers/inconnu', ['mode' => 'live', 'priority' => 5])->assertNotFound();
    }

    public function test_test_de_connexion_fedapay(): void
    {
        $this->fedapay();
        $this->fake(['api.fedapay.com/v1/balances' => Http::response(['v1/balances' => [['id' => 1, 'amount' => 25000, 'mode' => 'live']]])]);
        $this->actingAs($this->admin())->post('/admin/payment-providers/fedapay/test')->assertSessionHas('success');
        Http::assertSent(fn ($r) => $r->hasHeader('Authorization', 'Bearer sk_live_SECRET1234'));
        $this->assertTrue((bool) PaymentProvider::row('fedapay')->fresh()->last_test_ok);

        $this->fake(['api.fedapay.com/v1/balances' => Http::response(['message' => 'Unauthenticated'], 401)]);
        $this->actingAs($this->admin())->post('/admin/payment-providers/fedapay/test')->assertSessionHas('error');

        // Recharge refusée pour clé invalide : le membre voit « indisponible », l'administrateur voit la vraie raison (clé live en mode sandbox)
        PaymentProvider::where('key', 'fedapay')->update(['mode' => 'sandbox']); PaymentProvider::flush();
        $this->fake(['api.fedapay.com/*' => Http::response(['message' => 'Erreur d\'authentification.'], 401)]);
        $this->actingAs(User::factory()->create(['phone' => '+22990123456']))->postJson('/wallet/topup', ['amount' => 1000])->assertStatus(502);
        $msg = PaymentProvider::row('fedapay')->fresh()->last_test_message;
        $this->assertStringContainsString('clé de production (sk_live_', $msg);
        $this->assertStringNotContainsString('SECRET1234', $msg);
    }

    // ───── Routage ─────

    public function test_seuls_les_prestataires_actifs_et_configures_sont_proposes_par_priorite_et_pays(): void
    {
        $this->fedapay(['priority' => 20]);
        $this->fournisseur('paydunya', ['master_key' => 'm', 'private_key' => 'p', 'token' => 't'], ['priority' => 10]);
        $this->fournisseur('kkiapay', ['public_key' => 'a'], ['priority' => 1]);                          // incomplet : écarté
        $this->fournisseur('cinetpay', ['api_key' => 'k', 'site_id' => '1'], ['enabled' => false]);       // désactivé : écarté

        $routeur = app(PaymentRouter::class);
        $this->assertSame(['paydunya', 'fedapay'], array_column($routeur->topupProviders(), 'key'));

        // Un membre du Bénin voit d'abord ceux qui couvrent le Bénin ; avec une couverture réduite, l'ordre change
        PaymentProvider::row('paydunya')->update(['countries' => ['SN']]);
        $this->assertSame(['fedapay', 'paydunya'], array_column($routeur->topupProviders($this->membre('+2290197441542')), 'key'));
        $this->assertSame(['paydunya', 'fedapay'], array_column($routeur->topupProviders($this->membre('+221771234567')), 'key'));
    }

    public function test_cinetpay_reste_actif_avec_les_variables_d_environnement_sans_ligne_en_base(): void
    {
        config(['services.cinetpay.api_key' => 'k', 'services.cinetpay.site_id' => '1']);
        $this->assertSame(['cinetpay'], array_column(app(PaymentRouter::class)->topupProviders(), 'key'));
        $this->fournisseur('cinetpay', [], ['enabled' => false]);    // l'administrateur le coupe : la base l'emporte
        $this->assertSame([], app(PaymentRouter::class)->topupProviders());
    }

    // ───── FedaPay : recharge ─────

    private function fakeFedaInit(): void
    {
        $this->fake([
            'api.fedapay.com/v1/transactions/*/token' => Http::response(['token' => 'tk', 'url' => 'https://process.fedapay.test/tk']),
            'api.fedapay.com/v1/transactions' => Http::response(['v1/transaction' => ['id' => 4242, 'reference' => 'trx_x', 'status' => 'pending']], 201),
        ]);
    }

    private function recharger(User $u, int $montant = 1000, ?string $provider = null): PaymentTransaction
    {
        $this->fakeFedaInit();
        $this->actingAs($u)->postJson('/wallet/topup', array_filter(['amount' => $montant, 'provider' => $provider]))
            ->assertCreated()->assertJsonPath('payment_url', 'https://process.fedapay.test/tk');
        return PaymentTransaction::firstOrFail();
    }

    private function fakeFedaStatut(string $statut, $montant = 1000, ?string $reference = null): void
    {
        $tx = PaymentTransaction::first();
        $this->fake(['api.fedapay.com/v1/transactions/4242' => Http::response(['v1/transaction' => ['id' => 4242, 'status' => $statut, 'amount' => $montant,
            'mode' => 'mtn_open', 'merchant_reference' => $reference ?? $tx?->reference, 'currency' => ['iso' => 'XOF']]])]);
    }

    public function test_fedapay_cree_la_transaction_puis_la_page_de_paiement(): void
    {
        $this->fedapay();
        $u = $this->membre();
        $tx = $this->recharger($u);

        $this->assertSame('fedapay', $tx->provider);
        $this->assertSame('4242', $tx->provider_ref);
        $this->assertSame('pending', $tx->status);
        $this->assertEquals(0, (float) Wallet::forUser($u)->balance);
        Http::assertSent(fn ($r) => $r->method() === 'POST' && str_ends_with($r->url(), '/v1/transactions') && $r['amount'] === 1000 && $r['currency']['iso'] === 'XOF'
            && $r['merchant_reference'] === $tx->reference && $r['customer']['phone_number']['number'] === '+2290197441542' && $r['customer']['phone_number']['country'] === 'bj'
            && str_contains($r['callback_url'], '/wallet/topup/return'));
    }

    public function test_fedapay_credite_une_seule_fois_apres_verification_serveur(): void
    {
        $this->fedapay();
        $u = $this->membre();
        $tx = $this->recharger($u);

        $this->fakeFedaStatut('pending');
        $this->actingAs($u)->get('/wallet/topup/return?reference='.$tx->reference.'&id=4242&status=approved')->assertRedirect();   // le retour du client n'est pas cru
        $this->assertEquals(0, (float) Wallet::forUser($u)->balance);

        $this->fakeFedaStatut('approved');
        $this->actingAs($u)->get('/wallet/topup/return?reference='.$tx->reference)->assertRedirect()->assertSessionHas('success');
        $this->actingAs($u)->get('/wallet/topup/return?reference='.$tx->reference)->assertRedirect();
        $this->assertEquals(1000, (float) Wallet::forUser($u)->fresh()->balance);
        $this->assertSame('succeeded', $tx->fresh()->status);
        $this->assertSame('mtn_open', $tx->fresh()->provider_method);
    }

    public function test_fedapay_refus_montant_different_et_mauvaise_reference_ne_creditent_rien(): void
    {
        $this->fedapay();
        $u = $this->membre();
        foreach ([['declined', 1000, null, 'failed'], ['approved', 500, null, 'failed'], ['approved', 1000, 'AUTRE-REF', 'failed'], ['canceled', 1000, null, 'failed']] as $i => [$statut, $montant, $ref, $attendu]) {
            PaymentTransaction::query()->delete();
            $tx = $this->recharger($u);
            $this->fakeFedaStatut($statut, $montant, $ref);
            $this->actingAs($u)->get('/wallet/topup/return?reference='.$tx->reference)->assertRedirect();
            $this->assertSame($attendu, $tx->fresh()->status, "cas $i");
        }
        $this->assertEquals(0, (float) Wallet::forUser($u)->fresh()->balance);
    }

    public function test_notification_fedapay_signee_declenche_la_verification_et_la_credite(): void
    {
        $this->fedapay();
        $u = $this->membre();
        $tx = $this->recharger($u);
        $this->fakeFedaStatut('approved');

        $corps = json_encode(['name' => 'transaction.approved', 'object' => 'event', 'entity' => ['id' => 4242, 'klass' => 'v1/transaction']]);
        $t = time();
        $sig = "t=$t,s=".hash_hmac('sha256', "$t.$corps", 'wh_secret');
        $this->call('POST', '/webhooks/fedapay', [], [], [], ['HTTP_X_FEDAPAY_SIGNATURE' => $sig, 'CONTENT_TYPE' => 'application/json'], $corps)->assertOk();
        $this->assertEquals(1000, (float) Wallet::forUser($u)->fresh()->balance);

        // rejouée : aucun second crédit
        $this->call('POST', '/webhooks/fedapay', [], [], [], ['HTTP_X_FEDAPAY_SIGNATURE' => $sig, 'CONTENT_TYPE' => 'application/json'], $corps)->assertOk();
        $this->assertEquals(1000, (float) Wallet::forUser($u)->fresh()->balance);
    }

    public function test_notification_fedapay_mal_signee_ou_ancienne_est_refusee(): void
    {
        $this->fedapay();
        $u = $this->membre();
        $tx = $this->recharger($u);
        $this->fakeFedaStatut('approved');
        $corps = json_encode(['name' => 'transaction.approved', 'entity' => ['id' => 4242]]);

        $t = time();
        $faux = "t=$t,s=".hash_hmac('sha256', "$t.$corps", 'mauvais-secret');
        $this->call('POST', '/webhooks/fedapay', [], [], [], ['HTTP_X_FEDAPAY_SIGNATURE' => $faux, 'CONTENT_TYPE' => 'application/json'], $corps)->assertStatus(401);
        $this->call('POST', '/webhooks/fedapay', [], [], [], ['CONTENT_TYPE' => 'application/json'], $corps)->assertStatus(401);   // pas d'en-tête

        $vieux = $t - 3600;
        $perime = "t=$vieux,s=".hash_hmac('sha256', "$vieux.$corps", 'wh_secret');
        $this->call('POST', '/webhooks/fedapay', [], [], [], ['HTTP_X_FEDAPAY_SIGNATURE' => $perime, 'CONTENT_TYPE' => 'application/json'], $corps)->assertStatus(401);

        $this->assertEquals(0, (float) Wallet::forUser($u)->fresh()->balance);
        $this->assertSame('pending', $tx->fresh()->status);
    }

    public function test_fedapay_en_panne_renvoie_500_pour_que_le_prestataire_renvoie_la_notification(): void
    {
        $this->fedapay();
        $u = $this->membre();
        $this->recharger($u);
        $this->fake(['api.fedapay.com/v1/transactions/4242' => Http::response('boom', 503)]);
        $corps = json_encode(['name' => 'transaction.approved', 'entity' => ['id' => 4242]]);
        $t = time();
        $this->call('POST', '/webhooks/fedapay', [], [], [], ['HTTP_X_FEDAPAY_SIGNATURE' => "t=$t,s=".hash_hmac('sha256', "$t.$corps", 'wh_secret'), 'CONTENT_TYPE' => 'application/json'], $corps)->assertStatus(500);
        $this->assertEquals(0, (float) Wallet::forUser($u)->fresh()->balance);
    }

    public function test_prestataire_non_propose_refuse(): void
    {
        $this->fedapay();
        $this->actingAs($this->membre())->postJson('/wallet/topup', ['amount' => 1000, 'provider' => 'paydunya'])->assertStatus(422);
        $this->assertSame(0, PaymentTransaction::count());
    }

    // ───── FedaPay : retraits ─────

    private function retraitFeda(User $u, string $provider = 'mtn_momo', string $phone = '+2290197441542', int $montant = 8000)
    {
        $pm = PaymentMethod::create(['user_id' => $u->id, 'type' => 'mobile_money', 'provider' => $provider, 'phone' => $phone, 'name' => 'Mon MoMo']);
        Wallet::forUser($u)->update(['pin_hash' => bcrypt('1234')]);
        return $this->actingAs($u)->postJson('/wallet/withdraw', ['amount' => $montant, 'payment_method_id' => $pm->id, 'pin' => '1234']);
    }

    private function fakeFedaPayout(string $creation = 'pending', string $demarrage = 'started', string $lecture = 'sent', int $codeCreation = 201): void
    {
        $this->fake([
            'api.fedapay.com/v1/payouts/start' => Http::response(['v1/payouts' => [['id' => 77, 'status' => $demarrage]]]),
            'api.fedapay.com/v1/payouts/77' => Http::response(['v1/payout' => ['id' => 77, 'status' => $lecture]]),
            'api.fedapay.com/v1/payouts' => Http::response($codeCreation === 201 ? ['v1/payout' => ['id' => 77, 'status' => $creation]] : ['message' => 'Solde insuffisant'], $codeCreation),
        ]);
    }

    public function test_un_retrait_mtn_benin_part_par_fedapay_et_est_solde_apres_notification(): void
    {
        Notification::fake();
        $this->fedapay();
        $this->fakeFedaPayout('pending', 'started', 'sent');
        $u = $this->membre(solde: 20000);

        $this->retraitFeda($u)->assertCreated();
        $w = WithdrawalRequest::sole();
        $this->assertSame('processing', $w->status);
        $this->assertSame('fedapay', $w->payout_provider);
        $this->assertSame('77', $w->payout_reference);
        Http::assertSent(fn ($r) => $r->method() === 'POST' && str_ends_with($r->url(), '/v1/payouts') && $r['mode'] === 'mtn_open' && $r['customer']['phone_number']['number'] === '+2290197441542');
        Http::assertSent(fn ($r) => $r->method() === 'PUT' && str_ends_with($r->url(), '/v1/payouts/start') && $r['payouts'][0]['id'] === 77);

        // notification signée « payout.sent » : on relit le dépôt chez FedaPay (sent) puis on solde
        $corps = json_encode(['name' => 'payout.sent', 'entity' => ['id' => 77, 'klass' => 'v1/payout']]);
        $t = time();
        $this->call('POST', '/webhooks/fedapay', [], [], [], ['HTTP_X_FEDAPAY_SIGNATURE' => "t=$t,s=".hash_hmac('sha256', "$t.$corps", 'wh_secret'), 'CONTENT_TYPE' => 'application/json'], $corps)->assertOk();
        $this->assertSame('paid', $w->fresh()->status);
        $this->assertEquals($w->amount, (float) Wallet::forUser($u)->fresh()->total_withdrawn);
        Notification::assertSentTo($u, WithdrawalProcessed::class);
    }

    public function test_le_montant_envoye_est_le_net_apres_frais(): void
    {
        $this->fedapay();
        $this->fakeFedaPayout();
        $u = $this->membre(solde: 20000);
        $this->retraitFeda($u)->assertCreated();
        $w = WithdrawalRequest::sole();
        Http::assertSent(fn ($r) => $r->method() === 'POST' && str_ends_with($r->url(), '/v1/payouts') && $r['amount'] === (int) $w->net_amount && $r['merchant_reference'] === $w->reference);
    }

    public function test_un_envoi_fedapay_echoue_rembourse_le_membre(): void
    {
        Notification::fake();
        $this->fedapay();
        $this->fakeFedaPayout('pending', 'processing', 'failed');
        $u = $this->membre(solde: 20000);
        $this->retraitFeda($u)->assertCreated();
        $w = WithdrawalRequest::sole();
        $this->assertSame('processing', $w->status);

        $this->artisan('withdrawals:sync')->assertSuccessful();
        DB::table('withdrawal_requests')->update(['updated_at' => now()->subMinutes(10)]);
        $this->artisan('withdrawals:sync')->assertSuccessful();
        $this->assertSame('rejected', $w->fresh()->status);
        $this->assertEquals(20000, (float) Wallet::forUser($u)->fresh()->balance);
    }

    public function test_un_operateur_non_couvert_par_fedapay_n_est_pas_envoye_automatiquement(): void
    {
        $this->fedapay();
        $this->fakeFedaPayout();
        $u = $this->membre(solde: 20000);
        $this->retraitFeda($u, 'orange_money', '+2290197441542')->assertCreated();   // Orange Money n'existe pas au Bénin chez FedaPay
        $w = WithdrawalRequest::sole();
        $this->assertSame('pending', $w->status);
        $this->assertNull($w->payout_provider);
        Http::assertNothingSent();
    }

    public function test_si_le_premier_prestataire_refuse_le_suivant_envoie(): void
    {
        $this->fedapay(['priority' => 1]);
        $this->fournisseur('paydunya', ['master_key' => 'M', 'private_key' => 'P', 'token' => 'T'], ['priority' => 2]);
        $this->fake([
            'api.fedapay.com/v1/payouts' => Http::response(['message' => 'Solde insuffisant'], 422),
            'app.paydunya.com/api/v2/disburse/get-invoice' => Http::response(['response_code' => '00', 'disburse_token' => 'DISB1']),
            'app.paydunya.com/api/v2/disburse/submit-invoice' => Http::response(['response_code' => '00', 'status' => 'success', 'response_text' => 'Transaction completed successfully']),
        ]);
        Notification::fake();
        $u = $this->membre(solde: 20000);
        $this->retraitFeda($u)->assertCreated();

        $w = WithdrawalRequest::sole();
        $this->assertSame('paid', $w->status, $w->payout_error ?? '');
        $this->assertSame('paydunya', $w->payout_provider);
        $this->assertSame('DISB1', $w->payout_reference);
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/disburse/get-invoice') && $r['withdraw_mode'] === 'mtn-benin' && $r['account_alias'] === '0197441542' && $r->hasHeader('PAYDUNYA-MASTER-KEY', 'M'));
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/disburse/submit-invoice') && $r['disburse_id'] === $w->reference);
    }

    public function test_si_tous_refusent_le_retrait_reste_a_traiter_avec_la_raison(): void
    {
        $this->fedapay();
        $this->fakeFedaPayout(codeCreation: 422);
        $u = $this->membre(solde: 20000);
        $this->retraitFeda($u)->assertCreated();
        $w = WithdrawalRequest::sole();
        $this->assertSame('pending', $w->status);
        $this->assertNull($w->payout_provider);
        $this->assertStringContainsString('Solde insuffisant', $w->payout_error);
        $this->assertStringContainsString('fedapay', $w->payout_error);
    }

    public function test_panne_passagere_fedapay_ne_cree_pas_un_second_depot(): void
    {
        $this->fedapay();
        $u = $this->membre(solde: 20000);
        // création OK, démarrage en panne : le dépôt 77 est gardé, jamais recréé
        $this->fake([
            'api.fedapay.com/v1/payouts/start' => Http::response('boom', 503),
            'api.fedapay.com/v1/payouts/77' => Http::response(['v1/payout' => ['id' => 77, 'status' => 'pending']]),
            'api.fedapay.com/v1/payouts' => Http::response(['v1/payout' => ['id' => 77, 'status' => 'pending']], 201),
        ]);
        $this->retraitFeda($u)->assertCreated();
        $w = WithdrawalRequest::sole();
        $this->assertSame('pending', $w->status);
        $this->assertSame('fedapay', $w->payout_provider, 'on reste chez le même prestataire');
        $this->assertSame('77', $w->payout_reference);

        $this->fake([
            'api.fedapay.com/v1/payouts/start' => Http::response(['v1/payouts' => [['id' => 77, 'status' => 'started']]]),
            'api.fedapay.com/v1/payouts/77' => Http::response(['v1/payout' => ['id' => 77, 'status' => 'pending']]),
        ]);
        \App\Jobs\SendWithdrawalPayout::dispatchSync($w->id);
        $this->assertSame('processing', $w->fresh()->status);
        Http::assertNotSent(fn ($r) => $r->method() === 'POST' && str_ends_with($r->url(), '/v1/payouts'));
    }

    // ───── PayDunya : recharge ─────

    private function paydunya(): PaymentProvider
    {
        return $this->fournisseur('paydunya', ['master_key' => 'MASTER', 'private_key' => 'PRIV', 'token' => 'TOK']);
    }

    public function test_paydunya_recharge_creee_verifiee_et_notification_authentifiee_par_le_hash(): void
    {
        $this->paydunya();
        $u = $this->membre('+221771234567');
        $this->fake(['app.paydunya.com/api/v1/checkout-invoice/create' => Http::response(['response_code' => '00', 'response_text' => 'https://paydunya.test/checkout/inv_1', 'token' => 'inv_1'])]);
        $this->actingAs($u)->postJson('/wallet/topup', ['amount' => 2000])->assertCreated()->assertJsonPath('payment_url', 'https://paydunya.test/checkout/inv_1');
        $tx = PaymentTransaction::sole();
        $this->assertSame('paydunya', $tx->provider);
        $this->assertSame('inv_1', $tx->provider_ref);
        Http::assertSent(fn ($r) => $r['invoice']['total_amount'] === 2000 && $r['custom_data']['reference'] === $tx->reference && $r->hasHeader('PAYDUNYA-PRIVATE-KEY', 'PRIV')
            && str_ends_with($r['actions']['callback_url'], '/webhooks/paydunya'));

        // hash faux : refusé
        $this->post('/webhooks/paydunya', ['data' => ['hash' => 'x', 'invoice' => ['token' => 'inv_1'], 'status' => 'completed']])->assertStatus(401);
        $this->assertSame(0.0, (float) Wallet::forUser($u)->fresh()->balance);

        // bon hash : on relit la facture chez PayDunya
        $this->fake(['app.paydunya.com/api/v1/checkout-invoice/confirm/inv_1' => Http::response(['response_code' => '00', 'status' => 'completed', 'invoice' => ['total_amount' => 2000], 'custom_data' => ['reference' => $tx->reference]])]);
        $this->post('/webhooks/paydunya', ['data' => ['hash' => hash('sha512', 'MASTER'), 'invoice' => ['token' => 'inv_1'], 'status' => 'completed']])->assertOk();
        $this->assertEquals(2000, (float) Wallet::forUser($u)->fresh()->balance);
        $this->post('/webhooks/paydunya', ['data' => ['hash' => hash('sha512', 'MASTER'), 'invoice' => ['token' => 'inv_1']]])->assertOk();
        $this->assertEquals(2000, (float) Wallet::forUser($u)->fresh()->balance);
    }

    public function test_paydunya_ne_credite_pas_un_montant_different_ni_une_facture_en_attente(): void
    {
        $this->paydunya();
        $u = $this->membre('+221771234567');
        $this->fake(['app.paydunya.com/api/v1/checkout-invoice/create' => Http::response(['response_code' => '00', 'response_text' => 'https://paydunya.test/c', 'token' => 'inv_2'])]);
        $this->actingAs($u)->postJson('/wallet/topup', ['amount' => 2000])->assertCreated();
        $tx = PaymentTransaction::sole();

        $this->fake(['app.paydunya.com/api/v1/checkout-invoice/confirm/inv_2' => Http::response(['response_code' => '00', 'status' => 'pending', 'invoice' => ['total_amount' => 2000]])]);
        $this->actingAs($u)->get('/wallet/topup/return?reference='.$tx->reference)->assertRedirect();
        $this->assertSame('pending', $tx->fresh()->status);

        $this->fake(['app.paydunya.com/api/v1/checkout-invoice/confirm/inv_2' => Http::response(['response_code' => '00', 'status' => 'completed', 'invoice' => ['total_amount' => 100]])]);
        $this->actingAs($u)->get('/wallet/topup/return?reference='.$tx->reference)->assertRedirect();
        $this->assertSame('failed', $tx->fresh()->status);
        $this->assertSame('AMOUNT_MISMATCH', $tx->fresh()->provider_status);
        $this->assertEquals(0, (float) Wallet::forUser($u)->fresh()->balance);
    }

    public function test_paydunya_notification_de_deboursement_solde_le_retrait(): void
    {
        Notification::fake();
        $this->paydunya();
        $this->fake([
            'app.paydunya.com/api/v2/disburse/get-invoice' => Http::response(['response_code' => '00', 'disburse_token' => 'DISB9']),
            'app.paydunya.com/api/v2/disburse/submit-invoice' => Http::response(['response_code' => '00', 'status' => 'pending', 'response_text' => 'Transaction pending']),
        ]);
        $u = $this->membre(solde: 20000);
        $this->retraitFeda($u, 'orange_money', '+221771234567')->assertCreated();
        $w = WithdrawalRequest::sole();
        $this->assertSame('processing', $w->status);
        $this->assertSame('DISB9', $w->payout_reference);
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/get-invoice') && $r['withdraw_mode'] === 'orange-money-senegal' && $r['account_alias'] === '771234567');

        $this->fake(['app.paydunya.com/api/v2/disburse/check-status' => Http::response(['response_code' => '00', 'status' => 'success'])]);
        $this->post('/webhooks/paydunya', ['hash' => hash('sha512', 'MASTER'), 'status' => 'success', 'token' => 'DISB9'])->assertOk();
        $this->assertSame('paid', $w->fresh()->status);
    }

    // ───── KKiaPay ─────

    private function kkiapay(): PaymentProvider
    {
        return $this->fournisseur('kkiapay', ['public_key' => 'pk_pub', 'private_key' => 'pk_priv', 'secret' => 'sk_sec', 'webhook_secret' => 'hash-secret']);
    }

    public function test_kkiapay_affiche_le_widget_et_verifie_la_transaction_au_retour(): void
    {
        $this->kkiapay();
        $u = $this->membre();
        $this->actingAs($u)->postJson('/wallet/topup', ['amount' => 1500])->assertCreated();
        $tx = PaymentTransaction::sole();
        $this->assertSame('kkiapay', $tx->provider);

        // page du widget : clé publique seulement, propriétaire seulement
        $this->actingAs($u)->get('/wallet/topup/pay/'.$tx->reference)->assertOk()->assertSee('pk_pub', false)->assertDontSee('pk_priv', false)->assertDontSee('sk_sec', false)->assertSee($tx->reference, false);
        $this->actingAs($this->membre('+2290197000000'))->get('/wallet/topup/pay/'.$tx->reference)->assertNotFound();

        // le client revient avec l'identifiant KKiaPay : relu chez KKiaPay, avec NOTRE référence
        $this->fake(['api.kkiapay.me/api/v1/transactions/status' => Http::response(['status' => 'SUCCESS', 'amount' => 1500, 'partnerId' => $tx->reference, 'source' => 'MOBILE_MONEY'])]);
        $this->actingAs($u)->get('/wallet/topup/return?reference='.$tx->reference.'&transaction_id=KK123')->assertRedirect()->assertSessionHas('success');
        $this->assertEquals(1500, (float) Wallet::forUser($u)->fresh()->balance);
        Http::assertSent(fn ($r) => $r->hasHeader('x-private-key', 'pk_priv') && $r->hasHeader('x-secret-key', 'sk_sec') && $r['transactionId'] === 'KK123');
    }

    public function test_kkiapay_refuse_la_transaction_d_un_autre_paiement_ou_deja_utilisee(): void
    {
        $this->kkiapay();
        $a = $this->membre();
        $b = $this->membre('+2290197111111');
        $this->actingAs($a)->postJson('/wallet/topup', ['amount' => 1500])->assertCreated();
        $this->actingAs($b)->postJson('/wallet/topup', ['amount' => 1500])->assertCreated();
        [$txA, $txB] = [PaymentTransaction::where('user_id', $a->id)->first(), PaymentTransaction::where('user_id', $b->id)->first()];

        // A paie réellement
        $this->fake(['api.kkiapay.me/api/v1/transactions/status' => Http::response(['status' => 'SUCCESS', 'amount' => 1500, 'partnerId' => $txA->reference])]);
        $this->actingAs($a)->get('/wallet/topup/return?reference='.$txA->reference.'&transaction_id=KKA')->assertRedirect();
        $this->assertEquals(1500, (float) Wallet::forUser($a)->fresh()->balance);

        // B rejoue l'identifiant de A pour son propre paiement : partnerId ne correspond pas → rien
        $this->actingAs($b)->get('/wallet/topup/return?reference='.$txB->reference.'&transaction_id=KKA')->assertRedirect();
        $this->assertSame('failed', $txB->fresh()->status);
        $this->assertEquals(0, (float) Wallet::forUser($b)->fresh()->balance);
    }

    public function test_kkiapay_paiement_en_attente_ou_montant_different_ne_credite_pas(): void
    {
        $this->kkiapay();
        $u = $this->membre();
        $this->actingAs($u)->postJson('/wallet/topup', ['amount' => 1500])->assertCreated();
        $tx = PaymentTransaction::sole();

        $this->fake(['api.kkiapay.me/api/v1/transactions/status' => Http::response(['status' => 'PENDING', 'amount' => 1500, 'partnerId' => $tx->reference])]);
        $this->actingAs($u)->get('/wallet/topup/return?reference='.$tx->reference.'&transaction_id=K1')->assertRedirect();
        $this->assertSame('pending', $tx->fresh()->status);

        $this->fake(['api.kkiapay.me/api/v1/transactions/status' => Http::response(['status' => 'SUCCESS', 'amount' => 10, 'partnerId' => $tx->reference])]);
        $this->actingAs($u)->get('/wallet/topup/return?reference='.$tx->reference.'&transaction_id=K1')->assertRedirect();
        $this->assertSame('failed', $tx->fresh()->status);
        $this->assertEquals(0, (float) Wallet::forUser($u)->fresh()->balance);
    }

    public function test_notification_kkiapay_avec_mauvais_secret_est_refusee_et_bonne_secret_credite(): void
    {
        $this->kkiapay();
        $u = $this->membre();
        $this->actingAs($u)->postJson('/wallet/topup', ['amount' => 1500])->assertCreated();
        $tx = PaymentTransaction::sole();
        $this->fake(['api.kkiapay.me/api/v1/transactions/status' => Http::response(['status' => 'SUCCESS', 'amount' => 1500, 'partnerId' => $tx->reference])]);

        $corps = ['transactionId' => 'KKW1', 'partnerId' => $tx->reference, 'isPaymentSucces' => true, 'event' => 'transaction.success'];
        $this->postJson('/webhooks/kkiapay', $corps, ['x-kkiapay-secret' => 'faux'])->assertStatus(401);
        $this->assertEquals(0, (float) Wallet::forUser($u)->fresh()->balance);

        $this->postJson('/webhooks/kkiapay', $corps, ['x-kkiapay-secret' => 'hash-secret'])->assertOk();
        $this->assertEquals(1500, (float) Wallet::forUser($u)->fresh()->balance);
    }

    public function test_kkiapay_n_envoie_pas_d_argent(): void
    {
        $this->kkiapay();
        $this->fake();
        $u = $this->membre(solde: 20000);
        $this->retraitFeda($u)->assertCreated();
        $this->assertSame('pending', WithdrawalRequest::sole()->status);
        Http::assertNothingSent();
        $this->assertFalse(app(PaymentRouter::class)->payoutAvailable());
    }

    public function test_notification_pour_un_prestataire_non_configure_est_ignoree(): void
    {
        $this->post('/webhooks/fedapay', ['x' => 1])->assertOk();
        $this->post('/webhooks/inconnu', ['x' => 1])->assertNotFound();
    }
}
