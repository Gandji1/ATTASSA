<?php

namespace Tests\Feature;

use App\Models\Call;
use App\Models\Conversation;
use App\Models\User;
use App\Services\Calls\CallService;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Sonnerie des appels.
 *
 * L'appel entrant arrive normalement par le temps réel (Reverb). Quand celui-ci
 * n'est pas joignable — ou quand l'onglet vient seulement de s'ouvrir — rien ne
 * sonnait chez la personne appelée. Le navigateur interroge donc aussi
 * /calls/pending, et c'est ce filet de sécurité que ces tests protègent.
 */
class AppelsSonnerieTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        config(['services.livekit' => [
            'url' => 'wss://lk.test', 'api_url' => null, 'api_key' => 'APItestkey',
            'api_secret' => 'secretsecretsecretsecretsecret32', 'call_room_max' => 12,
        ]]);
    }

    private function membre(): User
    {
        $u = User::factory()->create();
        $u->assignRole('user');

        return $u;
    }

    /** @return array{0: User, 1: User, 2: Conversation} */
    private function conversation(): array
    {
        $a = $this->membre();
        $b = $this->membre();
        $conv = Conversation::create(['type' => 'private', 'created_by' => $a->id]);
        $conv->participants()->attach([$a->id => ['joined_at' => now()], $b->id => ['joined_at' => now()]]);

        return [$a, $b, $conv];
    }

    public function test_la_personne_appelee_voit_lappel_en_attente(): void
    {
        [$appelant, $appele, $conv] = $this->conversation();
        $appel = app(CallService::class)->initiate($appelant, $conv, 'audio');

        $this->actingAs($appele)->getJson('/calls/pending')
            ->assertOk()
            ->assertJsonPath('call.id', $appel->id)
            ->assertJsonPath('call.type', 'audio')
            ->assertJsonPath('call.initiator.name', $appelant->full_name);
    }

    public function test_lappelant_ne_se_voit_pas_appeler_lui_meme(): void
    {
        [$appelant, , $conv] = $this->conversation();
        app(CallService::class)->initiate($appelant, $conv, 'video');

        $this->actingAs($appelant)->getJson('/calls/pending')
            ->assertOk()
            ->assertJsonPath('call', null);
    }

    public function test_une_sonnerie_trop_ancienne_nest_plus_proposee(): void
    {
        [$appelant, $appele, $conv] = $this->conversation();
        $appel = app(CallService::class)->initiate($appelant, $conv, 'audio');

        // Au-delà de la durée de sonnerie, l'appel est manqué : le téléphone doit se taire.
        $appel->forceFill(['created_at' => now()->subSeconds(CallService::RING_SECONDS + 5)])->save();

        $this->actingAs($appele)->getJson('/calls/pending')
            ->assertOk()
            ->assertJsonPath('call', null);
    }

    public function test_un_appel_deja_decroche_ne_sonne_plus(): void
    {
        [$appelant, $appele, $conv] = $this->conversation();
        $appel = app(CallService::class)->initiate($appelant, $conv, 'audio');

        app(CallService::class)->accept($appel, $appele);

        $this->actingAs($appele)->getJson('/calls/pending')
            ->assertOk()
            ->assertJsonPath('call', null);
    }

    public function test_une_personne_etrangere_a_la_conversation_ne_voit_rien(): void
    {
        [$appelant, , $conv] = $this->conversation();
        app(CallService::class)->initiate($appelant, $conv, 'audio');

        $this->actingAs($this->membre())->getJson('/calls/pending')
            ->assertOk()
            ->assertJsonPath('call', null);
    }

    public function test_un_visiteur_non_connecte_na_pas_acces(): void
    {
        $this->getJson('/calls/pending')->assertUnauthorized();
    }

    public function test_lappel_video_est_signale_comme_tel(): void
    {
        [$appelant, $appele, $conv] = $this->conversation();
        app(CallService::class)->initiate($appelant, $conv, 'video');

        $this->actingAs($appele)->getJson('/calls/pending')
            ->assertOk()
            ->assertJsonPath('call.type', 'video');
    }

    public function test_les_boutons_appel_audio_et_video_sont_dans_la_conversation(): void
    {
        [$appelant, , $conv] = $this->conversation();

        $this->actingAs($appelant)->get(route('messages.show', $conv))
            ->assertOk()
            ->assertSee("type:'audio'", false)
            ->assertSee("type:'video'", false);
    }

    public function test_sans_livekit_lappel_est_refuse_avec_un_message_clair(): void
    {
        config(['services.livekit.url' => null, 'services.livekit.api_key' => null, 'services.livekit.api_secret' => null]);
        [$appelant, , $conv] = $this->conversation();

        $this->actingAs($appelant)
            ->postJson('/calls', ['conversation_id' => $conv->id, 'type' => 'audio'])
            ->assertStatus(503);

        $this->assertSame(0, Call::count(), 'Aucun appel ne doit rester en base quand le service est indisponible.');
    }
}
