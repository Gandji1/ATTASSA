<?php

namespace Tests\Feature;

use App\Jobs\SendPushNotificationJob;
use App\Models\Call;
use App\Models\Conversation;
use App\Models\User;
use App\Services\Calls\CallService;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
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

    public function test_le_telephone_sonne_par_une_notification_dappel_avec_decrocher_et_refuser(): void
    {
        [$appelant, $appele, $conv] = $this->conversation();
        $appele->forceFill(['language' => 'fr'])->save();
        Bus::fake([SendPushNotificationJob::class]);

        $appel = app(CallService::class)->initiate($appelant, $conv, 'audio');

        $push = Bus::dispatchedAfterResponse(SendPushNotificationJob::class)->sole();   // sans file d'attente : immédiat
        $this->assertSame($appele->id, $push->userId);
        $this->assertSame(['appel', 'attasa-appel-'.$appel->id, '/calls/'.$appel->id.'?repondre=1'], [$push->data['kind'], $push->data['tag'], $push->data['answer']]);
        $this->assertSame(['decrocher', 'refuser'], array_column($push->data['actions'], 'action'));

        // « Refuser » depuis la notification : sans session, la signature fait foi
        $this->postJson(str_replace('u='.$appele->id, 'u='.$appelant->id, $push->data['refuse']))->assertForbidden();
        $this->postJson($push->data['refuse'])->assertOk();
        $this->assertSame('declined', $appel->fresh()->status);
        $this->actingAs($appelant)->getJson("/calls/{$appel->id}/status")->assertJsonPath('status', 'declined');
        $this->actingAs($this->membre())->getJson("/calls/{$appel->id}/status")->assertForbidden();
    }

    public function test_un_appel_sans_reponse_coupe_la_sonnerie_et_annonce_lappel_manque(): void
    {
        [$appelant, $appele, $conv] = $this->conversation();
        $appel = app(CallService::class)->initiate($appelant, $conv, 'video');
        $appel->forceFill(['created_at' => now()->subSeconds(CallService::RING_SECONDS + 5)])->save();
        Bus::fake([SendPushNotificationJob::class]);

        app(CallService::class)->expireRinging();

        $push = Bus::dispatchedAfterResponse(SendPushNotificationJob::class)->sole();
        $this->assertSame([$appele->id, 'appel-manque', 'attasa-appel-'.$appel->id], [$push->userId, $push->data['kind'], $push->data['tag']]);
        $this->assertArrayNotHasKey('actions', $push->data);
    }

    public function test_la_page_dappel_decroche_directement_depuis_la_notification(): void
    {
        [$appelant, $appele, $conv] = $this->conversation();
        $appel = app(CallService::class)->initiate($appelant, $conv, 'audio');

        $this->actingAs($appele)->get("/calls/{$appel->id}?repondre=1")->assertOk()->assertSee('answer: true', false);
        $this->actingAs($appelant)->get("/calls/{$appel->id}?repondre=1")->assertOk()->assertSee('answer: false', false)->assertSee('initiator: true', false);
        $this->assertFileExists(public_path('sounds/sonnerie.mp3'));
        $this->assertFileExists(public_path('sounds/retour.mp3'));
    }

    public function test_appel_a_deux_en_liaison_directe_et_mesure_du_delai_au_raccrochage(): void
    {
        [$appelant, , $conv] = $this->conversation();
        $appel = app(CallService::class)->initiate($appelant, $conv, 'video');

        $this->actingAs($appelant)->get("/calls/{$appel->id}")->assertOk()
            ->assertSee('data-vue="distant"', false)->assertSee('data-vue="moi"', false);

        $journal = tempnam(sys_get_temp_dir(), 'appel');
        $avant = ini_set('error_log', $journal);
        $this->actingAs($appelant)->postJson("/calls/{$appel->id}/end", ['voie' => 'direct', 'rtt' => 48, 'delai' => 320, 'sortie' => 'hp'])->assertOk();
        ini_set('error_log', (string) $avant);
        $this->assertStringContainsString('voie=direct aller-retour=48ms voix-apres-decrocher=320ms sortie=hp', file_get_contents($journal));
        unlink($journal);
    }

    public function test_pendant_la_sonnerie_lappele_prepare_la_liaison_sans_pouvoir_ecouter_ni_parler(): void
    {
        \Illuminate\Support\Facades\Http::fake(['*' => \Illuminate\Support\Facades\Http::response([], 200)]);
        [$appelant, $appele, $conv] = $this->conversation();
        $appel = app(CallService::class)->initiate($appelant, $conv, 'audio');
        $this->actingAs($appele)->getJson('/calls/pending')->assertJsonPath('call.duo', true);

        // Sans demander la préparation, on n'entre toujours qu'après avoir décroché
        $this->actingAs($appele)->postJson("/calls/{$appel->id}/token")->assertForbidden();
        $jeton = $this->actingAs($appele)->postJson("/calls/{$appel->id}/token", ['preparation' => true])->assertOk()->json('token');
        $droits = json_decode(base64_decode(strtr(explode('.', $jeton)[1], '-_', '+/')), true)['video'];
        $this->assertFalse($droits['canPublish']);
        $this->assertFalse($droits['canSubscribe']);

        // En décrochant, le serveur d'appels ouvre les droits
        $this->actingAs($appele)->postJson("/calls/{$appel->id}/join", ['preparation' => true])->assertOk()->assertJsonPath('admitted', true);
        \Illuminate\Support\Facades\Http::assertSent(fn ($r) => str_ends_with($r->url(), '/UpdateParticipant')
            && $r['identity'] === 'u'.$appele->id && $r['permission']['canPublish'] === true && $r['permission']['canSubscribe'] === true);
    }
}
