<?php

namespace Tests\Feature;

use App\Models\Group;
use App\Models\Page;
use App\Models\Post;
use App\Models\Report;
use App\Models\User;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Administration des pages et des groupes : filtres, signalements, suspension motivée, badge, suppression, propriétaire notifié. */
class AdminPagesGroupesRevueTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void { parent::setUp(); $this->seed(RolesSeeder::class); }

    private function membre(string $role = 'user'): User { $u = User::factory()->create(); $u->assignRole($role); return $u; }

    private function page(User $owner, array $o = []): Page
    {
        return Page::create($o + ['user_id' => $owner->id, 'name' => 'Boutique '.uniqid(), 'slug' => 'b-'.uniqid(), 'category' => 'Commerce']);
    }

    private function groupe(User $owner, array $o = []): Group
    {
        return Group::create($o + ['user_id' => $owner->id, 'name' => 'Groupe '.uniqid(), 'slug' => 'g-'.uniqid(), 'privacy' => 'public']);
    }

    public function test_la_suspension_exige_un_motif_previent_le_proprietaire_et_se_journalise(): void
    {
        $admin = $this->membre('admin'); $owner = $this->membre(); $p = $this->page($owner);
        $this->actingAs($admin)->postJson("/admin/pages/{$p->slug}/suspend", [])->assertStatus(422);
        $this->actingAs($admin)->postJson("/admin/pages/{$p->slug}/suspend", ['reason' => 'ab'])->assertStatus(422);
        $this->assertFalse($p->fresh()->is_banned);
        $this->postJson("/admin/pages/{$p->slug}/suspend", ['reason' => 'Arnaque signalée par plusieurs membres'])->assertOk();
        $p->refresh();
        $this->assertTrue($p->is_banned); $this->assertFalse($p->is_published);
        $this->assertSame('Arnaque signalée par plusieurs membres', $p->suspension_reason);
        $this->assertNotNull($p->suspended_at);
        $n = $owner->notifications()->where('data->type', 'space_suspended')->first();
        $this->assertStringContainsString('Arnaque signalée', $n->data['message']);
        $this->assertDatabaseHas('activity_logs', ['action' => 'admin_suspend_page', 'loggable_id' => $p->id]);
        // Déjà suspendue : pas de seconde notification
        $this->postJson("/admin/pages/{$p->slug}/suspend", ['reason' => 'Encore'])->assertStatus(409);
        $this->assertSame(1, $owner->notifications()->where('data->type', 'space_suspended')->count());
        // Rétablissement : motif effacé, propriétaire prévenu
        $this->postJson("/admin/pages/{$p->slug}/restore")->assertOk();
        $this->assertNull($p->fresh()->suspension_reason);
        $this->assertTrue($owner->notifications()->where('data->type', 'space_restored')->exists());
        $this->postJson("/admin/pages/{$p->slug}/restore")->assertStatus(409);
    }

    public function test_groupe_suspension_motivee_et_proprietaire_prevenu(): void
    {
        $admin = $this->membre('moderator'); $owner = $this->membre(); $g = $this->groupe($owner);
        $this->actingAs($admin)->postJson("/admin/groups/{$g->slug}/suspend", [])->assertStatus(422);
        $this->postJson("/admin/groups/{$g->slug}/suspend", ['reason' => 'Harcèlement répété'])->assertOk();
        $g->refresh();
        $this->assertTrue($g->is_banned); $this->assertFalse($g->is_active);
        $this->assertSame('Harcèlement répété', $g->suspension_reason);
        $this->assertTrue($owner->notifications()->where('data->type', 'space_suspended')->exists());
        $this->postJson("/admin/groups/{$g->slug}/suspend", ['reason' => 'Encore'])->assertStatus(409);
        $this->postJson("/admin/groups/{$g->slug}/restore")->assertOk();
        $this->assertNull($g->fresh()->suspended_at);
        // Un modérateur ne supprime pas
        $this->deleteJson("/admin/groups/{$g->slug}")->assertForbidden();
    }

    public function test_le_badge_verifie_est_reserve_aux_administrateurs_et_reversible(): void
    {
        $owner = $this->membre(); $p = $this->page($owner);
        $this->actingAs($this->membre('moderator'))->postJson("/admin/pages/{$p->slug}/verify")->assertForbidden();
        $admin = $this->membre('admin');
        $this->actingAs($admin)->postJson("/admin/pages/{$p->slug}/verify")->assertOk();
        $this->assertTrue($p->fresh()->is_verified);
        $this->postJson("/admin/pages/{$p->slug}/verify")->assertOk();   // idempotent
        $this->assertSame(1, $owner->notifications()->where('data->type', 'space_verified')->count());
        $this->postJson("/admin/pages/{$p->slug}/unverify", ['reason' => 'Informations trompeuses'])->assertOk();
        $this->assertFalse($p->fresh()->is_verified);
        $this->assertStringContainsString('Informations trompeuses', $owner->notifications()->where('data->type', 'space_unverified')->first()->data['message']);
        $this->assertDatabaseHas('activity_logs', ['action' => 'admin_unverify_page']);
    }

    public function test_la_suppression_d_une_page_met_fin_aux_abonnements_payants(): void
    {
        $admin = $this->membre('admin'); $owner = $this->membre(); $abonne = $this->membre(); $p = $this->page($owner);
        DB::table('page_subscriptions')->insert(['page_id' => $p->id, 'user_id' => $abonne->id, 'plan' => 'monthly', 'price' => 1000, 'currency' => 'XOF', 'status' => 'active', 'auto_renew' => true, 'expires_at' => now()->addMonth(), 'starts_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs($admin)->deleteJson("/admin/pages/{$p->slug}")->assertOk();
        $this->assertSoftDeleted('pages', ['id' => $p->id]);
        $s = DB::table('page_subscriptions')->where('page_id', $p->id)->first();
        $this->assertSame('cancelled', $s->status);
        $this->assertEquals(0, $s->auto_renew);
        $log = \App\Models\ActivityLog::where('action', 'admin_delete_page')->first();
        $this->assertSame(1, $log->metadata['abonnements_resilies']);
    }

    public function test_la_liste_des_pages_filtre_cherche_et_compte(): void
    {
        $admin = $this->membre('admin');
        $alice = User::factory()->create(['first_name' => 'Alice', 'last_name' => 'Zogbo']); $alice->assignRole('user');
        $a = $this->page($alice, ['name' => 'Chez Alice', 'is_verified' => true]);
        $b = $this->page($this->membre(), ['name' => 'Garage Pro', 'is_banned' => true, 'is_published' => false, 'suspension_reason' => 'Fraude', 'suspended_at' => now()]);
        $c = $this->page($this->membre(), ['name' => 'Salon Coiffure']);
        $r = Report::create(['reporter_id' => $this->membre()->id, 'reportable_type' => Page::class, 'reportable_id' => $c->id, 'reason' => 'spam', 'status' => 'pending']);
        Post::factory()->count(2)->create(['user_id' => $alice->id, 'postable_type' => Page::class, 'postable_id' => $a->id]);

        $this->actingAs($admin)->get('/admin/pages')->assertOk()->assertSee('Toutes · 3')->assertSee('Suspendues · 1')->assertSee('Signalées · 1')->assertSee('Fraude')->assertSee('1 signalement');
        $liste = fn (string $q) => $this->actingAs($admin)->get('/admin/pages'.$q);
        $liste('?status=suspended')->assertSee('Garage Pro')->assertDontSee('Chez Alice')->assertDontSee('Salon Coiffure');
        $liste('?status=reported')->assertSee('Salon Coiffure')->assertDontSee('Garage Pro');
        $liste('?status=verified')->assertSee('Chez Alice')->assertDontSee('Salon Coiffure');
        $liste('?q=Zogbo')->assertSee('Chez Alice')->assertDontSee('Garage Pro');   // recherche par propriétaire
        $liste('?q=Garage')->assertSee('Garage Pro')->assertDontSee('Chez Alice');
        $liste('?status=bidon')->assertOk()->assertSee('Salon Coiffure');   // état inconnu = toutes
    }

    public function test_la_liste_des_groupes_filtre_et_affiche_motif_et_signalements(): void
    {
        $admin = $this->membre('admin');
        $a = $this->groupe($this->membre(), ['name' => 'Entraide Cotonou']);
        $b = $this->groupe($this->membre(), ['name' => 'Arnaques Pro', 'is_active' => false, 'is_banned' => true, 'suspension_reason' => 'Escroqueries', 'suspended_at' => now()]);
        Report::create(['reporter_id' => $this->membre()->id, 'reportable_type' => Group::class, 'reportable_id' => $a->id, 'reason' => 'spam', 'status' => 'pending']);
        $this->actingAs($admin)->get('/admin/groups')->assertOk()->assertSee('Tous · 2')->assertSee('Actifs · 1')->assertSee('Suspendus · 1')->assertSee('Escroqueries')->assertSee('1 signalement');
        $this->get('/admin/groups?status=suspended')->assertSee('Arnaques Pro')->assertDontSee('Entraide Cotonou');
        $this->get('/admin/groups?status=reported')->assertSee('Entraide Cotonou')->assertDontSee('Arnaques Pro');
        $this->get('/admin/groups?sort=members')->assertOk();
    }

    public function test_le_createur_supprime_son_groupe_et_pas_un_autre_membre(): void
    {
        $owner = $this->membre(); $g = $this->groupe($owner);
        $this->actingAs($this->membre())->deleteJson("/groups/{$g->slug}")->assertForbidden();
        $this->actingAs($owner)->deleteJson("/groups/{$g->slug}")->assertOk();
        $this->assertSoftDeleted('groups', ['id' => $g->id]);
        $this->assertDatabaseHas('activity_logs', ['action' => 'admin_delete_group', 'user_id' => $owner->id]);
        // Le bouton des paramètres pointe vers cette route (et plus vers l'administration, inaccessible au créateur)
        $g2 = $this->groupe($owner);
        $this->actingAs($owner)->get("/groups/{$g2->slug}/settings")->assertOk()->assertSee("act('/groups/{$g2->slug}','DELETE')", false);
        $this->actingAs($this->membre())->get("/groups/{$g2->slug}/settings")->assertForbidden();
        // Le formulaire enregistre aussi les règles (une par ligne)
        $this->actingAs($owner)->putJson("/groups/{$g2->slug}", ['name' => 'Nouveau nom', 'rules' => ['Respect', 'Pas de spam']])->assertOk();
        $this->assertSame(['Respect', 'Pas de spam'], $g2->fresh()->rules);
    }

    public function test_une_page_retiree_apres_signalement_garde_son_motif(): void
    {
        $owner = $this->membre(); $p = $this->page($owner);
        $m = app(\App\Services\ModerationService::class);
        $r = new \ReflectionMethod($m, 'removeContent'); $r->setAccessible(true); $r->invoke($m, $p);
        $this->assertSame('Retirée après signalement', $p->fresh()->suspension_reason);
        $r2 = new \ReflectionMethod($m, 'restoreContent'); $r2->setAccessible(true); $r2->invoke($m, $p->fresh());
        $this->assertNull($p->fresh()->suspension_reason);
    }
}
