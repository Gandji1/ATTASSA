<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\MarketplaceListing;
use App\Models\Page;
use App\Models\Post;
use App\Models\User;
use App\Models\UserBlock;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Annonces, offres d'emploi, avis et événements publiés → carte dans le fil, lien vers la page d'origine. */
class FilAnnoncesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        Storage::fake(media_disk());
        Storage::fake(private_disk());
    }

    private function membre(): User
    {
        $u = User::factory()->create();
        $u->assignRole('user');
        return $u;
    }

    private function page(User $o): Page
    {
        return Page::create(['user_id' => $o->id, 'name' => 'Boutique Awa', 'slug' => 'awa-'.uniqid(), 'category' => 'x', 'is_published' => true]);
    }

    private function publierAnnonce(User $v, string $titre = 'Vélo de ville'): int
    {
        return $this->actingAs($v)->postJson('/marketplace', [
            'title' => $titre, 'category' => 'hobbies', 'price' => 45000, 'description' => 'Très bon état',
            'images' => [UploadedFile::fake()->image('a.jpg')],
        ])->assertCreated()->json('listing_id');
    }

    private function avecSolde(User $u, float $montant = 5000): User
    {
        \App\Models\Wallet::forUser($u)->credit($montant, 'Recharge de test');
        return $u;
    }

    public function test_une_annonce_publiee_reste_sur_marketplace_et_n_encombre_pas_le_fil(): void
    {
        $vendeur = $this->membre(); $lecteur = $this->membre();
        $id = $this->publierAnnonce($vendeur);

        $this->assertSame(0, Post::where('attachable_type', MarketplaceListing::class)->count());
        $this->actingAs($lecteur)->get(route('feed.index'))->assertOk()->assertDontSee('data-attachment="listing"', false)->assertDontSee('Vélo de ville');
        $this->actingAs($lecteur)->get(route('marketplace.index'))->assertOk()->assertSee('Vélo de ville');
    }

    public function test_boostee_l_annonce_passe_dans_le_fil_et_le_quitte_a_la_fin_du_boost(): void
    {
        $vendeur = $this->avecSolde($this->membre()); $lecteur = $this->membre();
        $id = $this->publierAnnonce($vendeur);

        $r = $this->actingAs($vendeur)->postJson('/marketplace/'.$id.'/boost', ['budget' => 100, 'duration_minutes' => 60])->assertCreated();
        $this->assertSame('active', $r->json('status'));
        $boost = \App\Models\PostBoost::findOrFail($r->json('id'));
        $this->assertSame($id, (int) $boost->listing_id);

        $post = Post::where('attachable_type', MarketplaceListing::class)->where('attachable_id', $id)->firstOrFail();
        $this->assertSame('listing', $post->type);
        $this->assertSame($post->id, (int) $boost->post_id);
        $this->actingAs($lecteur)->get(route('feed.index'))->assertOk()->assertSee('data-attachment="listing"', false)->assertSee('Vélo de ville')->assertSee(route('marketplace.show', $id), false);
        $this->actingAs($lecteur)->get('/posts/'.$post->id)->assertOk()->assertSee(route('marketplace.show', $id), false);

        // Fin du boost : la carte quitte le fil, l'annonce reste sur Marketplace, le reliquat est rendu
        app(\App\Services\Ads\AdService::class)->closeBoost($boost, 'completed');
        $this->assertSame(0, Post::where('attachable_type', MarketplaceListing::class)->count());
        $this->actingAs($lecteur)->get(route('marketplace.index'))->assertSee('Vélo de ville');
        $this->assertEquals(5000, \App\Models\Wallet::forUser($vendeur)->fresh()->balance);
        // Mes boosts renvoie vers l'annonce
        $this->actingAs($vendeur)->get(route('ads.boosts'))->assertOk()->assertSee(route('marketplace.show', $id), false);
    }

    public function test_seul_le_vendeur_booste_son_annonce_et_un_second_paiement_recharge_le_meme_boost(): void
    {
        $vendeur = $this->avecSolde($this->membre()); $autre = $this->avecSolde($this->membre());
        $id = $this->publierAnnonce($vendeur);
        $this->actingAs($autre)->postJson('/marketplace/'.$id.'/boost', ['budget' => 100, 'duration_minutes' => 60])->assertForbidden();
        $r1 = $this->actingAs($vendeur)->postJson('/marketplace/'.$id.'/boost', ['budget' => 100, 'duration_minutes' => 60])->assertCreated();
        // Rebooster pendant la diffusion : accepté, le temps et le budget s'ajoutent, sans seconde carte dans le fil
        $r2 = $this->actingAs($vendeur)->postJson('/marketplace/'.$id.'/boost', ['budget' => 100, 'duration_minutes' => 60])->assertCreated();
        $this->assertEquals($r1->json('id'), $r2->json('id'));
        $this->assertEquals(1, $r2->json('topups_count'));
        $this->assertEquals(120, \App\Models\PostBoost::findOrFail($r1->json('id'))->durationMinutes());
        $this->assertSame(1, Post::where('attachable_type', MarketplaceListing::class)->count());

        // Le vendeur voit l'état de son boost (bouton « Recharger » dans Mes annonces et sur l'annonce)
        $etat = $this->actingAs($vendeur)->getJson('/marketplace/'.$id.'/boost/en-cours')->assertOk();
        $this->assertTrue($etat->json('en_cours'));
        $this->assertEquals(200, $etat->json('budget'));
        $this->actingAs($autre)->getJson('/marketplace/'.$id.'/boost/en-cours')->assertForbidden();
        $this->actingAs($vendeur)->get('/marketplace/selling')->assertOk()->assertSee('Recharger le boost');

        $id2 = $this->publierAnnonce($vendeur, 'Table');
        MarketplaceListing::findOrFail($id2)->update(['status' => 'sold']);
        $this->actingAs($vendeur)->postJson('/marketplace/'.$id2.'/boost', ['budget' => 100, 'duration_minutes' => 60])->assertStatus(422);
    }

    public function test_un_boost_refuse_faute_de_solde_ne_laisse_aucune_carte_dans_le_fil(): void
    {
        $vendeur = $this->membre();
        $id = $this->publierAnnonce($vendeur);
        $this->actingAs($vendeur)->postJson('/marketplace/'.$id.'/boost', ['budget' => 100, 'duration_minutes' => 60])->assertClientError();
        $this->assertSame(0, Post::where('attachable_type', MarketplaceListing::class)->count());
    }

    public function test_annonce_vendue_ou_supprimee_arrete_son_boost_et_rembourse(): void
    {
        $v = $this->avecSolde($this->membre());
        $id = $this->publierAnnonce($v, 'Table');
        $this->actingAs($v)->postJson('/marketplace/'.$id.'/boost', ['budget' => 200, 'duration_minutes' => 60])->assertCreated();
        $this->assertEquals(4800, \App\Models\Wallet::forUser($v)->fresh()->balance);

        MarketplaceListing::findOrFail($id)->update(['status' => 'archived']);
        $this->assertSame(0, Post::where('attachable_id', $id)->where('type', 'listing')->count());
        $this->assertSame('cancelled', \App\Models\PostBoost::where('listing_id', $id)->value('status'));
        $this->assertEquals(5000, \App\Models\Wallet::forUser($v)->fresh()->balance);

        $id2 = $this->publierAnnonce($v, 'Chaise');
        $this->actingAs($v)->postJson('/marketplace/'.$id2.'/boost', ['budget' => 100, 'duration_minutes' => 60])->assertCreated();
        $this->actingAs($v)->deleteJson('/marketplace/'.$id2)->assertSuccessful();
        $this->assertSame(0, Post::where('attachable_id', $id2)->where('type', 'listing')->count());
        $this->assertEquals(5000, \App\Models\Wallet::forUser($v)->fresh()->balance);
    }

    public function test_la_carte_du_fil_d_une_annonce_ne_se_booste_pas_comme_une_publication(): void
    {
        $v = $this->avecSolde($this->membre());
        $id = $this->publierAnnonce($v);
        $this->actingAs($v)->postJson('/marketplace/'.$id.'/boost', ['budget' => 100, 'duration_minutes' => 60])->assertCreated();
        $post = Post::where('attachable_id', $id)->where('type', 'listing')->firstOrFail();
        $this->actingAs($v)->postJson("/posts/{$post->id}/boost", ['budget' => 100, 'duration_minutes' => 60])->assertStatus(422);
    }

    public function test_les_annonces_boostees_passent_en_tete_de_marketplace(): void
    {
        $v = $this->avecSolde($this->membre()); $lecteur = $this->membre();
        $ancien = $this->publierAnnonce($v, 'Annonce ancienne AAA');
        MarketplaceListing::whereKey($ancien)->update(['created_at' => now()->subDays(20), 'views_count' => 0]);
        $recent = $this->publierAnnonce($this->membre(), 'Annonce recente BBB');
        MarketplaceListing::whereKey($recent)->update(['views_count' => 500, 'saves_count' => 50]);
        $this->actingAs($v)->postJson('/marketplace/'.$ancien.'/boost', ['budget' => 100, 'duration_minutes' => 60])->assertCreated();

        $html = $this->actingAs($lecteur)->get(route('marketplace.index'))->assertOk()->assertSee('Sponsorisé')->getContent();
        $this->assertLessThan(strpos($html, 'Annonce recente BBB'), strpos($html, 'Annonce ancienne AAA'));
    }

    public function test_les_blocages_sont_respectes(): void
    {
        $v = $this->membre(); $bloque = $this->membre();
        UserBlock::create(['blocker_id' => $v->id, 'blocked_id' => $bloque->id]);
        $this->actingAs($v)->postJson('/marketplace', ['title' => 'Montre', 'category' => 'fashion', 'price' => 9000, 'images' => [UploadedFile::fake()->image('a.jpg')]])->assertCreated();
        $this->actingAs($bloque)->get(route('feed.index'))->assertOk()->assertDontSee('Montre');
    }

    public function test_offre_d_emploi_dans_le_fil_au_nom_de_la_page(): void
    {
        $owner = $this->membre(); $lecteur = $this->membre();
        $page = $this->page($owner);
        $id = $this->actingAs($owner)->postJson('/jobs', ['page_id' => $page->id, 'title' => 'Comptable', 'description' => 'Tenir les comptes', 'type' => 'contract'])->assertCreated()->json('job_id');
        $post = Post::where('type', 'job')->where('attachable_id', $id)->firstOrFail();
        $this->assertSame(Page::class, $post->postable_type);
        $this->actingAs($lecteur)->get(route('feed.index'))->assertSee('data-attachment="job"', false)->assertSee(route('jobs.show', $id), false);

        // Offre fermée : la carte quitte le fil
        \App\Models\Job::findOrFail($id)->update(['is_active' => false]);
        $this->assertSame(0, Post::where('type', 'job')->count());
    }

    public function test_avis_sur_une_page_dans_le_fil_une_seule_carte_par_avis(): void
    {
        $owner = $this->membre(); $client = $this->membre(); $lecteur = $this->membre();
        $page = $this->page($owner);
        $this->actingAs($client)->postJson('/pages/'.$page->slug.'/reviews', ['rating' => 4, 'comment' => 'Service impeccable'])->assertCreated();
        $this->actingAs($client)->putJson('/pages/'.$page->slug.'/reviews', ['rating' => 5, 'comment' => 'Encore mieux'])->assertOk();
        $this->assertSame(1, Post::where('type', 'review')->count());
        $this->assertSame('Encore mieux', Post::where('type', 'review')->first()->content);
        $this->actingAs($lecteur)->get(route('feed.index'))->assertSee('data-attachment="review"', false)->assertSee('Boutique Awa');
    }

    public function test_evenement_public_dans_le_fil_prive_jamais(): void
    {
        $org = $this->membre(); $lecteur = $this->membre();
        $mk = fn (array $x) => array_merge(['title' => 'Concert', 'type' => 'in_person', 'privacy' => 'public', 'location_name' => 'Palais', 'starts_at' => now()->addDays(5)->format('Y-m-d H:i:s')], $x);
        $pub = $this->actingAs($org)->postJson('/events', $mk([]))->assertCreated()->json('event_id');
        $this->actingAs($org)->postJson('/events', $mk(['title' => 'Dîner secret', 'privacy' => 'private']))->assertCreated();

        $this->assertSame(1, Post::where('type', 'event')->count());
        $this->assertSame($pub, (int) Post::where('type', 'event')->value('attachable_id'));
        $slug = Event::findOrFail($pub)->slug;
        $this->actingAs($lecteur)->get(route('feed.index'))->assertSee('data-attachment="event"', false)->assertSee(route('events.show', $slug), false)->assertDontSee('Dîner secret');
    }

    public function test_le_rattrapage_ne_reprend_plus_les_annonces_marketplace(): void
    {
        $v = $this->membre();
        MarketplaceListing::create(['user_id' => $v->id, 'title' => 'Ancienne annonce', 'category' => 'home', 'price' => 1000, 'status' => 'active']);
        $this->artisan('feed:annonces-rattrapage')->assertSuccessful();
        $this->assertSame(0, Post::where('type', 'listing')->count());
    }
}
