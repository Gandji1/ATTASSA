<?php

namespace Tests\Feature;

use App\Events\CallStarted;
use App\Events\CallStatusChanged;
use App\Events\LiveStateChanged;
use App\Models\Call;
use App\Models\Conversation;
use App\Models\Friendship;
use App\Models\Live;
use App\Models\User;
use App\Models\UserBlock;
use App\Services\LiveKit\LiveKitService;
use Database\Seeders\RolesSeeder;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Jetons LiveKit, lives (hôte / invités / spectateurs), appels, webhook signé. */
class LiveKitTest extends TestCase
{
    use RefreshDatabase;

    private const KEY = 'APItestkey';
    private const SECRET = 'secret-de-test-assez-long-pour-hs256-0123456789';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        config(['services.livekit' => [
            'url' => 'wss://lk.test', 'api_url' => null, 'api_key' => self::KEY, 'api_secret' => self::SECRET,
            'token_ttl' => 7200, 'call_room_max' => 12,
        ]]);
        Event::fake([LiveStateChanged::class, CallStarted::class, CallStatusChanged::class]);
    }

    private function claims(string $jwt): array
    {
        return json_decode(json_encode(JWT::decode($jwt, new Key(self::SECRET, 'HS256'))), true);
    }

    private function amis(User $a, User $b): void
    {
        Friendship::create(['sender_id' => $a->id, 'receiver_id' => $b->id, 'status' => 'accepted']);
    }

    private function live(User $host, string $privacy = 'public', string $status = 'live'): Live
    {
        return $host->lives()->create([
            'title' => 'Test', 'privacy' => $privacy, 'status' => $status, 'stream_key' => bin2hex(random_bytes(8)),
            'liveable_type' => User::class, 'liveable_id' => $host->id, 'started_at' => $status === 'live' ? now() : null,
        ]);
    }

    private function webhook(array $payload, ?string $secret = null, ?string $body = null): \Illuminate\Testing\TestResponse
    {
        $body ??= json_encode($payload);
        $jwt = JWT::encode(['iss' => self::KEY, 'nbf' => time(), 'exp' => time() + 300, 'sha256' => base64_encode(hash('sha256', $body, true))], $secret ?? self::SECRET, 'HS256');
        return $this->call('POST', '/webhooks/livekit', [], [], [], ['HTTP_AUTHORIZATION' => $jwt, 'CONTENT_TYPE' => 'application/webhook+json'], $body);
    }

    // ── Jetons ──────────────────────────────────────────────────────────────

    public function test_jeton_hote_peut_publier_et_spectateur_non(): void
    {
        [$host, $spec] = [User::factory()->create(), User::factory()->create()];
        $live = $this->live($host);

        $h = $this->actingAs($host)->postJson("/live/{$live->id}/token")->assertOk()->json();
        $this->assertSame('host', $h['role']);
        $this->assertSame('wss://lk.test', $h['url']);
        $c = $this->claims($h['token']);
        $this->assertSame(self::KEY, $c['iss']);
        $this->assertSame('u'.$host->id, $c['sub']);
        $this->assertSame('live-'.$live->id, $c['video']['room']);
        $this->assertTrue($c['video']['canPublish']);
        $this->assertTrue($c['video']['roomJoin']);
        $this->assertGreaterThan(time(), $c['exp']);

        $s = $this->actingAs($spec)->postJson("/live/{$live->id}/token")->assertOk()->json();
        $this->assertSame('viewer', $s['role']);
        $v = $this->claims($s['token'])['video'];
        $this->assertFalse($v['canPublish']);
        $this->assertFalse($v['canPublishData']);
        $this->assertTrue($v['canSubscribe']);
        $this->assertArrayNotHasKey('roomAdmin', $v);
    }

    public function test_jeton_refuse_selon_confidentialite_blocage_et_etat(): void
    {
        [$host, $ami, $inconnu, $bloque] = User::factory()->count(4)->create();
        $this->amis($host, $ami);
        UserBlock::create(['blocker_id' => $host->id, 'blocked_id' => $bloque->id]);

        $amis = $this->live($host, 'friends');
        $this->actingAs($ami)->postJson("/live/{$amis->id}/token")->assertOk();
        $this->actingAs($inconnu)->postJson("/live/{$amis->id}/token")->assertForbidden();

        $prive = $this->live($host, 'only_me');
        $this->actingAs($ami)->postJson("/live/{$prive->id}/token")->assertForbidden();
        $this->actingAs($host)->postJson("/live/{$prive->id}/token")->assertOk();

        $public = $this->live($host);
        $this->actingAs($bloque)->postJson("/live/{$public->id}/token")->assertForbidden();

        $fini = $this->live($host, 'public', 'ended');
        $this->actingAs($inconnu)->postJson("/live/{$fini->id}/token")->assertStatus(409);
        $prog = $this->live($host, 'public', 'scheduled');
        $this->actingAs($inconnu)->postJson("/live/{$prog->id}/token")->assertStatus(409);
    }

    public function test_503_quand_livekit_non_configure(): void
    {
        config(['services.livekit.api_secret' => null]);
        $host = User::factory()->create();
        $live = $this->live($host);
        $this->actingAs($host)->postJson("/live/{$live->id}/token")->assertStatus(503);
        $this->actingAs($host)->postJson('/live', ['privacy' => 'public'])->assertStatus(503);
    }

    public function test_invite_accepte_peut_publier_apres_acceptation_seulement(): void
    {
        [$host, $guest] = [User::factory()->create(), User::factory()->create()];
        $this->amis($host, $guest);
        $live = $this->live($host, 'only_me');

        $this->actingAs($host)->postJson("/live/{$live->id}/invite", ['user_id' => $guest->id])->assertOk();
        // invité mais pas encore accepté : peut regarder (privé), pas publier
        $r = $this->actingAs($guest)->postJson("/live/{$live->id}/token")->assertOk()->json();
        $this->assertSame('viewer', $r['role']);

        $this->actingAs($guest)->postJson("/live/{$live->id}/guest/accept")->assertOk();
        $r = $this->actingAs($guest)->postJson("/live/{$live->id}/token")->assertOk()->json();
        $this->assertSame('guest', $r['role']);
        $v = $this->claims($r['token'])['video'];
        $this->assertTrue($v['canPublish']);
        $this->assertArrayNotHasKey('roomAdmin', $v);
    }

    public function test_invitation_par_l_hote_sans_limite_de_nombre(): void
    {
        [$host, $ami, $etranger] = User::factory()->count(3)->create();
        $this->amis($host, $ami);
        $live = $this->live($host);

        $this->actingAs($etranger)->postJson("/live/{$live->id}/invite", ['user_id' => $ami->id])->assertForbidden();
        $this->actingAs($host)->postJson("/live/{$live->id}/invite", ['user_id' => $etranger->id])->assertOk();
        $this->actingAs($host)->postJson("/live/{$live->id}/invite", ['user_id' => $host->id])->assertStatus(422);

        $autres = User::factory()->count(4)->create();
        foreach ($autres as $u) { $this->amis($host, $u); }
        $this->actingAs($host)->postJson("/live/{$live->id}/invite", ['user_id' => $ami->id])->assertOk();
        $codes = [];
        foreach ($autres as $u) {
            $codes[] = $this->actingAs($host)->postJson("/live/{$live->id}/invite", ['user_id' => $u->id])->status();
        }
        $this->assertSame([200, 200, 200, 200], $codes); // aucune limite d'invités
    }

    public function test_hote_retire_un_invite_et_la_salle_est_notifiee(): void
    {
        Http::fake(['lk.test/*' => Http::response([], 200)]);
        config(['services.livekit.api_url' => 'https://lk.test']);
        [$host, $guest] = [User::factory()->create(), User::factory()->create()];
        $this->amis($host, $guest);
        $live = $this->live($host);
        $this->actingAs($host)->postJson("/live/{$live->id}/invite", ['user_id' => $guest->id]);
        $this->actingAs($guest)->postJson("/live/{$live->id}/guest/accept")->assertOk();

        $this->actingAs($guest)->postJson("/live/{$live->id}/guests/{$host->id}/remove")->assertForbidden();
        $this->actingAs($host)->postJson("/live/{$live->id}/guests/{$guest->id}/remove")->assertOk();

        $this->assertSame('left', $live->guests()->first()->status);
        Http::assertSent(fn ($req) => str_ends_with($req->url(), '/twirp/livekit.RoomService/RemoveParticipant')
            && $req['room'] === 'live-'.$live->id && $req['identity'] === 'u'.$guest->id
            && $this->claimsNoSecretCheck($req->header('Authorization')[0])['video']['roomAdmin'] === true);
        $r = $this->actingAs($guest)->postJson("/live/{$live->id}/token")->json();
        $this->assertSame('viewer', $r['role']);
    }

    private function claimsNoSecretCheck(string $bearer): array
    {
        return $this->claims(str_replace('Bearer ', '', $bearer));
    }

    // ── Spectateurs ─────────────────────────────────────────────────────────

    public function test_suivi_des_spectateurs_total_pic_et_depart(): void
    {
        [$host, $a, $b] = User::factory()->count(3)->create();
        $live = $this->live($host);

        $this->actingAs($a)->postJson("/live/{$live->id}/token")->assertOk();
        $this->actingAs($a)->postJson("/live/{$live->id}/token")->assertOk(); // rafraîchissement : pas de doublon
        $this->actingAs($b)->postJson("/live/{$live->id}/token")->assertOk();
        $this->actingAs($host)->postJson("/live/{$live->id}/token")->assertOk(); // l'hôte n'est pas un spectateur

        $live->refresh();
        $this->assertSame(2, $live->total_viewers);
        $this->assertSame(2, $live->peak_viewers);
        $this->assertSame(2, $live->currentViewersCount());

        $this->actingAs($a)->postJson("/live/{$live->id}/leave")->assertOk();
        $this->assertSame(1, $live->fresh()->currentViewersCount());

        // Retour du même spectateur : pas compté deux fois dans le total
        $this->actingAs($a)->postJson("/live/{$live->id}/token")->assertOk();
        $live->refresh();
        $this->assertSame(2, $live->total_viewers);
        $this->assertSame(2, $live->peak_viewers);
    }

    /** Une reconnexion n'est pas une nouvelle arrivée ; une coupure signalée laisse une ligne dans les journaux, sans donnée personnelle. */
    public function test_reconnexion_non_reannoncee_et_coupure_journalisee(): void
    {
        Event::fake([LiveStateChanged::class, \App\Events\LiveSignal::class]);
        [$hote, $fan] = User::factory()->count(2)->create();
        $live = $this->live($hote);
        $arrivees = fn () => Event::dispatched(\App\Events\LiveSignal::class, fn ($e) => $e->type === 'joined')->count();

        $this->actingAs($fan)->postJson("/live/{$live->id}/token")->assertOk();
        $this->travel(2)->seconds();
        $this->actingAs($fan)->postJson("/live/{$live->id}/leave")->assertOk();
        $this->travel(2)->seconds();
        $this->actingAs($fan)->postJson("/live/{$live->id}/token")->assertOk();
        $this->assertSame(1, $arrivees());

        $journal = tempnam(sys_get_temp_dir(), 'live');
        $avant = ini_set('error_log', $journal);
        try {
            $this->actingAs($fan)->withHeader('User-Agent', 'Mozilla/5.0 (Linux; Android 10) Chrome/119.0 Mobile')
                ->postJson("/live/{$live->id}/incident", ['type' => 'coupure', 'reason' => 3, 'ms' => 45000])->assertNoContent();
            $this->postJson("/live/{$live->id}/incident", ['type' => 'autre', 'ms' => 1])->assertStatus(422);
        } finally {
            ini_set('error_log', (string) $avant);
        }
        $this->assertStringContainsString("[live] coupure live={$live->id} membre={$fan->id} motif=3 duree=45.0s navigateur=Chrome/119 Android", file_get_contents($journal));
        unlink($journal);
    }

    public function test_fin_du_live_ferme_la_salle_et_les_spectateurs(): void
    {
        Http::fake(['lk.test/*' => Http::response([], 200)]);
        config(['services.livekit.api_url' => 'https://lk.test']);
        [$host, $spec] = [User::factory()->create(), User::factory()->create()];
        $live = $this->live($host);
        $this->actingAs($spec)->postJson("/live/{$live->id}/token")->assertOk();

        $this->actingAs($spec)->postJson("/live/{$live->id}/end")->assertForbidden();
        $this->actingAs($host)->postJson("/live/{$live->id}/end")->assertOk();
        $this->actingAs($host)->postJson("/live/{$live->id}/end")->assertOk(); // idempotent

        $this->assertSame('ended', $live->fresh()->status);
        $this->assertSame(0, $live->fresh()->currentViewersCount());
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/twirp/livekit.RoomService/DeleteRoom') && $r['room'] === 'live-'.$live->id);
        Event::assertDispatched(LiveStateChanged::class, fn ($e) => $e->change === 'ended');
        $this->actingAs($spec)->postJson("/live/{$live->id}/token")->assertStatus(409);
    }

    public function test_demarrage_d_un_live_programme(): void
    {
        [$host, $autre] = [User::factory()->create(), User::factory()->create()];
        $live = $this->live($host, 'public', 'scheduled');
        $this->actingAs($autre)->postJson("/live/{$live->id}/start")->assertForbidden();
        $this->actingAs($host)->postJson("/live/{$live->id}/start")->assertOk();
        $this->assertSame('live', $live->fresh()->status);
        $this->actingAs($host)->postJson("/live/{$live->id}/start")->assertStatus(409);
    }

    public function test_chat_et_page_respectent_la_confidentialite(): void
    {
        [$host, $etranger] = [User::factory()->create(), User::factory()->create()];
        $prive = $this->live($host, 'only_me');
        $this->actingAs($etranger)->get("/live/{$prive->id}")->assertForbidden();
        $this->actingAs($etranger)->postJson("/live/{$prive->id}/message", ['message' => 'coucou'])->assertForbidden();
        $this->actingAs($etranger)->postJson("/live/{$prive->id}/react", ['type' => 'love'])->assertForbidden();
        $this->actingAs($host)->get("/live/{$prive->id}")->assertOk();

        $public = $this->live($host);
        $r = $this->actingAs($etranger)->postJson("/live/{$public->id}/message", ['message' => 'coucou'])->assertOk()->json();
        $this->assertSame('coucou', $r['content']);
        $this->assertArrayNotHasKey('email', $r['user']); // pas de fuite du modèle utilisateur
        $this->actingAs($etranger)->get("/live")->assertOk();
    }

    public function test_liste_des_lives_masque_prives_et_bloques(): void
    {
        [$host, $spec] = [User::factory()->create(), User::factory()->create()];
        $pub = $this->live($host);
        $pub->update(['title' => 'LIVE-PUBLIC']);
        $this->live($host, 'only_me')->update(['title' => 'LIVE-PRIVE']);
        $this->live($host, 'friends')->update(['title' => 'LIVE-AMIS']);

        $this->actingAs($spec)->get('/live')->assertSee('LIVE-PUBLIC')->assertDontSee('LIVE-PRIVE')->assertDontSee('LIVE-AMIS');
        $this->amis($host, $spec);
        $this->actingAs($spec)->get('/live')->assertSee('LIVE-AMIS')->assertDontSee('LIVE-PRIVE');
        UserBlock::create(['blocker_id' => $spec->id, 'blocked_id' => $host->id]);
        $this->actingAs($spec)->get('/live')->assertDontSee('LIVE-PUBLIC');
    }

    public function test_amitie_en_attente_ne_donne_pas_acces(): void
    {
        [$host, $demandeur] = [User::factory()->create(), User::factory()->create()];
        Friendship::create(['sender_id' => $demandeur->id, 'receiver_id' => $host->id, 'status' => 'pending']);
        $this->assertFalse($demandeur->isFriendWith($host));
        $this->assertFalse($host->isFriendWith($demandeur));
        $live = $this->live($host, 'friends');
        $this->actingAs($demandeur)->postJson("/live/{$live->id}/token")->assertForbidden();
    }

    // ── Appels ──────────────────────────────────────────────────────────────

    private function duo(): array
    {
        [$a, $b] = [User::factory()->create(), User::factory()->create()];
        $conv = Conversation::create(['type' => 'private', 'created_by' => $a->id]);
        $conv->participants()->attach([$a->id, $b->id]);
        return [$a, $b, $conv];
    }

    public function test_appel_sonne_chez_l_appele_seulement_puis_decroche(): void
    {
        [$a, $b, $conv] = $this->duo();
        $r = $this->actingAs($a)->postJson('/calls', ['conversation_id' => $conv->id, 'type' => 'video'])->assertCreated()->json();
        Event::assertDispatched(CallStarted::class, fn ($e) => $e->recipientIds === [$b->id]);

        $call = Call::find($r['id']);
        $this->assertSame('ringing', $call->status);
        $this->assertSame('invited', $call->participants()->where('user_id', $b->id)->value('status'));

        // L'appelé ne peut pas entrer avant d'avoir décroché
        $this->actingAs($b)->postJson("/calls/{$call->id}/token")->assertForbidden();
        $this->actingAs($b)->postJson("/calls/{$call->id}/join")->assertOk();
        $t = $this->actingAs($b)->postJson("/calls/{$call->id}/token")->assertOk()->json();
        $c = $this->claims($t['token']);
        $this->assertSame('call-'.$call->id, $c['video']['room']);
        $this->assertTrue($c['video']['canPublish']);
        $this->assertSame('active', $call->fresh()->status);

        // Un tiers n'a aucun accès
        $tiers = User::factory()->create();
        $this->actingAs($tiers)->postJson("/calls/{$call->id}/token")->assertForbidden();
        $this->actingAs($tiers)->postJson("/calls/{$call->id}/join")->assertForbidden();
        $this->actingAs($tiers)->get("/calls/{$call->id}")->assertForbidden();
        $this->actingAs($tiers)->postJson("/calls/{$call->id}/end")->assertForbidden();
    }

    public function test_appel_non_participant_a_la_conversation_refuse_et_bloque(): void
    {
        [$a, $b, $conv] = $this->duo();
        $tiers = User::factory()->create();
        $this->actingAs($tiers)->postJson('/calls', ['conversation_id' => $conv->id, 'type' => 'audio'])->assertForbidden();

        UserBlock::create(['blocker_id' => $b->id, 'blocked_id' => $a->id]);
        $this->actingAs($a)->postJson('/calls', ['conversation_id' => $conv->id, 'type' => 'audio'])->assertForbidden();
    }

    public function test_un_seul_appel_a_la_fois_par_conversation(): void
    {
        [$a, $b, $conv] = $this->duo();
        $this->actingAs($a)->postJson('/calls', ['conversation_id' => $conv->id, 'type' => 'audio'])->assertCreated();
        $this->actingAs($b)->postJson('/calls', ['conversation_id' => $conv->id, 'type' => 'audio'])->assertStatus(409);
    }

    public function test_refus_raccrochage_duree_et_manque(): void
    {
        Http::fake(['lk.test/*' => Http::response([], 200)]);
        config(['services.livekit.api_url' => 'https://lk.test']);

        [$a, $b, $conv] = $this->duo();
        $id = $this->actingAs($a)->postJson('/calls', ['conversation_id' => $conv->id, 'type' => 'audio'])->json('id');
        $this->actingAs($b)->postJson("/calls/{$id}/decline")->assertOk();
        $this->assertSame('declined', Call::find($id)->status);
        $this->actingAs($b)->postJson("/calls/{$id}/token")->assertStatus(409);

        // Décroché puis raccroché : durée positive
        $id = $this->actingAs($a)->postJson('/calls', ['conversation_id' => $conv->id, 'type' => 'audio'])->json('id');
        $this->actingAs($b)->postJson("/calls/{$id}/join")->assertOk();
        Call::whereKey($id)->update(['started_at' => now()->subSeconds(90)]);
        $this->actingAs($a)->postJson("/calls/{$id}/end")->assertOk();
        $call = Call::find($id);
        $this->assertSame('ended', $call->status);
        $this->assertEqualsWithDelta(90, $call->duration, 3);
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/DeleteRoom') && $r['room'] === 'call-'.$id);

        // Sonnerie sans réponse → manqué + notification
        $id = $this->actingAs($a)->postJson('/calls', ['conversation_id' => $conv->id, 'type' => 'video'])->json('id');
        $this->artisan('calls:expire')->assertSuccessful();
        $this->assertSame('ringing', Call::find($id)->status); // trop tôt
        Call::whereKey($id)->update(['created_at' => now()->subMinutes(2)]);
        $this->artisan('calls:expire')->assertSuccessful();
        $this->assertSame('missed', Call::find($id)->status);
        $this->assertSame('call_missed', $b->notifications()->latest()->first()->data['type']);
    }

    public function test_salon_ouvert_exige_le_secret_du_lien(): void
    {
        [$a, $b] = [User::factory()->create(), User::factory()->create()];
        $r = $this->actingAs($a)->postJson('/rooms', ['type' => 'video'])->assertCreated()->json();
        $call = Call::find($r['call_id']);
        $token = $call->room_link_token;
        $this->assertSame(url('/rooms/'.$token), $r['room_url']);

        $this->actingAs($b)->postJson("/calls/{$call->id}/token", ['room' => 'mauvais'])->assertForbidden();
        $this->actingAs($b)->postJson("/calls/{$call->id}/token")->assertStatus(422);
        $this->actingAs($b)->get("/rooms/{$token}")->assertOk();
        $this->actingAs($b)->postJson("/calls/{$call->id}/token", ['room' => $token])->assertOk();
        $this->actingAs($a)->postJson("/calls/{$call->id}/token", ['room' => $token])->assertOk();

        config(['services.livekit.call_room_max' => 2]);
        $c = User::factory()->create();
        $this->actingAs($c)->postJson("/calls/{$call->id}/token", ['room' => $token])->assertStatus(409);
    }

    // ── Webhook signé ───────────────────────────────────────────────────────

    public function test_webhook_signature_invalide_refusee(): void
    {
        $payload = ['event' => 'participant_left', 'room' => ['name' => 'live-1'], 'participant' => ['identity' => 'u1']];
        $this->webhook($payload, 'mauvais-secret-mauvais-secret-mauvais-secret')->assertStatus(401);
        $this->postJson('/webhooks/livekit', $payload)->assertStatus(401);
        // Corps modifié après signature
        $body = json_encode($payload);
        $jwt = JWT::encode(['iss' => self::KEY, 'nbf' => time(), 'exp' => time() + 300, 'sha256' => base64_encode(hash('sha256', $body, true))], self::SECRET, 'HS256');
        $this->call('POST', '/webhooks/livekit', [], [], [], ['HTTP_AUTHORIZATION' => $jwt], $body.' ')->assertStatus(401);
    }

    public function test_webhook_depart_ferme_le_spectateur_et_raccroche_l_appel(): void
    {
        Http::fake(['*' => Http::response([], 200)]);
        [$host, $spec] = [User::factory()->create(), User::factory()->create()];
        $live = $this->live($host);
        $this->actingAs($spec)->postJson("/live/{$live->id}/token")->assertOk();
        $this->assertSame(1, $live->currentViewersCount());
        $this->webhook(['event' => 'participant_left', 'room' => ['name' => 'live-'.$live->id], 'participant' => ['identity' => 'u'.$spec->id]])->assertOk();
        $this->assertSame(0, $live->fresh()->currentViewersCount());

        [$a, $b, $conv] = $this->duo();
        $id = $this->actingAs($a)->postJson('/calls', ['conversation_id' => $conv->id, 'type' => 'audio'])->json('id');
        $this->actingAs($b)->postJson("/calls/{$id}/join")->assertOk();
        $depart = ['event' => 'participant_left', 'room' => ['name' => 'call-'.$id], 'participant' => ['identity' => 'u'.$b->id]];
        // Connexion seulement remplacée (la personne rouvre la même salle) : l'appel continue
        $this->webhook(array_replace_recursive($depart, ['participant' => ['disconnectReason' => 'DUPLICATE_IDENTITY']]))->assertOk();
        // La présence « en attente » laissée par la sonnerie n'est pas un raccrochage
        $this->webhook(array_replace_recursive($depart, ['participant' => ['permission' => ['canPublishData' => true]]]))->assertOk();
        $this->assertSame('active', Call::find($id)->status);
        $this->webhook($depart)->assertOk();
        $this->assertSame('ended', Call::find($id)->status);
    }

    public function test_une_personne_toujours_dans_la_salle_reste_dans_la_liste_des_presents(): void
    {
        [$host, $spec] = [User::factory()->create(), User::factory()->create()];
        $live = $this->live($host);
        $dedans = [['identity' => 'u'.$spec->id]];
        Http::fake(['*ListRooms' => Http::response(['rooms' => [['name' => 'live-'.$live->id]]]),
            '*ListParticipants' => function () use (&$dedans) { return Http::response(['participants' => $dedans]); }]);
        $evenement = fn (string $nom) => $this->webhook(['event' => $nom, 'room' => ['name' => 'live-'.$live->id], 'participant' => ['identity' => 'u'.$spec->id]])->assertOk();

        // Départ d'une ancienne connexion alors que la personne s'est déjà reconnectée
        $this->actingAs($spec)->postJson("/live/{$live->id}/token")->assertOk();
        $evenement('participant_left');
        $this->assertSame(1, $live->currentViewersCount());

        // Retirée de la liste (page quittée puis retour) : la page reliée à la vidéo l'y remet
        $this->postJson("/live/{$live->id}/leave")->assertOk();
        $this->assertSame(0, $live->currentViewersCount());
        $this->getJson("/live/{$live->id}/snapshot?present=1")->assertOk();
        $this->assertSame(1, $live->currentViewersCount());

        // Retour après une coupure, signalé par le serveur vidéo
        $this->postJson("/live/{$live->id}/leave")->assertOk();
        $evenement('participant_joined');
        $this->assertSame(1, $live->currentViewersCount());
        $this->assertSame(1, (int) $live->fresh()->total_viewers);

        // Dans la salle mais absente de la liste : l'hôte la retrouve quand même
        $live->viewers()->update(['left_at' => now()]);
        $this->actingAs($host)->getJson("/live/{$live->id}/audience")->assertOk()->assertJsonCount(1)->assertJsonPath('0.id', $spec->id);
    }

    public function test_monter_sur_scene_donne_la_parole_a_la_connexion_ouverte(): void
    {
        Http::fake(['*' => Http::response([], 200)]);
        [$host, $spec] = [User::factory()->create(), User::factory()->create()];
        $live = $this->live($host);
        $this->actingAs($spec)->postJson("/live/{$live->id}/guest/request")->assertSuccessful();
        $this->actingAs($host)->postJson("/live/{$live->id}/guests/{$spec->id}/answer", ['action' => 'accept'])->assertOk();
        Http::assertSent(fn ($r) => str_ends_with($r->url(), 'UpdateParticipant') && $r['identity'] === 'u'.$spec->id && $r['permission']['canPublish'] === true);
    }

    public function test_service_jeton_et_verification_unitaire(): void
    {
        $svc = app(LiveKitService::class);
        $u = User::factory()->create();
        $c = $this->claims($svc->token($u, 'r', false, ttl: 60));
        $this->assertLessThanOrEqual(time() + 60, $c['exp']);
        $this->assertSame('u'.$u->id, $c['sub']);
        $this->assertSame($u->id, $svc->userIdFromIdentity($c['sub']));
        $this->assertNull($svc->userIdFromIdentity('guest-1'));
        $this->assertFalse($svc->verifyWebhook('{}', null));
        $this->assertFalse($svc->verifyWebhook('{}', 'pas.un.jwt'));
    }
}
