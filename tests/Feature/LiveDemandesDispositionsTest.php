<?php

namespace Tests\Feature;

use App\Events\LiveSignal;
use App\Events\LiveStateChanged;
use App\Models\Live;
use App\Models\LiveModerator;
use App\Models\LiveViewer;
use App\Models\User;
use App\Models\UserBlock;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Lives à plusieurs : demander à rejoindre, inviter un spectateur, répondre, dispositions de l'écran. */
class LiveDemandesDispositionsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        config(['services.livekit' => ['url' => 'wss://lk.test', 'api_url' => null, 'api_key' => 'APItestkey', 'api_secret' => 'secret-de-test-assez-long-pour-hs256-0123456789', 'token_ttl' => 7200, 'call_room_max' => 12]]);
        Event::fake([LiveStateChanged::class, LiveSignal::class]);
    }

    private function live(User $host, string $status = 'live'): Live
    {
        return $host->lives()->create(['title' => 'Test', 'privacy' => 'public', 'status' => $status, 'stream_key' => bin2hex(random_bytes(8)),
            'liveable_type' => User::class, 'liveable_id' => $host->id, 'started_at' => now()]);
    }

    private function regarde(Live $live, User $u): void
    {
        LiveViewer::create(['live_id' => $live->id, 'user_id' => $u->id, 'joined_at' => now()]);
    }

    public function test_un_spectateur_demande_a_rejoindre_et_l_hote_est_prevenu(): void
    {
        [$host, $fan] = User::factory()->count(2)->create();
        $live = $this->live($host);
        $this->actingAs($fan)->postJson("/live/{$live->id}/guest/request")->assertOk()->assertJson(['status' => 'requested']);
        $this->assertSame('requested', $live->guests()->where('user_id', $fan->id)->value('status'));
        Event::assertDispatched(LiveStateChanged::class, fn ($e) => $e->change === 'guest_requested' && $e->userId === $fan->id);
        // Redemander ne crée pas de doublon
        $this->actingAs($fan)->postJson("/live/{$live->id}/guest/request")->assertOk();
        $this->assertSame(1, $live->guests()->count());
        // Une demande ne donne PAS le droit d'émettre
        $this->actingAs($fan)->postJson("/live/{$live->id}/token")->assertOk()->assertJson(['role' => 'viewer']);
    }

    public function test_la_demande_est_controlee(): void
    {
        [$host, $fan, $bloque] = User::factory()->count(3)->create();
        $live = $this->live($host);
        $this->actingAs($host)->postJson("/live/{$live->id}/guest/request")->assertStatus(422);
        UserBlock::create(['blocker_id' => $host->id, 'blocked_id' => $bloque->id]);
        $this->actingAs($bloque)->postJson("/live/{$live->id}/guest/request")->assertForbidden();
        $live->update(['allow_join_requests' => false]);
        $this->actingAs($fan)->postJson("/live/{$live->id}/guest/request")->assertForbidden();
        $live->update(['allow_join_requests' => true, 'status' => 'ended']);
        $this->actingAs($fan)->postJson("/live/{$live->id}/guest/request")->assertStatus(409);
        auth()->logout();
        $this->postJson("/live/{$live->id}/guest/request")->assertUnauthorized();
    }

    public function test_l_hote_accepte_la_demande_puis_la_personne_monte_sur_scene(): void
    {
        [$host, $fan] = User::factory()->count(2)->create();
        $live = $this->live($host);
        $this->actingAs($fan)->postJson("/live/{$live->id}/guest/request")->assertOk();
        $this->actingAs($fan)->postJson("/live/{$live->id}/guests/{$fan->id}/answer", ['action' => 'accept'])->assertForbidden();
        $this->actingAs($host)->postJson("/live/{$live->id}/guests/{$fan->id}/answer", ['action' => 'accept'])->assertOk();
        // Accepter la demande fait monter la personne tout de suite : plus de seconde acceptation de sa part
        $this->assertSame('joined', $live->guests()->value('status'));
        Event::assertDispatched(LiveStateChanged::class, fn ($e) => $e->change === 'guest_joined' && $e->userId === $fan->id);
        $this->assertSame(1, $fan->notifications()->where('data->type', 'live_invited')->count());
        $this->actingAs($fan)->postJson("/live/{$live->id}/token")->assertOk()->assertJson(['role' => 'guest']);
    }

    public function test_l_hote_refuse_la_demande(): void
    {
        [$host, $fan] = User::factory()->count(2)->create();
        $live = $this->live($host);
        $this->actingAs($fan)->postJson("/live/{$live->id}/guest/request")->assertOk();
        $this->actingAs($host)->postJson("/live/{$live->id}/guests/{$fan->id}/answer", ['action' => 'decline'])->assertOk();
        $this->assertSame('declined', $live->guests()->value('status'));
        Event::assertDispatched(LiveStateChanged::class, fn ($e) => $e->change === 'guest_request_declined');
        $this->actingAs($host)->postJson("/live/{$live->id}/guests/{$fan->id}/answer", ['action' => 'accept'])->assertNotFound();
        // Il peut redemander plus tard
        $this->actingAs($fan)->postJson("/live/{$live->id}/guest/request")->assertOk()->assertJson(['status' => 'requested']);
    }

    public function test_un_moderateur_traite_les_demandes_et_invite(): void
    {
        [$host, $mod, $fan, $autre] = User::factory()->count(4)->create();
        $live = $this->live($host);
        LiveModerator::create(['live_id' => $live->id, 'user_id' => $mod->id]);
        $this->actingAs($fan)->postJson("/live/{$live->id}/guest/request")->assertOk();
        $this->actingAs($mod)->postJson("/live/{$live->id}/guests/{$fan->id}/answer", ['action' => 'accept'])->assertOk();
        $this->regarde($live, $autre);
        $this->actingAs($mod)->postJson("/live/{$live->id}/invite", ['user_id' => $autre->id])->assertOk();
        // mais un simple spectateur non
        $this->actingAs($fan)->postJson("/live/{$live->id}/invite", ['user_id' => $autre->id])->assertForbidden();
    }

    public function test_l_hote_peut_inviter_n_importe_qui_sauf_les_bloques_et_plusieurs_a_la_fois(): void
    {
        [$host, $present, $inconnu, $bloque, $a, $b] = User::factory()->count(6)->create();
        $live = $this->live($host);
        $this->actingAs($host)->postJson("/live/{$live->id}/invite", ['user_id' => $inconnu->id])->assertOk();
        UserBlock::create(['blocker_id' => $host->id, 'blocked_id' => $bloque->id]);
        $this->actingAs($host)->postJson("/live/{$live->id}/invite", ['user_id' => $bloque->id])->assertStatus(422);
        // Cases cochées : plusieurs invitations en une fois, les personnes bloquées sont écartées sans bloquer les autres
        $r = $this->actingAs($host)->postJson("/live/{$live->id}/invite", ['user_ids' => [$a->id, $b->id, $bloque->id, $host->id]])->assertOk();
        $this->assertEqualsCanonicalizing([$a->id, $b->id], $r->json('ids'));
        $this->assertCount(2, $r->json('skipped'));
        $this->regarde($live, $present);
        $this->actingAs($host)->postJson("/live/{$live->id}/invite", ['user_id' => $present->id])->assertOk();
        Event::assertDispatched(LiveStateChanged::class, fn ($e) => $e->change === 'guest_invited' && $e->userId === $present->id);
        $this->assertSame('invited', $live->guests()->where('user_id', $present->id)->value('status'));
    }

    public function test_la_liste_des_personnes_a_inviter(): void
    {
        [$host, $fan, $ami, $muet] = User::factory()->count(4)->create();
        \App\Models\Friendship::create(['sender_id' => $host->id, 'receiver_id' => $ami->id, 'status' => 'accepted']);
        $live = $this->live($host);
        $this->regarde($live, $muet);
        $this->actingAs($fan)->postJson("/live/{$live->id}/guest/request")->assertOk();
        $r = $this->actingAs($host)->getJson("/live/{$live->id}/invitables")->assertOk()->json('users');
        $this->assertSame([$fan->id, $ami->id, $muet->id], array_column($r, 'id'), 'Demandes, puis amis, puis les autres (spectateurs présents).');
        $this->assertSame(['request', 'friend', 'viewer'], array_column($r, 'why'));
        $this->assertSame('request', $r[0]['why']);
        $this->assertSame('requested', $r[0]['state']);
        $q = $this->actingAs($host)->getJson("/live/{$live->id}/invitables?q=".urlencode($ami->first_name))->assertOk()->json('users');
        $this->assertContains($ami->id, array_column($q, 'id'));
        $this->actingAs($fan)->getJson("/live/{$live->id}/invitables")->assertForbidden();
    }

    public function test_aucune_limite_d_invites_sur_scene(): void
    {
        $host = User::factory()->create(); $live = $this->live($host);
        $fans = User::factory()->count(6)->create();
        foreach ($fans as $f) { $this->actingAs($f)->postJson("/live/{$live->id}/guest/request")->assertOk(); }
        foreach ($fans as $f) { $this->actingAs($host)->postJson("/live/{$live->id}/guests/{$f->id}/answer", ['action' => 'accept'])->assertOk(); }
        $this->assertSame(6, $live->guests()->where('status', 'joined')->count());
    }

    public function test_l_hote_choisit_la_disposition_et_la_vedette(): void
    {
        [$host, $invite, $fan] = User::factory()->count(3)->create();
        $live = $this->live($host);
        $live->guests()->create(['user_id' => $invite->id, 'status' => 'joined', 'joined_at' => now()]);
        $this->actingAs($host)->patchJson("/live/{$live->id}/settings", ['layout' => 'spotlight', 'layout_focus' => $invite->id])->assertOk()
            ->assertJson(['layout' => 'spotlight', 'layout_focus' => $invite->id]);
        Event::assertDispatched(LiveSignal::class, fn ($e) => $e->type === 'settings' && ($e->data['layout'] ?? null) === 'spotlight');
        // Un inconnu n'est pas une vedette valable
        $this->actingAs($host)->patchJson("/live/{$live->id}/settings", ['layout_focus' => $fan->id])->assertOk()->assertJson(['layout_focus' => null]);
        $this->actingAs($host)->patchJson("/live/{$live->id}/settings", ['layout' => 'cube'])->assertStatus(422);
        $this->actingAs($fan)->patchJson("/live/{$live->id}/settings", ['layout' => 'split'])->assertForbidden();
        // Les nouveaux arrivants reçoivent la disposition dans l'état du live
        $this->actingAs($host)->patchJson("/live/{$live->id}/settings", ['layout' => 'float'])->assertOk();
        $this->actingAs($fan)->getJson("/live/{$live->id}/snapshot")->assertOk()->assertJson(['layout' => 'float']);
    }

    public function test_places_reservees_et_ordre_choisi_par_l_hote(): void
    {
        [$host, $present, $absent, $fan] = User::factory()->count(4)->create();
        $live = $this->live($host);
        $live->guests()->create(['user_id' => $present->id, 'status' => 'joined', 'joined_at' => now()]);
        $live->guests()->create(['user_id' => $absent->id, 'status' => 'invited']);
        $ids = fn ($r) => collect($r->json('stage'))->pluck('id')->all();

        // Tout le monde voit les places : l'invité absent a la sienne, réservée
        $r = $this->actingAs($fan)->getJson("/live/{$live->id}/snapshot")->assertOk();
        $this->assertSame([$host->id, $present->id, $absent->id], $ids($r));
        $this->assertSame('invited', collect($r->json('stage'))->firstWhere('id', $absent->id)['status']);

        // L'hôte met l'absent en vedette, ignore les inconnus ; un autre que l'hôte ne peut pas
        $this->actingAs($fan)->putJson("/live/{$live->id}/slots", ['slots' => [$fan->id]])->assertForbidden();
        $r = $this->actingAs($host)->putJson("/live/{$live->id}/slots", ['slots' => [$absent->id, $fan->id, $host->id]])->assertOk();
        $this->assertSame([$absent->id, $host->id, $present->id], $ids($r), 'les oubliés restent à la suite, les inconnus sont ignorés');
        $this->assertSame($absent->id, $live->fresh()->layout_focus);
        Event::assertDispatched(LiveSignal::class, fn ($e) => $e->type === 'settings' && ! empty($e->data['stage']));
        $this->actingAs($host)->putJson("/live/{$live->id}/slots", ['slots' => [$host->id]])->assertOk();
        $this->assertNull($live->fresh()->layout_focus, 'hôte en première place = pas de vedette particulière');
        $this->actingAs($host)->get("/live/{$live->id}")->assertOk()->assertSee('data-layouts-btn', false)->assertSee('data-layouts-sheet', false);
    }

    public function test_couper_micro_et_camera_est_verrouille_pour_tous_les_invites_par_l_hote_et_les_moderateurs(): void
    {
        [$host, $mod, $a, $b, $fan] = User::factory()->count(5)->create();
        $live = $this->live($host);
        LiveModerator::create(['live_id' => $live->id, 'user_id' => $mod->id]);
        $live->guests()->create(['user_id' => $a->id, 'status' => 'joined', 'joined_at' => now()]);
        $live->guests()->create(['user_id' => $b->id, 'status' => 'joined', 'joined_at' => now()]);
        $absent = User::factory()->create();
        $live->guests()->create(['user_id' => $absent->id, 'status' => 'invited']);
        Http::fake([
            '*GetParticipant' => Http::response(['tracks' => [['sid' => 'TR_a', 'type' => 'AUDIO', 'source' => 'MICROPHONE'], ['sid' => 'TR_v', 'type' => 'VIDEO', 'source' => 'CAMERA']]]),
            '*MutePublishedTrack' => Http::response([]), '*UpdateParticipant' => Http::response([]),
        ]);
        $sources = function (User $u) use ($live) {
            $jwt = $this->actingAs($u)->postJson("/live/{$live->id}/token")->assertOk()->json('token');
            $payload = json_decode(base64_decode(strtr(explode('.', $jwt)[1], '-_', '+/')), true);
            return $payload['video']['canPublishSources'] ?? null;
        };
        $this->assertNull($sources($a));                                     // aucun verrou : il émet comme avant
        // Un modérateur coupe le micro de A : coupé tout de suite ET verrouillé côté serveur vidéo + jeton
        $this->actingAs($mod)->postJson("/live/{$live->id}/guests/{$a->id}/mute", ['kind' => 'mic'])->assertOk()->assertJson(['muted' => true, 'locked' => true]);
        Http::assertSent(fn ($r) => str_ends_with($r->url(), 'UpdateParticipant') && $r['identity'] === 'u'.$a->id && $r['permission']['canPublishSources'] === ['CAMERA']);
        $this->assertSame(['camera'], $sources($a));
        Event::assertDispatched(LiveSignal::class, fn ($e) => $e->type === 'guest_muted' && $e->data['user_id'] === $a->id && $e->data['locked'] === true);
        // L'état est visible de l'hôte dans les places de la scène (pour afficher « Autoriser son micro »)
        $this->actingAs($host)->getJson("/live/{$live->id}/snapshot")->assertJsonFragment(['id' => $a->id, 'locks' => ['mic' => true, 'cam' => false]]);
        $this->actingAs($a)->getJson("/live/{$live->id}/snapshot")->assertJsonFragment(['me_locks' => ['mic' => true, 'cam' => false]]);
        // Autoriser de nouveau rend la source
        $this->actingAs($host)->postJson("/live/{$live->id}/guests/{$a->id}/mute", ['kind' => 'mic', 'allow' => true])->assertOk()->assertJson(['locked' => false]);
        $this->assertNull($sources($a)); // plus aucun verrou : retour au jeton complet
        // Couper tout le monde d'un coup : les invités présents seulement (pas l'hôte, pas les modérateurs, pas les absents)
        $this->actingAs($mod)->postJson("/live/{$live->id}/guests/mute-all", ['kind' => 'cam'])->assertOk()->assertJson(['count' => 2, 'locked' => true]);
        foreach ([$a, $b] as $u) $this->assertSame(['microphone'], $sources($u));
        $this->assertFalse((bool) $live->guests()->where('user_id', $absent->id)->value('cam_locked'));
        $this->actingAs($host)->postJson("/live/{$live->id}/guests/mute-all", ['kind' => 'cam', 'allow' => true])->assertOk()->assertJson(['count' => 2, 'locked' => false]);
        $this->assertNull($sources($b));
        // Garde-fous : spectateur et invité n'ont aucun pouvoir ; un modérateur ne coupe ni l'hôte ni un autre modérateur ; invité absent = 404
        $this->actingAs($fan)->postJson("/live/{$live->id}/guests/{$a->id}/mute", ['kind' => 'mic'])->assertForbidden();
        $this->actingAs($a)->postJson("/live/{$live->id}/guests/{$b->id}/mute", ['kind' => 'cam'])->assertForbidden();
        $this->actingAs($fan)->postJson("/live/{$live->id}/guests/mute-all", ['kind' => 'mic'])->assertForbidden();
        $this->actingAs($a)->postJson("/live/{$live->id}/guests/mute-all", ['kind' => 'mic'])->assertForbidden();
        $this->actingAs($mod)->postJson("/live/{$live->id}/guests/{$host->id}/mute", ['kind' => 'mic'])->assertStatus(422);
        $this->actingAs($host)->postJson("/live/{$live->id}/guests/{$fan->id}/mute", ['kind' => 'mic'])->assertNotFound();
        $this->actingAs($host)->postJson("/live/{$live->id}/guests/{$absent->id}/mute", ['kind' => 'mic'])->assertNotFound();
        $a2 = User::factory()->create();
        $live->guests()->create(['user_id' => $a2->id, 'status' => 'joined', 'joined_at' => now()]);
        LiveModerator::create(['live_id' => $live->id, 'user_id' => $a2->id]);
        $this->actingAs($mod)->postJson("/live/{$live->id}/guests/{$a2->id}/mute", ['kind' => 'mic'])->assertForbidden();
        $this->actingAs($host)->postJson("/live/{$live->id}/guests/{$a2->id}/mute", ['kind' => 'mic'])->assertOk();
        // Une nouvelle invitation repart de zéro : le verrou d'avant ne suit pas
        $live->guests()->where('user_id', $a2->id)->first()->update(['status' => 'invited']);
        $this->assertFalse((bool) $live->guests()->where('user_id', $a2->id)->value('mic_locked'));
        // La liste des spectateurs connectés est aussi ouverte aux modérateurs (« Voir plus »), pas aux autres
        $this->regarde($live, $fan);
        $this->actingAs($mod)->getJson("/live/{$live->id}/audience")->assertOk()->assertJsonFragment(['id' => $fan->id]);
        $this->actingAs($fan)->getJson("/live/{$live->id}/audience")->assertForbidden();
    }

    public function test_quand_la_vedette_quitte_la_scene_l_ecran_revient_a_l_hote(): void
    {
        [$host, $invite] = User::factory()->count(2)->create();
        $live = $this->live($host);
        $live->guests()->create(['user_id' => $invite->id, 'status' => 'joined', 'joined_at' => now()]);
        $live->update(['layout' => 'spotlight', 'layout_focus' => $invite->id]);
        $this->actingAs($host)->postJson("/live/{$live->id}/guests/{$invite->id}/remove")->assertOk();
        $this->assertNull($live->fresh()->layout_focus);
    }

    public function test_nouvelles_dispositions_et_moderation_par_appui_long(): void
    {
        [$host, $mod, $invite, $fan] = User::factory()->count(4)->create();
        $live = $this->live($host);
        LiveModerator::create(['live_id' => $live->id, 'user_id' => $mod->id]);
        $live->guests()->create(['user_id' => $invite->id, 'status' => 'joined', 'joined_at' => now()]);
        foreach (['grid', 'side'] as $l) {
            $this->actingAs($host)->patchJson("/live/{$live->id}/settings", ['layout' => $l])->assertOk()->assertJson(['layout' => $l]);
        }
        // Couper micro / caméra : le serveur vidéo est appelé (liste des pistes puis coupure), tous sont prévenus
        Http::fake([
            '*GetParticipant' => Http::response(['identity' => 'u'.$invite->id, 'tracks' => [['sid' => 'TR_a', 'type' => 'AUDIO', 'source' => 'MICROPHONE'], ['sid' => 'TR_v', 'type' => 'VIDEO', 'source' => 'CAMERA']]]),
            '*MutePublishedTrack' => Http::response([]),
            '*UpdateParticipant' => Http::response([]),
            '*RemoveParticipant' => Http::response([]),
        ]);
        $this->actingAs($mod)->postJson("/live/{$live->id}/guests/{$invite->id}/mute", ['kind' => 'mic'])->assertOk()->assertJson(['muted' => true, 'kind' => 'mic']);
        Http::assertSent(fn ($r) => str_ends_with($r->url(), 'MutePublishedTrack') && $r['track_sid'] === 'TR_a' && $r['muted'] === true);
        Http::assertNotSent(fn ($r) => str_ends_with($r->url(), 'MutePublishedTrack') && $r['track_sid'] === 'TR_v');
        Event::assertDispatched(LiveSignal::class, fn ($e) => $e->type === 'guest_muted' && $e->data['user_id'] === $invite->id && $e->data['kind'] === 'mic');
        $this->actingAs($host)->postJson("/live/{$live->id}/guests/{$invite->id}/mute", ['kind' => 'cam'])->assertOk();
        // Un spectateur n'a aucun pouvoir ; personne ne coupe l'hôte sauf lui-même ; un type inconnu est refusé
        $this->actingAs($fan)->postJson("/live/{$live->id}/guests/{$invite->id}/mute", ['kind' => 'mic'])->assertForbidden();
        $this->actingAs($mod)->postJson("/live/{$live->id}/guests/{$host->id}/mute", ['kind' => 'mic'])->assertStatus(422);
        $this->actingAs($host)->postJson("/live/{$live->id}/guests/{$invite->id}/mute", ['kind' => 'son'])->assertStatus(422);
        // Un modérateur retire quelqu'un de la scène, mais pas l'hôte ; l'hôte nomme (ou retire) un modérateur
        $this->actingAs($mod)->postJson("/live/{$live->id}/guests/{$host->id}/remove")->assertStatus(422);
        $this->actingAs($mod)->postJson("/live/{$live->id}/guests/{$invite->id}/remove")->assertOk();
        $this->assertSame('left', $live->guests()->where('user_id', $invite->id)->value('status'));
        $this->actingAs($host)->postJson("/live/{$live->id}/moderators/{$invite->id}")->assertOk()->assertJson(['moderator' => true]);
        $this->actingAs($host)->getJson("/live/{$live->id}/snapshot")->assertJsonFragment(['moderator_ids' => [$mod->id, $invite->id]]);
    }

    public function test_invitations_persistantes_et_lives_repérés_dans_le_fil(): void
    {
        [$host, $ami, $autre] = User::factory()->count(3)->create();
        $live = $this->live($host);
        $fini = $this->live($host, 'ended');
        $live->guests()->create(['user_id' => $ami->id, 'status' => 'invited']);
        $fini->guests()->create(['user_id' => $ami->id, 'status' => 'invited']);
        // Seule l'invitation d'un live EN COURS est proposée, à la bonne personne
        $this->actingAs($ami)->getJson('/live/invitations')->assertOk()->assertJsonCount(1, 'invitations')->assertJsonPath('invitations.0.live_id', $live->id);
        $this->actingAs($autre)->getJson('/live/invitations')->assertOk()->assertJsonCount(0, 'invitations');
        // Le bandeau est présent sur les pages du site (pas besoin d'ouvrir « Live »), et le live est repéré dans le fil
        $this->actingAs($ami)->get('/')->assertOk()->assertSee('data-live-invites', false)->assertSee('data-feed-lives', false)->assertSee('EN DIRECT');
        // Refuser retire l'invitation
        $this->actingAs($ami)->postJson("/live/{$live->id}/guest/decline")->assertOk();
        $this->actingAs($ami)->getJson('/live/invitations')->assertJsonCount(0, 'invitations');
    }

    /** Boutique en direct : l'hôte met un de ses articles du Marketplace en avant, les spectateurs le voient. */
    public function test_l_hote_vend_un_article_pendant_le_live(): void
    {
        $hote = User::factory()->create();
        $autre = User::factory()->create();
        $live = $this->live($hote);
        $mien = \App\Models\MarketplaceListing::create(['user_id' => $hote->id, 'title' => 'Pagne tissé', 'description' => 'Neuf', 'category' => 'other', 'price' => 12000, 'status' => 'active']);
        $sien = \App\Models\MarketplaceListing::create(['user_id' => $autre->id, 'title' => 'Vélo', 'description' => 'Bon état', 'category' => 'other', 'price' => 5000, 'status' => 'active']);
        $vendu = \App\Models\MarketplaceListing::create(['user_id' => $hote->id, 'title' => 'Chaise', 'description' => 'Vendue', 'category' => 'other', 'price' => 3000, 'status' => 'sold']);

        // Seul l'hôte choisit, et seulement parmi SES articles encore en vente
        $this->actingAs($autre)->postJson("/live/{$live->id}/article", ['listing_id' => $mien->id])->assertForbidden();
        $this->actingAs($hote)->postJson("/live/{$live->id}/article", ['listing_id' => $sien->id])->assertForbidden();
        $this->actingAs($hote)->postJson("/live/{$live->id}/article", ['listing_id' => $vendu->id])->assertStatus(422);
        $this->actingAs($hote)->getJson("/live/{$live->id}/articles")->assertOk()->assertJsonCount(1)->assertJsonPath('0.title', 'Pagne tissé');
        $this->actingAs($autre)->getJson("/live/{$live->id}/articles")->assertForbidden();

        $this->actingAs($hote)->postJson("/live/{$live->id}/article", ['listing_id' => $mien->id])
            ->assertOk()->assertJsonPath('product.title', 'Pagne tissé')->assertJsonPath('product.price', 12000);
        $this->assertSame($mien->id, $live->fresh()->pinned_listing_id);

        // Les spectateurs le reçoivent dans l'état du live
        $this->regarde($live, $autre);
        $this->actingAs($autre)->getJson("/live/{$live->id}/snapshot")->assertOk()->assertJsonPath('product.title', 'Pagne tissé');

        // Retrait
        $this->actingAs($hote)->postJson("/live/{$live->id}/article", ['listing_id' => null])->assertOk()->assertJsonPath('product', null);
        $this->assertNull($live->fresh()->pinned_listing_id);
    }

    public function test_la_page_du_live_montre_les_boutons(): void
    {
        [$host, $fan] = User::factory()->count(2)->create();
        $live = $this->live($host);
        $this->actingAs($host)->get("/live/{$live->id}")->assertOk()->assertSee('data-invite-btn', false)->assertSee('data-invite-send', false)->assertSee('Mes amis')->assertSee('data-layouts', false)->assertSee('data-tile-menu', false)->assertSee('data-more-btn', false)->assertSee('Affichage du live');
        // L'hôte et les modérateurs ont les boutons « couper » (micro / caméra, un par un ou tous) ; les autres non
        $mod = User::factory()->create(); LiveModerator::create(['live_id' => $live->id, 'user_id' => $mod->id]);
        $this->actingAs($mod)->get("/live/{$live->id}")->assertOk()->assertSee('data-mute-all', false)->assertSee('data-quick-mic', false)->assertSee('data-more-btn', false);
        $this->actingAs($fan)->get("/live/{$live->id}")->assertOk()->assertSee('data-join-btn', false)->assertSee('data-join-pill', false)->assertSee('Demander à rejoindre le live');
    }
}
