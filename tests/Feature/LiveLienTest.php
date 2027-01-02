<?php

namespace Tests\Feature;

use App\Events\LiveSignal;
use App\Models\Live;
use App\Models\User;
use App\Services\Live\LienDiffuse;
use App\Services\Messaging\ApercuDeLien;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/** Lien diffusé dans un live : reconnaissance du site, sécurité de l'adresse, commandes de l'animateur. */
class LiveLienTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        Event::fake([LiveSignal::class]);
        // Aucune vraie requête : les noms d'essai sont tenus pour publics, sauf « interne.test »
        $this->app->instance(ApercuDeLien::class, new class extends ApercuDeLien {
            public function adressePublique(string $hote): ?string { return $hote === 'interne.test' ? null : '203.0.113.10'; }
        });
        Http::fake([
            '*youtube.com/oembed*' => Http::response(['title' => 'Concert']),
            'https://vm.tiktok.com/abc/' => Http::response('', 301, ['Location' => 'https://www.tiktok.com/@ami/video/7311111111111111111']),
            '*tiktok.com/oembed*' => Http::response([], 404),
            'https://journal.test/article' => Http::response('<html><head><title>Article</title></head></html>', 200, ['Content-Type' => 'text/html']),
            'https://ferme.test/page' => Http::response('<html><head><meta property="og:title" content="Fermé"></head></html>', 200, ['Content-Type' => 'text/html', 'X-Frame-Options' => 'DENY']),
            'https://saut.test/x' => Http::response('', 302, ['Location' => 'https://interne.test/secret']),
            '*' => Http::response('', 404),
        ]);
    }

    private function live(User $host): Live
    {
        return $host->lives()->create(['title' => 'Test', 'privacy' => 'public', 'status' => 'live', 'stream_key' => bin2hex(random_bytes(8)),
            'liveable_type' => User::class, 'liveable_id' => $host->id, 'started_at' => now()]);
    }

    public function test_chaque_sorte_de_lien_trouve_son_lecteur(): void
    {
        $liens = app(LienDiffuse::class);
        $attendu = [
            'https://youtu.be/dQw4w9WgXcQ?t=1m5s' => ['youtube', 'dQw4w9WgXcQ'],
            'Regarde ça https://www.youtube.com/shorts/dQw4w9WgXcQ !' => ['youtube', 'dQw4w9WgXcQ'],
            'https://m.facebook.com/watch/?v=123456789' => ['facebook', null],
            'https://vm.tiktok.com/abc/' => ['tiktok', null],
            'https://www.instagram.com/reel/Cabc123/' => ['iframe', 'https://www.instagram.com/reel/Cabc123/embed/'],
            'https://vimeo.com/76979871' => ['vimeo', null],
            'https://x.com/quelquun/status/1234567890' => ['iframe', null],
            'http://cdn.test/film.mp4' => ['video', 'https://cdn.test/film.mp4'],
            'https://cdn.test/direct.m3u8' => ['hls', null],
            'journal.test/article' => ['iframe', 'https://journal.test/article'],
            'https://ferme.test/page' => ['card', null],
        ];
        foreach ($attendu as $saisie => [$mode, $src]) {
            $lu = $liens->analyser($saisie);
            $this->assertSame($mode, $lu['mode'], $saisie);
            if ($src !== null) $this->assertSame($src, $lu['src'], $saisie);
        }
        $this->assertSame(65, $liens->analyser('https://youtu.be/dQw4w9WgXcQ?t=1m5s')['start']);
        $this->assertSame('Concert', $liens->analyser('https://youtu.be/dQw4w9WgXcQ')['title']);
    }

    public function test_les_adresses_dangereuses_sont_refusees_ou_jamais_visitees(): void
    {
        $liens = app(LienDiffuse::class);
        foreach (['javascript:alert(1)', 'bonjour', 'https://127.0.0.1/x', 'https://moi:secret@exemple.test/', config('app.url').'/admin'] as $mauvais) {
            try { $liens->analyser($mauvais); $this->fail("$mauvais aurait dû être refusé"); }
            catch (ValidationException) { $this->addToAssertionCount(1); }
        }
        // Une redirection vers le réseau interne n'est pas suivie
        $this->assertSame('card', $liens->analyser('https://saut.test/x')['mode']);
        Http::assertNotSent(fn ($r) => str_contains($r->url(), 'interne.test'));
    }

    public function test_seul_l_animateur_diffuse_et_commande_et_tout_le_monde_suit(): void
    {
        [$host, $fan] = User::factory()->count(2)->create();
        $live = $this->live($host);
        $url = 'https://youtu.be/dQw4w9WgXcQ';

        $this->actingAs($fan)->postJson("/live/{$live->id}/lien", ['url' => $url])->assertForbidden();
        $id = $this->actingAs($host)->postJson("/live/{$live->id}/lien", ['url' => $url])->assertOk()->json('lien.id');
        $this->actingAs($host)->patchJson("/live/{$live->id}/lien", ['id' => $id, 'playing' => false, 'position' => 42])->assertOk();
        $this->actingAs($host)->patchJson("/live/{$live->id}/lien", ['id' => 'ancien', 'playing' => true, 'position' => 1])->assertStatus(409);
        Event::assertDispatched(LiveSignal::class, fn ($e) => $e->type === 'lien');

        $vu = $this->actingAs($fan)->getJson("/live/{$live->id}/snapshot")->assertOk()->json('lien');
        $this->assertSame([false, 42], [$vu['playing'], (int) $vu['position']]);
        $this->assertSame('Concert', $live->fresh()->liens[0]['title']);

        $this->actingAs($host)->deleteJson("/live/{$live->id}/lien")->assertOk();
        $this->assertNull($live->fresh()->lien);
    }
}
