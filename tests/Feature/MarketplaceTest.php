<?php

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\Group;
use App\Models\GroupMember;
use App\Models\MarketplaceListing;
use App\Models\MarketplaceOffer;
use App\Models\MarketplaceSave;
use App\Models\Report;
use App\Models\User;
use App\Models\UserBlock;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Marketplace : visibilité, publication/modification, offres (accepter, refuser, contre-offre), statuts, contact, enregistrements. */
class MarketplaceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        Storage::fake(media_disk());
    }

    private function membre(): User
    {
        $u = User::factory()->create();
        $u->assignRole('user');
        return $u;
    }

    private function annonce(User $v, array $attrs = []): MarketplaceListing
    {
        $l = MarketplaceListing::create(array_merge([
            'user_id' => $v->id, 'title' => 'Vélo de ville', 'description' => 'Très bon état', 'category' => 'hobbies',
            'price' => 50000, 'price_negotiable' => true, 'condition' => 'good', 'status' => 'active',
        ], $attrs));
        $l->images()->create(['path' => 'marketplace/x.jpg', 'sort_order' => 0]);
        return $l;
    }

    private function photos(int $n = 1): array
    {
        return array_map(fn ($i) => UploadedFile::fake()->image("p$i.jpg"), range(1, $n));
    }

    public function test_publication_validation_et_images(): void
    {
        $v = $this->membre();
        $base = ['title' => 'Table', 'category' => 'home', 'price' => 20000, 'images' => $this->photos(2)];
        $r = $this->actingAs($v)->postJson('/marketplace', $base)->assertCreated();
        $l = MarketplaceListing::findOrFail($r->json('listing_id'));
        $this->assertSame(2, $l->images()->count());
        $this->assertSame('active', $l->status);
        $this->assertFalse($l->price_negotiable);

        $this->actingAs($v)->postJson('/marketplace', array_merge($base, ['images' => []]))->assertStatus(422);
        $this->actingAs($v)->postJson('/marketplace', array_merge($base, ['category' => 'inconnue']))->assertStatus(422);
        $this->actingAs($v)->postJson('/marketplace', array_merge($base, ['price' => -5]))->assertStatus(422);
        $this->actingAs($v)->postJson('/marketplace', array_merge($base, ['images' => $this->photos(11)]))->assertStatus(422);
        $this->actingAs($v)->postJson('/marketplace', array_merge($base, ['images' => [UploadedFile::fake()->create('x.pdf', 10, 'application/pdf')]]))->assertStatus(422);
        $this->actingAs($v)->get('/marketplace/create')->assertOk();
    }

    public function test_publication_dans_un_groupe_reservee_aux_membres(): void
    {
        $v = $this->membre(); $autre = $this->membre();
        $g = Group::create(['user_id' => $autre->id, 'name' => 'Troc', 'slug' => 'troc-'.uniqid(), 'privacy' => 'private']);
        $base = ['title' => 'Lampe', 'category' => 'home', 'price' => 1000, 'group_id' => $g->id, 'images' => $this->photos()];
        $this->actingAs($v)->postJson('/marketplace', $base)->assertForbidden();
        GroupMember::create(['group_id' => $g->id, 'user_id' => $v->id, 'role' => 'member', 'status' => 'approved']);
        $r = $this->actingAs($v)->postJson('/marketplace', array_merge($base, ['images' => $this->photos()]))->assertCreated();
        $l = MarketplaceListing::findOrFail($r->json('listing_id'));

        // Annonce d'un groupe privé : visible aux membres seulement
        $tiers = $this->membre();
        $this->actingAs($tiers)->get('/marketplace/'.$l->id)->assertNotFound();
        $this->actingAs($tiers)->get('/marketplace')->assertDontSee('Lampe');
        $this->actingAs($autre)->get('/marketplace/'.$l->id)->assertNotFound(); // propriétaire du groupe non membre « approved »
        $this->actingAs($v)->get('/marketplace/'.$l->id)->assertOk();
    }

    public function test_visibilite_statuts_blocages(): void
    {
        $v = $this->membre(); $a = $this->membre(); $bloque = $this->membre();
        UserBlock::create(['blocker_id' => $v->id, 'blocked_id' => $bloque->id]);
        $actif = $this->annonce($v, ['title' => 'Actif-A']);
        $reserve = $this->annonce($v, ['title' => 'Reserve-B', 'status' => 'reserved']);
        $vendu = $this->annonce($v, ['title' => 'Vendu-C', 'status' => 'sold']);
        $archive = $this->annonce($v, ['title' => 'Archive-D', 'status' => 'archived']);

        $this->actingAs($a)->get('/marketplace')->assertSee('Actif-A')->assertSee('Reserve-B')->assertDontSee('Vendu-C')->assertDontSee('Archive-D');
        $this->actingAs($a)->get('/marketplace/'.$vendu->id)->assertOk()->assertSee('Vendu');
        $this->actingAs($a)->get('/marketplace/'.$archive->id)->assertNotFound();
        $this->actingAs($v)->get('/marketplace/'.$archive->id)->assertOk();   // le vendeur voit ses annonces archivées

        // Blocage dans les deux sens
        $this->actingAs($bloque)->get('/marketplace/'.$actif->id)->assertNotFound();
        $this->actingAs($bloque)->get('/marketplace')->assertDontSee('Actif-A');
        $this->actingAs($bloque)->postJson('/marketplace/'.$actif->id.'/offer', ['amount' => 100])->assertNotFound();
        $this->actingAs($bloque)->postJson('/marketplace/'.$actif->id.'/save')->assertNotFound();
        $this->actingAs($v)->get('/marketplace/'.$this->annonce($bloque)->id)->assertNotFound();

        // JSON : mêmes règles
        $ids = collect($this->actingAs($bloque)->getJson('/marketplace/filter')->assertOk()->json('data'))->pluck('id');
        $this->assertFalse($ids->contains($actif->id));
        $ids = collect($this->actingAs($a)->getJson('/marketplace/filter')->json('data'))->pluck('id');
        $this->assertTrue($ids->contains($actif->id));
        $this->assertFalse($ids->contains($archive->id));
    }

    public function test_filtres_recherche_et_tri(): void
    {
        $v = $this->membre(); $a = $this->membre();
        $this->annonce($v, ['title' => 'Voiture Toyota', 'category' => 'vehicles', 'price' => 3000000, 'condition' => 'good', 'location_name' => 'Cotonou']);
        $this->annonce($v, ['title' => 'Casque audio', 'category' => 'electronics', 'price' => 15000, 'condition' => 'new', 'location_name' => 'Abidjan']);
        $this->annonce($v, ['title' => 'Chemise', 'category' => 'fashion', 'price' => 8000, 'condition' => 'like_new', 'location_name' => 'Abidjan']);

        $this->actingAs($a)->get('/marketplace?category=vehicles')->assertSee('Voiture Toyota')->assertDontSee('Casque audio');
        $this->actingAs($a)->get('/marketplace?q=casq')->assertSee('Casque audio')->assertDontSee('Chemise');
        $this->actingAs($a)->get('/marketplace?location=abidjan')->assertSee('Chemise')->assertDontSee('Toyota');
        $this->actingAs($a)->get('/marketplace?price_min=10000&price_max=20000')->assertSee('Casque audio')->assertDontSee('Chemise');
        $this->actingAs($a)->get('/marketplace?condition=new')->assertSee('Casque audio')->assertDontSee('Chemise');
        $this->actingAs($a)->get('/marketplace?category=zzz')->assertStatus(302);   // paramètre invalide : refusé

        $titres = collect($this->actingAs($a)->getJson('/marketplace/filter?sort=price_asc')->json('data'))->pluck('title')->all();
        $this->assertSame(['Chemise', 'Casque audio', 'Voiture Toyota'], $titres);
        $titres = collect($this->actingAs($a)->getJson('/marketplace/filter?sort=price_desc')->json('data'))->pluck('title')->all();
        $this->assertSame(['Voiture Toyota', 'Casque audio', 'Chemise'], $titres);
    }

    public function test_modification_images_et_droits(): void
    {
        $v = $this->membre(); $autre = $this->membre();
        $l = $this->annonce($v);
        $l->images()->create(['path' => 'marketplace/y.jpg', 'sort_order' => 1]);
        $premiere = $l->images()->first();

        $this->actingAs($autre)->putJson('/marketplace/'.$l->id, ['title' => 'Piraté'])->assertForbidden();
        $this->actingAs($autre)->get('/marketplace/'.$l->id.'/edit')->assertForbidden();
        $this->actingAs($v)->get('/marketplace/'.$l->id.'/edit')->assertOk()->assertSee('Vélo de ville');

        $this->actingAs($v)->putJson('/marketplace/'.$l->id, ['title' => 'Vélo électrique', 'price' => 90000, 'price_negotiable' => false, 'remove_images' => [$premiere->id], 'images' => $this->photos(2)])->assertOk();
        $l->refresh();
        $this->assertSame('Vélo électrique', $l->title);
        $this->assertSame(90000, (int) $l->price);
        $this->assertFalse($l->price_negotiable);
        $this->assertSame(3, $l->images()->count());                // 2 - 1 + 2

        // Validation : prix invalide, catégorie inconnue, aucune photo restante, trop de photos
        $this->actingAs($v)->putJson('/marketplace/'.$l->id, ['price' => 'abc'])->assertStatus(422);
        $this->actingAs($v)->putJson('/marketplace/'.$l->id, ['category' => 'zzz'])->assertStatus(422);
        $this->actingAs($v)->putJson('/marketplace/'.$l->id, ['remove_images' => $l->images()->pluck('id')->all()])->assertStatus(422);
        $this->actingAs($v)->putJson('/marketplace/'.$l->id, ['images' => $this->photos(8)])->assertStatus(422);
        $this->assertSame(3, $l->images()->count());
    }

    public function test_offre_regles(): void
    {
        $v = $this->membre(); $a = $this->membre();
        $l = $this->annonce($v);
        $this->actingAs($v)->postJson('/marketplace/'.$l->id.'/offer', ['amount' => 100])->assertStatus(422);        // propre annonce
        $this->actingAs($a)->postJson('/marketplace/'.$l->id.'/offer', ['amount' => 0])->assertStatus(422);
        $this->actingAs($a)->postJson('/marketplace/'.$l->id.'/offer', ['amount' => 'x'])->assertStatus(422);
        $r = $this->actingAs($a)->postJson('/marketplace/'.$l->id.'/offer', ['amount' => 40000, 'message' => 'Dernier prix ?'])->assertCreated();
        $offer = MarketplaceOffer::findOrFail($r->json('id'));
        $this->assertSame('pending', $offer->status);
        $this->assertNotNull($offer->conversation_id);
        $this->assertSame(1, $v->notifications()->count());
        // Le message de négociation arrive dans la messagerie du vendeur
        $this->assertStringContainsString('40 000', (string) Conversation::findOrFail($offer->conversation_id)->messages()->first()->content);
        // Une seule offre ouverte par acheteur
        $this->actingAs($a)->postJson('/marketplace/'.$l->id.'/offer', ['amount' => 45000])->assertStatus(422);

        // Annonce non négociable / non active
        $nn = $this->annonce($v, ['price_negotiable' => false]);
        $this->actingAs($a)->postJson('/marketplace/'.$nn->id.'/offer', ['amount' => 100])->assertStatus(422);
        $rs = $this->annonce($v, ['status' => 'reserved']);
        $this->actingAs($a)->postJson('/marketplace/'.$rs->id.'/offer', ['amount' => 100])->assertStatus(422);
    }

    public function test_vendeur_accepte_une_offre_et_les_autres_sont_closes(): void
    {
        $v = $this->membre(); $a = $this->membre(); $b = $this->membre();
        $l = $this->annonce($v);
        $oa = MarketplaceOffer::findOrFail($this->actingAs($a)->postJson('/marketplace/'.$l->id.'/offer', ['amount' => 40000])->json('id'));
        $ob = MarketplaceOffer::findOrFail($this->actingAs($b)->postJson('/marketplace/'.$l->id.'/offer', ['amount' => 42000])->json('id'));

        // Seul le vendeur répond aux offres reçues ; un tiers n'a aucun droit
        $this->actingAs($this->membre())->postJson('/marketplace-offers/'.$oa->id, ['action' => 'accept'])->assertForbidden();
        $this->actingAs($a)->postJson('/marketplace-offers/'.$oa->id, ['action' => 'accept'])->assertStatus(422);   // l'acheteur ne s'accepte pas lui-même
        $this->actingAs($v)->postJson('/marketplace-offers/'.$oa->id, ['action' => 'nimportequoi'])->assertStatus(422);

        $this->actingAs($v)->postJson('/marketplace-offers/'.$oa->id, ['action' => 'accept', 'message' => 'Rendez-vous samedi'])->assertOk()
            ->assertJson(['status' => 'accepted', 'listing_status' => 'reserved']);
        $l->refresh();
        $this->assertSame('reserved', $l->status);
        $this->assertSame($a->id, $l->sold_to_id);
        $this->assertSame('declined', $ob->fresh()->status);          // les autres offres sont refusées
        $this->assertGreaterThanOrEqual(1, $a->notifications()->where('type', \App\Notifications\MarketplaceOfferUpdated::class)->count());
        $this->assertGreaterThanOrEqual(1, $b->notifications()->count());
        // Déjà traitée : on ne peut pas ré-accepter
        $this->actingAs($v)->postJson('/marketplace-offers/'.$oa->id, ['action' => 'accept'])->assertStatus(422);
        // Plus d'offre possible sur une annonce réservée
        $this->actingAs($this->membre())->postJson('/marketplace/'.$l->id.'/offer', ['amount' => 100])->assertStatus(422);

        // Le vendeur finalise la vente : sold_at et acheteur conservés
        $this->actingAs($v)->postJson('/marketplace/'.$l->id.'/status', ['status' => 'sold'])->assertOk();
        $l->refresh();
        $this->assertSame('sold', $l->status);
        $this->assertNotNull($l->sold_at);
        $this->assertSame($a->id, $l->sold_to_id);
    }

    public function test_refus_et_contre_offre(): void
    {
        $v = $this->membre(); $a = $this->membre();
        $l = $this->annonce($v);
        $o = MarketplaceOffer::findOrFail($this->actingAs($a)->postJson('/marketplace/'.$l->id.'/offer', ['amount' => 30000])->json('id'));

        // Contre-offre : montant requis et différent de l'offre
        $this->actingAs($v)->postJson('/marketplace-offers/'.$o->id, ['action' => 'counter'])->assertStatus(422);
        $this->actingAs($v)->postJson('/marketplace-offers/'.$o->id, ['action' => 'counter', 'counter_amount' => 30000])->assertStatus(422);
        $this->actingAs($v)->postJson('/marketplace-offers/'.$o->id, ['action' => 'counter', 'counter_amount' => 45000])->assertOk()->assertJson(['status' => 'countered']);
        $this->assertSame(1, $a->notifications()->count());
        // Le vendeur attend la réponse de l'acheteur
        $this->actingAs($v)->postJson('/marketplace-offers/'.$o->id, ['action' => 'accept'])->assertStatus(422);
        // L'acheteur ne peut pas « retirer » une contre-offre, ni un tiers y répondre
        $this->actingAs($a)->postJson('/marketplace-offers/'.$o->id, ['action' => 'withdraw'])->assertStatus(422);
        $this->actingAs($this->membre())->postJson('/marketplace-offers/'.$o->id, ['action' => 'accept'])->assertForbidden();

        $this->actingAs($a)->postJson('/marketplace-offers/'.$o->id, ['action' => 'accept'])->assertOk()->assertJson(['status' => 'accepted', 'listing_status' => 'reserved']);
        $o->refresh();
        $this->assertSame(45000, (int) $o->amount);                   // le montant retenu est celui de la contre-offre
        $this->assertSame($a->id, $l->fresh()->sold_to_id);
        $this->assertGreaterThanOrEqual(1, $v->notifications()->count());

        // Contre-offre refusée par l'acheteur → annonce reste en ligne ; il peut refaire une offre
        $l2 = $this->annonce($v);
        $o2 = MarketplaceOffer::findOrFail($this->actingAs($a)->postJson('/marketplace/'.$l2->id.'/offer', ['amount' => 10000])->json('id'));
        $this->actingAs($v)->postJson('/marketplace-offers/'.$o2->id, ['action' => 'counter', 'counter_amount' => 40000])->assertOk();
        $this->actingAs($a)->postJson('/marketplace-offers/'.$o2->id, ['action' => 'decline'])->assertOk();
        $this->assertSame('active', $l2->fresh()->status);
        $this->actingAs($a)->postJson('/marketplace/'.$l2->id.'/offer', ['amount' => 38000])->assertCreated();

        // Refus pur et retrait
        $l3 = $this->annonce($v);
        $o3 = MarketplaceOffer::findOrFail($this->actingAs($a)->postJson('/marketplace/'.$l3->id.'/offer', ['amount' => 5000])->json('id'));
        $this->actingAs($v)->postJson('/marketplace-offers/'.$o3->id, ['action' => 'decline'])->assertOk()->assertJson(['status' => 'declined']);
        $o4 = MarketplaceOffer::findOrFail($this->actingAs($a)->postJson('/marketplace/'.$l3->id.'/offer', ['amount' => 20000])->json('id'));
        $this->actingAs($a)->postJson('/marketplace-offers/'.$o4->id, ['action' => 'withdraw'])->assertOk();
        $this->assertSame('declined', $o4->fresh()->status);
        $this->actingAs($v)->postJson('/marketplace-offers/'.$o4->id, ['action' => 'accept'])->assertStatus(422);   // retirée : close
    }

    public function test_statuts_vendu_archive_clot_les_offres(): void
    {
        $v = $this->membre(); $a = $this->membre(); $autre = $this->membre();
        $l = $this->annonce($v);
        $o = MarketplaceOffer::findOrFail($this->actingAs($a)->postJson('/marketplace/'.$l->id.'/offer', ['amount' => 30000])->json('id'));

        $this->actingAs($autre)->postJson('/marketplace/'.$l->id.'/status', ['status' => 'sold'])->assertForbidden();
        $this->actingAs($v)->postJson('/marketplace/'.$l->id.'/status', ['status' => 'nimporte'])->assertStatus(422);
        $this->actingAs($v)->postJson('/marketplace/'.$l->id.'/status', ['status' => 'sold', 'buyer_id' => $autre->id])->assertStatus(422);   // aucun lien avec cet acheteur
        $this->actingAs($v)->postJson('/marketplace/'.$l->id.'/status', ['status' => 'sold', 'buyer_id' => $a->id])->assertOk();
        $this->assertSame('declined', $o->fresh()->status);
        $this->assertSame($a->id, $l->fresh()->sold_to_id);
        $this->assertGreaterThanOrEqual(1, $a->notifications()->count());

        // Remise en ligne : efface la vente
        $this->actingAs($v)->postJson('/marketplace/'.$l->id.'/status', ['status' => 'active'])->assertOk();
        $l->refresh();
        $this->assertSame('active', $l->status);
        $this->assertNull($l->sold_at);
        $this->assertNull($l->sold_to_id);

        // Archivage (via update) : disparaît du parcours
        $this->actingAs($v)->putJson('/marketplace/'.$l->id, ['status' => 'archived'])->assertOk();
        $this->actingAs($autre)->get('/marketplace/'.$l->id)->assertNotFound();
    }

    public function test_enregistrements_compteur_fiable(): void
    {
        $v = $this->membre(); $a = $this->membre(); $b = $this->membre();
        $l = $this->annonce($v);
        $this->actingAs($a)->postJson('/marketplace/'.$l->id.'/save')->assertOk()->assertJson(['saved' => true, 'saves_count' => 1]);
        $this->actingAs($a)->postJson('/marketplace/'.$l->id.'/save')->assertOk()->assertJson(['saves_count' => 1]);   // idempotent
        $this->actingAs($b)->postJson('/marketplace/'.$l->id.'/save')->assertJson(['saves_count' => 2]);
        // Désenregistrer sans avoir enregistré ne décrémente pas
        $c = $this->membre();
        $this->actingAs($c)->deleteJson('/marketplace/'.$l->id.'/save')->assertOk()->assertJson(['saves_count' => 2]);
        $this->actingAs($a)->deleteJson('/marketplace/'.$l->id.'/save')->assertJson(['saved' => false, 'saves_count' => 1]);
        $this->assertSame(1, MarketplaceSave::where('listing_id', $l->id)->count());

        // Onglet « Enregistrées »
        $autre = $this->annonce($v, ['title' => 'Pas-sauvée']);
        $this->actingAs($b)->get('/marketplace?tab=saved')->assertSee('Vélo de ville')->assertDontSee('Pas-sauvée');
    }

    public function test_contacter_le_vendeur(): void
    {
        $v = $this->membre(); $a = $this->membre(); $bloque = $this->membre();
        UserBlock::create(['blocker_id' => $v->id, 'blocked_id' => $bloque->id]);
        $l = $this->annonce($v);
        $this->actingAs($v)->postJson('/marketplace/'.$l->id.'/contact', [])->assertStatus(422);
        $this->actingAs($bloque)->postJson('/marketplace/'.$l->id.'/contact', [])->assertNotFound();
        $r = $this->actingAs($a)->postJson('/marketplace/'.$l->id.'/contact', ['message' => 'Encore disponible ?'])->assertCreated();
        $conv = Conversation::findOrFail($r->json('conversation_id'));
        $this->assertTrue($conv->participants()->where('users.id', $v->id)->exists());
        $this->assertStringContainsString('Encore disponible', (string) $conv->messages()->first()->content);
        // Une seule conversation réutilisée
        $r2 = $this->actingAs($a)->postJson('/marketplace/'.$l->id.'/contact', [])->assertCreated();
        $this->assertSame($conv->id, $r2->json('conversation_id'));
    }

    public function test_des_questions_toutes_pretes_evitent_de_taper_au_vendeur(): void
    {
        $v = $this->membre(); $a = $this->membre();
        $negociable = $this->annonce($v, ['price_negotiable' => true, 'location_name' => 'Cotonou']);
        $ferme      = $this->annonce($v, ['price_negotiable' => false]);

        // L'acheteur voit des questions à toucher, adaptées à l'annonce
        $page = $this->actingAs($a)->get('/marketplace/'.$negociable->id)->assertOk();
        $page->assertSee('ce produit est-il toujours disponible', false)
             ->assertSee('Le prix est-il n', false)
             ->assertSee('Cotonou', false)
             ->assertSee('Touchez une question', false);
        $this->assertStringNotContainsString('Le prix est-il négociable ?', implode(' ', $ferme->questionsRapides()));

        // Toucher une question l'envoie telle quelle
        $r = $this->actingAs($a)->postJson('/marketplace/'.$negociable->id.'/contact',
            ['message' => 'Faites-vous la livraison ?'])->assertCreated();
        $conv = Conversation::findOrFail($r->json('conversation_id'));
        $this->assertSame('Faites-vous la livraison ?', (string) $conv->messages()->first()->content);

        // « Écrire mon propre message » ouvre la discussion sans rien envoyer
        $autre = $this->membre();
        $r2 = $this->actingAs($autre)->postJson('/marketplace/'.$negociable->id.'/contact',
            ['ouvrir_seulement' => true])->assertCreated();
        $this->assertSame(0, Conversation::findOrFail($r2->json('conversation_id'))->messages()->count());

        // Les mêmes questions dans la conversation, pour l'acheteur seulement
        $this->actingAs($a)->get('/messages/'.$conv->id)->assertOk()->assertSee('Faites-vous la livraison', false);
        $this->actingAs($v)->get('/messages/'.$conv->id)->assertOk()->assertDontSee('Touchez une question', false);
    }

    public function test_page_annonce_et_espace_vendeur(): void
    {
        $v = $this->membre(); $a = $this->membre();
        $l = $this->annonce($v);
        $o = MarketplaceOffer::findOrFail($this->actingAs($a)->postJson('/marketplace/'.$l->id.'/offer', ['amount' => 30000])->json('id'));

        $this->actingAs($a)->get('/marketplace/'.$l->id)->assertOk()->assertSee('Votre offre')->assertSee('Retirer mon offre')->assertDontSee('Marquer vendu');
        $this->actingAs($v)->get('/marketplace/'.$l->id)->assertOk()->assertSee('Marquer vendu')->assertSee('Accepter');
        $this->actingAs($v)->get('/marketplace/selling')->assertOk()->assertSee('à traiter')->assertSee('Offres reçues');
        $this->actingAs($a)->get('/marketplace/selling')->assertOk()->assertSee('Offres que j');

        // Les vues : une par session et jamais celles du vendeur
        $this->actingAs($v)->get('/marketplace/'.$l->id);
        $this->assertSame(1, $l->fresh()->views_count);                 // la vue de $a (le vendeur n'en ajoute pas)
        $this->actingAs($a)->get('/marketplace/'.$l->id);
        $this->assertSame(1, $l->fresh()->views_count);                 // même session : pas de doublon
    }

    public function test_signalement_et_suppression(): void
    {
        $v = $this->membre(); $a = $this->membre();
        $l = $this->annonce($v);
        $this->actingAs($v)->postJson('/reports', ['reportable_type' => MarketplaceListing::class, 'reportable_id' => $l->id, 'reason' => 'scam'])->assertStatus(422);
        $this->actingAs($a)->postJson('/reports', ['reportable_type' => MarketplaceListing::class, 'reportable_id' => $l->id, 'reason' => 'scam'])->assertCreated();
        $this->assertSame(1, Report::count());

        $o = MarketplaceOffer::findOrFail($this->actingAs($a)->postJson('/marketplace/'.$l->id.'/offer', ['amount' => 1000])->json('id'));
        $this->actingAs($a)->deleteJson('/marketplace/'.$l->id)->assertForbidden();
        $this->actingAs($v)->deleteJson('/marketplace/'.$l->id)->assertOk();
        $this->assertSoftDeleted($l);
        $this->assertSame('declined', $o->fresh()->status);
        $this->actingAs($a)->get('/marketplace/'.$l->id)->assertNotFound();
    }

    public function test_moderateur_voit_tout(): void
    {
        $v = $this->membre();
        $mod = User::factory()->create(); $mod->assignRole('moderator');
        $arch = $this->annonce($v, ['status' => 'archived']);
        $this->actingAs($mod)->get('/marketplace/'.$arch->id)->assertOk();
    }
}
