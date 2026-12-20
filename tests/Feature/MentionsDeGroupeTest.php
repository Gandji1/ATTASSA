<?php

namespace Tests\Feature;

use App\Models\Follow;
use App\Models\Friendship;
use App\Models\Post;
use App\Models\User;
use App\Notifications\Mentioned;
use App\Support\MentionGroups;
use App\Support\RichText;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** @amis, @abonnes, @public (« à la une ») : prévenir une audience, sans spam ni fuite de confidentialité. */
class MentionsDeGroupeTest extends TestCase
{
    use RefreshDatabase;

    private User $auteur;
    private User $ami;
    private User $abonne;
    private User $inconnu;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        Cache::flush();
        $this->auteur = User::factory()->create();
        $this->ami = User::factory()->create();
        $this->abonne = User::factory()->create();
        $this->inconnu = User::factory()->create();
        Friendship::create(['sender_id' => $this->auteur->id, 'receiver_id' => $this->ami->id, 'status' => 'accepted']);
        Follow::create(['follower_id' => $this->abonne->id, 'following_id' => $this->auteur->id]);
    }

    private function publier(string $texte, string $privacy = 'public')
    {
        return $this->actingAs($this->auteur)->postJson('/posts', ['content' => $texte, 'privacy' => $privacy]);
    }

    public function test_les_mots_de_groupe_sont_reconnus(): void
    {
        $this->assertSame(['friends', 'followers', 'public'], MentionGroups::in('@amis @abonnes @tous salut @amis'));
        $this->assertSame([], MentionGroups::in('mail a@amis.com ou @jean'));
        $this->assertTrue(MentionGroups::isReserved('Public'));
    }

    public function test_amis_ne_previent_que_les_amis(): void
    {
        Notification::fake();
        $this->publier('Bonne nouvelle @amis !')->assertCreated();
        Notification::assertSentTo($this->ami, Mentioned::class, fn ($n) => str_contains($n->message, 'ses amis'));
        Notification::assertNotSentTo($this->abonne, Mentioned::class);
        Notification::assertNotSentTo($this->inconnu, Mentioned::class);
        Notification::assertNotSentTo($this->auteur, Mentioned::class);
    }

    public function test_abonnes_ne_previent_que_les_abonnes(): void
    {
        Notification::fake();
        $this->publier('Merci @abonnes')->assertCreated();
        Notification::assertSentTo($this->abonne, Mentioned::class, fn ($n) => str_contains($n->message, 'ses abonnés'));
        Notification::assertNotSentTo($this->ami, Mentioned::class);
    }

    public function test_public_previent_amis_et_abonnes_et_met_la_publication_a_la_une(): void
    {
        Notification::fake();
        $id = $this->publier('Grande annonce @public')->assertCreated()->json('id');
        Notification::assertSentTo($this->ami, Mentioned::class, fn ($n) => str_contains($n->message, 'tout le monde'));
        Notification::assertSentTo($this->abonne, Mentioned::class);
        Notification::assertNotSentTo($this->inconnu, Mentioned::class);
        $this->assertTrue(Post::find($id)->featured_until->isFuture());
    }

    public function test_une_publication_a_la_une_remonte_dans_le_fil_d_un_inconnu(): void
    {
        $id = $this->publier('Super lancement @tous')->assertCreated()->json('id');
        Post::whereKey($id)->update(['hot_score' => 0, 'created_at' => now()->subDays(2), 'published_at' => now()->subDays(2)]);
        // plus « fraîche » (48 h > 24 h) et sans engagement : sans mise à la une elle ne serait pas proposée
        $vus = app(\App\Services\FeedService::class)->getFeedPosts($this->inconnu)->pluck('id')->all();
        $this->assertContains($id, $vus);

        Post::whereKey($id)->update(['featured_until' => now()->subMinute()]);
        $vus = app(\App\Services\FeedService::class)->getFeedPosts($this->inconnu)->pluck('id')->all();
        $this->assertNotContains($id, $vus, 'la mise à la une expire');
    }

    public function test_public_est_ignore_si_la_publication_n_est_pas_publique(): void
    {
        Notification::fake();
        $id = $this->publier('Entre nous @public @abonnes', 'friends')->assertCreated()->json('id');
        Notification::assertNothingSent();
        $this->assertNull(Post::find($id)->featured_until);

        $this->publier('Mon secret @amis', 'only_me')->assertCreated();
        Notification::assertNothingSent();
    }

    public function test_amis_fonctionne_pour_une_publication_reservee_aux_amis(): void
    {
        Notification::fake();
        $this->publier('Juste vous @amis', 'friends')->assertCreated();
        Notification::assertSentTo($this->ami, Mentioned::class);
    }

    public function test_les_bloques_ne_sont_pas_prevenus(): void
    {
        Notification::fake();
        \App\Models\UserBlock::create(['blocker_id' => $this->auteur->id, 'blocked_id' => $this->ami->id]);
        $this->publier('Salut @amis @abonnes')->assertCreated();
        Notification::assertNotSentTo($this->ami, Mentioned::class);
        Notification::assertSentTo($this->abonne, Mentioned::class);
    }

    public function test_pas_de_double_alerte_si_on_modifie_la_publication_ni_si_on_est_deja_cite(): void
    {
        Notification::fake();
        $id = $this->publier('Hello @public @'.$this->ami->username)->assertCreated()->json('id');
        Notification::assertSentToTimes($this->ami, Mentioned::class, 1);   // alerte personnelle seulement
        Notification::assertSentToTimes($this->abonne, Mentioned::class, 1);

        $this->actingAs($this->auteur)->putJson("/posts/{$id}", ['content' => 'Hello encore @public'])->assertOk();
        Notification::assertSentToTimes($this->abonne, Mentioned::class, 1);
    }

    public function test_quota_quotidien_contre_le_spam(): void
    {
        Notification::fake();
        config(['feed.group_mentions.per_day' => 2]);
        $this->publier('un @amis')->assertCreated();
        $this->publier('deux @amis')->assertCreated();
        $this->publier('trois @amis')->assertCreated();   // publiée, mais personne n'est prévenu
        Notification::assertSentToTimes($this->ami, Mentioned::class, 2);
    }

    public function test_le_rendu_affiche_une_pastille_et_pas_un_lien_de_profil(): void
    {
        $html = RichText::html('Coucou @amis et @public, salut @jean.dupont');
        $this->assertStringContainsString('<span class="mention-group" title="Mention de groupe">@amis</span>', $html);
        $this->assertStringContainsString('<span class="mention-group" title="Mention de groupe">@public</span>', $html);
        $this->assertStringContainsString('<a href="'.url('/jean.dupont').'"', $html);
        $this->assertStringNotContainsString('/amis"', $html);
    }

    public function test_les_pseudos_reserves_sont_refuses_et_jamais_attribues(): void
    {
        $this->actingAs($this->auteur)->putJson('/profile', ['first_name' => 'A', 'last_name' => 'B', 'username' => 'public'])
            ->assertStatus(422)->assertJsonValidationErrors('username');
        $this->actingAs($this->auteur)->put('/profile', ['first_name' => 'A', 'last_name' => 'B', 'username' => 'amis'])->assertSessionHasErrors('username');

        $m = new \ReflectionMethod(\App\Http\Controllers\Auth\AuthController::class, 'generateUsername');
        $m->setAccessible(true);
        $this->assertNotSame('public', $m->invoke(app(\App\Http\Controllers\Auth\AuthController::class), 'public', ''));
        $this->assertNotSame('amis', $m->invoke(app(\App\Http\Controllers\Auth\AuthController::class), 'amis', ''));
    }

    public function test_le_lecteur_de_stories_n_avale_pas_la_touche_espace_ailleurs(): void
    {
        $src = file_get_contents(resource_path('views/components/stories-viewer.blade.php'));
        $this->assertStringNotContainsString('keydown.space.window.prevent', $src, 'espace bloqué sur toute la page : impossible de taper un texte');
        $this->assertStringContainsString("@keydown.space.window=\"if(isOpen", $src);
    }
}
