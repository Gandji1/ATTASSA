<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Attribution des rôles depuis Administration → Utilisateurs, avec garde-fous. */
class AdminRolesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
    }

    private function compte(string $role): User
    {
        $u = User::factory()->create();
        $u->assignRole($role);
        return $u;
    }

    public function test_un_administrateur_nomme_et_retire_un_moderateur_avec_audit(): void
    {
        $admin = $this->compte('admin'); $membre = $this->compte('user');
        $this->actingAs($admin)->postJson("/admin/users/{$membre->id}/role", ['role' => 'moderator'])->assertOk()->assertJson(['changed' => true]);
        $this->assertTrue($membre->fresh()->hasRole('moderator'));
        $this->assertFalse($membre->fresh()->hasRole('user'));
        $this->assertDatabaseHas('activity_logs', ['action' => 'admin_role_change', 'loggable_id' => $membre->id]);

        $this->actingAs($admin)->postJson("/admin/users/{$membre->id}/role", ['role' => 'moderator'])->assertOk()->assertJson(['changed' => false]);
        $this->actingAs($admin)->postJson("/admin/users/{$membre->id}/role", ['role' => 'user'])->assertOk();
        $this->assertTrue($membre->fresh()->hasRole('user'));
        $this->assertFalse($membre->fresh()->can('access-admin'));
    }

    public function test_seul_un_super_admin_nomme_un_administrateur(): void
    {
        $admin = $this->compte('admin'); $super = $this->compte('super-admin'); $membre = $this->compte('user');
        $this->actingAs($admin)->postJson("/admin/users/{$membre->id}/role", ['role' => 'admin'])->assertForbidden();
        $this->assertTrue($membre->fresh()->hasRole('user'));
        $this->actingAs($super)->postJson("/admin/users/{$membre->id}/role", ['role' => 'admin'])->assertOk();
        $this->assertTrue($membre->fresh()->hasRole('admin'));
        // un administrateur ne peut pas rétrograder un autre administrateur
        $autre = $this->compte('admin');
        $this->actingAs($admin)->postJson("/admin/users/{$autre->id}/role", ['role' => 'user'])->assertForbidden();
        $this->actingAs($super)->postJson("/admin/users/{$autre->id}/role", ['role' => 'user'])->assertOk();
    }

    public function test_garde_fous_soi_meme_super_admin_et_role_inconnu(): void
    {
        $admin = $this->compte('admin'); $super = $this->compte('super-admin'); $mod = $this->compte('moderator'); $membre = $this->compte('user');
        $this->actingAs($admin)->postJson("/admin/users/{$admin->id}/role", ['role' => 'user'])->assertForbidden();           // pas soi-même
        $this->actingAs($super)->postJson("/admin/users/{$super->id}/role", ['role' => 'user'])->assertForbidden();
        $this->actingAs($admin)->postJson("/admin/users/{$super->id}/role", ['role' => 'user'])->assertForbidden();            // jamais un super-admin
        $this->actingAs($super)->postJson("/admin/users/{$membre->id}/role", ['role' => 'super-admin'])->assertStatus(422);    // super-admin non attribuable ici
        $this->actingAs($super)->postJson("/admin/users/{$membre->id}/role", ['role' => 'n-importe-quoi'])->assertStatus(422);
        $this->assertTrue($super->fresh()->hasRole('super-admin'));
        // un modérateur ou un membre n'ont pas accès
        $this->actingAs($mod)->postJson("/admin/users/{$membre->id}/role", ['role' => 'moderator'])->assertForbidden();
        $this->actingAs($membre)->postJson("/admin/users/{$mod->id}/role", ['role' => 'user'])->assertForbidden();
    }

    public function test_liste_filtre_par_role_et_menu_de_role_selon_l_acteur(): void
    {
        $admin = $this->compte('admin'); $super = $this->compte('super-admin'); $mod = $this->compte('moderator'); $membre = $this->compte('user');
        $this->actingAs($admin)->get('/admin/users?role=moderator')->assertOk()->assertSee($mod->username)->assertDontSee($membre->username);
        $html = $this->actingAs($admin)->get('/admin/users')->getContent();
        $this->assertStringContainsString('Rôle de '.$mod->full_name, $html);
        $this->assertStringNotContainsString('Rôle de '.$super->full_name, $html);          // pas de menu sur un super-admin
        $this->assertStringNotContainsString('Rôle de '.$admin->full_name, $html);          // ni sur soi-même
        $this->assertStringNotContainsString('value="admin"', explode('Rôle de '.$mod->full_name, $html)[1] ?? '');   // un admin ne propose pas « Administrateur »
        $this->assertStringContainsString('Administrateur</option>', $this->actingAs($super)->get('/admin/users')->getContent());
    }

    public function test_journal_d_audit_lisible_recherche_et_export(): void
    {
        $super = $this->compte('super-admin'); $membre = $this->compte('user');
        $this->actingAs($super)->postJson("/admin/users/{$membre->id}/role", ['role' => 'moderator'])->assertOk();
        $this->actingAs($super)->putJson('/admin/settings', ['config' => ['star_price' => 40]])->assertOk();

        $page = $this->actingAs($super)->get('/admin/audit')->assertOk();
        $page->assertSee('Rôle modifié')->assertSee('Rôle : Membre → Modérateur')->assertSee('Paramètres modifiés')->assertSee('Prix d\'une étoile')->assertSee('→ 40', false);
        $this->actingAs($super)->get('/admin/audit?q='.urlencode($super->first_name))->assertOk()->assertSee('Rôle : Membre → Modérateur');
        $this->actingAs($super)->get('/admin/audit?q=personne-inconnue-xyz')->assertOk()->assertDontSee('Rôle : Membre → Modérateur');

        $csv = $this->actingAs($super)->get('/admin/audit?export=csv');
        $csv->assertOk();
        $this->assertStringContainsString('text/csv', $csv->headers->get('Content-Type'));
        $contenu = $csv->streamedContent();
        $this->assertStringContainsString('Rôle : Membre → Modérateur', $contenu);
        $this->assertStringContainsString('role_change', $contenu);
        $this->assertDatabaseHas('activity_logs', ['action' => 'admin_audit_export']);
        $this->actingAs($this->compte('moderator'))->get('/admin/audit?export=csv')->assertForbidden();
    }

    public function test_moderation_propose_le_lien_vers_le_contenu_signale(): void
    {
        $mod = $this->compte('moderator'); $auteur = $this->compte('user'); $lanceur = $this->compte('user');
        $post = \App\Models\Post::create(['user_id' => $auteur->id, 'content' => 'Contenu douteux', 'type' => 'text', 'privacy' => 'public', 'published_at' => now()]);
        \App\Models\Report::create(['reporter_id' => $lanceur->id, 'reportable_type' => \App\Models\Post::class, 'reportable_id' => $post->id, 'reason' => 'spam', 'status' => 'pending']);
        $this->actingAs($mod)->get('/admin/moderation')->assertOk()->assertSee('Voir le contenu dans le site')->assertSee(route('posts.show', $post), false);
    }

    public function test_la_fiche_et_le_numero_des_membres_sont_reserves_aux_administrateurs(): void
    {
        $admin = $this->compte('admin'); $modo = $this->compte('moderator'); $membre = $this->compte('user');
        $membre->update(['phone' => '+2290197441542', 'country' => 'BJ', 'current_city' => 'Parakou']);

        $this->actingAs($admin)->get('/admin/users')->assertOk()->assertSee('+2290197441542')->assertSee('Bénin')->assertSee('Borgou');
        $this->actingAs($admin)->get('/admin/users?q=01+97+44&country=BJ')->assertOk()->assertSee('+2290197441542');
        $this->actingAs($admin)->get("/admin/users/{$membre->id}")->assertOk()->assertSee('+2290197441542')->assertSee('Borgou')->assertDontSee($membre->password);

        $this->actingAs($modo)->get('/admin/users')->assertOk()->assertDontSee('+2290197441542');
        $this->actingAs($modo)->get("/admin/users/{$membre->id}")->assertForbidden();
        $this->actingAs($membre)->get("/admin/users/{$membre->id}")->assertForbidden();
    }

    public function test_la_liste_se_telecharge_et_un_message_part_a_tous_les_membres_avec_leur_nom(): void
    {
        $super = $this->compte('super-admin'); $mod = $this->compte('moderator');
        $awa = User::factory()->create(['first_name' => 'Awa', 'last_name' => 'Koné', 'phone' => '+2250707123456', 'country' => 'CI']);
        $kofi = User::factory()->create(['first_name' => 'Kofi', 'last_name' => 'Mensah', 'phone' => '+22997000000', 'country' => 'BJ', 'language' => 'fr']);
        $banni = User::factory()->create(['is_banned' => true, 'country' => 'CI']);

        $this->actingAs($mod)->get('/admin/users-export/xlsx')->assertForbidden();
        $this->actingAs($mod)->get('/admin/messages')->assertForbidden();
        $this->actingAs($mod)->post('/admin/messages', ['content' => 'x'])->assertForbidden();

        $xlsx = $this->actingAs($super)->get('/admin/users-export/xlsx?country=CI')->assertOk();
        $zip = new \ZipArchive();
        $this->assertTrue($zip->open($xlsx->baseResponse->getFile()->getPathname()) === true);
        $feuille = $zip->getFromName('xl/worksheets/sheet1.xml');
        $this->assertStringContainsString('+2250707123456', $feuille);
        $this->assertStringNotContainsString('+22997000000', $feuille);
        $this->assertNotFalse(simplexml_load_string($feuille));
        $pdf = $this->actingAs($super)->get('/admin/users-export/pdf')->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $contenu = file_get_contents($pdf->baseResponse->getFile()->getPathname());
        $this->assertStringStartsWith('%PDF-1.4', $contenu);
        $this->assertStringContainsString('+22997000000', $contenu);
        $this->assertDatabaseHas('activity_logs', ['action' => 'admin_members_export']);

        $this->actingAs($super)->get('/admin/messages')->assertOk()->assertSee('name="content"', false);
        $this->actingAs($super)->post('/admin/messages', ['content' => 'Nouveauté ce soir', 'country' => 'CI', 'greet' => '1'])->assertRedirect('/admin/messages');
        $recus = \App\Models\Message::where('sender_id', $super->id)->get();
        $this->assertSame(["Bonjour Awa,\n\nNouveauté ce soir"], $recus->pluck('content')->all());   // pays choisi, compte banni exclu

        $this->actingAs($super)->post('/admin/messages', ['content' => '{prenom} {nom}, merci !', 'greet' => '1']);
        $this->assertDatabaseHas('messages', ['content' => 'Kofi Mensah, merci !']);
        $this->assertDatabaseHas('messages', ['content' => 'Awa Koné, merci !']);
        $this->assertSame(0, \App\Models\Message::whereHas('conversation.participants', fn ($q) => $q->where('users.id', $banni->id))->count());
        $diffusion = \App\Models\Diffusion::latest('id')->first();
        $this->assertNotNull($diffusion->finished_at);
        $this->assertSame(3, $diffusion->sent);   // Awa, Kofi, le modérateur

        // La même demande renvoyée aussitôt ne repart pas
        $this->actingAs($super)->post('/admin/messages', ['content' => '{prenom} {nom}, merci !', 'greet' => '1']);
        $this->assertSame(1, \App\Models\Message::where('content', 'Kofi Mensah, merci !')->count());
    }

    public function test_le_systeme_met_a_l_honneur_le_meilleur_membre_le_mercredi_pendant_six_heures(): void
    {
        $this->travelTo(now()->next('Wednesday')->setTime(18, 0));
        $admin = $this->compte('admin');
        $star = User::factory()->create(['first_name' => 'Sika']);
        $autre = User::factory()->create(['first_name' => 'Yao']);
        $veille = now()->subDay();
        $publier = function (User $u, int $vues, int $secondes, string $privacy = 'public') use ($veille) {
            $post = \App\Models\Post::create(['user_id' => $u->id, 'postable_type' => User::class, 'postable_id' => $u->id, 'type' => 'video', 'content' => 'v', 'privacy' => $privacy]);
            foreach (User::factory()->count($vues)->create() as $spectateur) {
                \Illuminate\Support\Facades\DB::table('content_views')->insert(['viewable_type' => 'post', 'viewable_id' => $post->id, 'user_id' => $spectateur->id, 'view_date' => $veille->toDateString(), 'created_at' => $veille]);
            }
            \App\Models\MediaWatchStat::create(['post_id' => $post->id, 'owner_id' => $u->id, 'day' => $veille->toDateString(), 'kind' => 'video', 'seconds' => $secondes, 'member_seconds' => $secondes, 'plays' => 1]);
        };
        $publier($star, 3, 600);
        $publier($autre, 2, 120);
        $publier($autre, 4, 9000, 'friends');   // non publique : ne compte pas
        $publier($admin, 5, 9000);              // l'équipe ne concourt pas

        $this->artisan('membres:meilleur')->assertSuccessful();
        $this->artisan('membres:meilleur')->assertSuccessful();
        $d = \App\Models\Distinction::sole();
        $this->assertSame([$star->id, 3, 600], [$d->user_id, $d->views, $d->seconds]);
        $this->assertSame(1, $star->notifications()->count());

        $this->actingAs($autre)->get('/')->assertOk()->assertSee('data-meilleur-membre', false)->assertSee('Sika');
        \Illuminate\Support\Facades\Auth::logout();
        $this->get('/')->assertOk()->assertSee('data-meilleur-membre', false);
        // Six heures plus tard, il disparaît, et rien n'est republié avant le mercredi suivant
        $this->travel(6)->hours();
        $this->actingAs($autre)->get('/')->assertOk()->assertDontSee('data-meilleur-membre', false);
        $this->travel(2)->days();
        $this->artisan('membres:meilleur')->assertSuccessful();
        $this->assertSame(1, \App\Models\Distinction::count());
    }
}
