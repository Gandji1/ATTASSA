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

    public function test_annonce_marketplace_apparait_dans_le_fil_et_renvoie_vers_la_marketplace(): void
    {
        $vendeur = $this->membre(); $lecteur = $this->membre();
        $id = $this->actingAs($vendeur)->postJson('/marketplace', [
            'title' => 'Vélo de ville', 'category' => 'hobbies', 'price' => 45000, 'description' => 'Très bon état',
            'images' => [UploadedFile::fake()->image('a.jpg')],
        ])->assertCreated()->json('listing_id');

        $post = Post::where('attachable_type', MarketplaceListing::class)->where('attachable_id', $id)->firstOrFail();
        $this->assertSame('listing', $post->type);
        $this->assertSame('public', $post->privacy);
        $this->assertSame($vendeur->id, $post->user_id);

        // Un autre membre le voit dans son fil, avec la carte cliquable vers la Marketplace
        $this->actingAs($lecteur)->get(route('feed.index'))->assertOk()
            ->assertSee('data-attachment="listing"', false)->assertSee('Vélo de ville')
            ->assertSee(route('marketplace.show', $id), false);
        // Et sur la page de la publication
        $this->actingAs($lecteur)->get('/posts/'.$post->id)->assertOk()->assertSee(route('marketplace.show', $id), false);
    }

    public function test_annonce_supprimee_ou_archivee_disparait_du_fil(): void
    {
        $v = $this->membre();
        $id = $this->actingAs($v)->postJson('/marketplace', ['title' => 'Table', 'category' => 'home', 'price' => 20000, 'images' => [UploadedFile::fake()->image('a.jpg')]])->json('listing_id');
        $this->assertSame(1, Post::where('attachable_id', $id)->where('type', 'listing')->count());

        $l = MarketplaceListing::findOrFail($id);
        $l->update(['status' => 'archived']);
        $this->assertSame(0, Post::where('attachable_id', $id)->where('type', 'listing')->count());

        $id2 = $this->actingAs($v)->postJson('/marketplace', ['title' => 'Chaise', 'category' => 'home', 'price' => 5000, 'images' => [UploadedFile::fake()->image('a.jpg')]])->json('listing_id');
        $this->actingAs($v)->deleteJson('/marketplace/'.$id2)->assertSuccessful();
        $this->assertSame(0, Post::where('attachable_id', $id2)->where('type', 'listing')->count());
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

    public function test_rattrapage_reprend_les_anciennes_annonces_sans_doublon(): void
    {
        $v = $this->membre();
        $l = MarketplaceListing::create(['user_id' => $v->id, 'title' => 'Ancienne annonce', 'category' => 'home', 'price' => 1000, 'status' => 'active']);
        $this->assertSame(0, Post::where('type', 'listing')->count());
        $this->artisan('feed:annonces-rattrapage')->assertSuccessful();
        $this->artisan('feed:annonces-rattrapage')->assertSuccessful();
        $this->assertSame(1, Post::where('type', 'listing')->where('attachable_id', $l->id)->count());
    }
}
