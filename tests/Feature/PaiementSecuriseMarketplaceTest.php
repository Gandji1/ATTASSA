<?php

namespace Tests\Feature;

use App\Models\MarketplaceListing;
use App\Models\MarketplaceOffer;
use App\Models\MarketplaceOrder;
use App\Models\PlatformRevenue;
use App\Models\User;
use App\Models\Wallet;
use App\Services\FinanceRates;
use App\Services\MarketplaceOrderService;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/** Séquestre Marketplace : paiement, remise, confirmation, libération automatique, remboursement, litige et arbitrage. */
class PaiementSecuriseMarketplaceTest extends TestCase
{
    use RefreshDatabase;

    private User $vendeur;
    private User $acheteur;
    private MarketplaceListing $annonce;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        Cache::flush();
        $this->vendeur = $this->membre();
        $this->acheteur = $this->membre();
        Wallet::forUser($this->acheteur)->update(['balance' => 20000, 'pin_hash' => bcrypt('1234')]);
        $this->annonce = MarketplaceListing::create(['user_id' => $this->vendeur->id, 'title' => 'Vélo', 'description' => 'Bon état', 'category' => 'other', 'price' => 10000, 'status' => 'active', 'price_negotiable' => true]);
    }

    private function membre(): User { $u = User::factory()->create(); $u->assignRole('user'); return $u; }
    private function solde(User $u): float { return (float) Wallet::forUser($u)->fresh()->balance; }
    private function admin(): User { $a = User::factory()->create(); $a->assignRole('admin'); return $a; }

    private function payer(): MarketplaceOrder
    {
        $this->actingAs($this->acheteur)->postJson("/marketplace/{$this->annonce->id}/pay", ['pin' => '1234'])->assertOk();
        return MarketplaceOrder::firstOrFail();
    }

    public function test_commission_5_pour_cent_avec_minimum_de_100(): void
    {
        $this->assertSame(500.0, MarketplaceOrderService::fee(10000));
        $this->assertSame(100.0, MarketplaceOrderService::fee(1000));   // 5 % = 50 → minimum 100
        $this->assertSame(100.0, MarketplaceOrderService::fee(500));
    }

    public function test_le_paiement_met_l_argent_en_sequestre_et_reserve_l_annonce(): void
    {
        $o = $this->payer();
        $this->assertSame(10000.0, (float) $o->amount);
        $this->assertSame(9500.0, (float) $o->seller_amount);
        $this->assertSame('paid', $o->status);
        $this->assertSame(10000.0, $this->solde($this->acheteur));     // 20000 − 10000
        $this->assertSame(0.0, $this->solde($this->vendeur));          // pas encore payé
        $this->annonce->refresh();
        $this->assertSame('reserved', $this->annonce->status);
        $this->assertSame($this->acheteur->id, $this->annonce->sold_to_id);
    }

    public function test_pin_faux_solde_insuffisant_et_double_paiement_sont_refuses(): void
    {
        $this->actingAs($this->acheteur)->postJson("/marketplace/{$this->annonce->id}/pay", ['pin' => '0000'])->assertStatus(400);
        $this->assertSame(0, MarketplaceOrder::count());
        $this->assertSame(20000.0, $this->solde($this->acheteur));

        $this->payer();
        $autre = $this->membre();
        Wallet::forUser($autre)->update(['balance' => 50000, 'pin_hash' => bcrypt('1234')]);
        $this->actingAs($autre)->postJson("/marketplace/{$this->annonce->id}/pay", ['pin' => '1234'])->assertStatus(422);
        $this->assertSame(1, MarketplaceOrder::count());

        $pauvre = $this->membre();
        Wallet::forUser($pauvre)->update(['balance' => 10, 'pin_hash' => bcrypt('1234')]);
        $l2 = MarketplaceListing::create(['user_id' => $this->vendeur->id, 'title' => 'TV', 'description' => 'x', 'category' => 'other', 'price' => 5000, 'status' => 'active']);
        $this->actingAs($pauvre)->postJson("/marketplace/{$l2->id}/pay", ['pin' => '1234'])->assertStatus(400);
    }

    public function test_on_ne_peut_pas_acheter_sa_propre_annonce(): void
    {
        Wallet::forUser($this->vendeur)->update(['balance' => 20000, 'pin_hash' => bcrypt('1234')]);
        $this->actingAs($this->vendeur)->postJson("/marketplace/{$this->annonce->id}/pay", ['pin' => '1234'])->assertStatus(422);
    }

    public function test_le_prix_negocie_est_celui_paye(): void
    {
        $offre = MarketplaceOffer::create(['listing_id' => $this->annonce->id, 'buyer_id' => $this->acheteur->id, 'amount' => 8000, 'status' => 'accepted']);
        $this->annonce->update(['status' => 'reserved', 'sold_to_id' => $this->acheteur->id]);
        $o = $this->payer();
        $this->assertSame(8000.0, (float) $o->amount);
    }

    public function test_parcours_complet_remise_puis_confirmation(): void
    {
        $o = $this->payer();
        $this->actingAs($this->vendeur)->postJson("/marketplace-orders/{$o->id}/deliver")->assertOk();
        $this->assertSame('delivered', $o->fresh()->status);
        $this->assertNotNull($o->fresh()->release_at);

        // L'acheteur ne peut pas déclarer la remise, le vendeur ne peut pas confirmer à sa place
        $this->actingAs($this->acheteur)->postJson("/marketplace-orders/{$o->id}/deliver")->assertForbidden();
        $this->actingAs($this->vendeur)->postJson("/marketplace-orders/{$o->id}/confirm")->assertForbidden();

        $this->actingAs($this->acheteur)->postJson("/marketplace-orders/{$o->id}/confirm")->assertOk();
        $this->assertSame('released', $o->fresh()->status);
        $this->assertSame(9500.0, $this->solde($this->vendeur));
        $rev = PlatformRevenue::where('source', 'vente_marketplace')->firstOrFail();
        $this->assertSame(500.0, (float) $rev->commission);
        $this->assertSame('sold', $this->annonce->fresh()->status);

        // Idempotent : une seconde confirmation ne paie pas deux fois
        $this->actingAs($this->acheteur)->postJson("/marketplace-orders/{$o->id}/confirm")->assertStatus(422);
        $this->assertSame(9500.0, $this->solde($this->vendeur));
    }

    public function test_liberation_automatique_apres_le_delai(): void
    {
        $o = $this->payer();
        $this->actingAs($this->vendeur)->postJson("/marketplace-orders/{$o->id}/deliver")->assertOk();

        $this->assertSame(0, app(MarketplaceOrderService::class)->settleDue()['released']);   // trop tôt
        $o->fresh()->update(['release_at' => now()->subMinute()]);
        $r = app(MarketplaceOrderService::class)->settleDue();
        $this->assertSame(1, $r['released']);
        $this->assertSame('auto_release', $o->fresh()->closed_reason);
        $this->assertSame(9500.0, $this->solde($this->vendeur));
        $this->assertSame(0, app(MarketplaceOrderService::class)->settleDue()['released']);   // pas de double paiement
        $this->assertSame(9500.0, $this->solde($this->vendeur));
    }

    public function test_remboursement_automatique_si_rien_n_est_remis(): void
    {
        $o = $this->payer();
        $o->update(['deliver_by' => now()->subMinute()]);
        $this->assertSame(1, app(MarketplaceOrderService::class)->settleDue()['refunded']);
        $this->assertSame('refunded', $o->fresh()->status);
        $this->assertSame(20000.0, $this->solde($this->acheteur));
        $this->assertSame('active', $this->annonce->fresh()->status);
        $this->assertNull($this->annonce->fresh()->sold_to_id);
    }

    public function test_annulation_avant_remise_rembourse_et_apres_remise_elle_est_refusee(): void
    {
        $o = $this->payer();
        $this->actingAs($this->acheteur)->postJson("/marketplace-orders/{$o->id}/cancel")->assertOk();
        $this->assertSame(20000.0, $this->solde($this->acheteur));
        $this->assertSame('active', $this->annonce->fresh()->status);

        $o2 = $this->payer2();
        $this->actingAs($this->vendeur)->postJson("/marketplace-orders/{$o2->id}/deliver")->assertOk();
        $this->actingAs($this->acheteur)->postJson("/marketplace-orders/{$o2->id}/cancel")->assertStatus(422);
    }

    private function payer2(): MarketplaceOrder
    {
        $this->actingAs($this->acheteur)->postJson("/marketplace/{$this->annonce->id}/pay", ['pin' => '1234'])->assertOk();
        return MarketplaceOrder::latest('id')->firstOrFail();
    }

    public function test_litige_bloque_les_fonds_puis_l_admin_rembourse(): void
    {
        $o = $this->payer();
        $this->actingAs($this->vendeur)->postJson("/marketplace-orders/{$o->id}/deliver")->assertOk();
        $this->actingAs($this->acheteur)->postJson("/marketplace-orders/{$o->id}/dispute", ['reason' => 'court'])->assertStatus(422);
        $this->actingAs($this->acheteur)->postJson("/marketplace-orders/{$o->id}/dispute", ['reason' => "L'article est cassé et ne marche pas."])->assertOk();
        $this->assertSame('disputed', $o->fresh()->status);

        // La libération automatique ne touche pas un litige
        $o->fresh()->update(['release_at' => now()->subDay()]);
        $this->assertSame(0, app(MarketplaceOrderService::class)->settleDue()['released']);
        $this->assertSame(0.0, $this->solde($this->vendeur));

        $this->actingAs($this->vendeur)->postJson("/marketplace-orders/{$o->id}/reply", ['reply' => 'Il fonctionnait à la remise.'])->assertOk();

        // Un membre ordinaire ne peut pas arbitrer
        $this->actingAs($this->acheteur)->postJson("/admin/marketplace-orders/{$o->id}/resolve", ['decision' => 'refund', 'note' => 'Je me rembourse'])->assertForbidden();

        $this->actingAs($this->admin())->postJson("/admin/marketplace-orders/{$o->id}/resolve", ['decision' => 'refund', 'note' => 'Photos probantes'])->assertOk();
        $this->assertSame('refunded', $o->fresh()->status);
        $this->assertSame('admin_refund', $o->fresh()->closed_reason);
        $this->assertSame(20000.0, $this->solde($this->acheteur));
        $this->assertSame(0.0, PlatformRevenue::where('source', 'vente_marketplace')->sum('commission') + 0.0);
        $this->assertDatabaseHas('activity_logs', ['action' => 'admin_marketplace_dispute_refund']);
    }

    public function test_litige_tranche_en_faveur_du_vendeur(): void
    {
        $o = $this->payer();
        $this->actingAs($this->acheteur)->postJson("/marketplace-orders/{$o->id}/dispute", ['reason' => 'Je ne le trouve plus du tout.'])->assertOk();
        $this->actingAs($this->admin())->postJson("/admin/marketplace-orders/{$o->id}/resolve", ['decision' => 'release', 'note' => 'Remise prouvée'])->assertOk();
        $this->assertSame(9500.0, $this->solde($this->vendeur));
        $this->assertSame('sold', $this->annonce->fresh()->status);
        // Décision déjà prise : on ne peut pas la rejouer
        $this->actingAs($this->admin())->postJson("/admin/marketplace-orders/{$o->id}/resolve", ['decision' => 'refund', 'note' => 'Encore'])->assertStatus(422);
        $this->assertSame(10000.0, $this->solde($this->acheteur));
    }

    public function test_l_annonce_est_verrouillee_pendant_une_vente_securisee(): void
    {
        $this->payer();
        $this->actingAs($this->vendeur)->postJson("/marketplace/{$this->annonce->id}/status", ['status' => 'archived'])->assertStatus(422);
        $this->actingAs($this->vendeur)->deleteJson("/marketplace/{$this->annonce->id}")->assertStatus(422);
        $this->assertSame('reserved', $this->annonce->fresh()->status);
    }

    public function test_taux_reglable_par_l_administration_et_commission_nulle(): void
    {
        $this->actingAs($this->admin())->post('/admin/finance/rates', array_merge(FinanceRates::current(), ['marketplace_fee' => 10, 'marketplace_min_fee' => 200]))->assertSessionHasNoErrors();
        FinanceRates::apply();
        $this->assertSame(1000.0, MarketplaceOrderService::fee(10000));
        $this->assertSame(200.0, MarketplaceOrderService::fee(1000));
        FinanceRates::save(['marketplace_fee' => 0]);
        FinanceRates::apply();
        $this->assertSame(0.0, MarketplaceOrderService::fee(10000));
    }

    public function test_pages_commandes_et_arbitrage_s_affichent(): void
    {
        $o = $this->payer();
        $this->actingAs($this->acheteur)->get('/marketplace/orders')->assertOk()->assertSee('Vélo')->assertSee('reçu l', false);
        $this->actingAs($this->vendeur)->get('/marketplace/orders?tab=sales')->assertOk()->assertSee('remis l', false);
        $this->actingAs($this->acheteur)->get("/marketplace/{$this->annonce->id}")->assertOk()->assertSee('Achat sécurisé en cours');
        $this->actingAs($this->vendeur)->get("/marketplace/{$this->annonce->id}")->assertOk()->assertSee('Vente sécurisée en cours');
        $this->actingAs($this->admin())->get('/admin/marketplace-orders?status=held')->assertOk()->assertSee('Vélo');
        $this->actingAs($this->membre())->get('/admin/marketplace-orders')->assertForbidden();
    }

    public function test_la_page_annonce_propose_le_paiement_securise(): void
    {
        $this->actingAs($this->acheteur)->get("/marketplace/{$this->annonce->id}")->assertOk()->assertSee('Payer en sécurité avec Attasa Pay');
    }

    /** Taux réglé à 0 % : la vente doit tout de même figurer au registre, sinon elle n'existe nulle part. */
    public function test_une_vente_sans_commission_figure_quand_meme_au_registre(): void
    {
        config(['monetization.marketplace.fee_percent' => 0, 'monetization.marketplace.min_fee' => 0]);
        $commande = $this->payer();
        $this->assertEqualsWithDelta(0.0, (float) $commande->commission, 0.01);

        app(MarketplaceOrderService::class)->confirm($commande->fresh(), $this->acheteur);

        $ligne = \App\Models\PlatformRevenue::where('reference', $commande->reference)->firstOrFail();
        $this->assertSame('vente_marketplace', $ligne->source);
        $this->assertEqualsWithDelta(10000.0, (float) $ligne->gross, 0.01);
        $this->assertEqualsWithDelta(10000.0, (float) $ligne->payee_amount, 0.01);
        $this->assertEqualsWithDelta(0.0, (float) $ligne->commission, 0.01);
    }

    /** Achat remboursé : le registre doit montrer que l'acheteur a payé puis tout récupéré. */
    public function test_un_achat_rembourse_laisse_une_ecriture_equilibree(): void
    {
        $commande = $this->payer();
        app(MarketplaceOrderService::class)->cancel($commande->fresh(), $this->vendeur);

        $ligne = \App\Models\PlatformRevenue::where('reference', $commande->reference)->firstOrFail();
        $this->assertEqualsWithDelta(10000.0, (float) $ligne->gross, 0.01);
        $this->assertEqualsWithDelta(10000.0, (float) $ligne->payee_amount, 0.01);
        $this->assertEqualsWithDelta(0.0, (float) $ligne->commission, 0.01);
    }
}
