<?php

namespace Tests\Feature;

use App\Models\Comment;
use App\Models\FriendList;
use App\Models\FriendListMember;
use App\Models\Follow;
use App\Models\Friendship;
use App\Models\Group;
use App\Models\GroupMember;
use App\Models\Hashtag;
use App\Models\Page;
use App\Models\Post;
use App\Models\PostAudience;
use App\Models\Report;
use App\Models\User;
use App\Models\UserBlock;
use App\Support\RichText;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** Cœur social : visibilité des publications, amitiés, blocages, commentaires, mentions, listes, confidentialité, compte. */
class CoeurSocialTest extends TestCase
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

    /** Amis = abonnement réciproque : on crée les deux abonnements et l'amitié qui en découle. */
    private function amis(User $a, User $b): void
    {
        Friendship::create(['sender_id' => $a->id, 'receiver_id' => $b->id, 'status' => 'accepted', 'accepted_at' => now()]);
        foreach ([[$a, $b], [$b, $a]] as [$x, $y]) {
            Follow::firstOrCreate(['follower_id' => $x->id, 'following_id' => $y->id]);
            $x->increment('following_count');
            $y->increment('followers_count');
        }
    }

    private function publier(User $auteur, string $privacy = 'public', array $extra = []): Post
    {
        return Post::factory()->create(array_merge([
            'user_id' => $auteur->id, 'privacy' => $privacy,
            'postable_type' => User::class, 'postable_id' => $auteur->id,
        ], $extra));
    }

    private function voit(User $lecteur, Post $post): bool
    {
        return Post::visibleTo($lecteur)->whereKey($post->id)->exists();
    }

    // ───────────────────────── Visibilité des publications ─────────────────────────

    public function test_matrice_de_visibilite_des_publications_de_profil(): void
    {
        $auteur = $this->membre(); $ami = $this->membre(); $inconnu = $this->membre();
        $this->amis($auteur, $ami);

        $public = $this->publier($auteur, 'public');
        $amis   = $this->publier($auteur, 'friends');
        $moi    = $this->publier($auteur, 'only_me');

        $this->assertTrue($this->voit($inconnu, $public));
        $this->assertFalse($this->voit($inconnu, $amis));
        $this->assertFalse($this->voit($inconnu, $moi));
        $this->assertTrue($this->voit($ami, $amis));
        $this->assertFalse($this->voit($ami, $moi));
        $this->assertTrue($this->voit($auteur, $moi));
    }

    public function test_une_demande_d_ami_en_attente_ne_donne_pas_acces_aux_publications_amis(): void
    {
        $auteur = $this->membre(); $demandeur = $this->membre();
        Friendship::create(['sender_id' => $demandeur->id, 'receiver_id' => $auteur->id, 'status' => 'pending']);
        $this->assertFalse($this->voit($demandeur, $this->publier($auteur, 'friends')));
    }

    public function test_audience_personnalisee_inclusion_et_exclusion(): void
    {
        $auteur = $this->membre(); $a = $this->membre(); $b = $this->membre(); $c = $this->membre();
        foreach ([$a, $b, $c] as $x) $this->amis($auteur, $x);
        $proches = FriendList::create(['user_id' => $auteur->id, 'name' => 'Proches']);
        $exclus  = FriendList::create(['user_id' => $auteur->id, 'name' => 'Exclus']);
        FriendListMember::create(['friend_list_id' => $proches->id, 'user_id' => $a->id]);
        FriendListMember::create(['friend_list_id' => $exclus->id, 'user_id' => $b->id]);

        $post = $this->publier($auteur, 'custom', ['privacy_custom' => ['lists' => [$proches->id]]]);
        PostAudience::create(['post_id' => $post->id, 'friend_list_id' => $proches->id, 'mode' => 'include']);
        $this->assertTrue($this->voit($a, $post));
        $this->assertFalse($this->voit($b, $post));
        $this->assertFalse($this->voit($c, $post));

        // « Amis sauf… » : aucune liste d'inclusion, une liste d'exclusion
        $sauf = $this->publier($auteur, 'custom');
        PostAudience::create(['post_id' => $sauf->id, 'friend_list_id' => $exclus->id, 'mode' => 'exclude']);
        $this->assertTrue($this->voit($a, $sauf));
        $this->assertFalse($this->voit($b, $sauf));
        $this->assertTrue($this->voit($c, $sauf));
    }

    public function test_publication_programmee_invisible_avant_l_heure(): void
    {
        $auteur = $this->membre(); $autre = $this->membre();
        $futur = $this->publier($auteur, 'public', ['published_at' => now()->addDay()]);
        $this->assertFalse($this->voit($autre, $futur));
        $this->assertTrue($this->voit($auteur, $futur));
        $this->actingAs($autre)->get("/posts/{$futur->id}")->assertForbidden();
    }

    public function test_blocage_masque_les_publications_dans_les_deux_sens(): void
    {
        $a = $this->membre(); $b = $this->membre();
        $pa = $this->publier($a); $pb = $this->publier($b);
        UserBlock::create(['blocker_id' => $a->id, 'blocked_id' => $b->id]);
        $this->assertFalse($this->voit($a, $pb));
        $this->assertFalse($this->voit($b, $pa));
    }

    public function test_publications_de_groupe_et_de_page(): void
    {
        $admin = $this->membre(); $membre = $this->membre(); $autre = $this->membre();
        $groupe = Group::create(['user_id' => $admin->id, 'name' => 'Privé', 'slug' => 'prive-'.uniqid(), 'privacy' => 'private', 'is_active' => true]);
        GroupMember::create(['group_id' => $groupe->id, 'user_id' => $membre->id, 'role' => 'member', 'status' => 'approved']);
        $pg = $this->publier($admin, 'public', ['postable_type' => Group::class, 'postable_id' => $groupe->id]);
        $this->assertTrue($this->voit($membre, $pg));
        $this->assertFalse($this->voit($autre, $pg));

        $page = Page::create(['user_id' => $admin->id, 'name' => 'Boutique', 'slug' => 'boutique-'.uniqid(), 'category' => 'shop', 'is_published' => true]);
        $pp = $this->publier($admin, 'page_followers', ['postable_type' => Page::class, 'postable_id' => $page->id]);
        $this->assertFalse($this->voit($autre, $pp));
        \App\Models\PageFollower::create(['page_id' => $page->id, 'user_id' => $autre->id]);
        $this->assertTrue($this->voit($autre, $pp));
    }

    public function test_le_moderateur_voit_tout(): void
    {
        $auteur = $this->membre(); $mod = User::factory()->create(); $mod->assignRole('moderator');
        $this->assertTrue($this->voit($mod, $this->publier($auteur, 'only_me')));
    }

    public function test_le_fil_respecte_visibilite_blocages_et_comptes_masques(): void
    {
        $moi = $this->membre(); $ami = $this->membre(); $inconnu = $this->membre(); $bruyant = $this->membre();
        $this->amis($moi, $ami); $this->amis($moi, $bruyant);
        $pAmi = $this->publier($ami, 'friends'); $pInconnu = $this->publier($inconnu, 'public'); $pBruit = $this->publier($bruyant, 'friends');

        $this->actingAs($moi)->post("/users/{$bruyant->id}/mute")->assertOk();
        $html = $this->actingAs($moi)->get('/')->assertOk()->getContent();
        $this->assertStringContainsString("id=\"post-{$pAmi->id}\"", $html);
        $this->assertStringNotContainsString("id=\"post-{$pBruit->id}\"", $html);
        // Ni ami ni suivi : une publication PUBLIQUE toute neuve est tout de même proposée (découverte), jamais une publication d'amis
        $this->assertStringContainsString("id=\"post-{$pInconnu->id}\"", $html);
        $prive = $this->publier($inconnu, 'friends');
        $this->assertStringNotContainsString("id=\"post-{$prive->id}\"", $this->actingAs($moi)->get('/')->getContent());
    }

    // ───────────────────────── Amitiés, suivis, blocages ─────────────────────────

    public function test_s_abonner_compte_un_abonne_et_l_abonnement_reciproque_rend_amis(): void
    {
        $a = $this->membre(); $b = $this->membre();

        $this->actingAs($a)->post("/users/{$b->id}/follow")->assertSuccessful()
            ->assertJson(['following' => true, 'friends' => false, 'followers_count' => 1]);
        $this->assertSame(1, $b->fresh()->followers_count);
        $this->assertSame(1, $a->fresh()->following_count);
        $this->assertSame(0, Friendship::count());         // pas encore amis : l'autre n'a pas suivi en retour

        // b suit en retour : les deux sont amis, et chacun compte un abonné
        $this->actingAs($b)->post("/users/{$a->id}/follow")->assertSuccessful()
            ->assertJson(['following' => true, 'friends' => true]);
        $this->assertSame(1, $a->fresh()->followers_count);
        $this->assertSame('accepted', Friendship::sole()->status);
        $this->assertTrue($a->fresh()->friends()->where('users.id', $b->id)->exists());

        // a se désabonne : l'amitié tombe, mais b reste abonné à a
        $this->actingAs($a)->post("/users/{$b->id}/unfollow")->assertSuccessful()
            ->assertJson(['following' => false, 'follows_me' => true]);
        $this->assertSame(0, Friendship::count());
        $this->assertSame(0, $b->fresh()->followers_count);
        $this->assertSame(1, $a->fresh()->followers_count);
    }

    public function test_l_ancien_bouton_ajouter_un_ami_abonne_desormais(): void
    {
        $a = $this->membre(); $b = $this->membre();
        $this->actingAs($a)->post("/friends/{$b->id}/send")->assertSuccessful()->assertJson(['status' => 'sent']);
        $this->assertTrue(Follow::where(['follower_id' => $a->id, 'following_id' => $b->id])->exists());
        // En retour : ils deviennent amis sans aucune demande à accepter
        $this->actingAs($b)->post("/friends/{$a->id}/send")->assertSuccessful()->assertJson(['status' => 'accepted']);
        $this->assertSame(1, Friendship::count());
    }

    public function test_un_double_abonnement_ne_compte_qu_une_fois_et_pas_sur_soi_meme(): void
    {
        $a = $this->membre(); $b = $this->membre();
        $this->actingAs($a)->post("/users/{$b->id}/follow")->assertSuccessful();
        $this->actingAs($a)->post("/users/{$b->id}/follow")->assertSuccessful();
        $this->assertSame(1, Follow::count());
        $this->assertSame(1, $b->fresh()->followers_count);
        $this->actingAs($a)->post("/users/{$a->id}/follow")->assertStatus(422);
    }

    public function test_amis_d_amis_uniquement_bloque_l_amitie_pas_l_abonnement(): void
    {
        $cible = $this->membre(['who_can_add_friends' => 'friends_of_friends']);
        $inconnu = $this->membre(); $commun = $this->membre();

        // L'abonnement reste libre, mais sans ami commun l'amitié ne se noue pas
        $this->actingAs($inconnu)->post("/users/{$cible->id}/follow")->assertSuccessful();
        $this->actingAs($cible)->post("/users/{$inconnu->id}/follow")->assertSuccessful()->assertJson(['friends' => false]);
        $this->assertSame(0, Friendship::count());
        $this->assertSame(1, $cible->fresh()->followers_count);

        // Avec un ami commun, l'abonnement réciproque devient une amitié
        $this->amis($cible, $commun); $this->amis($inconnu, $commun);
        $this->actingAs($inconnu)->post("/users/{$cible->id}/follow")->assertSuccessful();
        $this->assertTrue($cible->fresh()->friends()->where('users.id', $inconnu->id)->exists());
    }

    public function test_les_abonnes_et_abonnements_ont_leur_page(): void
    {
        $a = $this->membre(); $b = $this->membre();
        $this->actingAs($a)->post("/users/{$b->id}/follow");

        $this->actingAs($a)->get("/{$b->username}/abonnes")->assertOk()->assertSee($a->full_name);
        $this->actingAs($a)->get("/{$a->username}/abonnements")->assertOk()->assertSee($b->full_name);
        $this->actingAs($b)->get("/{$b->username}")->assertOk()->assertSee('abonné');
    }

    public function test_bloquer_rompt_amitie_suivis_et_listes_et_refuse_les_admins(): void
    {
        $a = $this->membre(); $b = $this->membre(); $admin = User::factory()->create(); $admin->assignRole('admin');
        $this->amis($a, $b);
        $liste = FriendList::create(['user_id' => $a->id, 'name' => 'Proches']);
        FriendListMember::create(['friend_list_id' => $liste->id, 'user_id' => $b->id]);

        $this->actingAs($a)->post("/users/{$b->id}/block")->assertSuccessful();
        $this->assertSame(0, Friendship::count());
        $this->assertSame(0, Follow::count());
        $this->assertSame(0, FriendListMember::count());
        $this->assertSame(0, $a->fresh()->followers_count);
        $this->assertSame(0, $b->fresh()->followers_count);
        $this->actingAs($b)->post("/users/{$a->id}/follow")->assertForbidden();
        $this->actingAs($a)->post("/users/{$admin->id}/block")->assertForbidden();
        $this->actingAs($a)->post("/users/{$b->id}/unblock")->assertSuccessful();
        $this->assertSame(0, UserBlock::count());
    }

    public function test_le_profil_d_un_compte_bloque_est_introuvable(): void
    {
        $a = $this->membre(); $b = $this->membre();
        UserBlock::create(['blocker_id' => $a->id, 'blocked_id' => $b->id]);
        $this->actingAs($b)->get("/{$a->username}")->assertNotFound();
        $this->actingAs($a)->get("/{$b->username}")->assertNotFound();
    }

    public function test_confidentialite_du_profil_et_de_la_liste_d_amis(): void
    {
        $prive = $this->membre(['privacy_profile' => 'friends', 'privacy_friends' => 'only_me']);
        $ami = $this->membre(); $inconnu = $this->membre();
        $this->amis($prive, $ami);
        $this->publier($prive, 'public');

        $this->actingAs($inconnu)->get("/{$prive->username}")->assertOk()->assertSee('Profil privé');
        $this->actingAs($inconnu)->get("/{$prive->username}/about")->assertForbidden();
        $this->actingAs($ami)->get("/{$prive->username}")->assertOk()->assertDontSee('Profil privé');
        // « Qui voit mes amis » = moi uniquement : même un ami ne voit pas la liste
        $this->actingAs($ami)->get("/{$prive->username}/friends")->assertOk()->assertDontSee($ami->first_name.' '.$ami->last_name.'</p>', false);
    }

    // ───────────────────────── Listes d'amis ─────────────────────────

    public function test_listes_d_amis_crud_et_membres(): void
    {
        $moi = $this->membre(); $ami = $this->membre(); $inconnu = $this->membre(); $autre = $this->membre();
        $this->amis($moi, $ami);

        $id = $this->actingAs($moi)->postJson('/friends/lists', ['name' => 'Famille'])->assertCreated()->json('id');
        $this->actingAs($moi)->postJson('/friends/lists', ['name' => 'Famille'])->assertStatus(422);   // doublon
        $this->actingAs($moi)->postJson("/friends/lists/{$id}/members", ['user_id' => $ami->id])->assertOk();
        $this->actingAs($moi)->postJson("/friends/lists/{$id}/members", ['user_id' => $inconnu->id])->assertStatus(422);   // pas un ami
        $this->actingAs($autre)->putJson("/friends/lists/{$id}", ['name' => 'Piratée'])->assertForbidden();
        $this->actingAs($moi)->deleteJson("/friends/lists/{$id}/members/{$ami->id}")->assertOk();
        $this->actingAs($moi)->deleteJson("/friends/lists/{$id}")->assertOk();
        $this->assertDatabaseMissing('friend_lists', ['id' => $id]);
        $this->actingAs($moi)->get('/friends/lists')->assertOk()->assertSee('Amis proches');
    }

    // ───────────────────────── Publications : édition, partage, hashtags ─────────────────────────

    public function test_modifier_une_publication_marque_edited_at_et_resynchronise_les_hashtags(): void
    {
        $a = $this->membre();
        $this->actingAs($a)->post('/posts', ['content' => 'Salut #laravel #php', 'privacy' => 'public'], ['Accept' => 'application/json'])->assertCreated();
        $post = Post::first();
        $this->assertSame(1, Hashtag::where('name', 'laravel')->value('posts_count'));

        $this->actingAs($a)->putJson("/posts/{$post->id}", ['content' => 'Salut #php #vue'])->assertOk();
        $this->assertNotNull($post->fresh()->edited_at);
        $this->assertSame(0, (int) Hashtag::where('name', 'laravel')->value('posts_count'));
        $this->assertSame(1, (int) Hashtag::where('name', 'php')->value('posts_count'));
        $this->assertSame(1, (int) Hashtag::where('name', 'vue')->value('posts_count'));

        $this->actingAs($a)->deleteJson("/posts/{$post->id}")->assertOk();
        $this->assertSame(0, (int) Hashtag::where('name', 'php')->value('posts_count'));
    }

    public function test_un_tiers_ne_peut_ni_modifier_ni_supprimer(): void
    {
        $a = $this->membre(); $b = $this->membre();
        $p = $this->publier($a);
        $this->actingAs($b)->putJson("/posts/{$p->id}", ['content' => 'x'])->assertForbidden();
        $this->actingAs($b)->deleteJson("/posts/{$p->id}")->assertForbidden();
    }

    public function test_un_moderateur_peut_supprimer(): void
    {
        $a = $this->membre(); $mod = User::factory()->create(); $mod->assignRole('moderator');
        $p = $this->publier($a);
        $this->actingAs($mod)->deleteJson("/posts/{$p->id}")->assertOk();
    }

    public function test_regles_de_partage(): void
    {
        $a = $this->membre(); $b = $this->membre(); $c = $this->membre();
        $this->amis($a, $b);
        $public = $this->publier($a, 'public'); $amis = $this->publier($a, 'friends');

        $this->actingAs($b)->postJson("/posts/{$amis->id}/share")->assertForbidden();          // pas public
        $this->actingAs($b)->postJson("/posts/{$public->id}/share", ['message' => 'À lire'])->assertCreated();
        $partage = Post::where('shared_post_id', $public->id)->first();
        $this->assertSame($b->id, $partage->user_id);
        $this->assertSame(1, $public->fresh()->shares_count);

        // Partager un partage → on partage l'original
        $this->actingAs($c)->postJson("/posts/{$partage->id}/share")->assertCreated();
        $this->assertSame(2, Post::where('shared_post_id', $public->id)->count());
    }

    public function test_la_carte_masque_un_original_devenu_invisible(): void
    {
        $a = $this->membre(); $b = $this->membre(); $c = $this->membre();
        $this->amis($a, $b); $this->amis($b, $c);
        $original = $this->publier($a, 'friends');
        $partage = $this->publier($b, 'public', ['shared_post_id' => $original->id, 'content' => 'regardez']);
        $this->actingAs($c)->get("/posts/{$partage->id}")->assertOk()->assertSee('n&#039;est plus disponible', false)->assertDontSee($original->content);
    }

    public function test_republier_une_video_montre_la_video_avec_son_auteur(): void
    {
        $a = $this->membre(); $b = $this->membre();
        $original = $this->publier($a, 'public', ['content' => 'Ma danse']);
        $original->media()->create(['type' => 'video', 'path' => 'posts/danse.mp4', 'original_name' => 'danse.mp4', 'mime_type' => 'video/mp4', 'size' => 10]);
        $this->actingAs($b)->postJson("/posts/{$original->id}/share", ['privacy' => 'public'])->assertCreated();
        $partage = Post::where('shared_post_id', $original->id)->firstOrFail();

        $this->actingAs($b)->get("/posts/{$partage->id}")->assertOk()
            ->assertSee('data-publication-partagee', false)->assertSee('<video', false)->assertSee('posts/danse.mp4', false)
            ->assertSee($a->full_name)->assertSee('Ma danse');

        // Dans une story aussi, la vidéo reste une vidéo
        $this->actingAs($b)->postJson('/stories', ['type' => 'text', 'shared_post_id' => $original->id])->assertCreated();
        $carte = \App\Models\Story::where('shared_post_id', $original->id)->firstOrFail()->shared;
        $this->assertStringContainsString('danse.mp4', $carte['video']);
        $this->assertNull($carte['image']);

        // Original redevenu privé : la vidéo disparaît aussi des écrans qui ne passent pas par le fil (favoris)
        $c = $this->membre();
        \App\Models\SavedPost::create(['user_id' => $c->id, 'post_id' => $partage->id]);
        $this->actingAs($c)->get(route('feed.saved'))->assertOk()->assertSee('posts/danse.mp4', false);
        $original->update(['privacy' => 'only_me']);
        $this->actingAs($c)->get(route('feed.saved'))->assertOk()->assertDontSee('posts/danse.mp4', false)->assertSee('data-publication-partagee', false);
    }

    // ───────────────────────── Commentaires ─────────────────────────

    public function test_commentaires_reponses_edition_suppression(): void
    {
        $auteur = $this->membre(); $lecteur = $this->membre(); $tiers = $this->membre();
        $post = $this->publier($auteur);

        $c = $this->actingAs($lecteur)->postJson("/posts/{$post->id}/comments", ['content' => 'Bravo'])->assertCreated()->json();
        $r = $this->actingAs($auteur)->postJson("/posts/{$post->id}/comments", ['content' => 'Merci', 'parent_id' => $c['id']])->assertCreated()->json();
        // Répondre à une réponse revient à répondre au commentaire racine (2 niveaux)
        $rr = $this->actingAs($lecteur)->postJson("/posts/{$post->id}/comments", ['content' => 'De rien', 'parent_id' => $r['id']])->assertCreated()->json();
        $this->assertSame($c['id'], $rr['parent_id']);
        $this->assertSame(2, Comment::find($c['id'])->replies_count);

        $this->actingAs($tiers)->putJson("/comments/{$c['id']}", ['content' => 'x'])->assertForbidden();
        $this->actingAs($lecteur)->putJson("/comments/{$c['id']}", ['content' => 'Bravo !!'])->assertOk()->assertJsonPath('edited', true);
        $this->actingAs($tiers)->deleteJson("/comments/{$c['id']}")->assertForbidden();

        // la liste ne contient que les commentaires racine
        $this->actingAs($tiers)->getJson("/posts/{$post->id}/comments")->assertOk()->assertJsonCount(1, 'data');
        $this->actingAs($tiers)->getJson("/comments/{$c['id']}/replies")->assertOk()->assertJsonCount(2);

        // le propriétaire de la publication peut supprimer, avec ses réponses
        $this->actingAs($auteur)->deleteJson("/comments/{$c['id']}")->assertOk();
        $this->assertSame(0, Comment::count());
    }

    public function test_commentaires_desactives_et_comptes_bloques(): void
    {
        $auteur = $this->membre(); $lecteur = $this->membre(); $bloque = $this->membre();
        $ferme = $this->publier($auteur, 'public', ['comments_disabled' => true]);
        $this->actingAs($lecteur)->postJson("/posts/{$ferme->id}/comments", ['content' => 'x'])->assertForbidden();

        $ouvert = $this->publier($auteur);
        UserBlock::create(['blocker_id' => $auteur->id, 'blocked_id' => $bloque->id]);
        $this->actingAs($bloque)->postJson("/posts/{$ouvert->id}/comments", ['content' => 'x'])->assertForbidden();
    }

    public function test_reactions_desactivees(): void
    {
        $auteur = $this->membre(); $lecteur = $this->membre();
        $p = $this->publier($auteur, 'public', ['reactions_disabled' => true]);
        $this->actingAs($lecteur)->postJson("/posts/{$p->id}/react", ['type' => 'like'])->assertForbidden();
    }

    public function test_epingler_un_commentaire_reserve_a_l_auteur_du_post(): void
    {
        $auteur = $this->membre(); $lecteur = $this->membre();
        $p = $this->publier($auteur);
        $c = $this->actingAs($lecteur)->postJson("/posts/{$p->id}/comments", ['content' => 'Top'])->json();
        $this->actingAs($lecteur)->postJson("/comments/{$c['id']}/pin")->assertForbidden();
        $this->actingAs($auteur)->postJson("/comments/{$c['id']}/pin")->assertOk();
        $this->assertTrue(Comment::find($c['id'])->is_pinned);
    }

    public function test_les_commentaires_d_un_compte_restreint_ne_sont_visibles_que_de_lui_et_du_proprietaire(): void
    {
        $auteur = $this->membre(); $restreint = $this->membre(); $tiers = $this->membre();
        $p = $this->publier($auteur);
        $this->actingAs($auteur)->post("/users/{$restreint->id}/restrict")->assertSuccessful();
        $this->actingAs($restreint)->postJson("/posts/{$p->id}/comments", ['content' => 'Hé'])->assertCreated();
        $this->actingAs($tiers)->getJson("/posts/{$p->id}/comments")->assertJsonCount(0, 'data');
        $this->actingAs($auteur)->getJson("/posts/{$p->id}/comments")->assertJsonCount(1, 'data');
        $this->actingAs($restreint)->getJson("/posts/{$p->id}/comments")->assertJsonCount(1, 'data');
    }

    // ───────────────────────── Mentions & notifications ─────────────────────────

    public function test_mention_notifie_la_personne_mentionnee_si_elle_peut_voir(): void
    {
        $auteur = $this->membre(); $cite = $this->membre(['username' => 'jean.dupont']); $nonAmi = $this->membre(['username' => 'inconnu.xyz']);
        $this->actingAs($auteur)->post('/posts', ['content' => 'Salut @jean.dupont et @inconnu.xyz', 'privacy' => 'friends'], ['Accept' => 'application/json'])->assertCreated();
        // privé aux amis : personne n'est ami → aucune notification de mention ; avec ami → oui
        $this->assertSame(0, $cite->notifications()->count());

        $this->amis($auteur, $cite);
        $this->actingAs($auteur)->post('/posts', ['content' => 'Re @jean.dupont', 'privacy' => 'friends'], ['Accept' => 'application/json'])->assertCreated();
        $this->assertSame(1, $cite->notifications()->count());
        $this->assertSame(0, $nonAmi->notifications()->count());
    }

    public function test_preferences_de_notification_respectees(): void
    {
        $auteur = $this->membre(['notification_preferences' => ['comments' => false]]); $lecteur = $this->membre();
        $p = $this->publier($auteur);
        $this->actingAs($lecteur)->postJson("/posts/{$p->id}/comments", ['content' => 'Bravo'])->assertCreated();
        $this->assertSame(0, $auteur->notifications()->count());

        $auteur->update(['notification_preferences' => ['comments' => true]]);
        $this->actingAs($lecteur)->postJson("/posts/{$p->id}/comments", ['content' => 'Encore'])->assertCreated();
        $this->assertSame(1, $auteur->notifications()->count());
    }

    public function test_enregistrer_les_preferences_filtre_les_cles_inconnues(): void
    {
        $u = $this->membre();
        $this->actingAs($u)->putJson('/settings/notifications', ['notifications' => ['comments' => false, 'pirate' => false]])->assertOk();
        $this->assertSame(['comments' => false], $u->fresh()->notification_preferences);
        $this->actingAs($u)->get('/settings/notifications')->assertOk()->assertSee('Préférences de notifications');
    }

    // ───────────────────────── Compte & paramètres ─────────────────────────

    public function test_changement_de_mot_de_passe(): void
    {
        $u = $this->membre(['password' => Hash::make('ancien-mdp-123')]);
        $this->actingAs($u)->putJson('/settings/password', ['current_password' => 'faux', 'password' => 'nouveau-mdp-123', 'password_confirmation' => 'nouveau-mdp-123'])->assertStatus(422);
        $this->actingAs($u)->putJson('/settings/password', ['current_password' => 'ancien-mdp-123', 'password' => 'ancien-mdp-123', 'password_confirmation' => 'ancien-mdp-123'])->assertStatus(422);
        $this->actingAs($u)->putJson('/settings/password', ['current_password' => 'ancien-mdp-123', 'password' => 'nouveau-mdp-123', 'password_confirmation' => 'nouveau-mdp-123'])->assertOk();
        $this->assertTrue(Hash::check('nouveau-mdp-123', $u->fresh()->password));
    }

    public function test_activer_la_2fa_exige_le_mot_de_passe(): void
    {
        $u = $this->membre(['password' => Hash::make('mdp-secret-123')]);
        $this->actingAs($u)->postJson('/settings/2fa/enable', ['password' => 'mauvais'])->assertStatus(422);
        $this->assertNull($u->fresh()->two_factor_secret);
        $this->actingAs($u)->postJson('/settings/2fa/enable', ['password' => 'mdp-secret-123'])->assertOk()->assertJsonStructure(['qr_url', 'secret']);
    }

    public function test_changement_d_email_exige_le_mot_de_passe_et_retire_la_verification(): void
    {
        \Illuminate\Support\Facades\Notification::fake();
        $u = $this->membre(['password' => Hash::make('mdp-secret-123'), 'email_verified_at' => now()]);
        $this->actingAs($u)->putJson('/settings/email', ['email' => 'nouveau@example.com', 'password' => 'faux'])->assertStatus(422);
        $this->actingAs($u)->putJson('/settings/email', ['email' => 'nouveau@example.com', 'password' => 'mdp-secret-123'])->assertOk()->assertJsonPath('changed', true);
        $this->assertNull($u->fresh()->email_verified_at);
        $this->assertSame('nouveau@example.com', $u->fresh()->email);
    }

    public function test_un_administrateur_ne_peut_pas_supprimer_son_compte(): void
    {
        $admin = User::factory()->create(['password' => Hash::make('mdp-secret-123')]); $admin->assignRole('admin');
        $this->actingAs($admin)->deleteJson('/settings/account', ['password' => 'mdp-secret-123', 'confirm' => 'SUPPRIMER'])->assertForbidden();
        $this->assertNotSoftDeleted($admin);

        $u = $this->membre(['password' => Hash::make('mdp-secret-123')]);
        $this->actingAs($u)->deleteJson('/settings/account', ['password' => 'mdp-secret-123', 'confirm' => 'SUPPRIMER'])->assertOk();
        $this->assertSoftDeleted($u);
    }

    public function test_desactivation_puis_reconnexion_reactive_le_compte(): void
    {
        $u = $this->membre(['password' => Hash::make('mdp-secret-123'), 'email' => 'x@example.com']);
        $this->actingAs($u)->postJson('/settings/deactivate', ['password' => 'mdp-secret-123'])->assertOk();
        $this->assertFalse($u->fresh()->is_active);
        $this->post('/login', ['login' => 'x@example.com', 'password' => 'mdp-secret-123']);
        $this->assertTrue($u->fresh()->is_active);
    }

    public function test_export_des_donnees_personnelles(): void
    {
        $u = $this->membre();
        $p = $this->publier($u, 'public', ['content' => 'Mon contenu exporté']);
        $this->actingAs($u)->postJson("/posts/{$p->id}/comments", ['content' => 'Mon commentaire']);
        $r = $this->actingAs($u)->post('/settings/export')->assertOk();
        $json = json_decode($r->streamedContent(), true);
        $this->assertSame($u->email, $json['profile']['email']);
        $this->assertSame('Mon contenu exporté', $json['posts'][0]['content']);
        $this->assertSame('Mon commentaire', $json['comments'][0]['content']);
    }

    public function test_la_page_parametres_s_affiche_avec_tous_les_panneaux(): void
    {
        $u = $this->membre();
        $this->actingAs($u)->get('/settings')->assertOk()
            ->assertSee('Qui peut m\'envoyer une demande d\'ami')->assertSee('Sessions actives')->assertSee('Mes données')
            ->assertSee('Blocages & masquages')->assertSee('Accusés de lecture')->assertSee('Réactions sur vos publications');
    }

    // ───────────────────────── Signalements ─────────────────────────

    public function test_signalement_valide_l_existence_et_refuse_son_propre_contenu(): void
    {
        $a = $this->membre(); $b = $this->membre();
        $p = $this->publier($a);
        $payload = fn ($id, $type = Post::class) => ['reportable_type' => $type, 'reportable_id' => $id, 'reason' => 'spam'];
        $this->actingAs($b)->postJson('/reports', $payload(999999))->assertNotFound();
        $this->actingAs($a)->postJson('/reports', $payload($p->id))->assertStatus(422);
        $this->actingAs($b)->postJson('/reports', $payload($p->id))->assertCreated();
        $this->actingAs($b)->postJson('/reports', $payload($p->id))->assertStatus(409);   // déjà signalé aujourd'hui
        $this->assertSame(1, Report::count());
    }

    // ───────────────────────── Texte riche ─────────────────────────

    public function test_le_texte_riche_echappe_le_html_et_lie_hashtags_et_mentions(): void
    {
        $html = RichText::html("<script>alert(1)</script> #Salut @jean.dupont https://exemple.com/a?b=1&c=2\nligne2");
        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringContainsString('/hashtag/salut', $html);
        $this->assertStringContainsString('href="'.url('/jean.dupont').'"', $html);
        $this->assertStringContainsString('rel="nofollow noopener noreferrer ugc"', $html);
        $this->assertStringContainsString('<br>', $html);
        // un « # » dans une URL n'est pas un hashtag
        $this->assertStringNotContainsString('/hashtag/ancre', RichText::html('https://exemple.com/page#ancre'));
    }

    // ───────────────────────── Recherche ─────────────────────────

    public function test_la_recherche_respecte_blocages_et_confidentialite_email_telephone(): void
    {
        $moi = $this->membre(); $bloque = $this->membre(['first_name' => 'Zéphyrin']);
        UserBlock::create(['blocker_id' => $moi->id, 'blocked_id' => $bloque->id]);
        $this->actingAs($moi)->get('/search?q=Zéphyrin&type=people')->assertOk()->assertDontSee('/'.$bloque->username.'"', false);
        $this->actingAs($this->membre())->get('/search?q=Zéphyrin&type=people')->assertOk()->assertSee('/'.$bloque->username.'"', false);

        $visible = $this->membre(['first_name' => 'Visible', 'email' => 'visible@exemple.org', 'privacy_search_email' => 'everyone', 'phone' => '+22507000001', 'privacy_search_phone' => 'everyone']);
        $cache   = $this->membre(['first_name' => 'Cachée', 'email' => 'cachee@exemple.org', 'privacy_search_email' => 'only_me', 'phone' => '+22507000002', 'privacy_search_phone' => 'only_me']);
        $amiSeul = $this->membre(['first_name' => 'Amisseulement', 'email' => 'amis@exemple.org', 'privacy_search_email' => 'friends']);
        $this->amis($moi, $amiSeul);

        $this->actingAs($moi)->get('/search?q=visible@exemple.org&type=people')->assertSee('Visible');
        $this->actingAs($moi)->get('/search?q=cachee@exemple.org&type=people')->assertDontSee('Cachée');
        $this->actingAs($moi)->get('/search?q=amis@exemple.org&type=people')->assertSee('Amisseulement');
        $this->actingAs($this->membre())->get('/search?q=amis@exemple.org&type=people')->assertDontSee('Amisseulement');
        $this->actingAs($moi)->get('/search?q='.urlencode('+225 07 00 00 01').'&type=people')->assertSee('Visible');
        $this->actingAs($moi)->get('/search?q='.urlencode('+22507000002').'&type=people')->assertDontSee('Cachée');
        // un morceau d'e-mail ne révèle rien
        $this->actingAs($moi)->get('/search?q=cachee@exemple&type=people')->assertDontSee('Cachée');
    }

    public function test_la_recherche_de_publications_respecte_la_visibilite(): void
    {
        $moi = $this->membre(); $autre = $this->membre();
        $this->publier($autre, 'only_me', ['content' => 'secret-introuvable']);
        $this->publier($autre, 'public', ['content' => 'public-trouvable']);
        $r = $this->actingAs($moi)->get('/search?q=trouvable&type=posts')->assertOk();
        $r->assertSee('public-trouvable')->assertDontSee('secret-introuvable');
    }
}
