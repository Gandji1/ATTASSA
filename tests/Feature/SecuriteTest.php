<?php

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\User;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Durcissement : fichiers envoyés par les membres, en-têtes, droits. */
class SecuriteTest extends TestCase
{
    use RefreshDatabase;

    private function duo(): array
    {
        $this->seed(RolesSeeder::class);
        Storage::fake('public');
        config(['filesystems.media' => 'public']);
        [$a, $b] = [User::factory()->create(), User::factory()->create()];
        $conv = Conversation::create(['type' => 'private', 'created_by' => $a->id]);
        $conv->participants()->attach([$a->id, $b->id]);
        return [$a, $b, $conv];
    }

    public function test_la_messagerie_refuse_html_svg_et_scripts(): void
    {
        [$a, , $c] = $this->duo();
        $interdits = [
            UploadedFile::fake()->createWithContent('piege.html', '<html><script>alert(document.cookie)</script></html>'),
            UploadedFile::fake()->createWithContent('piege.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'),
            UploadedFile::fake()->createWithContent('piege.php', '<?php system($_GET["c"]); ?>'),
            UploadedFile::fake()->createWithContent('piege.js', 'alert(1)'),
        ];
        foreach ($interdits as $f) {
            $this->actingAs($a)->post('/messages', ['conversation_id' => $c->id, 'attachments' => [$f]], ['Accept' => 'application/json'])
                ->assertStatus(422);
        }
        $this->assertSame([], Storage::disk('public')->allFiles());
        $this->assertSame(0, $c->messages()->count());
    }

    public function test_la_messagerie_accepte_images_pdf_et_audio(): void
    {
        [$a, , $c] = $this->duo();
        foreach ([
            UploadedFile::fake()->image('photo.png'),
            UploadedFile::fake()->createWithContent('doc.pdf', "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF"),
        ] as $f) {
            $this->actingAs($a)->post('/messages', ['conversation_id' => $c->id, 'attachments' => [$f]], ['Accept' => 'application/json'])
                ->assertCreated();
        }
        $this->assertSame(2, $c->messages()->count());
    }

    public function test_un_lien_gif_doit_etre_en_https(): void
    {
        [$a, , $c] = $this->duo();
        $this->actingAs($a)->postJson('/messages', ['conversation_id' => $c->id, 'gif_url' => 'javascript:alert(1)'])->assertStatus(422);
        $this->actingAs($a)->postJson('/messages', ['conversation_id' => $c->id, 'gif_url' => 'http://exemple.test/a.gif'])->assertStatus(422);
        $this->actingAs($a)->postJson('/messages', ['conversation_id' => $c->id, 'gif_url' => 'https://exemple.test/a.gif'])->assertCreated();
    }

    public function test_le_nginx_du_conteneur_isole_les_fichiers_envoyes(): void
    {
        $conf = file_get_contents(base_path('docker/nginx.conf'));
        $this->assertStringContainsString('sandbox', $conf);
        $this->assertStringContainsString('nosniff', $conf);
        $this->assertMatchesRegularExpression('/if \(\$uri !~ "\^\/index\\\\\.php\$"\) \{ return 404; \}/', $conf);
    }

    public function test_les_champs_sensibles_de_l_utilisateur_ne_se_modifient_pas_par_les_formulaires_publics(): void
    {
        $this->seed(RolesSeeder::class);
        $u = User::factory()->create(['is_verified' => false, 'is_banned' => false]);
        $u->assignRole('user');
        foreach (['/profile', '/settings/privacy', '/settings/notifications', '/profile/edit'] as $url) {
            $this->actingAs($u)->putJson($url, ['is_verified' => true, 'is_banned' => false, 'account_type' => 'admin', 'first_name' => 'Zoé']);
        }
        $this->assertFalse((bool) $u->fresh()->is_verified);
        $this->assertNotSame('admin', $u->fresh()->account_type);
        $this->assertFalse($u->fresh()->hasRole('admin'));
    }

    public function test_les_en_tetes_de_securite_sont_poses_par_l_application(): void
    {
        $r = $this->get('/login')->assertOk();
        $r->assertHeader('X-Content-Type-Options', 'nosniff');
        $r->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $r->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
        $this->assertStringContainsString("frame-ancestors 'self'", $r->headers->get('Content-Security-Policy'));
        $r->assertHeaderMissing('Strict-Transport-Security');   // pas de HSTS hors production/HTTPS
    }

    public function test_hsts_uniquement_en_production_et_en_https(): void
    {
        $this->app['env'] = 'production';
        $r = $this->get('https://exemple.test/login');
        $this->assertStringContainsString('max-age=31536000', (string) $r->headers->get('Strict-Transport-Security'));
    }
}
