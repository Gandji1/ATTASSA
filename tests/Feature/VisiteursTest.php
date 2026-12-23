<?php

namespace Tests\Feature;

use App\Models\Group;
use App\Models\MarketplaceListing;
use App\Models\Post;
use App\Models\User;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Visiteur sans compte (comme sur TikTok) : il parcourt le public, jamais le privé,
 * et toute action le renvoie vers la connexion.
 */
class VisiteursTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
    }

    private function membre(array $attrs = []): User
    {
        $u = User::factory()->create($attrs);
        $u->assignRole('user');

        return $u;
    }

    private function publication(array $attrs = []): Post
    {
        return Post::create(array_merge([
            'user_id' => $this->membre()->id, 'content' => 'Publication ouverte à tous', 'type' => 'text',
            'privacy' => 'public', 'published_at' => now(),
        ], $attrs));
    }

    public function test_la_page_d_accueil_s_ouvre_sans_compte_et_montre_les_publications_publiques(): void
    {
        $this->publication(['content' => 'Bonjour à toute la communauté']);

        $this->get('/')->assertOk()
            ->assertSee('Bonjour à toute la communauté', false)
            ->assertSee('Créer un compte gratuit', false)
            ->assertSee('name="q"', false);   // la recherche est en première page
    }

    public function test_un_visiteur_ne_voit_jamais_le_contenu_prive(): void
    {
        $this->publication(['content' => 'SECRET-AMIS', 'privacy' => 'friends']);
        $this->publication(['content' => 'SECRET-MOI', 'privacy' => 'only_me']);
        $this->publication(['content' => 'SECRET-PROGRAMME', 'published_at' => now()->addDay()]);
        $this->publication(['content' => 'SECRET-BANNI', 'user_id' => $this->membre(['is_banned' => true])->id]);
        $groupe = Group::create(['name' => 'Groupe fermé', 'slug' => 'ferme', 'privacy' => 'private', 'user_id' => $this->membre()->id]);
        $this->publication(['content' => 'SECRET-GROUPE', 'postable_type' => Group::class, 'postable_id' => $groupe->id]);
        $this->publication(['content' => 'PUBLIC-OK']);

        $html = $this->get('/')->assertOk()->getContent();
        $this->assertStringContainsString('PUBLIC-OK', $html);
        foreach (['SECRET-AMIS', 'SECRET-MOI', 'SECRET-PROGRAMME', 'SECRET-BANNI', 'SECRET-GROUPE'] as $secret) {
            $this->assertStringNotContainsString($secret, $html, "$secret visible par un visiteur");
        }
        $this->get('/recherche?q=SECRET')->assertOk()->assertDontSee('SECRET-AMIS', false);
    }

    public function test_les_boutons_d_action_invitent_a_se_connecter(): void
    {
        $this->publication();
        $html = $this->get('/')->getContent();

        $this->assertStringContainsString("\$store.login.ask('commenter')", $html);
        $this->assertStringContainsString("\$store.login.ask('ajouter aux favoris')", $html);
        $this->assertStringContainsString("\$store.login.ask('réagir à cette publication')", $html);
        $this->assertStringContainsString('x-show="$store.login.open"', $html);   // la fenêtre d'invitation est dans la page
    }

    public function test_un_lien_partage_s_ouvre_sans_compte_et_le_prive_reste_ferme(): void
    {
        $post = $this->publication(['content' => 'Bonjour tout le monde']);
        $this->get(route('posts.show', $post))->assertOk()->assertSee('Bonjour tout le monde')->assertSee('data-visiteur-post', false)
            ->assertSee("\$store.login.ask('commenter')", false)->assertSee('og:title', false);
        $this->get(route('posts.show', $this->publication(['privacy' => 'friends'])))->assertNotFound();

        $annonce = MarketplaceListing::create(['user_id' => $this->membre()->id, 'title' => 'Vélo tout terrain', 'description' => 'Très bon état', 'category' => 'vehicules', 'price' => 45000, 'currency' => 'XOF', 'status' => 'active']);
        $this->get(route('marketplace.show', $annonce))->assertOk()->assertSee('Vélo tout terrain')->assertSee('data-visiteur-action', false);
        $vendue = MarketplaceListing::create(['user_id' => $annonce->user_id, 'title' => 'Déjà vendue', 'description' => 'x', 'category' => 'vehicules', 'price' => 1000, 'currency' => 'XOF', 'status' => 'archived']);
        $this->get(route('marketplace.show', $vendue))->assertNotFound();

        $groupe = Group::create(['user_id' => $this->membre()->id, 'name' => 'Les voisins', 'slug' => 'les-voisins', 'privacy' => 'public', 'description' => 'Entraide', 'is_active' => true]);
        $this->get(route('groups.show', $groupe))->assertOk()->assertSee('Les voisins')->assertSee('Rejoindre le groupe');
        $prive = Group::create(['user_id' => $this->membre()->id, 'name' => 'Secret', 'slug' => 'secret', 'privacy' => 'private', 'is_active' => true]);
        $this->get(route('groups.show', $prive))->assertNotFound();
        $this->get(route('groups.index'))->assertOk()->assertSee('Les voisins')->assertDontSee('Secret');

        // Les listes et l'ouverture de l'application ne renvoient plus à la connexion
        $this->get(route('events.index'))->assertOk();
        $this->get(route('jobs.index'))->assertOk();
        $this->get(route('reels.index'))->assertRedirect(route('visiteur.videos'));
        $this->get(route('watch.index'))->assertRedirect(route('visiteur.videos'));
        $this->get(route('marketplace.index'))->assertRedirect(route('visiteur.marketplace'));
        // L'action, elle, reste réservée aux membres
        $this->get('/marketplace/create')->assertRedirect('/login');
        $this->get('/posts/saved')->assertRedirect('/login');
    }

    public function test_les_actions_serveur_restent_refusees_a_un_visiteur(): void
    {
        $post = $this->publication();

        $this->postJson("/posts/{$post->id}/react", ['type' => 'like'])->assertUnauthorized();
        $this->postJson("/posts/{$post->id}/comments", ['content' => 'salut'])->assertUnauthorized();
        $this->postJson("/posts/{$post->id}/save")->assertUnauthorized();
        $this->assertSame(0, $post->reactions()->count());
    }

    public function test_la_recherche_publique_trouve_publications_et_annonces(): void
    {
        $this->publication(['content' => 'Je vends un vélo électrique']);
        MarketplaceListing::create(['user_id' => $this->membre()->id, 'title' => 'Vélo de ville', 'price' => 45000, 'currency' => 'XOF', 'category' => 'hobbies', 'status' => 'active']);
        MarketplaceListing::create(['user_id' => $this->membre()->id, 'title' => 'Vélo brouillon', 'price' => 1000, 'currency' => 'XOF', 'category' => 'hobbies', 'status' => 'archived']);

        $this->get('/recherche?q=vélo')->assertOk()
            ->assertSee('Je vends un vélo électrique', false)
            ->assertSee('Vélo de ville', false)
            ->assertDontSee('Vélo brouillon', false);
    }

    public function test_les_annonces_publiques_se_parcourent_sans_compte(): void
    {
        MarketplaceListing::create(['user_id' => $this->membre()->id, 'title' => 'Machine à coudre', 'price' => 30000, 'currency' => 'XOF', 'category' => 'home', 'status' => 'active']);

        $this->get('/annonces')->assertOk()->assertSee('Machine à coudre', false);
        $this->get('/annonces?category=vehicles')->assertOk()->assertDontSee('Machine à coudre', false);
    }

    public function test_la_suite_du_defilement_repond_en_json(): void
    {
        for ($i = 0; $i < 14; $i++) $this->publication(['content' => "Post numéro $i"]);

        $this->getJson('/decouvrir/plus?page=2')->assertOk()->assertJsonStructure(['data', 'current_page', 'last_page']);
    }

    public function test_apres_connexion_le_visiteur_revient_sur_la_page_demandee(): void
    {
        $this->get('/login?next=/s/publication/5')->assertOk();
        $this->assertSame(url('/s/publication/5'), session('url.intended'));

        // Adresse extérieure : refusée
        $this->flushSession();
        $this->get('/login?next=//evil.example/x')->assertOk();
        $this->assertNull(session('url.intended'));
        $this->get('/login?next=https://evil.example/x')->assertOk();
        $this->assertNull(session('url.intended'));
    }

    public function test_un_membre_connecte_garde_son_fil_personnel(): void
    {
        $moi = $this->membre();
        $this->actingAs($moi)->get('/')->assertOk()->assertDontSee('Créer un compte gratuit', false);
    }

    public function test_un_membre_voit_le_bouton_favori_sous_les_publications(): void
    {
        $moi = $this->membre();
        $post = $this->publication(['user_id' => $moi->id]);

        $this->actingAs($moi)->get('/')->assertOk()->assertSee('title="Ajouter aux favoris"', false);
        $this->actingAs($moi)->postJson("/posts/{$post->id}/save")->assertOk();
        $this->actingAs($moi)->get(route('feed.saved'))->assertOk()->assertSee('Mes favoris', false);
    }

    public function test_les_publications_sont_publiques_par_defaut(): void
    {
        $moi = $this->membre();
        $this->actingAs($moi)->postJson('/posts', ['content' => 'Ma première publication', 'type' => 'text'])->assertSuccessful();
        $this->assertSame('public', Post::latest('id')->first()->privacy);
    }

    public function test_le_plan_du_site_ne_liste_que_du_public(): void
    {
        $ok = $this->publication(['content' => 'Ouvert']);
        $prive = $this->publication(['content' => 'Amis seulement', 'privacy' => 'friends']);

        $xml = $this->get('/sitemap.xml')->assertOk()->getContent();
        $this->assertStringContainsString(route('share.post', $ok->id), $xml);
        $this->assertStringNotContainsString(route('share.post', $prive->id), $xml);
        $this->get('/robots.txt')->assertOk()->assertSee('Sitemap:', false)->assertSee('Disallow: /admin', false);
    }

    public function test_un_visiteur_voit_un_profil_public_et_ses_publications_publiques(): void
    {
        $auteur = $this->membre(['username' => 'awa.dossou']);
        $this->publication(['user_id' => $auteur->id, 'content' => 'Texte public d\'Awa']);
        $this->publication(['user_id' => $auteur->id, 'content' => 'Texte réservé aux amis', 'privacy' => 'friends']);

        $this->get('/awa.dossou')->assertOk()
            ->assertSee('Texte public d&#039;Awa', false)
            ->assertDontSee('Texte réservé aux amis', false)
            ->assertSee("login.ask('ajouter", false);
    }

    public function test_un_profil_prive_ne_montre_que_la_carte_de_visite(): void
    {
        $auteur = $this->membre(['username' => 'prive.x', 'privacy_profile' => 'friends', 'bio' => 'Ma bio secrète']);
        $this->publication(['user_id' => $auteur->id, 'content' => 'Publication publique mais profil fermé']);

        $this->get('/prive.x')->assertOk()
            ->assertSee('Ce profil n&#039;est pas public', false)
            ->assertDontSee('Ma bio secrète', false)
            ->assertDontSee('Publication publique mais profil fermé', false);
    }

    public function test_un_profil_banni_ou_inconnu_est_introuvable_pour_un_visiteur(): void
    {
        $this->membre(['username' => 'banni.x', 'is_banned' => true]);
        $this->get('/banni.x')->assertNotFound();
        $this->get('/personne.inconnue')->assertNotFound();
    }

    public function test_la_page_videos_ne_liste_que_des_videos_publiques(): void
    {
        $video = $this->publication(['content' => 'Ma vidéo ouverte', 'type' => 'video']);
        \App\Models\PostMedia::create(['post_id' => $video->id, 'type' => 'video', 'path' => 'v.mp4', 'sort_order' => 0]);
        $this->publication(['content' => 'Un simple texte']);
        $privee = $this->publication(['content' => 'Vidéo entre amis', 'privacy' => 'friends', 'type' => 'video']);
        \App\Models\PostMedia::create(['post_id' => $privee->id, 'type' => 'video', 'path' => 'w.mp4', 'sort_order' => 0]);

        $this->get('/videos')->assertOk()->assertSee('Ma vidéo ouverte', false)
            ->assertDontSee('Un simple texte', false)->assertDontSee('Vidéo entre amis', false);
    }

    public function test_un_membre_connecte_voit_toujours_son_profil_complet(): void
    {
        $moi = $this->membre(['username' => 'moi.meme']);
        $this->actingAs($moi)->get('/moi.meme')->assertOk()->assertDontSee("login.ask('ajouter", false);
    }
}
