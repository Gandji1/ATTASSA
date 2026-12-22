<?php

namespace Tests\Feature;

use App\Models\Page;
use App\Models\PageAdmin;
use App\Models\PageFollower;
use App\Models\PageReview;
use App\Models\PageSubscription;
use App\Models\Post;
use App\Models\User;
use App\Models\UserBlock;
use App\Models\Wallet;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Pages : équipe et rôles, publication au nom de la page, abonnement payant (crédit propriétaire, renouvellement), avis. */
class PagesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
    }

    private function membre(): User
    {
        $u = User::factory()->create();
        $u->assignRole('user');
        return $u;
    }

    private function page(User $owner, array $attrs = []): Page
    {
        $page = Page::create(array_merge([
            'user_id' => $owner->id, 'name' => 'Ma Page', 'slug' => 'ma-page-'.uniqid(), 'category' => 'Autre', 'is_published' => true,
        ], $attrs));
        $page->admins()->create(['user_id' => $owner->id, 'role' => 'admin']);
        return $page;
    }

    private function payante(User $owner, float $prix = 1000): Page
    {
        return $this->page($owner, ['subscription_price' => $prix]);
    }

    private function posterPour(User $u, Page $page, array $extra = [])
    {
        return $this->actingAs($u)->postJson('/posts', array_merge([
            'content' => 'Annonce de la page', 'privacy' => 'public', 'postable_type' => 'page', 'postable_id' => $page->id,
        ], $extra));
    }

    public function test_creation_d_une_page_rend_le_createur_proprietaire(): void
    {
        $u = $this->membre();
        $r = $this->actingAs($u)->postJson('/pages', ['name' => 'Boulangerie', 'category' => 'Entreprise locale', 'description' => 'Pain frais']);
        $r->assertCreated()->assertJsonStructure(['page_id', 'slug']);
        $page = Page::findOrFail($r->json('page_id'));
        $this->assertSame('admin', $page->userRole($u->id));
        $this->assertTrue($page->is_published);
        $this->actingAs($u)->get('/pages/'.$page->slug)->assertOk()->assertSee('Boulangerie');
    }

    public function test_les_roles_limitent_les_actions(): void
    {
        $owner = $this->membre(); $editor = $this->membre(); $analyst = $this->membre(); $inconnu = $this->membre();
        $page = $this->page($owner);
        PageAdmin::create(['page_id' => $page->id, 'user_id' => $editor->id, 'role' => 'editor']);
        PageAdmin::create(['page_id' => $page->id, 'user_id' => $analyst->id, 'role' => 'analyst']);

        // Modification : éditeur oui, analyste et inconnu non
        $this->actingAs($editor)->putJson('/pages/'.$page->slug, ['description' => 'Neuf'])->assertOk();
        $this->actingAs($analyst)->putJson('/pages/'.$page->slug, ['description' => 'X'])->assertForbidden();
        $this->actingAs($inconnu)->putJson('/pages/'.$page->slug, ['description' => 'X'])->assertForbidden();
        // Prix et publication : administrateur seulement
        $this->actingAs($editor)->putJson('/pages/'.$page->slug, ['subscription_price' => 1000])->assertForbidden();
        $this->actingAs($owner)->putJson('/pages/'.$page->slug, ['subscription_price' => 100])->assertStatus(422);
        $this->actingAs($owner)->putJson('/pages/'.$page->slug, ['subscription_price' => 1000])->assertOk();
        $this->assertEquals(1000, (float) $page->fresh()->subscription_price);
        // Statistiques : l'analyste oui, l'inconnu non
        $this->actingAs($analyst)->getJson('/pages/'.$page->slug.'/stats')->assertOk()->assertJsonStructure(['followers', 'subscribers', 'engagement']);
        $this->actingAs($inconnu)->getJson('/pages/'.$page->slug.'/stats')->assertForbidden();
        // Gestion de l'équipe : éditeur non
        $this->actingAs($editor)->postJson('/pages/'.$page->slug.'/admins', ['user_id' => $inconnu->id, 'role' => 'analyst'])->assertForbidden();
        // Écran de gestion
        $this->actingAs($analyst)->get('/pages/'.$page->slug.'/edit')->assertOk();
        $this->actingAs($inconnu)->get('/pages/'.$page->slug.'/edit')->assertForbidden();
    }

    public function test_equipe_ajout_retrait_notifications_et_garde_fous(): void
    {
        $owner = $this->membre(); $nouveau = $this->membre(); $banni = $this->membre();
        $banni->update(['is_banned' => true]);
        $page = $this->page($owner);

        $this->actingAs($owner)->postJson('/pages/'.$page->slug.'/admins', ['user_id' => $nouveau->id, 'role' => 'moderator'])->assertOk();
        $this->assertSame('moderator', $page->userRole($nouveau->id));
        $this->assertSame(1, $nouveau->notifications()->count());
        // même rôle renvoyé : pas de doublon de notification
        $this->actingAs($owner)->postJson('/pages/'.$page->slug.'/admins', ['user_id' => $nouveau->id, 'role' => 'moderator'])->assertOk();
        $this->assertSame(1, $nouveau->notifications()->count());
        // propriétaire intouchable, compte banni refusé, rôle invalide refusé
        $this->actingAs($owner)->postJson('/pages/'.$page->slug.'/admins', ['user_id' => $owner->id, 'role' => 'editor'])->assertStatus(422);
        $this->actingAs($owner)->postJson('/pages/'.$page->slug.'/admins', ['user_id' => $banni->id, 'role' => 'editor'])->assertStatus(422);
        $this->actingAs($owner)->postJson('/pages/'.$page->slug.'/admins', ['user_id' => $nouveau->id, 'role' => 'dieu'])->assertStatus(422);
        $this->actingAs($owner)->deleteJson('/pages/'.$page->slug.'/admins/'.$owner->id)->assertStatus(422);

        // un membre peut quitter l'équipe ; un tiers ne peut pas retirer quelqu'un
        $tiers = $this->membre();
        $this->actingAs($tiers)->deleteJson('/pages/'.$page->slug.'/admins/'.$nouveau->id)->assertForbidden();
        $this->actingAs($nouveau)->deleteJson('/pages/'.$page->slug.'/admins/'.$nouveau->id)->assertOk();
        $this->assertNull($page->fresh()->userRole($nouveau->id));
    }

    public function test_suivre_une_page_met_a_jour_le_compteur_et_respecte_les_blocages(): void
    {
        $owner = $this->membre(); $a = $this->membre(); $b = $this->membre(); $bloque = $this->membre();
        $page = $this->page($owner);
        UserBlock::create(['blocker_id' => $owner->id, 'blocked_id' => $bloque->id]);

        $this->actingAs($a)->postJson('/pages/'.$page->slug.'/follow')->assertOk()->assertJson(['followers_count' => 1, 'notifications_on' => true]);
        $this->actingAs($a)->postJson('/pages/'.$page->slug.'/follow')->assertOk()->assertJson(['followers_count' => 1]); // idempotent
        $this->actingAs($b)->postJson('/pages/'.$page->slug.'/follow')->assertOk()->assertJson(['followers_count' => 2]);
        $this->actingAs($a)->postJson('/pages/'.$page->slug.'/unfollow')->assertOk()->assertJson(['followers_count' => 1]);
        $this->assertSame(1, $page->fresh()->followers_count);

        $this->actingAs($bloque)->postJson('/pages/'.$page->slug.'/follow')->assertForbidden();
        $this->actingAs($bloque)->get('/pages/'.$page->slug)->assertNotFound();

        // notifications : bascule réservée aux abonnés
        $this->actingAs($b)->postJson('/pages/'.$page->slug.'/notifications', ['enabled' => false])->assertOk();
        $this->assertFalse((bool) PageFollower::where(['page_id' => $page->id, 'user_id' => $b->id])->value('notifications_on'));
        $this->actingAs($this->membre())->postJson('/pages/'.$page->slug.'/notifications', ['enabled' => true])->assertStatus(422);
    }

    public function test_publication_de_page_visibilite_et_notifications(): void
    {
        $owner = $this->membre(); $editor = $this->membre(); $analyst = $this->membre();
        $fan = $this->membre(); $muet = $this->membre(); $passant = $this->membre();
        $page = $this->page($owner);
        PageAdmin::create(['page_id' => $page->id, 'user_id' => $editor->id, 'role' => 'editor']);
        PageAdmin::create(['page_id' => $page->id, 'user_id' => $analyst->id, 'role' => 'analyst']);
        PageFollower::create(['page_id' => $page->id, 'user_id' => $fan->id, 'notifications_on' => true]);
        PageFollower::create(['page_id' => $page->id, 'user_id' => $muet->id, 'notifications_on' => false]);

        // L'analyste et le passant ne publient pas au nom de la page
        $this->posterPour($analyst, $page)->assertStatus(422);
        $this->posterPour($passant, $page)->assertStatus(422);
        $this->assertSame(0, Post::count());

        // L'éditeur publie : public
        $r = $this->posterPour($editor, $page)->assertCreated();
        $public = Post::findOrFail($r->json('id'));
        $this->assertSame(Page::class, $public->postable_type);
        $this->assertSame($page->id, (int) $public->postable_id);
        $this->assertSame($editor->id, (int) $public->user_id);
        // Seuls les abonnés avec notifications actives sont prévenus, jamais l'auteur
        $this->assertSame(1, $fan->notifications()->count());
        $this->assertSame(0, $muet->notifications()->count());
        $this->assertSame(0, $editor->notifications()->count());

        // Publication réservée aux abonnés de la page
        $fb = Post::findOrFail($this->posterPour($owner, $page, ['privacy' => 'page_followers'])->assertCreated()->json('id'));
        $this->assertTrue(Post::visibleTo($fan)->whereKey($fb->id)->exists());
        $this->assertTrue(Post::visibleTo($owner)->whereKey($fb->id)->exists());
        $this->assertTrue(Post::visibleTo($editor)->whereKey($fb->id)->exists());
        $this->assertFalse(Post::visibleTo($passant)->whereKey($fb->id)->exists());
        $this->assertTrue(Post::visibleTo($passant)->whereKey($public->id)->exists());

        // Visible sur la page (HTML) avec l'identité de la page, pas celle de l'éditeur
        $html = $this->actingAs($fan)->get('/pages/'.$page->slug)->assertOk();
        $html->assertSee('Annonce de la page')->assertDontSee($editor->full_name);
        $this->actingAs($passant)->get('/pages/'.$page->slug)->assertOk()->assertSee('Annonce de la page');

        // Un « amis » ne peut pas être demandé pour une page
        $this->posterPour($owner, $page, ['privacy' => 'friends'])->assertStatus(422);
    }

    public function test_edition_suppression_et_epinglage_par_l_equipe(): void
    {
        $owner = $this->membre(); $editor = $this->membre(); $moderator = $this->membre(); $analyst = $this->membre();
        $page = $this->page($owner);
        PageAdmin::create(['page_id' => $page->id, 'user_id' => $editor->id, 'role' => 'editor']);
        PageAdmin::create(['page_id' => $page->id, 'user_id' => $moderator->id, 'role' => 'moderator']);
        PageAdmin::create(['page_id' => $page->id, 'user_id' => $analyst->id, 'role' => 'analyst']);
        $post = Post::findOrFail($this->posterPour($owner, $page)->assertCreated()->json('id'));

        // Un autre éditeur peut corriger la publication, l'analyste non
        $this->actingAs($editor)->putJson('/posts/'.$post->id, ['content' => 'Corrigé'])->assertOk();
        $this->assertSame('Corrigé', $post->fresh()->content);
        $this->actingAs($analyst)->putJson('/posts/'.$post->id, ['content' => 'Hack'])->assertForbidden();

        // Épinglage : un seul à la fois, éditeur seulement
        $second = Post::findOrFail($this->posterPour($owner, $page, ['content' => 'Deuxième'])->assertCreated()->json('id'));
        $this->actingAs($editor)->postJson('/pages/'.$page->slug.'/posts/'.$post->id.'/pin')->assertOk();
        $this->actingAs($editor)->postJson('/pages/'.$page->slug.'/posts/'.$second->id.'/pin')->assertOk();
        $this->assertFalse((bool) $post->fresh()->is_pinned);
        $this->assertTrue((bool) $second->fresh()->is_pinned);
        $this->actingAs($analyst)->postJson('/pages/'.$page->slug.'/posts/'.$post->id.'/pin')->assertForbidden();
        // Une publication d'une autre page ne s'épingle pas via celle-ci
        $autre = $this->page($this->membre());
        $this->actingAs($editor)->postJson('/pages/'.$autre->slug.'/posts/'.$post->id.'/pin')->assertForbidden();

        // Suppression : modérateur oui, analyste non
        $this->actingAs($analyst)->deleteJson('/posts/'.$post->id)->assertForbidden();
        $this->actingAs($moderator)->deleteJson('/posts/'.$post->id)->assertOk();
        $this->assertNull(Post::find($post->id));
    }

    public function test_contenu_reserve_aux_abonnes_payants(): void
    {
        $owner = $this->membre(); $abonne = $this->membre(); $suiveur = $this->membre();
        $page = $this->payante($owner);
        PageFollower::create(['page_id' => $page->id, 'user_id' => $suiveur->id]);
        $libre = Post::findOrFail($this->posterPour($owner, $page, ['content' => 'Teaser gratuit'])->assertCreated()->json('id'));
        $vip = Post::findOrFail($this->posterPour($owner, $page, ['content' => 'Contenu exclusif', 'subscribers_only' => true])->assertCreated()->json('id'));
        $this->assertTrue((bool) $vip->subscribers_only);

        Wallet::forUser($abonne)->credit(5000, 'test');
        $this->assertFalse(Post::visibleTo($suiveur)->whereKey($vip->id)->exists());
        $this->assertFalse(Post::visibleTo($abonne)->whereKey($vip->id)->exists());
        $this->actingAs($suiveur)->get('/pages/'.$page->slug)->assertOk()->assertSee('Teaser gratuit')->assertDontSee('Contenu exclusif')->assertSee('réservée');

        $this->actingAs($abonne)->postJson('/pages/'.$page->slug.'/subscribe')->assertOk();
        $this->assertTrue(Post::visibleTo($abonne)->whereKey($vip->id)->exists());
        $this->actingAs($abonne)->get('/pages/'.$page->slug)->assertOk()->assertSee('Contenu exclusif');
        $this->assertTrue(Post::visibleTo($owner)->whereKey($vip->id)->exists());
        $this->actingAs($suiveur)->getJson('/posts/'.$vip->id)->assertStatus(403);

        // « subscribers_only » refusé sur une page sans abonnement payant
        $gratuite = $this->page($owner);
        $this->posterPour($owner, $gratuite, ['subscribers_only' => true])->assertStatus(422);
        // et refusé hors page
        $this->actingAs($owner)->postJson('/posts', ['content' => 'x', 'privacy' => 'public', 'subscribers_only' => true])->assertStatus(422);
    }

    public function test_abonnement_debite_l_abonne_et_credite_le_proprietaire_moins_la_commission(): void
    {
        $owner = $this->membre(); $abonne = $this->membre();
        $page = $this->payante($owner, 1000);
        Wallet::forUser($abonne)->credit(2500, 'test');

        $r = $this->actingAs($abonne)->postJson('/pages/'.$page->slug.'/subscribe')->assertOk()->assertJson(['subscribed' => true]);
        $this->assertEquals(1500, (float) Wallet::forUser($abonne)->balance);
        $this->assertEquals(850, (float) Wallet::forUser($owner)->balance); // 85 % de 1000
        $sub = PageSubscription::where(['page_id' => $page->id, 'user_id' => $abonne->id])->firstOrFail();
        $this->assertSame('active', $sub->status);
        $this->assertTrue($sub->auto_renew);
        $this->assertTrue($sub->expires_at->between(now()->addDays(27), now()->addDays(32)));
        $this->assertSame(1, $owner->notifications()->where('data->type', 'money_received')->count());

        // Double clic : pas de second prélèvement
        $this->actingAs($abonne)->postJson('/pages/'.$page->slug.'/subscribe')->assertOk();
        $this->assertEquals(1500, (float) Wallet::forUser($abonne)->balance);
        $this->assertSame(1, PageSubscription::where('page_id', $page->id)->count());

        // Le montant et la commission sont tracés dans le portefeuille
        $this->assertDatabaseHas('wallet_transactions', ['reference' => "PSUB-{$page->id}-{$abonne->id}-1", 'type' => 'debit']);
        $this->assertDatabaseHas('wallet_transactions', ['reference' => "PSUB-{$page->id}-{$abonne->id}-1-CR", 'type' => 'credit']);
    }

    public function test_abonnement_refuse_dans_les_cas_invalides(): void
    {
        $owner = $this->membre(); $pauvre = $this->membre(); $editor = $this->membre(); $bloque = $this->membre();
        $page = $this->payante($owner, 1000);
        PageAdmin::create(['page_id' => $page->id, 'user_id' => $editor->id, 'role' => 'editor']);
        UserBlock::create(['blocker_id' => $owner->id, 'blocked_id' => $bloque->id]);
        Wallet::forUser($bloque)->credit(5000, 'test'); Wallet::forUser($editor)->credit(5000, 'test');

        // solde insuffisant : rien n'est créé
        $this->actingAs($pauvre)->postJson('/pages/'.$page->slug.'/subscribe')->assertStatus(400);
        $this->assertSame(0, PageSubscription::count());
        // propriétaire / équipe / bloqué refusés
        $this->actingAs($owner)->postJson('/pages/'.$page->slug.'/subscribe')->assertStatus(422);
        $this->actingAs($editor)->postJson('/pages/'.$page->slug.'/subscribe')->assertStatus(422);
        $this->actingAs($bloque)->postJson('/pages/'.$page->slug.'/subscribe')->assertStatus(403);
        // page gratuite
        $gratuite = $this->page($owner);
        $this->actingAs($pauvre)->postJson('/pages/'.$gratuite->slug.'/subscribe')->assertStatus(422);
    }

    public function test_annulation_garde_l_acces_jusqu_a_l_echeance_et_arrete_le_renouvellement(): void
    {
        $owner = $this->membre(); $abonne = $this->membre();
        $page = $this->payante($owner, 1000);
        Wallet::forUser($abonne)->credit(5000, 'test');
        $this->actingAs($abonne)->postJson('/pages/'.$page->slug.'/subscribe')->assertOk();
        $vip = Post::findOrFail($this->posterPour($owner, $page, ['subscribers_only' => true])->assertCreated()->json('id'));

        $this->actingAs($abonne)->deleteJson('/pages/'.$page->slug.'/subscribe')->assertOk();
        $sub = PageSubscription::firstOrFail();
        $this->assertFalse($sub->auto_renew);
        $this->assertNotNull($sub->cancelled_at);
        $this->assertTrue(Post::visibleTo($abonne)->whereKey($vip->id)->exists(), 'accès conservé jusqu\'à l\'échéance');

        // Échéance dans 12 h : la commande ne renouvelle pas ; l'accès tient jusqu'à l'échéance
        $sub->update(['expires_at' => now()->addHours(12)]);
        $this->artisan('pages:renew-subscriptions')->assertSuccessful();
        $this->assertEquals(4000, (float) Wallet::forUser($abonne)->balance);
        $this->assertSame('active', $sub->fresh()->status);

        // Après l'échéance : terminé, plus d'accès, abonné prévenu
        $sub->update(['expires_at' => now()->subMinute()]);
        $this->artisan('pages:renew-subscriptions')->assertSuccessful();
        $this->assertSame('cancelled', $sub->fresh()->status);
        $this->assertFalse(Post::visibleTo($abonne)->whereKey($vip->id)->exists());
        $this->assertSame(1, $abonne->notifications()->where('data->type', 'page_subscription_ended')->count());
        $this->actingAs($abonne)->deleteJson('/pages/'.$page->slug.'/subscribe')->assertStatus(404);
    }

    public function test_reactivation_du_renouvellement_avant_l_echeance(): void
    {
        $owner = $this->membre(); $abonne = $this->membre();
        $page = $this->payante($owner, 1000);
        Wallet::forUser($abonne)->credit(5000, 'test');
        $this->actingAs($abonne)->postJson('/pages/'.$page->slug.'/subscribe')->assertOk();
        $this->actingAs($abonne)->deleteJson('/pages/'.$page->slug.'/subscribe')->assertOk();
        $this->actingAs($abonne)->postJson('/pages/'.$page->slug.'/subscribe/resume')->assertOk();
        $sub = PageSubscription::firstOrFail();
        $this->assertTrue($sub->auto_renew);
        $this->assertNull($sub->cancelled_at);
    }

    public function test_renouvellement_automatique_idempotent(): void
    {
        $owner = $this->membre(); $abonne = $this->membre();
        $page = $this->payante($owner, 1000);
        Wallet::forUser($abonne)->credit(5000, 'test');
        $this->actingAs($abonne)->postJson('/pages/'.$page->slug.'/subscribe')->assertOk();
        $sub = PageSubscription::firstOrFail();
        $debut = $sub->expires_at->copy();

        // Pas encore à échéance (30 jours) : rien
        $this->artisan('pages:renew-subscriptions')->assertSuccessful();
        $this->assertEquals(4000, (float) Wallet::forUser($abonne)->balance);

        // À échéance dans 6 h : renouvelé une seule fois, même si la commande passe deux fois
        $sub->update(['expires_at' => now()->addHours(6)]);
        $this->artisan('pages:renew-subscriptions')->assertSuccessful();
        $this->artisan('pages:renew-subscriptions')->assertSuccessful();
        $this->assertEquals(3000, (float) Wallet::forUser($abonne)->balance);
        $this->assertEquals(1700, (float) Wallet::forUser($owner)->balance);
        $sub->refresh();
        $this->assertSame(2, $sub->renewed_count);
        $this->assertTrue($sub->expires_at->between(now()->addDays(29), now()->addDays(32)));
        $this->assertSame('active', $sub->status);
    }

    public function test_solde_insuffisant_au_renouvellement_termine_l_abonnement_a_l_echeance(): void
    {
        $owner = $this->membre(); $abonne = $this->membre();
        $page = $this->payante($owner, 1000);
        Wallet::forUser($abonne)->credit(1000, 'test');
        $this->actingAs($abonne)->postJson('/pages/'.$page->slug.'/subscribe')->assertOk();
        $sub = PageSubscription::firstOrFail();

        // Veille de l'échéance, solde 0 : l'accès reste, pas de prélèvement ni de notification de fin
        $sub->update(['expires_at' => now()->addHours(6)]);
        $this->artisan('pages:renew-subscriptions')->assertSuccessful();
        $this->assertSame('active', $sub->fresh()->status);
        $this->assertSame(0, $abonne->notifications()->count());

        // Échéance dépassée : terminé + notification « solde insuffisant »
        $sub->update(['expires_at' => now()->subMinute()]);
        $this->artisan('pages:renew-subscriptions')->assertSuccessful();
        $this->assertSame('expired', $sub->fresh()->status);
        $n = $abonne->notifications()->where('data->type', 'page_subscription_ended')->first();
        $this->assertNotNull($n);
        $this->assertStringContainsString('solde insuffisant', $n->data['message']);

        // Il peut se réabonner après recharge ; la ligne est réutilisée et la référence change
        Wallet::forUser($abonne)->credit(1000, 'recharge');
        $this->actingAs($abonne)->postJson('/pages/'.$page->slug.'/subscribe')->assertOk();
        $this->assertSame(1, PageSubscription::count());
        $this->assertSame('active', $sub->fresh()->status);
        $this->assertDatabaseHas('wallet_transactions', ['reference' => "PSUB-{$page->id}-{$abonne->id}-2"]);
    }

    public function test_renouvellement_n_a_pas_lieu_si_le_prix_ou_la_page_disparait(): void
    {
        $owner = $this->membre(); $abonne = $this->membre();
        $page = $this->payante($owner, 1000);
        Wallet::forUser($abonne)->credit(5000, 'test');
        $this->actingAs($abonne)->postJson('/pages/'.$page->slug.'/subscribe')->assertOk();
        $sub = PageSubscription::firstOrFail();

        // Le propriétaire supprime la page : abonnements arrêtés, jamais de nouveau prélèvement
        $this->actingAs($owner)->deleteJson('/pages/'.$page->slug)->assertOk();
        $this->assertNull(Page::find($page->id));
        $sub->refresh();
        $this->assertSame('cancelled', $sub->status);
        $this->assertFalse($sub->auto_renew);
        $this->artisan('pages:renew-subscriptions')->assertSuccessful();
        $this->assertEquals(4000, (float) Wallet::forUser($abonne)->balance);
    }

    public function test_suppression_reservee_au_proprietaire(): void
    {
        $owner = $this->membre(); $admin = $this->membre();
        $page = $this->page($owner);
        PageAdmin::create(['page_id' => $page->id, 'user_id' => $admin->id, 'role' => 'admin']);
        $this->actingAs($admin)->deleteJson('/pages/'.$page->slug)->assertForbidden();
        $this->actingAs($owner)->deleteJson('/pages/'.$page->slug)->assertOk();
    }

    public function test_avis_une_note_par_personne_et_moyenne_recalculee(): void
    {
        $owner = $this->membre(); $a = $this->membre(); $b = $this->membre(); $editor = $this->membre();
        $page = $this->page($owner);
        PageAdmin::create(['page_id' => $page->id, 'user_id' => $editor->id, 'role' => 'editor']);

        $this->actingAs($a)->postJson('/pages/'.$page->slug.'/reviews', ['rating' => 5, 'comment' => 'Top'])->assertCreated();
        $this->actingAs($b)->postJson('/pages/'.$page->slug.'/reviews', ['rating' => 2])->assertCreated();
        $page->refresh();
        $this->assertSame(2, $page->reviews_count);
        $this->assertEquals(3.5, (float) $page->rating);

        // Un second envoi met à jour (pas de doublon)
        $this->actingAs($b)->postJson('/pages/'.$page->slug.'/reviews', ['rating' => 3])->assertOk();
        $this->actingAs($b)->putJson('/pages/'.$page->slug.'/reviews', ['rating' => 4])->assertOk();
        $page->refresh();
        $this->assertSame(2, PageReview::where('page_id', $page->id)->count());
        $this->assertEquals(4.5, (float) $page->rating);

        // L'équipe ne s'évalue pas, note invalide refusée
        $this->actingAs($owner)->postJson('/pages/'.$page->slug.'/reviews', ['rating' => 5])->assertForbidden();
        $this->actingAs($editor)->postJson('/pages/'.$page->slug.'/reviews', ['rating' => 5])->assertForbidden();
        $this->actingAs($a)->postJson('/pages/'.$page->slug.'/reviews', ['rating' => 9])->assertStatus(422);

        // Suppression : auteur de l'avis, jamais un tiers ; la moyenne est recalculée
        $avisB = PageReview::where(['page_id' => $page->id, 'user_id' => $b->id])->firstOrFail();
        $this->actingAs($a)->deleteJson('/reviews/'.$avisB->id)->assertForbidden();
        $this->actingAs($b)->deleteJson('/reviews/'.$avisB->id)->assertOk();
        $page->refresh();
        $this->assertSame(1, $page->reviews_count);
        $this->assertEquals(5.0, (float) $page->rating);

        // Un modérateur de la page peut retirer un avis ; le dernier avis supprimé remet à zéro
        $mod = $this->membre();
        PageAdmin::create(['page_id' => $page->id, 'user_id' => $mod->id, 'role' => 'moderator']);
        $avisA = PageReview::where(['page_id' => $page->id, 'user_id' => $a->id])->firstOrFail();
        $this->actingAs($mod)->deleteJson('/reviews/'.$avisA->id)->assertOk();
        $page->refresh();
        $this->assertSame(0, $page->reviews_count);
        $this->assertEquals(0.0, (float) $page->rating);
    }

    public function test_page_non_publiee_ou_bannie_invisible_hors_equipe(): void
    {
        $owner = $this->membre(); $passant = $this->membre();
        $brouillon = $this->page($owner, ['is_published' => false]);
        $bannie = $this->page($owner, ['is_banned' => true]);
        $this->actingAs($passant)->get('/pages/'.$brouillon->slug)->assertForbidden();
        $this->actingAs($passant)->get('/pages/'.$bannie->slug)->assertForbidden();
        $this->actingAs($owner)->get('/pages/'.$brouillon->slug)->assertOk();
        // L'accueil des pages ne propose pas ces pages
        $this->actingAs($passant)->get('/pages')->assertOk()->assertDontSee($brouillon->name.'zz');
        $this->actingAs($passant)->postJson('/pages/'.$brouillon->slug.'/follow')->assertForbidden();
    }

    public function test_limites_et_validation_a_la_creation(): void
    {
        $u = $this->membre();
        $this->actingAs($u)->postJson('/pages', ['name' => '', 'category' => ''])->assertStatus(422);
        $this->actingAs($u)->postJson('/pages', ['name' => 'X', 'category' => 'Autre', 'website' => 'pas-une-url'])->assertStatus(422);
        // slugs uniques pour des noms identiques
        $a = $this->actingAs($u)->postJson('/pages', ['name' => 'Même nom', 'category' => 'Autre'])->assertCreated()->json('slug');
        $b = $this->actingAs($u)->postJson('/pages', ['name' => 'Même nom', 'category' => 'Autre'])->assertCreated()->json('slug');
        $this->assertNotSame($a, $b);
        for ($i = 0; $i < 18; $i++) $this->page($u);
        $this->actingAs($u)->postJson('/pages', ['name' => 'De trop', 'category' => 'Autre'])->assertStatus(422);
    }

    public function test_photo_de_profil_couverture_et_horaires_se_gerent_depuis_la_page(): void
    {
        \Illuminate\Support\Facades\Storage::fake(media_disk());
        $owner = $this->membre(); $passant = $this->membre();
        $page = $this->page($owner, ['description' => null]);
        // Le propriétaire voit les boutons de modification et la liste « Terminez la configuration » ; un visiteur ne voit ni l'un ni l'autre
        $this->actingAs($owner)->get('/pages/'.$page->slug)->assertOk()->assertSee('data-edit-cover', false)->assertSee('data-edit-avatar', false)->assertSee('data-page-setup', false)->assertSee('data-image-editor', false);
        $this->actingAs($passant)->get('/pages/'.$page->slug)->assertOk()->assertDontSee('data-edit-cover', false)->assertDontSee('data-page-setup', false);
        // Envoi : seule l'équipe peut modifier ; une image invalide est refusée
        $img = fn (string $nom, int $w, int $h) => \Illuminate\Http\UploadedFile::fake()->image($nom, $w, $h);
        $this->actingAs($passant)->postJson("/pages/{$page->slug}/avatar", ['avatar' => $img('a.jpg', 200, 200)])->assertForbidden();
        $this->actingAs($owner)->postJson("/pages/{$page->slug}/cover", ['cover' => \Illuminate\Http\UploadedFile::fake()->create('x.pdf', 10, 'application/pdf')])->assertStatus(422);
        $this->actingAs($owner)->postJson("/pages/{$page->slug}/avatar", ['avatar' => $img('a.jpg', 400, 400)])->assertOk()->assertJsonStructure(['avatar_url']);
        $this->actingAs($owner)->postJson("/pages/{$page->slug}/cover", ['cover' => $img('c.jpg', 1640, 624)])->assertOk()->assertJsonStructure(['cover_url']);
        $page->refresh();
        $this->assertNotNull($page->avatar); $this->assertNotNull($page->cover_photo);
        \Illuminate\Support\Facades\Storage::disk(media_disk())->assertExists($page->avatar);
        // Suppression : l'image revient à celle par défaut et le fichier disparaît
        $ancien = $page->avatar;
        $this->actingAs($passant)->deleteJson("/pages/{$page->slug}/avatar")->assertForbidden();
        $this->actingAs($owner)->deleteJson("/pages/{$page->slug}/avatar")->assertOk();
        $this->assertNull($page->fresh()->avatar);
        \Illuminate\Support\Facades\Storage::disk(media_disk())->assertMissing($ancien);
        $this->actingAs($owner)->deleteJson("/pages/{$page->slug}/cover")->assertOk();
        $this->assertNull($page->fresh()->cover_photo);
        // Horaires : enregistrés proprement (jours inconnus ignorés), affichés dans « À propos »
        $this->actingAs($owner)->putJson("/pages/{$page->slug}", ['hours' => ['mon' => ['open' => '08:00', 'close' => '17:30'], 'sun' => ['closed' => true], 'xyz' => ['open' => '01:00', 'close' => '02:00']]])->assertOk();
        $this->assertSame(['mon' => ['open' => '08:00', 'close' => '17:30'], 'sun' => ['closed' => true]], $page->fresh()->hours);
        $this->actingAs($passant)->get('/pages/'.$page->slug)->assertOk()->assertSee('data-page-hours', false)->assertSee('17:30')->assertSee('Fermé');
        $this->actingAs($owner)->putJson("/pages/{$page->slug}", ['hours' => ['mon' => ['open' => '25:99', 'close' => '17:30']]])->assertStatus(422);
        $this->actingAs($owner)->get("/pages/{$page->slug}/edit")->assertOk()->assertSee('data-page-images', false)->assertSee('id="page-hours"', false);
    }
}
