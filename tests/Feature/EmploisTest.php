<?php

namespace Tests\Feature;

use App\Models\Job;
use App\Models\JobApplication;
use App\Models\Page;
use App\Models\PageAdmin;
use App\Models\Report;
use App\Models\User;
use App\Models\UserBlock;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Emplois : publication par l'équipe de page, visibilité, candidatures, suivi par le recruteur, CV privés. */
class EmploisTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        Storage::fake(private_disk());
        Storage::fake(media_disk());
    }

    private function membre(): User
    {
        $u = User::factory()->create();
        $u->assignRole('user');
        return $u;
    }

    private function page(User $owner, array $a = []): Page
    {
        return Page::create(array_merge(['user_id' => $owner->id, 'name' => 'Acme', 'slug' => 'acme-'.uniqid(), 'category' => 'x', 'is_published' => true], $a));
    }

    private function offre(User $poster, Page $page, array $a = []): Job
    {
        return Job::create(array_merge([
            'page_id' => $page->id, 'user_id' => $poster->id, 'title' => 'Développeur', 'description' => 'Coder',
            'type' => 'full_time', 'is_active' => true,
        ], $a));
    }

    private function payload(Page $page, array $extra = []): array
    {
        return array_merge(['page_id' => $page->id, 'title' => 'Comptable', 'description' => 'Tenir les comptes', 'type' => 'contract'], $extra);
    }

    public function test_publication_reservee_a_l_equipe_editoriale(): void
    {
        $owner = $this->membre(); $editor = $this->membre(); $analyst = $this->membre(); $tiers = $this->membre();
        $page = $this->page($owner);
        PageAdmin::create(['page_id' => $page->id, 'user_id' => $editor->id, 'role' => 'editor']);
        PageAdmin::create(['page_id' => $page->id, 'user_id' => $analyst->id, 'role' => 'analyst']);

        $this->actingAs($tiers)->postJson('/jobs', $this->payload($page))->assertForbidden();
        $this->actingAs($analyst)->postJson('/jobs', $this->payload($page))->assertForbidden();
        $r = $this->actingAs($editor)->postJson('/jobs', $this->payload($page, ['requirements' => "- Bac+3\n- 2 ans d'expérience", 'benefits' => 'Mutuelle', 'is_remote' => true, 'salary_min' => 200000, 'salary_max' => 400000]))->assertCreated();
        $job = Job::findOrFail($r->json('job_id'));
        $this->assertSame($editor->id, $job->user_id);
        $this->assertSame(['Bac+3', "2 ans d'expérience"], $job->requirements);
        $this->assertSame(['Mutuelle'], $job->benefits);
        $this->assertTrue($job->is_remote);

        // Validation
        $this->actingAs($owner)->postJson('/jobs', $this->payload($page, ['type' => 'inconnu']))->assertStatus(422);
        $this->actingAs($owner)->postJson('/jobs', $this->payload($page, ['title' => '']))->assertStatus(422);
        $this->actingAs($owner)->postJson('/jobs', $this->payload($page, ['salary_min' => 500, 'salary_max' => 100]))->assertStatus(422);
        $this->actingAs($owner)->postJson('/jobs', $this->payload($page, ['expires_at' => now()->subDay()->toDateString()]))->assertStatus(422);
        // Page non publiée / bannie
        $draft = $this->page($owner, ['is_published' => false]);
        $this->actingAs($owner)->postJson('/jobs', $this->payload($draft))->assertStatus(422);
        $this->actingAs($owner)->get('/jobs/create')->assertOk();
        // Sans page, on est conduit vers la création d'une page plutôt que sur une erreur
        $this->actingAs($tiers)->get('/jobs/create')->assertRedirect(route('pages.create'));
    }

    public function test_modification_fermeture_reouverture_suppression(): void
    {
        $owner = $this->membre(); $analyst = $this->membre(); $tiers = $this->membre();
        $page = $this->page($owner);
        PageAdmin::create(['page_id' => $page->id, 'user_id' => $analyst->id, 'role' => 'analyst']);
        $job = $this->offre($owner, $page);

        $this->actingAs($tiers)->putJson('/jobs/'.$job->id, ['title' => 'X', 'description' => 'Y', 'type' => 'contract'])->assertForbidden();
        $this->actingAs($analyst)->postJson('/jobs/'.$job->id.'/close')->assertForbidden();
        $this->actingAs($tiers)->get('/jobs/'.$job->id.'/edit')->assertForbidden();
        $this->actingAs($owner)->get('/jobs/'.$job->id.'/edit')->assertOk()->assertSee('Développeur');
        $this->actingAs($owner)->putJson('/jobs/'.$job->id, ['title' => 'Dev senior', 'description' => 'Coder bien', 'type' => 'full_time'])->assertOk();
        $this->assertSame('Dev senior', $job->fresh()->title);
        // La page ne peut pas être changée à la modification
        $this->actingAs($owner)->putJson('/jobs/'.$job->id, ['page_id' => $this->page($owner)->id, 'title' => 'a', 'description' => 'b', 'type' => 'contract'])->assertStatus(422);

        $this->actingAs($owner)->postJson('/jobs/'.$job->id.'/close')->assertOk();
        $this->assertFalse($job->fresh()->is_active);
        // Fermée : disparaît de la liste et du détail public
        $this->actingAs($tiers)->get('/jobs')->assertDontSee('Dev senior');
        $this->actingAs($tiers)->get('/jobs/'.$job->id)->assertNotFound();
        $this->actingAs($owner)->get('/jobs/'.$job->id)->assertOk()->assertSee('fermée');
        $this->actingAs($tiers)->postJson('/jobs/'.$job->id.'/apply')->assertStatus(422);

        $this->actingAs($owner)->postJson('/jobs/'.$job->id.'/reopen')->assertOk();
        $this->assertTrue($job->fresh()->is_active);
        $this->actingAs($tiers)->get('/jobs/'.$job->id)->assertOk();

        // Offre expirée : rouvrir exige une nouvelle date
        $job->update(['is_active' => false, 'expires_at' => now()->subDay()]);
        $this->actingAs($owner)->postJson('/jobs/'.$job->id.'/reopen')->assertStatus(422);
        $this->actingAs($owner)->postJson('/jobs/'.$job->id.'/reopen', ['expires_at' => now()->addMonth()->toDateString()])->assertOk();
        $this->assertTrue($job->fresh()->isOpen());

        $this->actingAs($tiers)->deleteJson('/jobs/'.$job->id)->assertForbidden();
        $this->actingAs($owner)->deleteJson('/jobs/'.$job->id)->assertOk();
        $this->assertSoftDeleted($job);
    }

    public function test_visibilite_liste_filtres_et_blocages(): void
    {
        $owner = $this->membre(); $a = $this->membre(); $bloque = $this->membre();
        UserBlock::create(['blocker_id' => $owner->id, 'blocked_id' => $bloque->id]);
        $page = $this->page($owner);
        $banned = $this->page($owner, ['is_banned' => true, 'name' => 'Bannie']);
        $this->offre($owner, $page, ['title' => 'Comptable', 'location' => 'Abidjan', 'type' => 'contract', 'salary_max' => 300000]);
        $this->offre($owner, $page, ['title' => 'Designer', 'location' => 'Dakar', 'is_remote' => true, 'type' => 'freelance', 'salary_max' => 800000]);
        $this->offre($owner, $page, ['title' => 'Expirée', 'expires_at' => now()->subDay()]);
        $this->offre($owner, $page, ['title' => 'Inactive', 'is_active' => false]);
        $this->offre($owner, $banned, ['title' => 'Page-bannie']);

        $this->actingAs($a)->get('/jobs')->assertSee('Comptable')->assertSee('Designer')->assertDontSee('Expirée')->assertDontSee('Inactive')->assertDontSee('Page-bannie');
        $this->actingAs($a)->get('/jobs?q=compt')->assertSee('Comptable')->assertDontSee('Designer');
        $this->actingAs($a)->get('/jobs?location=dakar')->assertSee('Designer')->assertDontSee('Comptable');
        $this->actingAs($a)->get('/jobs?type=freelance')->assertSee('Designer')->assertDontSee('Comptable');
        $this->actingAs($a)->get('/jobs?remote=1')->assertSee('Designer')->assertDontSee('Comptable');
        $this->actingAs($a)->get('/jobs?salary_min=500000')->assertSee('Designer')->assertDontSee('Comptable');
        $this->actingAs($a)->get('/jobs?sort=salary')->assertOk();
        $this->actingAs($a)->get('/jobs?type=zzz')->assertStatus(302);
        // Blocage : l'auteur et le bloqué ne se voient pas
        $this->actingAs($bloque)->get('/jobs')->assertDontSee('Comptable');
        $job = Job::where('title', 'Comptable')->first();
        $this->actingAs($bloque)->get('/jobs/'.$job->id)->assertNotFound();
        $this->actingAs($bloque)->postJson('/jobs/'.$job->id.'/apply')->assertNotFound();
        $banJob = Job::where('title', 'Page-bannie')->first();
        $this->actingAs($a)->get('/jobs/'.$banJob->id)->assertNotFound();
    }

    public function test_candidature_regles_notifications_et_compteur(): void
    {
        $owner = $this->membre(); $editor = $this->membre(); $a = $this->membre();
        $page = $this->page($owner);
        PageAdmin::create(['page_id' => $page->id, 'user_id' => $editor->id, 'role' => 'editor']);
        $job = $this->offre($editor, $page);

        // L'équipe de la page ne postule pas à ses propres offres
        $this->actingAs($owner)->postJson('/jobs/'.$job->id.'/apply')->assertStatus(422);
        $this->actingAs($editor)->postJson('/jobs/'.$job->id.'/apply')->assertStatus(422);
        // Validation
        $this->actingAs($a)->postJson('/jobs/'.$job->id.'/apply', ['cover_letter' => str_repeat('a', 3001)])->assertStatus(422);
        $this->actingAs($a)->postJson('/jobs/'.$job->id.'/apply', ['cv' => UploadedFile::fake()->create('cv.exe', 10, 'application/x-msdownload')])->assertStatus(422);

        $r = $this->actingAs($a)->postJson('/jobs/'.$job->id.'/apply', ['cover_letter' => 'Motivé', 'cv' => UploadedFile::fake()->create('cv.pdf', 50, 'application/pdf')])->assertCreated();
        $app = JobApplication::findOrFail($r->json('application_id'));
        $this->assertSame('applied', $app->status);
        $this->assertSame(1, $job->fresh()->applications_count);
        $this->assertSame(1, $editor->notifications()->where('type', \App\Notifications\JobApplicationReceived::class)->count());
        $this->assertSame(1, $owner->notifications()->count());     // propriétaire de la page prévenu aussi
        // Une seule candidature par offre
        $this->actingAs($a)->postJson('/jobs/'.$job->id.'/apply')->assertStatus(422);
        $this->assertSame(1, $job->fresh()->applications_count);
        // Offre fermée
        $job->update(['is_active' => false]);
        $this->actingAs($this->membre())->postJson('/jobs/'.$job->id.'/apply')->assertStatus(422);
        // Le candidat voit toujours l'offre à laquelle il a postulé, même fermée
        $this->actingAs($a)->get('/jobs/'.$job->id)->assertOk()->assertSee('candidature a été envoyée');
    }

    public function test_suivi_des_candidatures_par_le_recruteur(): void
    {
        $owner = $this->membre(); $editor = $this->membre(); $analyst = $this->membre(); $a = $this->membre();
        $page = $this->page($owner);
        PageAdmin::create(['page_id' => $page->id, 'user_id' => $editor->id, 'role' => 'editor']);
        PageAdmin::create(['page_id' => $page->id, 'user_id' => $analyst->id, 'role' => 'analyst']);
        $job = $this->offre($owner, $page);
        $app = JobApplication::create(['job_id' => $job->id, 'user_id' => $a->id, 'cover_letter' => 'Bonjour', 'status' => 'applied']);

        // Droits : candidat, analyste et tiers ne pilotent pas la candidature
        $this->actingAs($a)->putJson('/job-applications/'.$app->id, ['status' => 'hired'])->assertForbidden();
        $this->actingAs($analyst)->putJson('/job-applications/'.$app->id, ['status' => 'hired'])->assertForbidden();
        $this->actingAs($this->membre())->putJson('/job-applications/'.$app->id, ['status' => 'hired'])->assertForbidden();
        $this->actingAs($editor)->putJson('/job-applications/'.$app->id, ['status' => 'zzz'])->assertStatus(422);

        // Un éditeur de la page (≠ auteur de l'offre) gère les candidatures
        $this->actingAs($editor)->putJson('/job-applications/'.$app->id, ['status' => 'interview', 'recruiter_note' => 'Bon profil'])->assertOk()->assertJson(['status' => 'interview']);
        $app->refresh();
        $this->assertSame('Bon profil', $app->recruiter_note);
        $this->assertNotNull($app->status_changed_at);
        $this->assertSame(1, $a->notifications()->count());
        // « Vue » automatique ne fait pas reculer une candidature avancée
        $this->actingAs($editor)->putJson('/job-applications/'.$app->id, ['status' => 'viewed'])->assertOk()->assertJson(['status' => 'interview']);
        $this->assertSame(1, $a->notifications()->count());
        // Même statut : pas de notification en double
        $this->actingAs($editor)->putJson('/job-applications/'.$app->id, ['status' => 'interview'])->assertOk();
        $this->assertSame(1, $a->notifications()->count());
        // La note interne n'est jamais montrée au candidat
        $this->actingAs($a)->get('/jobs/applications')->assertOk()->assertDontSee('Bon profil')->assertSee('Entretien');

        // Espace recruteur : l'équipe voit les candidatures, filtre par statut/offre
        $this->actingAs($editor)->get('/jobs/recruiter')->assertOk()->assertSee($a->full_name)->assertSee('Bon profil', false);
        $this->actingAs($editor)->get('/jobs/recruiter?status=hired')->assertOk()->assertDontSee($a->full_name);
        $this->actingAs($a)->get('/jobs/recruiter')->assertOk()->assertDontSee('Bonjour');
    }

    public function test_cv_prive_et_marquage_vue(): void
    {
        $owner = $this->membre(); $editor = $this->membre(); $a = $this->membre(); $tiers = $this->membre(); $analyst = $this->membre();
        $page = $this->page($owner);
        PageAdmin::create(['page_id' => $page->id, 'user_id' => $editor->id, 'role' => 'editor']);
        PageAdmin::create(['page_id' => $page->id, 'user_id' => $analyst->id, 'role' => 'analyst']);
        $job = $this->offre($owner, $page);
        $app = JobApplication::findOrFail($this->actingAs($a)->postJson('/jobs/'.$job->id.'/apply', ['cv' => UploadedFile::fake()->create('cv.pdf', 20, 'application/pdf')])->json('application_id'));
        $this->assertTrue(Storage::disk(private_disk())->exists($app->cv_path));

        $this->actingAs($tiers)->get('/job-applications/'.$app->id.'/cv')->assertForbidden();
        $this->actingAs($analyst)->get('/job-applications/'.$app->id.'/cv')->assertForbidden();
        $this->actingAs($a)->get('/job-applications/'.$app->id.'/cv')->assertOk();
        $this->assertSame('applied', $app->fresh()->status);          // le candidat ne se « marque » pas comme vu
        $this->actingAs($editor)->get('/job-applications/'.$app->id.'/cv')->assertOk();
        $this->assertSame('viewed', $app->fresh()->status);
        $this->assertSame(1, $a->notifications()->count());
    }

    public function test_retrait_de_candidature(): void
    {
        $owner = $this->membre(); $a = $this->membre(); $b = $this->membre();
        $job = $this->offre($owner, $this->page($owner));
        $app = JobApplication::findOrFail($this->actingAs($a)->postJson('/jobs/'.$job->id.'/apply', ['cv' => UploadedFile::fake()->create('cv.pdf', 20, 'application/pdf')])->json('application_id'));
        $this->actingAs($b)->postJson('/jobs/'.$job->id.'/apply')->assertCreated();
        $this->assertSame(2, $job->fresh()->applications_count);
        $path = $app->cv_path;

        $this->actingAs($b)->deleteJson('/job-applications/'.$app->id)->assertForbidden();
        $this->actingAs($a)->deleteJson('/job-applications/'.$app->id)->assertOk();
        $this->assertDatabaseMissing('job_applications', ['id' => $app->id]);
        $this->assertFalse(Storage::disk(private_disk())->exists($path));    // le CV est supprimé avec la candidature
        $this->assertSame(1, $job->fresh()->applications_count);
        // Après retrait on peut repostuler
        $this->actingAs($a)->postJson('/jobs/'.$job->id.'/apply')->assertCreated();

        // Retenue : irrévocable
        $app2 = JobApplication::where('user_id', $b->id)->first();
        $app2->update(['status' => 'hired']);
        $this->actingAs($b)->deleteJson('/job-applications/'.$app2->id)->assertStatus(422);
    }

    public function test_offre_supprimee_ne_casse_pas_les_candidatures(): void
    {
        $owner = $this->membre(); $a = $this->membre();
        $job = $this->offre($owner, $this->page($owner));
        $this->actingAs($a)->postJson('/jobs/'.$job->id.'/apply')->assertCreated();
        $this->actingAs($owner)->deleteJson('/jobs/'.$job->id)->assertOk();
        $this->actingAs($a)->get('/jobs/applications')->assertOk();
        $this->actingAs($owner)->get('/jobs/recruiter')->assertOk();
    }

    public function test_signalement_d_une_offre(): void
    {
        $owner = $this->membre(); $a = $this->membre();
        $job = $this->offre($owner, $this->page($owner));
        $this->actingAs($a)->postJson('/reports', ['reportable_type' => Job::class, 'reportable_id' => $job->id, 'reason' => 'scam'])->assertCreated();
        $this->assertSame(1, Report::count());
        $this->actingAs($owner)->postJson('/reports', ['reportable_type' => Job::class, 'reportable_id' => $job->id, 'reason' => 'scam'])->assertStatus(422);
    }
}
