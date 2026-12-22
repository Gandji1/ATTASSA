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
        $this->assertSame('invited', $live->guests()->value('status'));
        Event::assertDispatched(LiveStateChanged::class, fn ($e) => $e->change === 'guest_invited' && $e->userId === $fan->id);
        $this->assertSame(1, $fan->notifications()->where('data->type', 'live_invited')->count());
        $this->actingAs($fan)->postJson("/live/{$live->id}/guest/accept")->assertOk();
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

    public function test_l_hote_peut_inviter_un_spectateur_present_pas_un_inconnu(): void
    {
        [$host, $present, $inconnu] = User::factory()->count(3)->create();
        $live = $this->live($host);
        $this->actingAs($host)->postJson("/live/{$live->id}/invite", ['user_id' => $inconnu->id])->assertStatus(422);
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
        $this->assertSame([$fan->id, $muet->id, $ami->id], array_column($r, 'id'), 'Demandes, puis spectateurs présents, puis amis.');
        $this->assertSame('request', $r[0]['why']);
        $this->assertSame('requested', $r[0]['state']);
        $q = $this->actingAs($host)->getJson("/live/{$live->id}/invitables?q=".urlencode($ami->first_name))->assertOk()->json('users');
        $this->assertContains($ami->id, array_column($q, 'id'));
        $this->actingAs($fan)->getJson("/live/{$live->id}/invitables")->assertForbidden();
    }

    public function test_trois_invites_au_maximum_aussi_pour_les_demandes(): void
    {
        $host = User::factory()->create(); $live = $this->live($host);
        $fans = User::factory()->count(4)->create();
        foreach ($fans as $f) { $this->actingAs($f)->postJson("/live/{$live->id}/guest/request")->assertOk(); }
        $codes = [];
        foreach ($fans as $f) { $codes[] = $this->actingAs($host)->postJson("/live/{$live->id}/guests/{$f->id}/answer", ['action' => 'accept'])->status(); }
        $this->assertSame([200, 200, 200, 422], $codes);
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

    public function test_quand_la_vedette_quitte_la_scene_l_ecran_revient_a_l_hote(): void
    {
        [$host, $invite] = User::factory()->count(2)->create();
        $live = $this->live($host);
        $live->guests()->create(['user_id' => $invite->id, 'status' => 'joined', 'joined_at' => now()]);
        $live->update(['layout' => 'spotlight', 'layout_focus' => $invite->id]);
        $this->actingAs($host)->postJson("/live/{$live->id}/guests/{$invite->id}/remove")->assertOk();
        $this->assertNull($live->fresh()->layout_focus);
    }

    public function test_la_page_du_live_montre_les_boutons(): void
    {
        [$host, $fan] = User::factory()->count(2)->create();
        $live = $this->live($host);
        $this->actingAs($host)->get("/live/{$live->id}")->assertOk()->assertSee('data-invite-btn', false)->assertSee('data-layouts', false)->assertSee('Disposition de l');
        $this->actingAs($fan)->get("/live/{$live->id}")->assertOk()->assertSee('data-join-btn', false)->assertSee('Rejoindre');
    }
}
