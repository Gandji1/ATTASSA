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

    public function test_le_sujet_de_la_publication_range_le_fil_et_s_affiche_sur_la_carte(): void
    {
        $u = $this->membre();

        $this->actingAs($u)->post('/posts', ['content' => 'Match de ce soir', 'privacy' => 'public', 'category' => 'football'],
            ['Accept' => 'application/json'])->assertCreated();
        $this->actingAs($u)->post('/posts', ['content' => 'Mon nouveau clip', 'privacy' => 'public', 'category' => 'musique'],
            ['Accept' => 'application/json'])->assertCreated();
        // Un sujet inventé est refusé : la liste fait foi
        $this->actingAs($u)->post('/posts', ['content' => 'Autre', 'privacy' => 'public', 'category' => 'inconnu'],
            ['Accept' => 'application/json'])->assertStatus(422);

        $this->assertDatabaseHas('posts', ['content' => 'Match de ce soir', 'category' => 'football']);

        // Le fil filtré par sujet ne montre que ce sujet, et la carte porte le libellé
        $r = $this->actingAs($u)->get('/?sujet=football')->assertOk();
        $r->assertSee('Match de ce soir');
        $r->assertDontSee('Mon nouveau clip');
        $r->assertSee('Football et sport');
    }

    public function test_une_publication_programmee_attend_son_heure_et_son_auteur_la_voit_seul(): void
    {
        $u = $this->membre();
        $autre = User::factory()->create(); $autre->assignRole('user');

        $this->actingAs($u)->post('/posts', [
            'content' => 'Promo de demain', 'privacy' => 'public',
            'scheduled_at' => now()->addDay()->format('Y-m-d H:i:s'),
        ], ['Accept' => 'application/json'])->assertCreated();

        $post = Post::where('content', 'Promo de demain')->firstOrFail();
        $this->assertTrue($post->published_at->isFuture());

        // Avant l'heure : personne d'autre ne la voit, l'auteur si, avec la date annoncée
        $this->assertFalse(Post::visibleTo($autre)->whereKey($post->id)->exists());
        $this->actingAs($u)->get('/')->assertOk()->assertSee('Paraîtra le');

        // À l'heure dite, elle est dans le fil de tout le monde
        $this->travelTo(now()->addDay()->addMinute());
        $this->assertTrue(Post::visibleTo($autre)->whereKey($post->id)->exists());
        $this->travelBack();

        // Une date déjà passée est refusée
        $this->actingAs($u)->post('/posts', ['content' => 'Trop tard', 'privacy' => 'public',
            'scheduled_at' => now()->subHour()->format('Y-m-d H:i:s')], ['Accept' => 'application/json'])->assertStatus(422);
    }

    public function test_le_mode_economie_de_donnees_s_active_et_allege_le_fil(): void
    {
        $u = $this->membre();
        $this->assertFalse((bool) $u->data_saver);

        $this->actingAs($u)->post('/parametres/economie-donnees', ['actif' => 1])->assertRedirect();
        $this->assertTrue($u->fresh()->data_saver);
        // La page le dit au navigateur : c'est ce drapeau qui allège le fil (rien n'est téléchargé avant
        // d'être vu). La lecture automatique des vidéos, elle, reste active : elle fait partie du service.
        $this->actingAs($u)->get('/')->assertOk()->assertSee('data-econo="1"', false);

        $this->actingAs($u)->post('/parametres/economie-donnees', ['actif' => 0])->assertRedirect();
        $this->assertFalse($u->fresh()->data_saver);
        $this->actingAs($u)->get('/')->assertOk()->assertDontSee('data-econo="1"', false);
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

    public function test_un_stockage_qui_refuse_ne_laisse_ni_publication_vide_ni_photo_perdue(): void
    {
        // Un disque qui refuse toute écriture, comme le stockage en ligne une fois son quota atteint
        $plein = tempnam(sys_get_temp_dir(), 'plein');
        config(['filesystems.disks.plein' => ['driver' => 'local', 'root' => $plein.'/x', 'throw' => true], 'filesystems.media' => 'plein']);
        $u = $this->membre();
        $u->update(['avatar' => 'avatars/ancienne.jpg']);

        foreach ([UploadedFile::fake()->image('photo.jpg'), UploadedFile::fake()->create('clip.mp4', 20, 'video/mp4')] as $fichier) {
            $this->actingAs($u)->post('/posts', ['content' => 'Ma publication', 'privacy' => 'public', 'attachments' => [$fichier]], ['Accept' => 'application/json'])
                ->assertStatus(503)->assertJsonFragment(['message' => 'Votre fichier n\'a pas pu être enregistré : l\'espace de stockage est plein ou indisponible. Rien n\'a été publié. Publiez sans fichier ou réessayez plus tard.']);
        }
        $this->assertDatabaseCount('posts', 0);
        $this->actingAs($u)->post('/profile/avatar', ['avatar' => UploadedFile::fake()->image('a.jpg')], ['Accept' => 'application/json'])->assertStatus(503);
        $this->assertSame('avatars/ancienne.jpg', $u->fresh()->avatar);

        // Les publications déjà restées vides sont retirées, celles qui ont un texte restent
        $vide = Post::create(['user_id' => $u->id, 'type' => 'video', 'content' => null, 'privacy' => 'public', 'published_at' => now()]);
        $texte = Post::create(['user_id' => $u->id, 'type' => 'video', 'content' => 'Légende', 'privacy' => 'public', 'published_at' => now()]);
        Post::query()->whereKey([$vide->id, $texte->id])->update(['created_at' => now()->subHour()]);
        (require database_path('migrations/2027_02_10_090000_publications_vides.php'))->up();
        $this->assertSoftDeleted($vide);
        $this->assertNotSoftDeleted($texte);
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

    public function test_stockage_en_ligne_plein_la_publication_passe_sur_le_serveur_et_les_anciens_fichiers_restent_lisibles(): void
    {
        $dossier = sys_get_temp_dir().'/attasa-volume-'.uniqid();
        \Illuminate\Support\Facades\Storage::fake('s3', ['url' => 'https://en-ligne.test'])->put('posts/ancienne.jpg', 'ancienne');
        config(['filesystems.media' => 's3', 'filesystems.volume_serveur' => true, 'filesystems.volume_place_minimale' => 0,
            'filesystems.disks.medias.racine' => $dossier]);
        \Illuminate\Support\Facades\Storage::forgetDisk('medias');
        $disque = \Illuminate\Support\Facades\Storage::disk(media_disk());
        $this->assertSame('medias', media_disk());

        $membre = User::factory()->create();
        $this->actingAs($membre)->post('/posts', ['privacy' => 'public', 'attachments' => [UploadedFile::fake()->image('a.jpg', 800, 600)]],
            ['Accept' => 'application/json'])->assertCreated();
        $chemin = \App\Models\Post::latest('id')->first()->media()->first()->path;

        // Le neuf est sur le serveur (pas en ligne) et servi par le site ; l'ancien reste lu en ligne
        $this->assertFileExists("$dossier/$chemin");
        \Illuminate\Support\Facades\Storage::disk('s3')->assertMissing($chemin);
        $this->assertStringContainsString('/storage/'.$chemin, media_url($chemin));
        $this->assertSame('ancienne', $disque->get('posts/ancienne.jpg'));
        $this->assertSame('https://en-ligne.test/posts/ancienne.jpg', media_url('posts/ancienne.jpg'));
        $this->assertEqualsCanonicalizing(['posts/ancienne.jpg'], array_values(array_filter($disque->allFiles('posts'), fn ($f) => $f === 'posts/ancienne.jpg')));

        $disque->delete([$chemin, 'posts/ancienne.jpg']);
        $this->assertFileDoesNotExist("$dossier/$chemin");
        \Illuminate\Support\Facades\Storage::disk('s3')->assertMissing('posts/ancienne.jpg');
        \Illuminate\Support\Facades\File::deleteDirectory($dossier);
    }

    public function test_neon_plein_ses_fichiers_rejoignent_le_serveur_et_ne_sont_retires_qu_apres_le_delai(): void
    {
        $dossier = sys_get_temp_dir().'/attasa-decharge-'.uniqid();
        $neon = Storage::fake('s3', ['url' => 'https://en-ligne.test']);
        $neon->put('avatars/a.jpg', 'photo');
        config(['filesystems.media' => 's3', 'filesystems.volume_serveur' => true, 'filesystems.volume_place_minimale' => 0,
            'filesystems.disks.medias.racine' => $dossier, 'filesystems.decharge.neon_plein' => false, 'app.url' => 'https://site.test']);
        Storage::forgetDisk('medias');
        $membre = $this->membre();
        \Illuminate\Support\Facades\DB::table('notifications')->insert(['id' => (string) \Illuminate\Support\Str::uuid(), 'type' => 'x',
            'notifiable_type' => User::class, 'notifiable_id' => $membre->id,
            'data' => json_encode(['sender_avatar' => 'https://en-ligne.test/avatars/a.jpg']), 'created_at' => now(), 'updated_at' => now()]);

        // Neon accepte : on ne touche à rien
        $this->artisan('stockage:decharger')->assertSuccessful();
        $this->assertFileDoesNotExist("$dossier/avatars/a.jpg");

        // Neon plein : copie, mais rien n'est supprimé avant le délai
        config(['filesystems.decharge.neon_plein' => true]);
        $this->artisan('stockage:decharger')->assertSuccessful();
        $this->assertSame('photo', file_get_contents("$dossier/avatars/a.jpg"));
        $neon->assertExists('avatars/a.jpg');

        $this->travel(49)->hours();
        $this->artisan('stockage:decharger')->assertSuccessful();
        $neon->assertMissing('avatars/a.jpg');
        $this->assertStringContainsString('/storage/avatars/a.jpg', media_url('avatars/a.jpg'));
        $data = json_decode(\Illuminate\Support\Facades\DB::table('notifications')->value('data'), true);
        $this->assertSame('https://site.test/storage/avatars/a.jpg', $data['sender_avatar']);
        \Illuminate\Support\Facades\File::deleteDirectory($dossier);
    }
}
