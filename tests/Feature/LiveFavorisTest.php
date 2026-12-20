<?php

namespace Tests\Feature;

use App\Events\LiveMessageEvent;
use App\Events\LiveReactionEvent;
use App\Events\LiveSignal;
use App\Events\LiveStateChanged;
use App\Models\Live;
use App\Models\LiveFavorite;
use App\Models\User;
use App\Models\UserBlock;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/** Favoris des lives, compteurs affichés à l'hôte (favoris, commentaires) et rafales de « J'aime ». */
class LiveFavorisTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        Cache::flush();
        config(['services.livekit' => ['url' => 'wss://lk.test', 'api_url' => null, 'api_key' => 'APItestkey',
            'api_secret' => 'secret-de-test-assez-long-pour-hs256-0123456789', 'token_ttl' => 7200, 'call_room_max' => 12]]);
        Event::fake([LiveStateChanged::class, LiveSignal::class, LiveReactionEvent::class, LiveMessageEvent::class]);
        \Illuminate\Support\Facades\Http::fake();
    }

    private function live(User $host, string $privacy = 'public', string $status = 'live'): Live
    {
        return $host->lives()->create([
            'title' => 'Test', 'privacy' => $privacy, 'status' => $status, 'stream_key' => bin2hex(random_bytes(8)),
            'liveable_type' => User::class, 'liveable_id' => $host->id, 'started_at' => $status === 'live' ? now() : null,
        ]);
    }

    public function test_un_spectateur_met_un_live_en_favori_puis_le_retire(): void
    {
        $host = User::factory()->create(); $fan = User::factory()->create(); $live = $this->live($host);

        $this->actingAs($fan)->postJson("/live/{$live->id}/favorite")->assertOk()->assertJson(['favorite' => true, 'count' => 1]);
        $this->assertTrue($live->isFavoriteOf($fan));
        Event::assertDispatched(LiveSignal::class, fn ($e) => $e->type === 'favorites' && $e->data['count'] === 1);

        $this->actingAs($fan)->postJson("/live/{$live->id}/favorite")->assertOk()->assertJson(['favorite' => false, 'count' => 0]);
        $this->assertSame(0, LiveFavorite::count());
    }

    public function test_le_compteur_de_favoris_compte_chaque_spectateur_une_fois(): void
    {
        $host = User::factory()->create(); $live = $this->live($host);
        foreach (User::factory()->count(3)->create() as $u) {
            $this->actingAs($u)->postJson("/live/{$live->id}/favorite")->assertOk();
            $this->actingAs($u)->postJson("/live/{$live->id}/favorite")->assertOk();   // retire
            $this->actingAs($u)->postJson("/live/{$live->id}/favorite")->assertOk();   // remet
        }
        $this->assertSame(3, $live->favorites()->count());
    }

    public function test_l_hote_ne_peut_pas_mettre_son_propre_live_en_favori(): void
    {
        $host = User::factory()->create(); $live = $this->live($host);
        $this->actingAs($host)->postJson("/live/{$live->id}/favorite")->assertStatus(422);
        $this->assertSame(0, LiveFavorite::count());
    }

    public function test_un_live_inaccessible_ne_peut_pas_etre_mis_en_favori(): void
    {
        $host = User::factory()->create(); $intrus = User::factory()->create();
        $prive = $this->live($host, 'only_me');
        $this->actingAs($intrus)->postJson("/live/{$prive->id}/favorite")->assertForbidden();

        $public = $this->live($host);
        UserBlock::create(['blocker_id' => $host->id, 'blocked_id' => $intrus->id]);
        $this->actingAs($intrus)->postJson("/live/{$public->id}/favorite")->assertForbidden();
        $this->assertSame(0, LiveFavorite::count());
    }

    public function test_le_snapshot_et_le_bilan_donnent_favoris_et_commentaires(): void
    {
        $host = User::factory()->create(); $fan = User::factory()->create(); $live = $this->live($host);
        $this->actingAs($fan)->postJson("/live/{$live->id}/favorite")->assertOk();
        $this->actingAs($fan)->postJson("/live/{$live->id}/message", ['message' => 'Bonjour !'])->assertOk();
        $this->actingAs($fan)->postJson("/live/{$live->id}/message", ['message' => 'Super live'])->assertOk();

        $this->actingAs($host)->getJson("/live/{$live->id}/snapshot")->assertOk()->assertJson(['favorites' => 1, 'comments' => 2]);

        $r = $this->actingAs($host)->postJson("/live/{$live->id}/end")->assertOk();
        $this->assertSame(1, $r->json('summary.favorites'));
        $this->assertSame(2, $r->json('summary.comments'));
    }

    public function test_la_page_du_live_expose_l_etat_favori_et_la_colonne_d_actions(): void
    {
        $host = User::factory()->create(); $fan = User::factory()->create(); $live = $this->live($host);
        $this->actingAs($fan)->postJson("/live/{$live->id}/favorite")->assertOk();

        $this->actingAs($fan)->get("/live/{$live->id}")->assertOk()
            ->assertSee('lv-rail', false)->assertSee('toggleFavorite()', false)->assertSee('favorite: true', false)->assertDontSee('lv-stats', false);
        $this->actingAs($host)->get("/live/{$live->id}")->assertOk()
            ->assertSee('lv-stats', false)->assertSee('toggleMirror()', false)->assertSee('flipCamera()', false)->assertDontSee('toggleFavorite()', false);
    }

    public function test_les_favoris_alimentent_l_onglet_et_les_notifications_du_prochain_direct(): void
    {
        $host = User::factory()->create(); $fan = User::factory()->create(); $autre = User::factory()->create();
        $ancien = $this->live($host, 'public', 'ended');
        LiveFavorite::create(['live_id' => $ancien->id, 'user_id' => $fan->id]);

        // L'onglet « Favoris » du nouveau live de ce même hôte
        $nouveau = $this->live($host);
        $this->actingAs($fan)->get('/live')->assertOk()->assertSee('lv-card-fav', false);
        $this->actingAs($autre)->get('/live')->assertOk()->assertDontSee('lv-card-fav', false);

        // Notification « est en direct » envoyée au favori même sans lien d'amitié ni d'abonnement
        \App\Jobs\NotifyLiveStarted::dispatchSync($nouveau->id);
        $this->assertSame(1, $fan->notifications()->where('type', \App\Notifications\LiveStarted::class)->count());
        $this->assertSame(0, $autre->notifications()->where('type', \App\Notifications\LiveStarted::class)->count());
    }

    public function test_les_rafales_de_j_aime_comptent_et_ne_sont_pas_limitees_trop_tot(): void
    {
        $host = User::factory()->create(); $fan = User::factory()->create(); $live = $this->live($host);
        for ($i = 0; $i < 30; $i++) {
            $this->actingAs($fan)->postJson("/live/{$live->id}/react", ['type' => 'love', 'count' => 30])->assertOk();
        }
        $this->assertSame(900, (int) $live->fresh()->reactions_count);
        $this->actingAs($fan)->postJson("/live/{$live->id}/react", ['type' => 'love', 'count' => 31])->assertStatus(422);
    }

    public function test_studio_propose_deux_cameras_et_echange(): void
    {
        $u = \App\Models\User::factory()->create();
        $html = $this->actingAs($u)->get('/live/create')->assertOk()->getContent();
        $this->assertStringContainsString('Utiliser les deux caméras', $html);
        $this->assertStringContainsString('Échanger les deux caméras', $html);
        $this->assertStringContainsString('id="i-dual-cam"', $html);
    }
}
