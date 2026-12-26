<?php

namespace Tests\Feature;

use App\Models\Friendship;
use App\Models\Story;
use App\Models\StoryHighlight;
use App\Models\User;
use App\Models\UserBlock;
use App\Services\FeedService;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Stories : création, visibilité, vues, réponses, mises à la une. */
class StoriesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
    }

    private function amis(): array
    {
        [$a, $b] = [User::factory()->create(), User::factory()->create()];
        Friendship::create(['sender_id' => $a->id, 'receiver_id' => $b->id, 'status' => 'accepted']);
        return [$a, $b];
    }

    private function story(User $u, string $privacy = 'friends', array $over = []): Story
    {
        return Story::create(array_merge(['user_id' => $u->id, 'type' => 'text', 'text_content' => 'Coucou', 'privacy' => $privacy, 'expires_at' => now()->addDay()], $over));
    }

    public function test_publication_photo_texte_et_validation(): void
    {
        Storage::fake('public');
        config(['filesystems.media' => 'public']);
        $u = User::factory()->create();

        $this->actingAs($u)->postJson('/stories', ['type' => 'text', 'text_content' => 'Hello', 'background_color' => '#112233'])->assertCreated();
        $this->actingAs($u)->postJson('/stories', ['type' => 'photo', 'media' => UploadedFile::fake()->image('a.jpg')])->assertCreated();
        $this->actingAs($u)->postJson('/stories', ['type' => 'text'])->assertStatus(422);
        $this->actingAs($u)->postJson('/stories', ['type' => 'text', 'text_content' => 'x', 'background_color' => 'url(javascript:1)'])->assertStatus(422);

        $this->assertSame(2, Story::count());
        $this->assertSame('photo', Story::whereNotNull('media_path')->value('type'));
        $this->actingAs($u)->get('/stories/create')->assertOk()->assertSee('Créer une story');
    }

    public function test_partager_une_publication_dans_sa_story(): void
    {
        [$a, $b] = $this->amis();
        $post = $b->posts()->create([
            'content' => 'Mon beau vélo à vendre', 'type' => 'text', 'privacy' => 'public', 'published_at' => now(),
            'postable_type' => User::class, 'postable_id' => $b->id,
        ]);

        $this->actingAs($a)->postJson('/stories', ['type' => 'text', 'shared_post_id' => $post->id, 'privacy' => 'friends'])
            ->assertSuccessful();
        $story = Story::where('user_id', $a->id)->latest('id')->firstOrFail();
        $this->assertSame($post->id, $story->shared_post_id);
        $this->assertSame('Mon beau vélo à vendre', $story->shared['texte']);

        // Un contenu réservé aux adultes ne se partage pas dans une story
        $chaud = $b->posts()->create([
            'content' => 'Vidéo intime', 'type' => 'text', 'privacy' => 'public', 'published_at' => now(),
            'postable_type' => User::class, 'postable_id' => $b->id,
        ]);
        app(\App\Services\ContenuAdulte::class)->marquer($chaud, true);
        $a->forceFill(['adult_opt_in' => true, 'adult_confirmed_at' => now()])->save();
        $this->actingAs($a)->postJson('/stories', ['type' => 'text', 'shared_post_id' => $chaud->id])->assertStatus(422);
    }

    public function test_une_vue_n_est_comptee_qu_une_fois_et_pas_pour_l_auteur(): void
    {
        [$a, $b] = $this->amis();
        $s = $this->story($a);

        $this->actingAs($b)->postJson("/stories/{$s->id}/view")->assertOk()->assertJsonPath('views_count', 1);
        $this->actingAs($b)->postJson("/stories/{$s->id}/view")->assertOk()->assertJsonPath('views_count', 1);
        $this->actingAs($a)->postJson("/stories/{$s->id}/view")->assertOk()->assertJsonPath('views_count', 1);
        $this->assertSame(1, $s->views()->count());
    }

    public function test_confidentialite_des_stories(): void
    {
        [$a, $ami] = $this->amis();
        $inconnu = User::factory()->create();

        $amis   = $this->story($a, 'friends');
        $public = $this->story($a, 'public');
        $moi    = $this->story($a, 'only_me');
        $expiree = $this->story($a, 'public', ['expires_at' => now()->subMinute()]);

        $this->actingAs($ami)->postJson("/stories/{$amis->id}/view")->assertOk();
        $this->actingAs($inconnu)->postJson("/stories/{$amis->id}/view")->assertForbidden();
        $this->actingAs($inconnu)->postJson("/stories/{$public->id}/view")->assertOk();
        $this->actingAs($ami)->postJson("/stories/{$moi->id}/view")->assertForbidden();
        $this->actingAs($inconnu)->postJson("/stories/{$expiree->id}/view")->assertForbidden();

        UserBlock::create(['blocker_id' => $a->id, 'blocked_id' => $inconnu->id]);
        $this->actingAs($inconnu)->postJson("/stories/{$public->id}/view")->assertForbidden();
    }

    public function test_le_fil_de_stories_respecte_les_regles(): void
    {
        [$a, $ami] = $this->amis();
        $this->story($a, 'friends'); $this->story($a, 'only_me');
        $this->story($ami, 'friends');
        $etranger = User::factory()->create();
        $this->story($etranger, 'public');

        $groupes = app(FeedService::class)->getStories($ami);
        // Les siennes, celles de son ami, et le statut public d'un inconnu : un statut est fait pour être vu.
        $this->assertCount(3, $groupes);
        $this->assertTrue($groupes[0]['is_me']);
        $this->assertCount(1, $groupes[1]['stories']);           // la story « only_me » n'apparaît pas
        $this->assertTrue($groupes[1]['has_unseen']);
        $this->assertArrayHasKey('avatar_url', $groupes[1]['user']);
        // Les proches passent devant les inconnus
        $this->assertSame($a->id, $groupes[1]['user']['id']);
        $this->assertSame($etranger->id, $groupes[2]['user']['id']);
    }

    public function test_un_statut_est_public_par_defaut_et_visible_de_tous(): void
    {
        $auteur  = User::factory()->create();
        $inconnu = User::factory()->create();

        // Aucune confidentialité indiquée : le statut part en public
        $this->actingAs($auteur)->post('/stories', ['type' => 'text', 'text_content' => 'Bonjour tout le monde'])
            ->assertRedirect();
        $story = Story::where('user_id', $auteur->id)->firstOrFail();
        $this->assertSame('public', $story->privacy);

        // Un inconnu le voit dans son bandeau et peut l'ouvrir
        $groupes = app(FeedService::class)->getStories($inconnu);
        $this->assertCount(1, $groupes);
        $this->assertSame($auteur->id, $groupes[0]['user']['id']);
        $this->actingAs($inconnu)->postJson("/stories/{$story->id}/view")->assertOk();
    }

    public function test_reponse_a_une_story_arrive_en_message_prive(): void
    {
        [$a, $b] = $this->amis();
        $s = $this->story($a);

        $this->actingAs($b)->postJson("/stories/{$s->id}/reply", ['content' => 'Superbe !'])->assertCreated();
        $this->actingAs($b)->postJson("/stories/{$s->id}/reply", ['emoji' => '❤️'])->assertCreated();

        $this->assertSame(2, $s->replies()->count());
        $conv = \App\Models\Conversation::firstOrFail();
        $this->assertSame(2, $conv->messages()->count());
        $this->assertStringContainsString('Superbe', $conv->messages()->oldest('id')->first()->content);
        $this->assertSame(1, \App\Models\Conversation::count());   // une seule conversation réutilisée
        $this->assertSame(2, $a->notifications()->count());

        $this->actingAs($a)->postJson("/stories/{$s->id}/reply", ['content' => 'moi'])->assertStatus(422);
        $this->actingAs(User::factory()->create())->postJson("/stories/{$s->id}/reply", ['content' => 'intrus'])->assertForbidden();
    }

    public function test_page_des_vues_avec_reponses_reservee_a_l_auteur(): void
    {
        [$a, $b] = $this->amis();
        $s = $this->story($a);
        $this->actingAs($b)->postJson("/stories/{$s->id}/view");
        $this->actingAs($b)->postJson("/stories/{$s->id}/reply", ['content' => 'Bravo']);

        $this->actingAs($a)->get("/stories/{$s->id}/viewers")->assertOk()->assertSee('Réponses')->assertSee('Bravo');
        $this->actingAs($b)->get("/stories/{$s->id}/viewers")->assertForbidden();
    }

    public function test_mises_a_la_une_creation_lecture_et_droits(): void
    {
        [$a, $b] = $this->amis();
        $s1 = $this->story($a); $s2 = $this->story($a);
        $s2->delete();   // archivée (expirée) : doit rester utilisable
        $etrangere = $this->story($b);

        $r = $this->actingAs($a)->postJson('/highlights', ['title' => 'Voyage', 'story_ids' => [$s1->id, $s2->id, $etrangere->id]])->assertCreated();
        $hl = StoryHighlight::findOrFail($r->json('id'));
        $this->assertSame(2, $hl->stories()->count());                       // la story d'autrui est ignorée

        $a->update(['privacy_profile' => 'public']);
        $d = $this->actingAs($b)->getJson("/highlights/{$hl->id}")->assertOk();
        $this->assertCount(2, $d->json('stories'));
        $this->assertSame('Voyage', $d->json('title'));

        $this->actingAs($b)->deleteJson("/highlights/{$hl->id}")->assertForbidden();
        $this->actingAs($b)->postJson("/highlights/{$hl->id}/stories", ['story_ids' => [$etrangere->id]])->assertForbidden();
        $this->actingAs($a)->deleteJson("/highlights/{$hl->id}/stories/{$s2->id}")->assertOk()->assertJsonPath('count', 1);

        $a->update(['privacy_profile' => 'only_me']);
        $this->actingAs($b)->getJson("/highlights/{$hl->id}")->assertForbidden();
        $this->actingAs($a)->deleteJson("/highlights/{$hl->id}")->assertOk();
        $this->assertSame(0, StoryHighlight::count());
    }

    public function test_pages_archive_et_fil_affichent_la_barre_de_stories(): void
    {
        [$a] = $this->amis();
        $this->story($a);
        $this->actingAs($a)->get('/stories/archive')->assertOk();
        $this->actingAs($a)->get('/')->assertOk()->assertSee('Ma story');
    }

    public function test_une_story_texte_incomplete_donne_un_message_en_francais(): void
    {
        $u = User::factory()->create();
        $r = $this->actingAs($u)->postJson('/stories', ['type' => 'text', 'text_content' => '']);
        $r->assertStatus(422)->assertJsonValidationErrors('text_content');
        $this->assertStringNotContainsString('validation.', $r->json('errors.text_content.0'));
        $this->assertStringContainsString('texte de la story', $r->json('errors.text_content.0'));
        $this->actingAs($u)->postJson('/stories', ['type' => 'text', 'text_content' => 'Ma première story', 'background_color' => '#e8590c', 'text_color' => '#ffffff', 'privacy' => 'public'])->assertCreated();
    }

    public function test_qui_a_vu_mon_statut(): void
    {
        [$a, $b] = $this->amis();
        $s = $this->story($a);
        app(FeedService::class)->getStories($a);                              // carte de l'auteur déjà en mémoire
        $this->actingAs($b)->postJson("/stories/{$s->id}/view")->assertOk();
        $this->actingAs($b)->postJson("/stories/{$s->id}/view")->assertOk();  // une personne = une vue

        $this->assertSame(1, app(FeedService::class)->getStories($a)->first()['vues']);
        $this->actingAs($a)->getJson("/stories/{$s->id}/viewers")->assertOk()->assertJsonPath('total', 1)->assertJsonPath('viewers.0.nom', $b->full_name);
        $this->actingAs($b)->getJson("/stories/{$s->id}/viewers")->assertForbidden();
    }

    public function test_repartager_un_statut_dans_le_sien(): void
    {
        Storage::fake('public');
        config(['filesystems.media' => 'public']);
        [$a, $b] = $this->amis();
        $this->actingAs($a)->postJson('/stories', ['type' => 'photo', 'media' => UploadedFile::fake()->image('a.jpg'), 'privacy' => 'public'])->assertCreated();
        $s = Story::firstOrFail();

        $this->actingAs($a)->postJson("/stories/{$s->id}/reshare")->assertForbidden();              // le sien
        $this->actingAs($b)->postJson("/stories/{$s->id}/reshare")->assertCreated();
        $this->actingAs($b)->postJson("/stories/{$s->id}/reshare")->assertOk();                     // pas de doublon
        $copie = Story::where('user_id', $b->id)->sole();
        $this->assertNull($copie->media_path);                                                      // le fichier n'est pas recopié
        $this->assertSame($s->media_url, $copie->media_url);
        $this->assertSame($a->full_name, $copie->reshared['auteur']);

        // Interdit par l'auteur, ou statut réservé aux amis : pas de repartage
        $ferme = $this->story($a, 'public', ['allow_reshare' => false]);
        $this->actingAs($b)->postJson("/stories/{$ferme->id}/reshare")->assertForbidden();
        $amis = $this->story($a, 'friends');
        $this->actingAs($b)->postJson("/stories/{$amis->id}/reshare")->assertForbidden();

        // Qui est bloqué par l'auteur ne voit pas non plus le repartage
        $c = User::factory()->create();
        UserBlock::create(['blocker_id' => $a->id, 'blocked_id' => $c->id]);
        $this->assertFalse($copie->canBeViewedBy($c));

        // L'auteur supprime son statut : les repartages disparaissent avec lui
        $this->actingAs($a)->deleteJson("/stories/{$s->id}")->assertOk();
        $this->assertSame(0, Story::where('user_id', $b->id)->count());
    }
}
