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

    public function test_la_comptabilite_montre_chaque_depense_des_membres(): void
    {
        $admin = $this->compte('admin');
        $annonceur = User::factory()->create();
        $annonceur->assignRole('user');
        Wallet::forUser($annonceur)->credit(5000, 'Recharge de test');
        $p = \App\Models\Post::factory()->create(['user_id' => $annonceur->id, 'privacy' => 'public']);

        // Un boost : l'argent quitte le portefeuille, donc la plateforme l'a encaissé
        $boost = app(\App\Services\Ads\AdService::class)->createBoost($annonceur, $p, 500, 4320, null);
        $ligne = \App\Models\PlatformRevenue::where('reference', 'BOOST-B'.$boost->id)->firstOrFail();
        $this->assertSame('boost_publication', $ligne->source);
        $this->assertEqualsWithDelta(500.0, (float) $ligne->gross, 0.01);        // payé par le membre
        $this->assertEqualsWithDelta(500.0, (float) $ligne->commission, 0.01);   // recette entière dès le paiement

        // La diffusion ne crée pas de seconde écriture : la recette était déjà acquise
        \App\Models\PostBoost::whereKey($boost->id)->update(['spent' => 180]);
        app(\App\Services\Ads\AdService::class)->inscrireRecette('boost', \App\Models\PostBoost::find($boost->id));
        $this->assertSame(1, \App\Models\PlatformRevenue::where('reference', 'BOOST-B'.$boost->id)->count());
        $ligne->refresh();
        $this->assertEqualsWithDelta(500.0, (float) $ligne->commission, 0.01);

        $r = $this->actingAs($admin)->get('/admin/comptabilite')->assertOk();
        $r->assertSee('Comptabilité');
        $r->assertSee('Boosts de publications');
        $r->assertSee('Argent détenu pour les membres', false);
        $r->assertSee('Aucun écart', false);                                   // payé = reversé + gardé, partout
        $r->assertSee('BOOST-B'.$boost->id);

        $this->actingAs($admin)->get('/admin/comptabilite?periode=tout')->assertOk();
        $csv = $this->actingAs($admin)->get('/admin/comptabilite/export?periode=tout');
        $csv->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8');
        $this->assertStringContainsString('BOOST-B'.$boost->id, $csv->streamedContent());
    }

    public function test_les_frais_de_retrait_sont_une_recette_de_la_plateforme(): void
    {
        config(['monetization.withdrawal.fee_percent' => 2]);
        $admin = $this->compte('admin');
        $u = User::factory()->create(['is_active' => true, 'created_at' => now()->subMonth()]);
        $u->assignRole('user');
        Wallet::forUser($u)->credit(50000, 'Recharge de test', 'TEST-ANCIEN');
        // La retenue sur les recharges récentes ne doit pas bloquer ce test
        \App\Models\WalletTransaction::where('reference', 'TEST-ANCIEN')->update(['created_at' => now()->subMonth()]);
        $methode = \App\Models\PaymentMethod::create(['user_id' => $u->id, 'type' => 'mobile_money', 'provider' => 'Wave', 'phone' => '+2250700000000', 'name' => 'Mon MoMo']);
        $retrait = app(\App\Services\WithdrawalService::class)->request($u, 10000, $methode);
        $this->assertSame(0, \App\Models\PlatformRevenue::where('source', 'frais_retrait')->count());

        app(\App\Services\WithdrawalService::class)->markPaid($retrait, $admin, 'PAYOUT-TEST');

        $ligne = \App\Models\PlatformRevenue::where('source', 'frais_retrait')->firstOrFail();
        $this->assertEqualsWithDelta((float) $retrait->fee, (float) $ligne->commission, 0.01);
        $this->assertEqualsWithDelta(10000.0, (float) $ligne->gross, 0.01);
        $this->assertEqualsWithDelta((float) $retrait->net_amount, (float) $ligne->payee_amount, 0.01);
    }

    /**
     * Garde-fou : un « pas » (step) qui ne tombe pas juste sur la valeur en vigueur rend le champ invalide
     * pour le navigateur, qui refuse alors d'envoyer TOUT le formulaire, sans le moindre message.
     * Les taux deviennent impossibles à enregistrer. Ce test vérifie que chaque champ reste saisissable.
     */
    public function test_le_formulaire_des_taux_reste_enregistrable_dans_un_navigateur(): void
    {
        $html = $this->actingAs($this->compte('admin'))->get('/admin/finance')->assertOk()->getContent();
        $doc = new \DOMDocument();
        @$doc->loadHTML('<?xml encoding="UTF-8">'.$html);
        $formulaire = null;
        foreach ((new \DOMXPath($doc))->query('//form') as $f) {
            if (str_contains($f->getAttribute('action'), '/finance/rates')) { $formulaire = $f; break; }
        }
        $this->assertNotNull($formulaire, 'Formulaire des taux introuvable.');

        $bloquants = [];
        foreach ((new \DOMXPath($doc))->query('.//input[@type="number"]', $formulaire) as $champ) {
            $pas = $champ->getAttribute('step');
            if ($pas === '' || $pas === 'any' || ! is_numeric($pas)) {
                continue;
            }
            $depart = is_numeric($champ->getAttribute('min')) ? (float) $champ->getAttribute('min') : 0.0;
            $ecart  = ((float) $champ->getAttribute('value') - $depart) / (float) $pas;
            if (abs($ecart - round($ecart)) > 0.0001) {
                $bloquants[] = $champ->getAttribute('name').' (valeur '.$champ->getAttribute('value').', pas '.$pas.')';
            }
        }
        $this->assertSame([], $bloquants, "Champs que le navigateur refuserait :\n".implode("\n", $bloquants));
    }

    /** Les gains versés aux créateurs sortent de la poche d'Attasa : ce doit être une charge, pas un oubli. */
    public function test_les_gains_verses_aux_createurs_sont_une_charge(): void
    {
        $admin = $this->compte('admin');
        $createur = User::factory()->create();
        $createur->assignRole('user');
        \App\Models\PlatformRevenue::inscrire('gains_createurs', 'CREATOR-TEST-1', [
            'gross' => 0, 'payee_amount' => 4000, 'commission' => -4000,
        ], null, $createur->id);
        \App\Models\PlatformRevenue::inscrire('cadeau_live', 'GIFT-TEST-1', [
            'gross' => 10000, 'payee_amount' => 8000, 'commission' => 2000,
        ], $createur->id, $createur->id);

        $r = $this->actingAs($admin)->get('/admin/comptabilite?periode=tout')->assertOk();
        $r->assertSee('Gains versés aux créateurs (dépense)', false);
        $r->assertSee('Ce qui appartient à Attasa', false);

        // Recettes 2 000, charges 4 000 : le résultat doit être négatif, jamais 6 000.
        $t = $r->viewData('totaux');
        $this->assertEqualsWithDelta(2000.0, $t['recettes'], 0.01);
        $this->assertEqualsWithDelta(4000.0, $t['charges'], 0.01);
        $this->assertEqualsWithDelta(-2000.0, $t['resultat'], 0.01);
    }
}
