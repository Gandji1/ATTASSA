<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Appeal;
use App\Models\Comment;
use App\Models\Group;
use App\Models\Job;
use App\Models\MarketplaceListing;
use App\Models\Page;
use App\Models\Post;
use App\Models\Report;
use App\Models\SystemAnnouncement;
use App\Models\User;
use App\Notifications\AppealDecided;
use App\Notifications\ContentRemoved;
use App\Notifications\ReportResolved;
use App\Notifications\UserBanned;
use App\Notifications\UserWarning;
use Database\Seeders\RolesSeeder;
use Database\Seeders\SettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** Modération : garde-fous, sanctions, signalements, recours, annonces système, journal d'audit. */
class ModerationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        Cache::flush();
    }

    private function membre(): User
    {
        $u = User::factory()->create();
        $u->assignRole('user');
        return $u;
    }

    private function staff(string $role): User
    {
        $u = User::factory()->create();
        $u->assignRole($role);
        return $u;
    }

    private function publi(User $u, string $content = 'Contenu litigieux'): Post
    {
        return Post::factory()->create(['user_id' => $u->id, 'content' => $content, 'privacy' => 'public', 'postable_type' => User::class, 'postable_id' => $u->id]);
    }

    private function signaler(User $by, $target, string $reason = 'spam'): Report
    {
        return Report::create(['reporter_id' => $by->id, 'reportable_type' => $target::class, 'reportable_id' => $target->id, 'reason' => $reason, 'status' => 'pending']);
    }

    public function test_garde_fous_sur_les_comptes_d_administration(): void
    {
        $super = $this->staff('super-admin'); $admin = $this->staff('admin'); $admin2 = $this->staff('admin'); $mod = $this->staff('moderator'); $mod2 = $this->staff('moderator'); $m = $this->membre();
        $body = ['reason' => 'Test', 'days' => 3];

        // Personne ne se sanctionne soi-même
        $this->actingAs($admin)->postJson("/admin/users/{$admin->id}/ban", $body)->assertForbidden();
        // Un super-administrateur est intouchable
        $this->actingAs($admin)->postJson("/admin/users/{$super->id}/ban", $body)->assertForbidden();
        $this->actingAs($super)->postJson("/admin/users/{$super->id}/warn", ['reason' => 'x'])->assertForbidden();
        // Admin/modérateur : hiérarchie
        $this->actingAs($mod)->postJson("/admin/users/{$admin->id}/ban", $body)->assertForbidden();
        $this->actingAs($mod)->postJson("/admin/users/{$mod2->id}/warn", ['reason' => 'x'])->assertForbidden();
        $this->actingAs($admin)->postJson("/admin/users/{$admin2->id}/ban", $body)->assertForbidden();
        $this->actingAs($mod)->postJson("/admin/users/{$admin->id}/verify")->assertForbidden();
        $this->actingAs($super)->postJson("/admin/users/{$admin2->id}/ban", $body)->assertOk();
        $this->assertTrue($admin2->fresh()->is_banned);
        $this->actingAs($admin)->postJson("/admin/users/{$mod->id}/warn", ['reason' => 'rappel'])->assertOk();
        // Suppression : administrateurs seulement, jamais le personnel
        $this->actingAs($mod)->deleteJson("/admin/users/{$m->id}")->assertForbidden();
        $this->actingAs($admin)->deleteJson("/admin/users/{$mod->id}")->assertOk();
        $this->actingAs($super)->deleteJson("/admin/users/{$admin->id}")->assertOk();
        $this->actingAs($super)->deleteJson("/admin/users/{$super->id}")->assertForbidden();
        $m2 = $this->membre();
        $this->actingAs($this->staff('admin'))->deleteJson("/admin/users/{$m2->id}")->assertOk();
        $this->assertSoftDeleted($m2);
        // Connexion en tant que : super-admin seulement
        $m3 = $this->membre();
        $this->actingAs($this->staff('admin'))->post("/admin/users/{$m3->id}/impersonate")->assertForbidden();
        // Un membre n'accède pas à l'administration
        $this->actingAs($this->membre())->get('/admin')->assertForbidden();
    }

    public function test_suspension_duree_notification_et_coupure_d_acces(): void
    {
        Notification::fake();
        $mod = $this->staff('moderator'); $admin = $this->staff('admin'); $m = $this->membre();
        $m->createToken('api');

        $this->actingAs($mod)->postJson("/admin/users/{$m->id}/ban", ['reason' => 'Spam', 'days' => 0])->assertForbidden();      // définitif : administrateur
        $this->actingAs($mod)->postJson("/admin/users/{$m->id}/ban", ['reason' => 'Spam', 'days' => 90])->assertForbidden();     // > 30 jours
        $this->actingAs($mod)->postJson("/admin/users/{$m->id}/ban", ['reason' => ''])->assertStatus(422);
        $this->actingAs($mod)->postJson("/admin/users/{$m->id}/ban", ['reason' => 'Spam', 'days' => 10])->assertOk();
        $m->refresh();
        $this->assertTrue($m->is_banned);
        $this->assertEqualsWithDelta(10, now()->diffInDays($m->banned_until, false), 1);
        $this->assertSame(0, $m->tokens()->count());
        Notification::assertSentTo($m, UserBanned::class);
        $this->assertDatabaseHas('activity_logs', ['action' => 'admin_ban', 'user_id' => $mod->id, 'loggable_id' => $m->id]);

        // Suspendu : toute requête authentifiée est refusée
        $this->actingAs($m)->getJson(route('feed.index'))->assertStatus(403);

        $this->actingAs($admin)->postJson("/admin/users/{$m->id}/unban")->assertOk();
        $this->assertFalse($m->fresh()->is_banned);
        $this->actingAs($admin)->postJson("/admin/users/{$m->id}/unban")->assertStatus(422);
        // Bannissement définitif par un administrateur
        $this->actingAs($admin)->postJson("/admin/users/{$m->id}/ban", ['reason' => 'Fraude', 'days' => 0])->assertOk();
        $this->assertNull($m->fresh()->banned_until);
    }

    public function test_connexion_refusee_avec_lien_de_recours(): void
    {
        $m = $this->membre();
        $m->update(['password' => Hash::make('secret-123'), 'is_banned' => true, 'ban_reason' => 'Spam']);
        $r = $this->post('/login', ['login' => $m->email, 'password' => 'secret-123']);
        $r->assertSessionHasErrors('login')->assertSessionHas('banned_appeal', true);
        $this->get('/login')->assertOk();
    }

    public function test_avertissements_et_suspension_automatique(): void
    {
        Notification::fake();
        $mod = $this->staff('moderator'); $m = $this->membre();
        $this->actingAs($mod)->postJson("/admin/users/{$m->id}/warn", ['reason' => ''])->assertStatus(422);
        $this->actingAs($mod)->postJson("/admin/users/{$m->id}/warn", ['reason' => 'Un'])->assertOk()->assertJson(['warnings' => 1, 'banned' => false]);
        $this->actingAs($mod)->postJson("/admin/users/{$m->id}/warn", ['reason' => 'Deux'])->assertOk();
        $this->assertFalse($m->fresh()->is_banned);
        $this->actingAs($mod)->postJson("/admin/users/{$m->id}/warn", ['reason' => 'Trois'])->assertOk()->assertJson(['warnings' => 3, 'banned' => true]);
        $m->refresh();
        $this->assertTrue($m->is_banned);
        $this->assertEqualsWithDelta(7, now()->diffInDays($m->banned_until, false), 1);
        $this->assertSame('Un', $m->warnings()->orderBy('id')->first()->reason);
        Notification::assertSentTo($m, UserWarning::class);
        Notification::assertSentTo($m, UserBanned::class);
        $this->assertDatabaseHas('activity_logs', ['action' => 'admin_auto_suspend', 'loggable_id' => $m->id]);
    }

    public function test_signalement_rejet_avertissement_et_doublons(): void
    {
        Notification::fake();
        $mod = $this->staff('moderator'); $auteur = $this->membre(); $a = $this->membre(); $b = $this->membre();
        $post = $this->publi($auteur);
        $r1 = $this->signaler($a, $post, 'harassment'); $r2 = $this->signaler($b, $post, 'spam');

        $this->actingAs($mod)->postJson("/admin/reports/{$r1->id}/resolve", ['action' => 'nimporte'])->assertStatus(422);
        $this->actingAs($this->membre())->postJson("/admin/reports/{$r1->id}/resolve", ['action' => 'dismiss'])->assertForbidden();
        $this->actingAs($mod)->postJson("/admin/reports/{$r1->id}/resolve", ['action' => 'warn', 'note' => 'Soyez courtois'])->assertOk()->assertJson(['status' => 'resolved', 'action' => 'warn']);
        // Le doublon est clos avec la même issue, les deux signalants prévenus
        $this->assertSame('resolved', $r2->fresh()->status);
        $this->assertSame('warn', $r2->fresh()->action_taken);
        Notification::assertSentTo($a, ReportResolved::class);
        Notification::assertSentTo($b, ReportResolved::class);
        $this->assertSame(1, $auteur->warnings()->count());
        $this->assertSame($r1->id, $auteur->warnings()->first()->report_id);
        $this->assertNull($post->fresh()->deleted_at);
        // Déjà traité
        $this->actingAs($mod)->postJson("/admin/reports/{$r1->id}/resolve", ['action' => 'dismiss'])->assertStatus(422);

        $r3 = $this->signaler($a, $this->publi($auteur));
        $this->actingAs($mod)->postJson("/admin/reports/{$r3->id}/resolve", ['action' => 'dismiss'])->assertOk()->assertJson(['status' => 'dismissed']);
        $this->assertSame(1, $auteur->warnings()->count());      // rejeter ne sanctionne pas
    }

    public function test_signalement_retrait_de_contenu_selon_le_type(): void
    {
        Notification::fake();
        $mod = $this->staff('moderator'); $auteur = $this->membre(); $a = $this->membre();

        $post = $this->publi($auteur);
        $r = $this->signaler($a, $post);
        $this->actingAs($mod)->postJson("/admin/reports/{$r->id}/resolve", ['action' => 'remove'])->assertOk();
        $this->assertSoftDeleted($post);
        Notification::assertSentTo($auteur, ContentRemoved::class);

        $listing = MarketplaceListing::create(['user_id' => $auteur->id, 'title' => 'Faux iPhone', 'category' => 'electronics', 'price' => 1, 'status' => 'active']);
        $this->actingAs($mod)->postJson('/admin/reports/'.$this->signaler($a, $listing, 'scam')->id.'/resolve', ['action' => 'remove'])->assertOk();
        $this->assertSoftDeleted($listing);

        $page = Page::create(['user_id' => $auteur->id, 'name' => 'Arnaque', 'slug' => 'arnaque-'.uniqid(), 'category' => 'x', 'is_published' => true]);
        $this->actingAs($mod)->postJson('/admin/reports/'.$this->signaler($a, $page, 'scam')->id.'/resolve', ['action' => 'remove'])->assertOk();
        $page->refresh();
        $this->assertTrue($page->is_banned);
        $this->assertFalse($page->is_published);

        $group = Group::create(['user_id' => $auteur->id, 'name' => 'Grp', 'slug' => 'grp-'.uniqid(), 'privacy' => 'public']);
        $this->actingAs($mod)->postJson('/admin/reports/'.$this->signaler($a, $group)->id.'/resolve', ['action' => 'remove'])->assertOk();
        $this->assertTrue($group->fresh()->is_banned);

        $jobPage = Page::create(['user_id' => $auteur->id, 'name' => 'RH', 'slug' => 'rh-'.uniqid(), 'category' => 'x', 'is_published' => true]);
        $job = Job::create(['page_id' => $jobPage->id, 'user_id' => $auteur->id, 'title' => 'Job douteux', 'description' => 'x', 'type' => 'contract', 'is_active' => true]);
        $this->actingAs($mod)->postJson('/admin/reports/'.$this->signaler($a, $job)->id.'/resolve', ['action' => 'remove'])->assertOk();
        $this->assertSoftDeleted($job);

        // Un profil ne se « retire » pas ; contenu disparu : rejet seulement
        $profil = $this->signaler($a, $this->membre());
        $this->actingAs($mod)->postJson("/admin/reports/{$profil->id}/resolve", ['action' => 'remove'])->assertStatus(422);
        $p2 = $this->publi($auteur); $orphan = $this->signaler($a, $p2); $p2->forceDelete();
        $this->actingAs($mod)->postJson("/admin/reports/{$orphan->id}/resolve", ['action' => 'warn'])->assertStatus(422);
        $this->actingAs($mod)->postJson("/admin/reports/{$orphan->id}/resolve", ['action' => 'dismiss'])->assertOk();
    }

    public function test_signalement_suspension_de_l_auteur_et_garde_fous(): void
    {
        Notification::fake();
        $mod = $this->staff('moderator'); $admin = $this->staff('admin'); $auteur = $this->membre(); $a = $this->membre();
        $r = $this->signaler($a, $this->publi($auteur));
        $this->actingAs($mod)->postJson("/admin/reports/{$r->id}/resolve", ['action' => 'suspend', 'days' => 0])->assertForbidden();   // définitif : administrateur
        $this->actingAs($mod)->postJson("/admin/reports/{$r->id}/resolve", ['action' => 'suspend', 'days' => 5, 'note' => 'Récidive'])->assertOk();
        $auteur->refresh();
        $this->assertTrue($auteur->is_banned);
        $this->assertStringContainsString('Récidive', $auteur->ban_reason);
        $this->assertSame('suspend', $r->fresh()->action_taken);

        // Contenu d'un administrateur : un modérateur ne peut pas le sanctionner
        $adminPost = $this->publi($admin);
        $r2 = $this->signaler($a, $adminPost);
        foreach (['warn', 'remove', 'suspend'] as $act) {
            $this->actingAs($mod)->postJson("/admin/reports/{$r2->id}/resolve", ['action' => $act])->assertForbidden();
        }
        $this->assertNull($adminPost->fresh()->deleted_at);
        $this->assertFalse($admin->fresh()->is_banned);
    }

    public function test_file_de_moderation_affiche_extrait_et_nombre_de_signalements(): void
    {
        $mod = $this->staff('moderator'); $auteur = $this->membre(); $a = $this->membre(); $b = $this->membre();
        $post = $this->publi($auteur, 'TEXTE-LITIGIEUX-XYZ');
        $this->signaler($a, $post); $this->signaler($b, $post);
        $this->actingAs($mod)->get('/admin/moderation')->assertOk()->assertSee('TEXTE-LITIGIEUX-XYZ')->assertSee('2 signalements');
        $this->actingAs($mod)->get('/admin/moderation?status=resolved&type=Post&reason=spam')->assertOk();
    }

    public function test_recours_contenu_retire_accepte_restaure_le_contenu(): void
    {
        Notification::fake();
        $mod = $this->staff('moderator'); $auteur = $this->membre(); $a = $this->membre(); $autre = $this->membre();
        $post = $this->publi($auteur);
        $r = $this->signaler($a, $post);
        $this->actingAs($mod)->postJson("/admin/reports/{$r->id}/resolve", ['action' => 'remove'])->assertOk();

        // Le recours porte sur une décision qui vous concerne, une seule fois
        $this->actingAs($autre)->postJson('/appeals', ['type' => 'content_removal', 'report_id' => $r->id, 'reason' => 'Ce n\'est pas moi.....'])->assertForbidden();
        $this->actingAs($auteur)->postJson('/appeals', ['type' => 'content_removal', 'reason' => 'Sans décision précisée'])->assertStatus(422);
        $this->actingAs($auteur)->postJson('/appeals', ['type' => 'content_removal', 'report_id' => $r->id, 'reason' => 'court'])->assertStatus(422);
        $this->actingAs($auteur)->get('/appeals?report='.$r->id)->assertOk()->assertSee('Contenu retiré');
        $this->actingAs($auteur)->postJson('/appeals', ['type' => 'content_removal', 'report_id' => $r->id, 'reason' => 'Ma publication respectait les règles.'])->assertCreated();
        $this->actingAs($auteur)->postJson('/appeals', ['type' => 'content_removal', 'report_id' => $r->id, 'reason' => 'Ma publication respectait les règles.'])->assertStatus(422);
        $appeal = Appeal::firstOrFail();
        $this->assertSame('pending', $appeal->status);

        // Délai dépassé
        $vieux = $this->signaler($a, $this->publi($auteur)); $vieux->update(['action_taken' => 'remove', 'status' => 'resolved', 'reviewed_at' => now()->subDays(45)]);
        $this->actingAs($auteur)->postJson('/appeals', ['type' => 'content_removal', 'report_id' => $vieux->id, 'reason' => 'Trop tard pour contester'])->assertStatus(422);

        // Décision : réservée au personnel, refus motivé, pas son propre recours
        $this->actingAs($auteur)->postJson("/admin/appeals/{$appeal->id}/decide", ['decision' => 'accept'])->assertForbidden();
        $this->actingAs($mod)->postJson("/admin/appeals/{$appeal->id}/decide", ['decision' => 'reject'])->assertStatus(422);
        $this->actingAs($mod)->postJson("/admin/appeals/{$appeal->id}/decide", ['decision' => 'accept', 'response' => 'Erreur de notre part'])->assertOk()->assertJson(['status' => 'accepted']);
        $this->assertNull($post->fresh()->deleted_at);                       // contenu rétabli
        Notification::assertSentTo($auteur, AppealDecided::class);
        $this->actingAs($mod)->postJson("/admin/appeals/{$appeal->id}/decide", ['decision' => 'reject', 'response' => 'Trop tard'])->assertStatus(422);   // déjà traité
        $this->assertDatabaseHas('activity_logs', ['action' => 'admin_appeal_decided', 'loggable_id' => $appeal->id]);
    }

    public function test_recours_refuse_et_page_rétablie(): void
    {
        Notification::fake();
        $mod = $this->staff('moderator'); $auteur = $this->membre(); $a = $this->membre();
        $page = Page::create(['user_id' => $auteur->id, 'name' => 'Ma page', 'slug' => 'ma-page-'.uniqid(), 'category' => 'x', 'is_published' => true]);
        $r = $this->signaler($a, $page);
        $this->actingAs($mod)->postJson("/admin/reports/{$r->id}/resolve", ['action' => 'remove'])->assertOk();
        $this->actingAs($auteur)->postJson('/appeals', ['type' => 'content_removal', 'report_id' => $r->id, 'reason' => 'Ma page est légitime et déclarée.'])->assertCreated();
        $appeal = Appeal::firstOrFail();
        $this->actingAs($mod)->postJson("/admin/appeals/{$appeal->id}/decide", ['decision' => 'reject', 'response' => 'Décision maintenue'])->assertOk();
        $this->assertTrue($page->fresh()->is_banned);
        $this->assertSame('rejected', $appeal->fresh()->status);
        $this->assertSame('Décision maintenue', $appeal->fresh()->admin_response);
        $this->actingAs($auteur)->get('/appeals')->assertOk()->assertSee('Décision maintenue');
        // Avec un nouveau signalement accepté en recours : la page revient
        $r2 = $this->signaler($a, $page->fresh()); $r2->update(['action_taken' => 'remove', 'status' => 'resolved', 'reviewed_at' => now()]);
        $ap2 = Appeal::create(['user_id' => $auteur->id, 'type' => 'content_removal', 'report_id' => $r2->id, 'reason' => 'Je conteste cette décision']);
        $this->actingAs($mod)->postJson("/admin/appeals/{$ap2->id}/decide", ['decision' => 'accept'])->assertOk();
        $page->refresh();
        $this->assertFalse($page->is_banned);
        $this->assertTrue($page->is_published);
    }

    public function test_recours_d_un_membre_suspendu_sans_connexion(): void
    {
        Notification::fake();
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
        $mod = $this->staff('moderator'); $m = $this->membre(); $actif = $this->membre();
        $m->update(['password' => Hash::make('motdepasse-1'), 'is_banned' => true, 'ban_reason' => 'Spam']);
        $actif->update(['password' => Hash::make('motdepasse-2')]);
        $this->get('/appeal')->assertOk();
        $body = ['email' => $m->email, 'password' => 'motdepasse-1', 'reason' => 'Mon compte a été piraté, je n\'ai rien posté.'];

        $this->post('/appeal', array_merge($body, ['password' => 'mauvais']))->assertSessionHasErrors('email');
        $this->post('/appeal', array_merge($body, ['email' => 'inconnu@example.com']))->assertSessionHasErrors('email');   // même message : pas de fuite d'existence
        $this->post('/appeal', ['email' => $actif->email, 'password' => 'motdepasse-2', 'reason' => 'Je ne suis pas suspendu pourtant'])->assertSessionHasErrors('email');
        $this->post('/appeal', array_merge($body, ['reason' => 'court']))->assertSessionHasErrors('reason');
        $this->post('/appeal', $body)->assertRedirect(route('auth.login'));
        $appeal = Appeal::where('user_id', $m->id)->firstOrFail();
        $this->assertSame('ban', $appeal->type);
        $this->post('/appeal', $body)->assertSessionHasErrors('reason');      // un seul recours en attente

        // Le personnel le voit et l'accepte : le compte est rétabli
        $this->actingAs($mod)->get('/admin/appeals')->assertOk()->assertSee($m->full_name);
        $this->actingAs($mod)->postJson("/admin/appeals/{$appeal->id}/decide", ['decision' => 'accept'])->assertOk();
        $m->refresh();
        $this->assertFalse($m->is_banned);
        $this->assertNull($m->ban_reason);
        Notification::assertSentTo($m, AppealDecided::class);
    }

    public function test_recours_public_limite_le_nombre_d_essais(): void
    {
        $m = $this->membre();
        $m->update(['password' => Hash::make('motdepasse-1'), 'is_banned' => true]);
        for ($i = 0; $i < 5; $i++) {
            $this->post('/appeal', ['email' => $m->email, 'password' => 'mauvais', 'reason' => 'Tentative de deviner le mot de passe'])->assertSessionHasErrors('email');
        }
        $this->post('/appeal', ['email' => $m->email, 'password' => 'mauvais', 'reason' => 'Tentative de deviner le mot de passe'])->assertStatus(429);
    }

    public function test_avertissement_contestable_et_levee(): void
    {
        $mod = $this->staff('moderator'); $m = $this->membre();
        $this->actingAs($m)->postJson('/appeals', ['type' => 'account_restriction', 'reason' => 'Je n\'ai reçu aucun avertissement'])->assertStatus(422);   // rien à contester
        $this->actingAs($mod)->postJson("/admin/users/{$m->id}/warn", ['reason' => 'Ton agressif'])->assertOk();
        $this->actingAs($m)->get('/appeals')->assertOk()->assertSee('Ton agressif');
        $this->actingAs($m)->postJson('/appeals', ['type' => 'account_restriction', 'reason' => 'Mon message a été mal compris.'])->assertCreated();
        $this->actingAs($m)->postJson('/appeals', ['type' => 'account_restriction', 'reason' => 'Mon message a été mal compris.'])->assertStatus(422);
        $this->actingAs($m)->postJson('/appeals', ['type' => 'ban', 'reason' => 'Type réservé aux suspendus'])->assertStatus(422);
    }

    /** Annonce avec photo : première publication du fil, pour tout le monde, pendant toute sa période. */
    public function test_une_annonce_avec_photo_devient_la_premiere_publication_du_fil(): void
    {
        Storage::fake('public');
        $admin = $this->staff('admin'); $m = $this->membre();

        $r = $this->actingAs($admin)->post('/admin/announcements', [
            'title'   => 'Meilleur membre du mois',
            'content' => 'Bravo à notre membre le plus actif !',
            'type'    => 'success',
            'media'   => [UploadedFile::fake()->image('bravo.jpg')],
        ], ['Accept' => 'application/json'])->assertCreated();
        $postId = $r->json('post_id');
        $this->assertNotNull($postId);
        $this->assertTrue(SystemAnnouncement::find($r->json('id'))->pin_in_feed);

        // Une publication avec la photo, épinglée, et une seule fois dans le fil
        $this->assertSame(1, Post::where('id', $postId)->whereHas('media')->count());
        Cache::flush();
        $vu = $this->actingAs($m)->get(route('feed.index'))->assertOk();
        $vu->assertSee('Meilleur membre du mois')->assertSee('Épinglé par Attasa', false);
        $this->assertSame(1, substr_count($vu->getContent(), 'id="post-'.$postId.'"'));
        // La photo se voit aussi dans le bandeau, sur les autres pages
        $this->actingAs($m)->get(route('lives.index'))->assertOk()->assertSee('data-announcement-media', false);

        // Un membre peut réagir et commenter comme sur n'importe quelle publication
        $this->actingAs($m)->postJson("/posts/{$postId}/react", ['type' => 'like'])->assertOk();

        // La publication du fil manque (annonce d'avant, envoi interrompu) : elle est recréée toute seule
        Post::whereKey($postId)->delete();
        Cache::flush();
        $this->actingAs($m)->get(route('feed.index'))->assertOk()->assertSee('Meilleur membre du mois');
        $this->assertSame(1, Post::where('attachable_type', SystemAnnouncement::class)->count());
        $postId = (int) Post::where('attachable_type', SystemAnnouncement::class)->value('id');

        // La période terminée, elle quitte la tête du fil (la publication, elle, reste accessible)
        $this->actingAs($admin)->putJson('/admin/announcements/'.$r->json('id'), ['is_active' => false])->assertOk();
        Cache::flush();
        $this->actingAs($m)->get(route('feed.index'))->assertDontSee('Meilleur membre du mois');
        $this->actingAs($m)->get('/posts/'.$postId)->assertOk()->assertSee('Meilleur membre du mois');
    }

    public function test_annonces_systeme_affichage_masquage_et_gestion(): void
    {
        $admin = $this->staff('admin'); $m = $this->membre();
        $this->actingAs($m)->postJson('/admin/announcements', ['title' => 'X', 'content' => 'Y'])->assertForbidden();
        $this->actingAs($admin)->postJson('/admin/announcements', ['title' => '', 'content' => 'Y'])->assertStatus(422);
        $this->actingAs($admin)->postJson('/admin/announcements', ['title' => 'T', 'content' => 'Y', 'type' => 'zzz'])->assertStatus(422);
        $this->actingAs($admin)->postJson('/admin/announcements', ['title' => 'T', 'content' => 'Y', 'starts_at' => '2030-01-02', 'ends_at' => '2030-01-01'])->assertStatus(422);
        $id = $this->actingAs($admin)->postJson('/admin/announcements', ['title' => 'Maintenance samedi', 'content' => 'Coupure de 2 h', 'type' => 'warning'])->assertCreated()->json('id');
        $danger = $this->actingAs($admin)->postJson('/admin/announcements', ['title' => 'Alerte sécurité', 'content' => 'Changez votre mot de passe', 'type' => 'danger'])->json('id');

        // Affichée à tous les membres, sur toutes les pages
        $this->actingAs($m)->get(route('feed.index'))->assertOk()->assertSee('Maintenance samedi')->assertSee('Coupure de 2 h');
        // Une nouvelle annonce se voit tout de suite, sans attendre l'expiration du cache
        $this->actingAs($admin)->postJson('/admin/announcements', ['title' => 'Nouveauté du jour', 'content' => 'Y'])->assertCreated();
        $this->actingAs($m)->get(route('feed.index'))->assertSee('Nouveauté du jour');
        // Masquage individuel ; l'annonce importante n'est pas masquable
        $this->actingAs($m)->postJson("/announcements/{$danger}/dismiss")->assertStatus(422);
        $this->actingAs($m)->postJson("/announcements/{$id}/dismiss")->assertOk();
        $this->actingAs($m)->postJson("/announcements/{$id}/dismiss")->assertOk();     // idempotent
        $this->actingAs($m)->get(route('feed.index'))->assertDontSee('Maintenance samedi')->assertSee('Alerte sécurité');
        $autre = $this->membre();
        $this->actingAs($autre)->get(route('feed.index'))->assertSee('Maintenance samedi');

        // Désactivation, expiration, suppression
        $this->actingAs($admin)->putJson("/admin/announcements/{$id}", ['is_active' => false])->assertOk();
        Cache::flush();
        $this->actingAs($autre)->get(route('feed.index'))->assertDontSee('Maintenance samedi');
        SystemAnnouncement::whereKey($danger)->update(['ends_at' => now()->subMinute()]);
        Cache::flush();
        $this->actingAs($autre)->get(route('feed.index'))->assertDontSee('Alerte sécurité');
        $this->actingAs($admin)->get('/admin/announcements')->assertOk()->assertSee('Maintenance samedi');
        $this->actingAs($admin)->deleteJson("/admin/announcements/{$id}")->assertOk();
        $this->assertDatabaseMissing('system_announcements', ['id' => $id]);
        $this->assertDatabaseHas('activity_logs', ['action' => 'admin_announcement_create']);
    }

    public function test_journal_d_audit_et_parametres_reserves_aux_administrateurs(): void
    {
        $this->seed(SettingsSeeder::class);
        $admin = $this->staff('admin'); $mod = $this->staff('moderator'); $m = $this->membre();
        $this->actingAs($mod)->postJson("/admin/users/{$m->id}/warn", ['reason' => 'Rappel'])->assertOk();
        $this->actingAs($admin)->postJson("/admin/users/{$m->id}/verify")->assertOk();

        $this->actingAs($mod)->get('/admin/audit')->assertForbidden();
        $this->actingAs($mod)->get('/admin/settings')->assertForbidden();                                   // réglages : administrateurs seulement
        $this->actingAs($mod)->putJson('/admin/settings', ['settings' => ['site_name' => 'Piraté']])->assertForbidden();
        $this->actingAs($admin)->putJson('/admin/settings', ['settings' => ['site_name' => 'Attasa Test', 'cle_inconnue' => 'x']])->assertOk();
        $this->assertSame('Attasa Test', \App\Models\Setting::where('key', 'site_name')->value('value'));
        $this->assertDatabaseMissing('settings', ['key' => 'cle_inconnue']);

        $this->actingAs($admin)->get('/admin/audit')->assertOk()->assertSee('warn')->assertSee('verify_user')->assertSee('settings_update');
        $this->actingAs($admin)->get('/admin/audit?action=warn')->assertOk()->assertSee('Rappel')->assertDontSee('"changes"');
        $this->actingAs($admin)->get('/admin/audit?actor='.$admin->id.'&from=2020-01-01&to=2099-01-01')->assertOk()->assertSee('verify_user')->assertDontSee('Rappel');
        $log = ActivityLog::where('action', 'admin_warn')->firstOrFail();
        $this->assertSame($mod->id, $log->user_id);
        $this->assertNotNull($log->ip_address);
        $this->assertSame(User::class, $log->loggable_type);
        $this->assertSame($m->id, (int) $log->loggable_id);
    }

    public function test_suspension_de_groupe_et_page_masque_leurs_contenus(): void
    {
        $admin = $this->staff('admin'); $owner = $this->membre(); $lecteur = $this->membre();
        $group = Group::create(['user_id' => $owner->id, 'name' => 'Public', 'slug' => 'public-'.uniqid(), 'privacy' => 'public']);
        $post = Post::factory()->create(['user_id' => $owner->id, 'content' => 'Dans le groupe', 'privacy' => 'public', 'postable_type' => Group::class, 'postable_id' => $group->id]);
        $this->assertTrue(Post::visibleTo($lecteur)->whereKey($post->id)->exists());
        $this->actingAs($admin)->postJson("/admin/groups/{$group->slug}/suspend", ["reason" => "Contenu illégal"])->assertOk();
        $this->assertFalse(Post::visibleTo($lecteur)->whereKey($post->id)->exists());
        $this->actingAs($admin)->postJson("/admin/groups/{$group->slug}/restore")->assertOk();
        $this->assertTrue(Post::visibleTo($lecteur)->whereKey($post->id)->exists());
        $this->assertDatabaseHas('activity_logs', ['action' => 'admin_suspend_group']);
        // Suppression : administrateurs seulement
        $this->actingAs($this->staff('moderator'))->deleteJson("/admin/groups/{$group->slug}")->assertForbidden();
    }

    public function test_pages_d_administration_s_affichent(): void
    {
        $admin = $this->staff('admin'); $mod = $this->staff('moderator'); $m = $this->membre();
        Appeal::create(['user_id' => $m->id, 'type' => 'account_restriction', 'reason' => 'Je conteste cet avertissement']);
        $this->actingAs($admin)->get('/admin')->assertOk()->assertSee('Recours')->assertSee('Journal d&#039;audit', false);
        $this->actingAs($mod)->get('/admin')->assertOk()->assertSee('Recours')->assertDontSee("Journal d'audit", false);
        foreach (['/admin/users', '/admin/users?status=staff', '/admin/users?status=warned', '/admin/moderation', '/admin/appeals', '/admin/announcements', '/admin/audit', '/admin/settings'] as $url) {
            $this->actingAs($admin)->get($url)->assertOk();
        }
        $this->actingAs($admin)->get('/admin/users?status=staff')->assertSee($mod->full_name)->assertDontSee($m->full_name);
    }
}
