<?php

namespace Tests\Feature;

use App\Models\Live;
use App\Models\User;
use Database\Seeders\RolesSeeder;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Partage de l'écran d'un téléphone : code à usage unique échangé par l'application contre un jeton limité. */
class LiveEcranTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'secret-de-test-0123456789-0123456789';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        config(['services.livekit.url' => 'wss://video.test', 'services.livekit.api_url' => 'https://video.test', 'services.livekit.api_key' => 'cle', 'services.livekit.api_secret' => self::SECRET]);
        Http::fake();
    }

    private function live(User $host): Live
    {
        return $host->lives()->create(['title' => 'Mon live', 'privacy' => 'public', 'status' => 'live', 'stream_key' => bin2hex(random_bytes(8)),
            'liveable_type' => User::class, 'liveable_id' => $host->id, 'started_at' => now()]);
    }

    public function test_le_code_ne_sert_qu_une_fois_et_donne_un_jeton_qui_ne_peut_qu_emettre(): void
    {
        $host = User::factory()->create();
        $live = $this->live($host);

        $this->actingAs(User::factory()->create())->postJson(route('lives.ecran.code', $live))->assertForbidden();
        $code = $this->actingAs($host)->postJson(route('lives.ecran.code', $live))->assertOk()->json('code');
        $this->app['auth']->forgetGuards(); // l'application n'a pas la session de la personne

        $reponse = $this->postJson(route('lives.ecran.echange'), ['code' => $code])->assertOk()->assertJsonPath('chemin', '/live/'.$live->id);
        $jeton = JWT::decode($reponse->json('token'), new Key(self::SECRET, 'HS256'));
        $this->assertSame('u'.$host->id.':screen', $jeton->sub);
        $this->assertSame('live-'.$live->id, $jeton->video->room);
        $this->assertFalse($jeton->video->canSubscribe);
        $this->assertSame(['screen_share', 'screen_share_audio', 'microphone'], $jeton->video->canPublishSources);
        $this->assertFalse(isset($jeton->video->roomAdmin));

        $this->postJson(route('lives.ecran.echange'), ['code' => $code])->assertStatus(410);
    }

    public function test_un_live_termine_ne_se_partage_plus_et_seul_l_animateur_arrete_le_partage(): void
    {
        $host = User::factory()->create();
        $live = $this->live($host);
        $code = $this->actingAs($host)->postJson(route('lives.ecran.code', $live))->json('code');

        $this->actingAs(User::factory()->create())->deleteJson(route('lives.ecran.destroy', $live))->assertForbidden();
        $this->actingAs($host)->deleteJson(route('lives.ecran.destroy', $live))->assertOk();
        Http::assertSent(fn ($r) => str_ends_with($r->url(), 'RemoveParticipant') && $r['identity'] === 'u'.$host->id.':screen');

        $live->update(['status' => 'ended']);
        $this->postJson(route('lives.ecran.echange'), ['code' => $code])->assertStatus(409);
    }
}
