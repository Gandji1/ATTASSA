<?php

namespace Tests\Feature;

use App\Models\Post;
use App\Models\User;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Protège la correction de CreatePostRequest : $this->content renvoyait NULL
 * (propriété protégée héritée de Symfony), donc toute publication texte était
 * rejetée comme « vide ». Publier était impossible.
 */
class PostTest extends TestCase
{
    use RefreshDatabase;

    private function membre(): User
    {
        $this->seed(RolesSeeder::class);
        $u = User::factory()->create();
        $u->assignRole('user');
        return $u;
    }

    public function test_une_publication_texte_est_acceptee(): void
    {
        $u = $this->membre();

        // IMPORTANT : envoi en formulaire (comme le fait l'application via
        // FormData), pas en JSON. En JSON, la propriété protégée $content de
        // Symfony contient le corps brut et masquerait la régression.
        $this->actingAs($u)
            ->post('/posts', ['content' => 'Bonjour la communauté', 'privacy' => 'public'],
                   ['Accept' => 'application/json'])
            ->assertCreated();

        $this->assertDatabaseHas('posts', [
            'user_id' => $u->id,
            'content' => 'Bonjour la communauté',
        ]);
    }

    public function test_une_publication_vide_est_refusee(): void
    {
        $u = $this->membre();

        $this->actingAs($u)
            ->post('/posts', ['content' => '   ', 'privacy' => 'public'],
                   ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('content');

        $this->assertDatabaseCount('posts', 0);
    }

    public function test_une_publication_sans_texte_mais_avec_fichier_est_acceptee(): void
    {
        Storage::fake('public');
        $u = $this->membre();

        $this->actingAs($u)
            ->post('/posts', [
                'privacy'     => 'public',
                'attachments' => [UploadedFile::fake()->image('photo.jpg')],
            ], ['Accept' => 'application/json'])
            ->assertCreated();

        $this->assertDatabaseCount('posts', 1);
    }

    public function test_un_visiteur_ne_peut_pas_publier(): void
    {
        $this->postJson('/posts', ['content' => 'Spam'])->assertUnauthorized();
    }

    public function test_un_membre_peut_reagir_et_commenter(): void
    {
        $auteur = $this->membre();
        $lecteur = $this->membre();
        $post = Post::factory()->create(['user_id' => $auteur->id, 'privacy' => 'public']);

        $this->actingAs($lecteur)
            ->postJson("/posts/{$post->id}/react", ['type' => 'like'])
            ->assertOk();

        $this->actingAs($lecteur)
            ->postJson("/posts/{$post->id}/comments", ['content' => 'Bien vu !'])
            ->assertCreated();

        $this->assertDatabaseHas('comments', ['post_id' => $post->id, 'content' => 'Bien vu !']);
    }

    public function test_un_membre_ne_peut_pas_supprimer_la_publication_dun_autre(): void
    {
        $auteur = $this->membre();
        $intrus = $this->membre();
        $post = Post::factory()->create(['user_id' => $auteur->id, 'privacy' => 'public']);

        $this->actingAs($intrus)->deleteJson("/posts/{$post->id}")->assertForbidden();
        $this->assertDatabaseHas('posts', ['id' => $post->id, 'deleted_at' => null]);
    }
}
