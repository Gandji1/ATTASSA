<?php

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\MarketplaceListing;
use App\Models\User;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Une discussion par annonce (comme Facebook Marketplace) et recherche qui met les produits en premier plan. */
class MarketplaceDiscussionsRechercheTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void { parent::setUp(); $this->seed(RolesSeeder::class); }

    private function membre(): User { $u = User::factory()->create(); $u->assignRole('user'); return $u; }

    private function annonce(User $v, string $titre, array $o = []): MarketplaceListing
    {
        return MarketplaceListing::create($o + ['user_id' => $v->id, 'title' => $titre, 'category' => 'electronics', 'price' => 15000, 'status' => 'active', 'description' => 'Très bon état']);
    }

    public function test_chaque_annonce_a_sa_propre_discussion_avec_le_meme_vendeur(): void
    {
        $vendeur = $this->membre(); $client = $this->membre();
        $a = $this->annonce($vendeur, 'Téléphone Tecno'); $b = $this->annonce($vendeur, 'Ordinateur HP'); $c = $this->annonce($vendeur, 'Casque audio');

        $ids = [];
        foreach ([$a, $b, $c] as $l) {
            $ids[$l->id] = $this->actingAs($client)->postJson("/marketplace/{$l->id}/contact", ['message' => 'Bonjour, dispo ?'])->assertCreated()->json('conversation_id');
        }
        $this->assertCount(3, array_unique($ids), 'trois produits = trois discussions distinctes');
        foreach ($ids as $listingId => $convId) {
            $this->assertSame($listingId, (int) Conversation::findOrFail($convId)->listing_id);
        }

        // Réécrire pour le même produit reprend la même discussion
        $this->assertSame($ids[$a->id], $this->actingAs($client)->postJson("/marketplace/{$a->id}/contact", ['message' => 'Toujours là ?'])->json('conversation_id'));
        $this->assertSame(2, Conversation::find($ids[$a->id])->messages()->count());

        // Côté vendeur : trois discussions, chacune étiquetée par son produit
        $this->actingAs($vendeur)->get('/messages')->assertOk()->assertSee('Téléphone Tecno')->assertSee('Ordinateur HP')->assertSee('Casque audio');
    }

    public function test_deux_acheteurs_ont_chacun_leur_discussion_sur_la_meme_annonce(): void
    {
        $vendeur = $this->membre(); $c1 = $this->membre(); $c2 = $this->membre();
        $a = $this->annonce($vendeur, 'Vélo');
        $i1 = $this->actingAs($c1)->postJson("/marketplace/{$a->id}/contact", [])->json('conversation_id');
        $i2 = $this->actingAs($c2)->postJson("/marketplace/{$a->id}/contact", [])->json('conversation_id');
        $this->assertNotSame($i1, $i2);
        $this->actingAs($c1)->get("/messages/{$i2}")->assertForbidden();
    }

    public function test_la_discussion_d_une_annonce_n_est_pas_la_conversation_privee_habituelle(): void
    {
        $vendeur = $this->membre(); $client = $this->membre();
        $a = $this->annonce($vendeur, 'Radio');
        $conv = $this->actingAs($client)->postJson("/marketplace/{$a->id}/contact", [])->json('conversation_id');
        // « Écrire » depuis un profil ouvre la conversation privée générale, distincte de celle de l'annonce
        $privee = $this->actingAs($client)->postJson('/conversations/private', ['user_id' => $vendeur->id])->assertSuccessful()->json('conversation_id');
        $this->assertNotSame($conv, $privee);
        $this->assertNull(Conversation::find($privee)->listing_id);
    }

    public function test_la_page_de_discussion_montre_le_produit_et_le_vendeur_repond_dans_le_meme_fil(): void
    {
        $vendeur = $this->membre(); $client = $this->membre();
        $a = $this->annonce($vendeur, 'Machine à coudre', ['price' => 32000]);
        $conv = $this->actingAs($client)->postJson("/marketplace/{$a->id}/contact", [])->json('conversation_id');
        $this->actingAs($vendeur)->get("/messages/{$conv}")->assertOk()->assertSee('Machine à coudre')->assertSee('32 000')->assertSee(route('marketplace.show', $a), false);
    }

    public function test_offre_et_reponse_vont_dans_la_discussion_de_l_annonce(): void
    {
        $vendeur = $this->membre(); $client = $this->membre();
        $a = $this->annonce($vendeur, 'Montre', ['price_negotiable' => true]);
        $autre = $this->annonce($vendeur, 'Lunettes');
        $this->actingAs($client)->postJson("/marketplace/{$autre->id}/contact", [])->assertCreated();

        $offre = $this->actingAs($client)->postJson("/marketplace/{$a->id}/offer", ['amount' => 12000])->assertCreated()->json();
        $conv = Conversation::where('listing_id', $a->id)->firstOrFail();
        $this->assertSame($conv->id, (int) $offre['conversation_id']);
        $this->actingAs($vendeur)->postJson("/marketplace-offers/{$offre['id']}", ['action' => 'accept'])->assertOk();
        $this->assertSame(2, $conv->messages()->count());
        $this->assertSame(1, Conversation::where('listing_id', $autre->id)->firstOrFail()->messages()->count());
    }

    public function test_la_recherche_trouve_aussi_les_videos_les_evenements_et_les_emplois(): void
    {
        $createur = $this->membre(); $lecteur = $this->membre();

        $post = \App\Models\Post::factory()->create(['user_id' => $createur->id, 'privacy' => 'public', 'content' => 'Danse à Cotonou']);
        \App\Models\Reel::create(['user_id' => $createur->id, 'post_id' => $post->id, 'video_path' => 'reels/x.mp4', 'duration' => 12]);

        \App\Models\Event::create(['user_id' => $createur->id, 'eventable_type' => User::class, 'eventable_id' => $createur->id,
            'title' => 'Concert à Cotonou', 'slug' => 'concert-cotonou', 'privacy' => 'public', 'type' => 'in_person',
            'location_name' => 'Cotonou', 'starts_at' => now()->addWeek()]);

        $page = \App\Models\Page::create(['user_id' => $createur->id, 'name' => 'Ma société', 'slug' => 'ma-societe',
            'category' => 'business', 'is_published' => true]);
        \App\Models\Job::create(['page_id' => $page->id, 'user_id' => $createur->id, 'title' => 'Vendeur à Cotonou',
            'description' => 'Poste de vendeur', 'category' => 'sales', 'location' => 'Cotonou', 'type' => 'full_time', 'status' => 'open']);

        $r = $this->actingAs($lecteur)->get('/search?q=Cotonou')->assertOk();
        $r->assertSee('Vidéos')->assertSee('Concert à Cotonou')->assertSee('Vendeur à Cotonou');

        $this->actingAs($lecteur)->get('/search?q=Cotonou&type=videos')->assertOk()->assertSee('Danse à Cotonou');
        $this->actingAs($lecteur)->get('/search?q=Cotonou&type=events')->assertOk()->assertSee('Concert à Cotonou')->assertDontSee('Vendeur à Cotonou');
        $this->actingAs($lecteur)->get('/search?q=Cotonou&type=jobs')->assertOk()->assertSee('Vendeur à Cotonou')->assertDontSee('Concert à Cotonou');
    }

    public function test_la_recherche_met_les_produits_marketplace_en_premier(): void
    {
        $vendeur = $this->membre(); $lecteur = $this->membre();
        $this->annonce($vendeur, 'Téléphone Samsung A14');
        $this->annonce($vendeur, 'Robe wax', ['category' => 'fashion']);
        $r = $this->actingAs($lecteur)->get('/search?q=samsung')->assertOk()->assertSee('Produits sur Marketplace')->assertSee('Téléphone Samsung A14')->assertDontSee('Robe wax');
        $this->actingAs($lecteur)->get('/search?q=samsung&type=products')->assertOk()->assertSee('Téléphone Samsung A14');
        // Plusieurs mots : tous doivent se retrouver (titre ou description)
        $this->actingAs($lecteur)->get('/search?q=samsung+neuf')->assertOk()->assertDontSee('Téléphone Samsung A14');
        $this->actingAs($lecteur)->get('/search?q=samsung+état')->assertOk()->assertSee('Téléphone Samsung A14');
        // Les suggestions de la barre de recherche proposent aussi le produit
        $this->actingAs($lecteur)->getJson('/search/suggest?q=samsung')->assertOk()->assertJsonPath('listings.0.title', 'Téléphone Samsung A14');
    }

    public function test_la_recherche_ne_montre_ni_annonce_archivee_ni_annonce_d_un_bloque(): void
    {
        $vendeur = $this->membre(); $lecteur = $this->membre();
        $this->annonce($vendeur, 'Guitare archivée', ['status' => 'archived']);
        $this->annonce($vendeur, 'Guitare vendue', ['status' => 'sold']);
        $ok = $this->annonce($vendeur, 'Guitare acoustique');
        $this->actingAs($lecteur)->get('/search?q=guitare')->assertOk()->assertSee('Guitare acoustique')->assertDontSee('Guitare archivée')->assertDontSee('Guitare vendue');
        \App\Models\UserBlock::create(['blocker_id' => $lecteur->id, 'blocked_id' => $vendeur->id]);
        $this->actingAs($lecteur)->get('/search?q=guitare')->assertOk()->assertDontSee('Guitare acoustique');
    }

    public function test_un_produit_booste_passe_devant_dans_la_recherche(): void
    {
        $v = $this->membre(); $lecteur = $this->membre();
        \App\Models\Wallet::forUser($v)->credit(2000, 'test');
        $a = $this->annonce($v, 'Sac cuir ancien'); MarketplaceListing::whereKey($a->id)->update(['created_at' => now()->subDays(30)]);
        $b = $this->annonce($this->membre(), 'Sac cuir populaire'); MarketplaceListing::whereKey($b->id)->update(['views_count' => 900, 'saves_count' => 80]);
        $this->actingAs($v)->postJson("/marketplace/{$a->id}/boost", ['budget' => 100, 'duration_minutes' => 60])->assertCreated();
        $html = $this->actingAs($lecteur)->get('/search?q=sac+cuir&type=products')->assertOk()->getContent();
        $this->assertLessThan(strpos($html, 'Sac cuir populaire'), strpos($html, 'Sac cuir ancien'));
    }

    public function test_les_formulaires_proposent_la_selection_multiple_et_la_barre_de_decoupe(): void
    {
        $u = $this->membre();
        // Annonce : sélection cumulée avec bande de vignettes ; publication de vidéo : barre de découpe
        $this->actingAs($u)->get('/marketplace/create')->assertOk()->assertSee('listingMedia(10, 0)', false)->assertSee('data-media-strip', false)->assertSee('name="images[]"', false);
        $this->actingAs($u)->get('/')->assertOk()->assertSee('data-trim-panel', false)->assertSee('data-trimbar', false);
    }
}
