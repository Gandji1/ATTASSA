<?php

namespace Tests\Feature;

use App\Models\Post;
use App\Models\User;
use App\Services\ContenuAdulte;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Contenu réservé aux adultes : jamais public, visible seulement de l'auteur, des membres qui l'ont activé,
 * et par lien direct après un avertissement.
 */
class ContenuAdulteTest extends TestCase
{
    use RefreshDatabase;

    private function membre(bool $adulte = false): User
    {
        $u = User::factory()->create(['is_active' => true]);
        if ($adulte) $u->forceFill(['adult_opt_in' => true, 'adult_confirmed_at' => now()])->save();
        return $u;
    }

    private function publi(User $u, array $attrs = []): Post
    {
        return $u->posts()->create(array_merge([
            'content' => 'Une publication', 'type' => 'text', 'privacy' => 'public', 'published_at' => now(),
            'postable_type' => User::class, 'postable_id' => $u->id,
        ], $attrs));
    }

    public function test_le_systeme_reconnait_le_contenu_sexuel_et_laisse_passer_le_reste(): void
    {
        $d = app(ContenuAdulte::class);

        $this->assertTrue($d->detecte('Ma nouvelle vidéo intime est en ligne'));
        $this->assertTrue($d->detecte('Contenu PORNO exclusif'));
        $this->assertTrue($d->detecte('vends nudes, écris-moi'));

        // Rien d'innocent ne doit tomber dans le filet
        foreach (['Match de football ce soir', 'Je vends un nuage de parfum', 'Éducation sexuelle à l\'école',
                  'Photo de mon champ de maïs', 'Réunion intime de famille'] as $texte) {
            $attendu = str_contains($texte, 'sexuelle');   // « éducation sexuelle » est bien du registre : restreint
            $this->assertSame($attendu, $d->detecte($texte), $texte);
        }
    }

    public function test_une_publication_signalee_ne_sort_jamais_publiquement(): void
    {
        $auteur  = $this->membre();
        $curieux = $this->membre();
        $adulte  = $this->membre(true);

        $p = $this->publi($auteur);
        app(ContenuAdulte::class)->marquer($p, true);
        $this->assertTrue((bool) $p->fresh()->is_sensitive);
        $this->assertSame('declare', $p->fresh()->sensitive_source);

        // Visiteur sans compte : rien
        $this->assertFalse(Post::publicToAll()->whereKey($p->id)->exists());
        // Membre ordinaire : rien, ni au fil ni par la règle de visibilité
        $this->assertFalse(Post::visibleTo($curieux)->whereKey($p->id)->exists());
        // L'auteur et celui qui l'a activé : oui
        $this->assertTrue(Post::visibleTo($auteur)->whereKey($p->id)->exists());
        $this->assertTrue(Post::visibleTo($adulte)->whereKey($p->id)->exists());

        // Une publication ordinaire du même auteur reste visible pour tout le monde
        $ordinaire = $this->publi($auteur, ['content' => 'Bonjour tout le monde']);
        $this->assertTrue(Post::publicToAll()->whereKey($ordinaire->id)->exists());
        $this->assertTrue(Post::visibleTo($curieux)->whereKey($ordinaire->id)->exists());
    }

    public function test_le_lien_direct_avertit_puis_montre_apres_confirmation(): void
    {
        $auteur = $this->membre();
        $p = $this->publi($auteur, ['content' => 'Ma vidéo intime']);
        app(ContenuAdulte::class)->marquer($p);
        $this->assertSame('detecte', $p->fresh()->sensitive_source);

        // Celui qui reçoit le lien voit l'avertissement, pas le contenu
        $curieux = $this->membre();
        $this->actingAs($curieux)->get('/posts/'.$p->id)->assertOk()
            ->assertSee('Contenu réservé aux adultes', false)
            ->assertDontSee('Ma vidéo intime', false);

        // Il confirme sa majorité : le contenu s'ouvre et le réglage reste
        $this->actingAs($curieux)->post('/parametres/contenu-adulte', ['retour' => url('/posts/'.$p->id)])->assertRedirect();
        $this->assertTrue((bool) $curieux->fresh()->adult_opt_in);
        $this->actingAs($curieux->fresh())->get('/posts/'.$p->id)->assertOk()->assertSee('Ma vidéo intime', false);

        // Il peut revenir en arrière : le contenu disparaît de nouveau
        $this->actingAs($curieux->fresh())->delete('/parametres/contenu-adulte')->assertRedirect();
        $this->assertFalse(Post::visibleTo($curieux->fresh())->whereKey($p->id)->exists());
    }

    public function test_l_environnement_video_ne_montre_pas_de_contenu_adulte_non_demande(): void
    {
        $auteur  = $this->membre();
        $curieux = $this->membre();

        $libre = $this->publi($auteur, ['content' => 'Ma vidéo de vacances', 'type' => 'video']);
        $libre->media()->create(['type' => 'video', 'path' => 'videos/libre.mp4', 'sort_order' => 0]);

        $chaud = $this->publi($auteur, ['content' => 'Ma vidéo intime', 'type' => 'video']);
        $chaud->media()->create(['type' => 'video', 'path' => 'videos/chaud.mp4', 'sort_order' => 0]);
        app(ContenuAdulte::class)->marquer($chaud);

        $r = $this->actingAs($curieux)->get('/videos/fil')->assertOk();
        $ids = $r->viewData('videos')->pluck('id')->all();
        $this->assertContains($libre->id, $ids);
        $this->assertNotContains($chaud->id, $ids);
    }

    public function test_la_recherche_par_mot_cle_ouvre_le_contenu_adulte_aux_majeurs_qui_l_ont_active(): void
    {
        $auteur = $this->membre();
        $p = $this->publi($auteur, ['content' => 'Vidéo intime Kpassa en entier']);
        app(ContenuAdulte::class)->marquer($p, true);

        // Qui ne l'a pas activé : aucun résultat, mais on lui dit que cela existe et comment l'activer
        $sans = $this->membre();
        $r = $this->actingAs($sans)->get('/search?q='.urlencode('vidéo intime Kpassa'));
        $r->assertOk()->assertDontSee('Kpassa en entier')->assertSee('data-adulte-bloque', false);

        // Qui l'a activé : le contenu sort sur le mot-clé
        $avec = $this->membre(true);
        $r2 = $this->actingAs($avec)->get('/search?q='.urlencode('vidéo intime Kpassa'));
        $r2->assertOk()->assertSee('Kpassa en entier')->assertSee('data-adulte-actif', false);
    }

    public function test_un_contenu_reserve_aux_adultes_ne_peut_pas_etre_booste(): void
    {
        $auteur = $this->membre();
        \App\Models\Wallet::forUser($auteur)->credit(5000, 'test');
        $p = $this->publi($auteur);
        app(ContenuAdulte::class)->marquer($p, true);

        $this->actingAs($auteur)->postJson('/posts/'.$p->id.'/boost', ['budget' => 500, 'duration_days' => 2])
            ->assertStatus(422)->assertJsonPath('message', "Une publication réservée aux adultes ne peut pas être boostée : elle n'est jamais diffusée publiquement.");
    }

    public function test_un_mot_cle_reference_les_contenus_adultes_meme_sans_le_mot_dans_le_texte(): void
    {
        $auteur = \App\Models\User::factory()->create();
        $lecteur = \App\Models\User::factory()->create();
        $post = $auteur->posts()->create([
            'content' => 'Soirée privée à la maison', 'type' => 'text', 'privacy' => 'public', 'published_at' => now(),
            'postable_type' => \App\Models\User::class, 'postable_id' => $auteur->id,
        ]);
        app(\App\Services\ContenuAdulte::class)->marquer($post, true);

        // « porno » ne figure pas dans le texte : le contenu est tout de même référencé, mais masqué
        $this->actingAs($lecteur)->get('/search?q=porno')
            ->assertSee('data-adulte-masques', false)
            ->assertDontSee('Soirée privée à la maison');

        // Une fois la majorité confirmée, il sort dans les résultats
        $lecteur->forceFill(['adult_opt_in' => true, 'adult_confirmed_at' => now()])->save();
        $this->actingAs($lecteur)->get('/search?q=porno')
            ->assertSee('Soirée privée à la maison')
            ->assertDontSee('data-adulte-masques', false);
    }
}
