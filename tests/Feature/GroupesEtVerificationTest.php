<?php

namespace Tests\Feature;

use App\Models\Group;
use App\Models\GroupAnnouncement;
use App\Models\GroupBan;
use App\Models\Post;
use App\Models\User;
use App\Models\VerificationRequest;
use App\Notifications\GroupBanned;
use App\Notifications\VerificationDecided;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Exclusion de groupe, annonces épinglées, demande de badge vérifié. */
class GroupesEtVerificationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
    }

    private function groupe(string $privacy = 'public'): array
    {
        $owner = User::factory()->create();
        $this->actingAs($owner);
        $r = $this->postJson('/groups', ['name' => 'Les Dev', 'privacy' => $privacy])->assertCreated();
        $g = Group::findOrFail($r->json('group_id'));
        $g->update(['approval' => 'auto']);
        return [$g->fresh(), $owner];
    }

    private function rejoint(Group $g, User $u, string $role = 'member'): User
    {
        $this->actingAs($u)->postJson("/groups/{$g->slug}/join")->assertOk();
        if ($role !== 'member') $g->members()->where('user_id', $u->id)->update(['role' => $role]);
        return $u;
    }

    // ───── Exclusions ─────

    public function test_exclusion_definitive_retire_le_membre_et_l_empeche_de_revenir(): void
    {
        Notification::fake();
        [$g, $owner] = $this->groupe();
        $m = $this->rejoint($g, User::factory()->create());
        $this->assertSame(2, $g->fresh()->members_count);

        $this->actingAs($owner)->postJson("/groups/{$g->slug}/users/{$m->id}/ban", ['reason' => 'Spam'])->assertOk();

        $this->assertSame(1, $g->fresh()->members_count);
        $this->assertFalse($g->isMember($m->id));
        Notification::assertSentTo($m, GroupBanned::class);
        $this->actingAs($m)->postJson("/groups/{$g->slug}/join")->assertForbidden();
        $this->actingAs($m)->get("/groups/{$g->slug}")->assertOk()->assertSee('Exclu');
    }

    public function test_exclusion_temporaire_expire(): void
    {
        [$g, $owner] = $this->groupe();
        $m = $this->rejoint($g, User::factory()->create());
        $this->actingAs($owner)->postJson("/groups/{$g->slug}/users/{$m->id}/ban", ['duration_days' => 3])->assertOk();

        $this->actingAs($m)->postJson("/groups/{$g->slug}/join")->assertForbidden();
        GroupBan::where('user_id', $m->id)->update(['banned_until' => now()->subMinute()]);   // la sanction est échue
        $this->actingAs($m)->postJson("/groups/{$g->slug}/join")->assertOk();
    }

    public function test_hierarchie_des_exclusions(): void
    {
        [$g, $owner] = $this->groupe();
        $admin = $this->rejoint($g, User::factory()->create(), 'admin');
        $mod   = $this->rejoint($g, User::factory()->create(), 'moderator');
        $mod2  = $this->rejoint($g, User::factory()->create(), 'moderator');
        $membre = $this->rejoint($g, User::factory()->create());

        $ban = fn (User $by, User $target) => $this->actingAs($by)->postJson("/groups/{$g->slug}/users/{$target->id}/ban");

        $ban($mod, $mod2)->assertForbidden();        // modérateur → modérateur
        $ban($mod, $admin)->assertForbidden();       // modérateur → admin
        $ban($admin, $owner)->assertForbidden();     // personne n'exclut le créateur
        $ban($owner, $owner)->assertStatus(422);     // pas soi-même
        $ban($admin, $mod)->assertOk();              // admin → modérateur
        $ban($membre, $mod2)->assertForbidden();     // simple membre
        $ban(User::factory()->create(), $membre)->assertForbidden();   // étranger
        $this->assertTrue($g->fresh()->isMember($owner->id));
    }

    public function test_reintegration_et_liste_des_exclus(): void
    {
        [$g, $owner] = $this->groupe();
        $m = $this->rejoint($g, User::factory()->create());
        $this->actingAs($owner)->postJson("/groups/{$g->slug}/users/{$m->id}/ban", ['reason' => 'Insultes']);

        $this->actingAs($owner)->get("/groups/{$g->slug}/members")->assertOk()->assertSee('Membres exclus')->assertSee('Insultes');
        $this->actingAs($m)->deleteJson("/groups/{$g->slug}/users/{$m->id}/ban")->assertForbidden();
        $this->actingAs($owner)->deleteJson("/groups/{$g->slug}/users/{$m->id}/ban")->assertOk();
        $this->actingAs($m)->postJson("/groups/{$g->slug}/join")->assertOk();
    }

    public function test_un_exclu_ne_peut_plus_publier_dans_le_groupe(): void
    {
        [$g, $owner] = $this->groupe();
        $m = $this->rejoint($g, User::factory()->create());
        $this->actingAs($m)->postJson('/posts', ['content' => 'Bonjour', 'postable_type' => 'group', 'postable_id' => $g->id])->assertCreated();
        $this->actingAs($owner)->postJson("/groups/{$g->slug}/users/{$m->id}/ban");
        $this->actingAs($m)->postJson('/posts', ['content' => 'Encore', 'postable_type' => 'group', 'postable_id' => $g->id])->assertStatus(422);
        $this->assertSame(1, $g->posts()->count());
    }

    public function test_publier_dans_un_groupe_exige_d_etre_membre_et_classe_inconnue_refusee(): void
    {
        [$g] = $this->groupe();
        $intrus = User::factory()->create();
        $this->actingAs($intrus)->postJson('/posts', ['content' => 'x', 'postable_type' => 'group', 'postable_id' => $g->id])->assertStatus(422);
        $this->actingAs($intrus)->postJson('/posts', ['content' => 'x', 'postable_type' => 'App\\Models\\User', 'postable_id' => 1])->assertStatus(422);
        $this->actingAs($intrus)->postJson('/posts', ['content' => 'ok'])->assertCreated();
    }

    public function test_demande_en_attente_acceptee_ou_refusee(): void
    {
        [$g, $owner] = $this->groupe('private');
        $g->update(['approval' => 'manual']);
        $a = User::factory()->create(); $b = User::factory()->create();
        $this->actingAs($a)->postJson("/groups/{$g->slug}/join")->assertJsonPath('status', 'pending');
        $this->actingAs($b)->postJson("/groups/{$g->slug}/join")->assertJsonPath('status', 'pending');
        $ma = $g->members()->where('user_id', $a->id)->first(); $mb = $g->members()->where('user_id', $b->id)->first();

        $this->actingAs($a)->postJson("/groups/{$g->slug}/members/{$mb->id}/approve")->assertForbidden();
        $this->actingAs($owner)->postJson("/groups/{$g->slug}/members/{$ma->id}/approve")->assertOk();
        $this->actingAs($owner)->postJson("/groups/{$g->slug}/members/{$mb->id}/reject")->assertOk();

        $this->assertTrue($g->isMember($a->id));
        $this->assertFalse($g->members()->where('user_id', $b->id)->exists());
        $this->assertSame(2, $g->fresh()->members_count);
    }

    public function test_quitter_un_groupe_ne_fausse_pas_le_compteur(): void
    {
        [$g, $owner] = $this->groupe('private');
        $g->update(['approval' => 'manual']);
        $attente = User::factory()->create();
        $this->actingAs($attente)->postJson("/groups/{$g->slug}/join");   // en attente, non compté
        $this->actingAs($attente)->postJson("/groups/{$g->slug}/leave")->assertOk();
        $this->assertSame(1, $g->fresh()->members_count);
    }

    // ───── Annonces ─────

    public function test_annonces_epinglees_par_le_staff_seulement_et_limitees(): void
    {
        Notification::fake();
        [$g, $owner] = $this->groupe();
        $m = $this->rejoint($g, User::factory()->create());
        $mod = $this->rejoint($g, User::factory()->create(), 'moderator');
        $post = fn () => Post::factory()->create(['user_id' => $owner->id, 'postable_type' => Group::class, 'postable_id' => $g->id, 'privacy' => 'public']);
        $p1 = $post();

        $this->actingAs($m)->postJson("/groups/{$g->slug}/announcements/{$p1->id}")->assertForbidden();
        $this->actingAs($mod)->postJson("/groups/{$g->slug}/announcements/{$p1->id}")->assertCreated();
        $this->actingAs($mod)->postJson("/groups/{$g->slug}/announcements/{$p1->id}")->assertOk();   // idempotent
        $this->assertSame(1, GroupAnnouncement::count());

        $ailleurs = Post::factory()->create(['user_id' => $owner->id, 'privacy' => 'public']);
        $this->actingAs($owner)->postJson("/groups/{$g->slug}/announcements/{$ailleurs->id}")->assertNotFound();

        foreach (range(1, 4) as $i) $this->actingAs($owner)->postJson("/groups/{$g->slug}/announcements/{$post()->id}")->assertCreated();
        $this->actingAs($owner)->postJson("/groups/{$g->slug}/announcements/{$post()->id}")->assertStatus(422);   // 6e refusée

        $this->actingAs($m)->get("/groups/{$g->slug}")->assertOk()->assertSee('Annonce');
        $this->actingAs($owner)->deleteJson("/groups/{$g->slug}/announcements/{$p1->id}")->assertOk();
        $this->assertSame(4, GroupAnnouncement::count());
    }

    public function test_les_publications_d_un_groupe_prive_sont_cachees_aux_non_membres(): void
    {
        [$g, $owner] = $this->groupe('private');
        $p = Post::factory()->create(['user_id' => $owner->id, 'postable_type' => Group::class, 'postable_id' => $g->id, 'privacy' => 'friends', 'content' => 'Secret du groupe']);
        $etranger = User::factory()->create();

        $this->actingAs($etranger)->get("/posts/{$p->id}")->assertForbidden();
        $this->actingAs($etranger)->get("/groups/{$g->slug}")->assertOk()->assertDontSee('Secret du groupe');
        $this->actingAs($owner)->get("/posts/{$p->id}")->assertOk();
    }

    public function test_pages_groupes(): void
    {
        [$g, $owner] = $this->groupe();
        $this->actingAs($owner)->get('/groups')->assertOk()->assertSee('Les Dev');
        $this->actingAs($owner)->get("/groups/{$g->slug}")->assertOk();
        $this->actingAs($owner)->get("/groups/{$g->slug}/members")->assertOk();
    }

    // ───── Vérification ─────

    private function demande(User $u, array $over = [])
    {
        return $this->actingAs($u)->postJson('/verification', array_merge([
            'category' => 'creator', 'reason' => 'Créateur suivi par des milliers de personnes, articles de presse disponibles.',
            'id_document' => UploadedFile::fake()->create('cni.pdf', 200, 'application/pdf'),
        ], $over));
    }

    public function test_demande_de_verification_documents_sur_disque_prive(): void
    {
        Storage::fake('local');
        config(['filesystems.private' => 'local']);
        $u = User::factory()->create();

        $this->demande($u, ['proof' => [UploadedFile::fake()->image('p.jpg')]])->assertCreated();
        $v = VerificationRequest::firstOrFail();
        $this->assertSame('pending', $v->status);
        Storage::disk('local')->assertExists($v->documents['id']);
        Storage::disk('local')->assertExists($v->documents['proof'][0]);
        $this->assertStringContainsString("verification/{$u->id}", $v->documents['id']);

        $this->demande($u)->assertStatus(422);   // une seule demande à la fois
        $this->actingAs($u)->get('/verification')->assertOk()->assertSee('examen');
    }

    public function test_validation_du_formulaire_de_verification(): void
    {
        Storage::fake('local'); config(['filesystems.private' => 'local']);
        $u = User::factory()->create();
        $this->demande($u, ['reason' => 'court'])->assertStatus(422);
        $this->demande($u, ['id_document' => UploadedFile::fake()->create('virus.exe', 10)])->assertStatus(422);
        $this->demande($u, ['category' => 'inconnue'])->assertStatus(422);
        $this->assertSame(0, VerificationRequest::count());

        $u->update(['is_verified' => true]);
        $this->demande($u)->assertStatus(422);
    }

    public function test_l_admin_accorde_le_badge_et_les_pieces_sont_effacees(): void
    {
        Storage::fake('local'); config(['filesystems.private' => 'local']);
        Notification::fake();
        $u = User::factory()->create();
        $this->demande($u)->assertCreated();
        $v = VerificationRequest::firstOrFail();
        $chemin = $v->documents['id'];

        $admin = User::factory()->create(); $admin->assignRole('admin');
        $this->actingAs($admin)->get("/admin/verification/{$v->id}/document/id")->assertOk();
        $this->actingAs($admin)->postJson("/admin/verification/{$v->id}/approve")->assertOk();
        $this->actingAs($admin)->postJson("/admin/verification/{$v->id}/approve")->assertStatus(409);

        $this->assertTrue($u->fresh()->is_verified);
        $this->assertNull($v->fresh()->documents);
        Storage::disk('local')->assertMissing($chemin);
        Notification::assertSentTo($u, VerificationDecided::class);
        $this->actingAs($admin)->get("/admin/verification/{$v->id}/document/id")->assertNotFound();
    }

    public function test_refus_motive_delai_avant_nouvelle_demande(): void
    {
        Storage::fake('local'); config(['filesystems.private' => 'local']);
        $u = User::factory()->create();
        $this->demande($u)->assertCreated();
        $v = VerificationRequest::firstOrFail();
        $admin = User::factory()->create(); $admin->assignRole('super-admin');

        $this->actingAs($admin)->postJson("/admin/verification/{$v->id}/reject", [])->assertStatus(422);   // motif obligatoire
        $this->actingAs($admin)->postJson("/admin/verification/{$v->id}/reject", ['note' => 'Pièce illisible'])->assertOk();
        $this->assertFalse($u->fresh()->is_verified);

        $this->demande($u)->assertStatus(422);                       // trop tôt
        $v->update(['reviewed_at' => now()->subDays(31)]);
        $this->demande($u)->assertCreated();                         // délai écoulé
    }

    public function test_seuls_les_administrateurs_voient_les_demandes_et_les_pieces(): void
    {
        Storage::fake('local'); config(['filesystems.private' => 'local']);
        $u = User::factory()->create();
        $this->demande($u)->assertCreated();
        $v = VerificationRequest::firstOrFail();
        $mod = User::factory()->create(); $mod->assignRole('moderator');

        $this->actingAs($u)->get("/admin/verification/{$v->id}/document/id")->assertForbidden();
        $this->actingAs($mod)->get('/admin/verification')->assertForbidden();
        $this->actingAs($mod)->postJson("/admin/verification/{$v->id}/approve")->assertForbidden();
        $admin = User::factory()->create(); $admin->assignRole('admin');
        $this->actingAs($admin)->get('/admin/verification')->assertOk()->assertSee('Pièce d');
    }

    public function test_la_page_admin_aide_a_decider_et_journalise_la_consultation_des_pieces(): void
    {
        Storage::fake('local'); config(['filesystems.private' => 'local']);
        $u = User::factory()->create(['first_name' => 'Aminata', 'email_verified_at' => now()]);
        $fan = User::factory()->create();
        \Illuminate\Support\Facades\DB::table('follows')->insert(['follower_id' => $fan->id, 'following_id' => $u->id, 'created_at' => now(), 'updated_at' => now()]);
        $this->demande($u)->assertCreated();
        $v = VerificationRequest::firstOrFail();
        $admin = User::factory()->create(); $admin->assignRole('admin');

        $this->actingAs($admin)->get('/admin/verification')->assertOk()
            ->assertSee('Aminata')->assertSee('1 abonné(s)')->assertSee('e-mail confirmé')->assertSee('En attente')->assertSee('(1)')->assertSee('Créateur de contenu');
        $this->actingAs($admin)->get('/admin/verification?status=pending&q=Zzzinconnu')->assertOk()->assertDontSee('Aminata');
        $this->actingAs($admin)->get('/admin/verification?q=Aminata')->assertOk()->assertSee('Aminata');

        $this->actingAs($admin)->get("/admin/verification/{$v->id}/document/id")->assertOk();
        $this->assertDatabaseHas('activity_logs', ['action' => 'admin_verification_document_view', 'user_id' => $admin->id, 'loggable_id' => $v->id]);
        $this->actingAs($admin)->get('/admin/audit')->assertOk()->assertSee('Pièce d\'identité consultée');
        $this->actingAs($admin)->postJson("/admin/verification/{$v->id}/reject", ['note' => ''])->assertStatus(422);       // motif obligatoire
        $this->actingAs($admin)->postJson("/admin/verification/{$v->id}/reject", ['note' => 'Pièce illisible'])->assertOk();
        $this->assertFalse($u->fresh()->is_verified);
        $this->actingAs($admin)->get('/admin/verification?status=rejected')->assertOk()->assertSee('Pièce illisible');
    }

    public function test_photo_couverture_parametres_et_questions_d_adhesion_du_groupe(): void
    {
        Storage::fake(media_disk());
        [$g, $owner] = $this->groupe();
        $passant = User::factory()->create();
        $img = fn (int $w, int $h) => UploadedFile::fake()->image('i.jpg', $w, $h);
        // Boutons visibles seulement pour les administrateurs du groupe
        $this->actingAs($owner)->get("/groups/{$g->slug}")->assertOk()->assertSee('data-edit-cover', false)->assertSee('data-edit-avatar', false);
        $this->actingAs($passant)->get("/groups/{$g->slug}")->assertOk()->assertDontSee('data-edit-cover', false);
        $this->actingAs($passant)->postJson("/groups/{$g->slug}/cover", ['cover' => $img(1640, 624)])->assertForbidden();
        $this->actingAs($owner)->postJson("/groups/{$g->slug}/cover", ['cover' => $img(1640, 624)])->assertOk()->assertJsonStructure(['cover_url']);
        $this->actingAs($owner)->postJson("/groups/{$g->slug}/avatar", ['avatar' => $img(400, 400)])->assertOk();
        $g->refresh();
        Storage::disk(media_disk())->assertExists($g->cover_photo);
        $ancienne = $g->cover_photo;
        $this->actingAs($owner)->deleteJson("/groups/{$g->slug}/cover")->assertOk();
        $this->assertNull($g->fresh()->cover_photo);
        Storage::disk(media_disk())->assertMissing($ancienne);
        $this->actingAs($owner)->get("/groups/{$g->slug}/settings")->assertOk()->assertSee('data-group-images', false)->assertSee('data-group-privacy', false)->assertSee('data-group-approval', false);

        // Paramètres complets : catégorie, lieu, confidentialité, adhésion, règles, questions (3 au plus)
        $this->actingAs($passant)->putJson("/groups/{$g->slug}", ['name' => 'Pirate'])->assertForbidden();
        $this->actingAs($owner)->putJson("/groups/{$g->slug}", ['questions' => ['a', 'b', 'c', 'd']])->assertStatus(422);
        $this->actingAs($owner)->putJson("/groups/{$g->slug}", [
            'name' => 'Les Dev Africains', 'category' => 'Technologie', 'location' => 'Cotonou', 'privacy' => 'private', 'approval' => 'manual',
            'rules' => ['Soyez courtois', ' ', 'Pas de spam'], 'questions' => ['Pourquoi nous rejoindre ?'],
        ])->assertOk();
        $g->refresh();
        $this->assertSame(['private', 'manual', 'Technologie', 'Cotonou'], [$g->privacy, $g->approval, $g->category, $g->location]);
        $this->assertSame(['Soyez courtois', 'Pas de spam'], $g->rules);
        // Un grand groupe privé ne peut plus devenir public
        $g->update(['members_count' => 6000]);
        $this->actingAs($owner)->putJson("/groups/{$g->slug}", ['privacy' => 'public'])->assertStatus(422);

        // Questions d'adhésion : réponse obligatoire, visible des administrateurs dans la demande
        $this->actingAs($passant)->get("/groups/{$g->slug}")->assertOk()->assertSee('data-join-questions', false);
        $this->actingAs($passant)->postJson("/groups/{$g->slug}/join")->assertStatus(422);
        $this->actingAs($passant)->postJson("/groups/{$g->slug}/join", ['answers' => ['  ']])->assertStatus(422);
        $this->actingAs($passant)->postJson("/groups/{$g->slug}/join", ['answers' => ['Pour apprendre']])->assertOk()->assertJson(['status' => 'pending']);
        $this->actingAs($owner)->get("/groups/{$g->slug}/members")->assertOk()->assertSee('data-join-answer', false)->assertSee('Pour apprendre');
    }
}
