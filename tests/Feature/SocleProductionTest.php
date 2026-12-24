<?php

namespace Tests\Feature;

use App\Jobs\BirthdayReminderJob;
use App\Jobs\EventReminderJob;
use App\Jobs\ProcessEphemeralMessagesJob;
use App\Jobs\ProcessExpiredStoriesJob;
use App\Models\Conversation;
use App\Models\Event;
use App\Models\Job;
use App\Models\JobApplication;
use App\Models\Message;
use App\Models\Page;
use App\Models\Story;
use App\Models\User;
use App\Models\Wallet;
use App\Notifications\BirthdayReminder;
use App\Notifications\ResetPasswordQueued;
use App\Notifications\VerifyEmailQueued;
use Database\Seeders\AdminUserSeeder;
use Database\Seeders\RolesSeeder;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Socle de production : tâches planifiées, proxy, limitation de débit,
 * stockage objet, documents privés, e-mails en file d'attente, supervision.
 */
class SocleProductionTest extends TestCase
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

    // ─── Tâches planifiées ───────────────────────────────────────────────

    public function test_toutes_les_taches_planifiees_sont_declarees(): void
    {
        $evenements = collect(app(Schedule::class)->events());
        $descriptions = $evenements->map(fn ($e) => $e->description ?: $e->command)->implode(' | ');

        foreach (['stories-expirees', 'messages-ephemeres', 'anniversaires', 'rappels-evenements-j7', 'rappels-evenements-j1', 'queue:prune-failed'] as $attendu) {
            $this->assertStringContainsString($attendu, $descriptions, "Tâche absente : {$attendu}");
        }
        $this->assertStringNotContainsString('inspire', $descriptions);
        $this->assertStringNotContainsString('horizon', $descriptions);
    }

    public function test_les_stories_expirees_sont_archivees(): void
    {
        $u = $this->membre();
        $vieille = Story::create(['user_id' => $u->id, 'type' => 'text', 'text_content' => 'a', 'privacy' => 'friends', 'expires_at' => now()->subMinute()]);
        $vivante = Story::create(['user_id' => $u->id, 'type' => 'text', 'text_content' => 'b', 'privacy' => 'friends', 'expires_at' => now()->addHour()]);

        (new ProcessExpiredStoriesJob)->handle();

        $this->assertSoftDeleted('stories', ['id' => $vieille->id]);
        $this->assertNotSoftDeleted('stories', ['id' => $vivante->id]);
    }

    public function test_les_messages_ephemeres_expires_sont_vides(): void
    {
        $a = $this->membre();
        $conv = Conversation::create(['type' => 'private', 'created_by' => $a->id]);
        $expire = Message::create(['conversation_id' => $conv->id, 'sender_id' => $a->id, 'type' => 'text', 'content' => 'secret', 'is_ephemeral' => true, 'expires_at' => now()->subMinute(), 'sent_at' => now()->subHour()]);
        $normal = Message::create(['conversation_id' => $conv->id, 'sender_id' => $a->id, 'type' => 'text', 'content' => 'durable', 'sent_at' => now()]);

        (new ProcessEphemeralMessagesJob)->handle();

        $this->assertNull($expire->fresh()->content);
        $this->assertSame('durable', $normal->fresh()->content);
    }

    public function test_les_amis_sont_prevenus_d_un_anniversaire(): void
    {
        Notification::fake();
        $fete = $this->membre(['birth_date' => now()->subYears(30)->toDateString()]);
        $ami  = $this->membre();
        \App\Models\Friendship::create(['sender_id' => $fete->id, 'receiver_id' => $ami->id, 'status' => 'accepted']);

        (new BirthdayReminderJob)->handle();

        Notification::assertSentTo($ami, BirthdayReminder::class);
    }

    public function test_le_rappel_d_evenement_est_mis_en_file_pour_les_evenements_du_bon_jour(): void
    {
        Queue::fake();
        $u = $this->membre();
        $demain = Event::create(['user_id' => $u->id, 'eventable_type' => User::class, 'eventable_id' => $u->id, 'title' => 'Demain', 'slug' => 'demain', 'type' => 'in_person', 'privacy' => 'public', 'starts_at' => now()->addDay()->setTime(12, 0)]);
        Event::create(['user_id' => $u->id, 'eventable_type' => User::class, 'eventable_id' => $u->id, 'title' => 'Dans un mois', 'slug' => 'un-mois', 'type' => 'in_person', 'privacy' => 'public', 'starts_at' => now()->addDays(30)]);

        Artisan::call('events:send-reminders', ['--days' => 1]);

        Queue::assertPushed(EventReminderJob::class, 1);
        Queue::assertPushed(EventReminderJob::class, fn ($j) => $j->event->is($demain));
    }

    public function test_les_tables_de_la_file_d_attente_existent(): void
    {
        foreach (['jobs', 'job_batches', 'failed_jobs'] as $table) {
            $this->assertTrue(Schema::hasTable($table), "Table absente : {$table}");
        }
    }

    // ─── Proxy ───────────────────────────────────────────────────────────

    public function test_derriere_le_proxy_l_adresse_et_le_https_du_visiteur_sont_reconnus(): void
    {
        Route::get('/_sonde/proxy/verification', fn () => response()->json(['ip' => request()->ip(), 'https' => request()->isSecure(), 'host' => request()->getHost()]));

        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.5'])
            ->withHeaders(['X-Forwarded-For' => '41.202.1.9', 'X-Forwarded-Proto' => 'https', 'X-Forwarded-Host' => 'attasabook.test'])
            ->getJson('/_sonde/proxy/verification')
            ->assertOk()
            ->assertJson(['ip' => '41.202.1.9', 'https' => true, 'host' => 'attasabook.test']);
    }

    // ─── Limitation de débit ─────────────────────────────────────────────

    public function test_la_connexion_est_limitee_a_cinq_essais_par_minute(): void
    {
        $this->membre(['email' => 'a@exemple.test']);

        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['login' => 'a@exemple.test', 'password' => 'faux'])->assertStatus(302);
        }
        $this->post('/login', ['login' => 'a@exemple.test', 'password' => 'faux'])->assertStatus(429);
    }

    public function test_le_code_pin_du_portefeuille_ne_peut_pas_etre_essaye_en_masse(): void
    {
        $moi = $this->membre();
        $autre = $this->membre();
        Wallet::forUser($moi)->credit(5000, 'test');
        Wallet::whereKey($moi->wallet->id)->update(['pin_hash' => bcrypt('1234')]);

        // Quatre erreurs de PIN, puis la cinquième verrouille le portefeuille (423) ; ensuite le limiteur de débit répond 429.
        for ($i = 0; $i < 4; $i++) {
            $this->actingAs($moi)->postJson('/wallet/send', ['receiver_identifier' => $autre->email, 'amount' => 100, 'pin' => '0000'])->assertStatus(400);
        }
        $this->actingAs($moi)->postJson('/wallet/send', ['receiver_identifier' => $autre->email, 'amount' => 100, 'pin' => '0000'])->assertStatus(423);
        $this->actingAs($moi)->postJson('/wallet/send', ['receiver_identifier' => $autre->email, 'amount' => 100, 'pin' => '1234'])->assertStatus(429);
    }

    // ─── Stockage objet ──────────────────────────────────────────────────

    public function test_les_medias_vont_sur_le_disque_media_configure(): void
    {
        config(['filesystems.media' => 's3']);
        Storage::fake('s3', ['url' => 'https://media.attasabook.test']);
        $moi = $this->membre();

        $this->actingAs($moi)->postJson('/profile/avatar', ['avatar' => UploadedFile::fake()->image('moi.jpg')])->assertOk();

        $chemin = $moi->fresh()->avatar;
        $this->assertNotEmpty($chemin);
        Storage::disk('s3')->assertExists($chemin);
        // L'original est sur le disque média ; la photo affichée est sa version allégée (adresse d'aperçu).
        $this->assertStringStartsWith('https://media.attasabook.test/', $moi->fresh()->avatar_complet_url);
        $this->assertStringContainsString('/apercu/avatar/', $moi->fresh()->avatar_url);
    }

    public function test_une_publication_avec_image_est_enregistree_sur_le_disque_media(): void
    {
        config(['filesystems.media' => 's3']);
        Storage::fake('s3', ['url' => 'https://media.attasabook.test']);
        $moi = $this->membre();

        $this->actingAs($moi)->post('/posts', ['content' => 'Photo', 'privacy' => 'public', 'attachments' => [UploadedFile::fake()->image('p.jpg')]])->assertSuccessful();

        $media = \App\Models\PostMedia::firstOrFail();
        Storage::disk('s3')->assertExists($media->path);
        $this->assertStringStartsWith('https://media.attasabook.test/', $media->url);
    }

    // ─── CV privés ───────────────────────────────────────────────────────

    private function candidature(): array
    {
        Storage::fake('local');
        Storage::fake('public');
        $recruteur = $this->membre();
        $candidat  = $this->membre();
        $page = Page::create(['user_id' => $recruteur->id, 'name' => 'ACME', 'slug' => 'acme', 'category' => 'business', 'is_published' => true]);
        $offre = Job::create(['page_id' => $page->id, 'user_id' => $recruteur->id, 'title' => 'Dev', 'description' => 'Poste', 'type' => 'full_time', 'is_active' => true]);

        $this->actingAs($candidat)
            ->post("/jobs/{$offre->id}/apply", ['cover_letter' => 'Bonjour', 'cv' => UploadedFile::fake()->create('cv.pdf', 100, 'application/pdf')], ['Accept' => 'application/json'])
            ->assertCreated();

        return [$recruteur, $candidat, JobApplication::firstOrFail()];
    }

    public function test_le_cv_est_enregistre_sur_le_disque_prive_et_pas_sur_le_disque_public(): void
    {
        [, , $candidature] = $this->candidature();

        Storage::disk('local')->assertExists($candidature->cv_path);
        Storage::disk('public')->assertMissing($candidature->cv_path);
        $this->assertStringContainsString('/job-applications/'.$candidature->id.'/cv', $candidature->cv_url);
    }

    public function test_seuls_le_candidat_et_le_recruteur_telechargent_le_cv(): void
    {
        [$recruteur, $candidat, $candidature] = $this->candidature();
        $curieux = $this->membre();
        $url = "/job-applications/{$candidature->id}/cv";

        $this->actingAs($candidat)->get($url)->assertOk()->assertDownload();
        $this->actingAs($recruteur)->get($url)->assertOk();
        $this->actingAs($curieux)->get($url)->assertForbidden();
    }

    public function test_un_ancien_cv_du_disque_public_reste_lisible(): void
    {
        [$recruteur, , $candidature] = $this->candidature();
        Storage::disk('public')->put('cv/ancien.pdf', 'contenu');
        $candidature->update(['cv_path' => 'cv/ancien.pdf']);

        $this->actingAs($recruteur)->get("/job-applications/{$candidature->id}/cv")->assertOk();
    }

    // ─── Export des données ──────────────────────────────────────────────

    public function test_l_export_des_donnees_est_envoye_sans_fichier_sur_le_disque(): void
    {
        Storage::fake('local');
        $moi = $this->membre();

        $reponse = $this->actingAs($moi)->post('/settings/export');

        $reponse->assertOk()->assertDownload();
        $this->assertStringContainsString($moi->email, $reponse->streamedContent());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    // ─── E-mails ─────────────────────────────────────────────────────────

    public function test_les_e_mails_systeme_passent_par_la_file_d_attente(): void
    {
        $this->assertInstanceOf(ShouldQueue::class, new VerifyEmailQueued);
        $this->assertInstanceOf(ShouldQueue::class, new ResetPasswordQueued('jeton'));
    }

    public function test_l_inscription_envoie_l_e_mail_de_verification(): void
    {
        Notification::fake();
        \App\Models\Setting::set('require_email_verification', '1');

        $this->post('/register', [
            'first_name' => 'Awa', 'last_name' => 'Kone', 'phone' => '+22507123456', 'email' => 'awa@exemple.test',
            'password' => 'MotDePasse#2026', 'password_confirmation' => 'MotDePasse#2026',
            'terms' => '1', 'birth_date' => '1990-01-01',
        ]);

        Notification::assertSentTo(User::where('email', 'awa@exemple.test')->firstOrFail(), VerifyEmailQueued::class);
    }

    public function test_le_mot_de_passe_oublie_envoie_l_e_mail_de_reinitialisation(): void
    {
        Notification::fake();
        $u = $this->membre(['email' => 'oubli@exemple.test']);

        $this->post('/forgot-password', ['email' => 'oubli@exemple.test'])->assertRedirect();

        Notification::assertSentTo($u, ResetPasswordQueued::class);
    }

    // ─── Administrateur de production ────────────────────────────────────

    public function test_en_production_le_mot_de_passe_admin_est_obligatoire(): void
    {
        $this->app['env'] = 'production';
        config(['app.admin_password' => null]);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('ADMIN_PASSWORD');
        (new AdminUserSeeder)->run();
    }

    public function test_en_production_l_admin_est_cree_avec_le_mot_de_passe_fourni_et_sans_compte_demo(): void
    {
        $this->app['env'] = 'production';
        config(['app.admin_password' => 'UnMotDePasseSolide#2026']);

        (new AdminUserSeeder)->run();

        $admin = User::where('email', 'admin@attasabook.com')->firstOrFail();
        $this->assertTrue(\Illuminate\Support\Facades\Hash::check('UnMotDePasseSolide#2026', $admin->password));
        $this->assertTrue($admin->hasRole('super-admin'));
        $this->assertDatabaseMissing('users', ['email' => 'demo@attasabook.com']);
    }

    // ─── Supervision ─────────────────────────────────────────────────────

    public function test_sentry_est_charge_mais_inactif_sans_dsn(): void
    {
        $this->assertTrue($this->app->bound('sentry'));
        $this->assertEmpty(config('sentry.dsn'));
        $this->assertNull(app('sentry')->getClient()?->getOptions()->getDsn());
    }
}
