<?php

namespace Tests\Feature;

use App\Models\Friendship;
use App\Models\GameRoom;
use App\Models\User;
use App\Notifications\GameRoomInvited;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Jeux d'arcade : catalogue, invitation d'un ami, acceptation, accès à la salle, résultat. */
class JeuxArcadeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        Cache::flush();
    }

    private function membre(): User { $u = User::factory()->create(); $u->assignRole('user'); return $u; }
    private function amis(User $a, User $b): void { Friendship::create(['sender_id' => $a->id, 'receiver_id' => $b->id, 'status' => 'accepted']); }

    public function test_le_catalogue_propose_course_football_et_echecs(): void
    {
        $u = $this->membre();
        $this->actingAs($u)->get(route('games.index'))->assertOk()->assertSee('Course de voitures')->assertSee('Football')->assertSee('Échecs');
        $this->actingAs($u)->get(route('games.race'))->assertOk()->assertSee('data-play-solo', false);
        $this->actingAs($u)->get(route('games.football'))->assertOk()->assertSee('Coup d&#039;envoi', false);
    }

    public function test_inviter_un_ami_cree_la_salle_et_le_previent(): void
    {
        [$a, $b] = [$this->membre(), $this->membre()]; $this->amis($a, $b);
        \Illuminate\Support\Facades\Notification::fake();
        $r = $this->actingAs($a)->postJson(route('games.rooms.invite'), ['game' => 'race', 'user_id' => $b->id, 'laps' => 3])->assertCreated();
        $room = GameRoom::sole();
        $this->assertSame($a->id, $room->host_id); $this->assertSame($b->id, $room->guest_id); $this->assertSame(3, $room->settings['laps']);
        \Illuminate\Support\Facades\Notification::assertSentTo($b, GameRoomInvited::class);
        $this->assertSame(route('games.rooms.show', $room), $r->json('url'));
    }

    public function test_on_ne_peut_inviter_qu_un_ami_non_bloque(): void
    {
        [$a, $b] = [$this->membre(), $this->membre()];
        $this->actingAs($a)->postJson(route('games.rooms.invite'), ['game' => 'football', 'user_id' => $b->id])->assertForbidden();
        $this->actingAs($a)->postJson(route('games.rooms.invite'), ['game' => 'football', 'user_id' => $a->id])->assertStatus(422);
        $this->actingAs($a)->postJson(route('games.rooms.invite'), ['game' => 'poker', 'user_id' => $b->id])->assertStatus(422);
    }

    public function test_seuls_les_deux_joueurs_accedent_a_la_salle_et_l_invite_accepte(): void
    {
        [$a, $b, $c] = [$this->membre(), $this->membre(), $this->membre()]; $this->amis($a, $b);
        $this->actingAs($a)->postJson(route('games.rooms.invite'), ['game' => 'football', 'user_id' => $b->id, 'minutes' => 2])->assertCreated();
        $room = GameRoom::sole();

        $this->actingAs($c)->get(route('games.rooms.show', $room))->assertForbidden();
        $this->actingAs($a)->get(route('games.rooms.show', $room))->assertOk()->assertSee('En attente de');
        $this->actingAs($b)->get(route('games.rooms.show', $room))->assertOk()->assertSee('data-room-accept', false);
        $this->actingAs($a)->postJson(route('games.rooms.accept', $room))->assertForbidden();   // seul l'invité accepte

        $this->actingAs($b)->postJson(route('games.rooms.accept', $room))->assertOk();
        $this->assertSame('playing', $room->fresh()->status);
        $this->actingAs($a)->getJson(route('games.rooms.status', $room))->assertJson(['status' => 'playing']);
        $this->actingAs($b)->postJson(route('games.rooms.accept', $room))->assertStatus(409);
    }

    public function test_decliner_et_expiration(): void
    {
        [$a, $b] = [$this->membre(), $this->membre()]; $this->amis($a, $b);
        $this->actingAs($a)->postJson(route('games.rooms.invite'), ['game' => 'race', 'user_id' => $b->id])->assertCreated();
        $room = GameRoom::sole();
        $this->actingAs($b)->postJson(route('games.rooms.decline', $room))->assertOk();
        $this->assertSame('declined', $room->fresh()->status);

        $room2 = GameRoom::create(['game' => 'race', 'host_id' => $a->id, 'guest_id' => $b->id, 'expires_at' => now()->subMinute()]);
        $this->actingAs($b)->postJson(route('games.rooms.accept', $room2))->assertStatus(409);
        $this->assertSame('expired', $room2->fresh()->effectiveStatus());
    }

    public function test_course_le_vainqueur_est_celui_au_meilleur_temps(): void
    {
        [$a, $b] = [$this->membre(), $this->membre()];
        $room = GameRoom::create(['game' => 'race', 'host_id' => $a->id, 'guest_id' => $b->id, 'status' => 'playing', 'expires_at' => now()->addHour()]);
        $this->actingAs($a)->postJson(route('games.rooms.result', $room), ['time_ms' => 95000])->assertOk()->assertJson(['status' => 'playing']);
        $this->actingAs($b)->postJson(route('games.rooms.result', $room), ['time_ms' => 90500])->assertOk()->assertJson(['status' => 'finished', 'winner_id' => $b->id]);
        $this->assertSame($b->id, $room->fresh()->winner_id);
        // le résultat est définitif
        $this->actingAs($a)->postJson(route('games.rooms.result', $room), ['time_ms' => 1000])->assertOk()->assertJson(['winner_id' => $b->id]);
    }

    public function test_football_le_score_de_l_hote_fait_foi_et_l_egalite_existe(): void
    {
        [$a, $b] = [$this->membre(), $this->membre()];
        $room = GameRoom::create(['game' => 'football', 'host_id' => $a->id, 'guest_id' => $b->id, 'status' => 'playing', 'expires_at' => now()->addHour()]);
        $this->actingAs($b)->postJson(route('games.rooms.result', $room), ['goals_for' => 1, 'goals_against' => 3])->assertOk();
        $this->actingAs($a)->postJson(route('games.rooms.result', $room), ['goals_for' => 3, 'goals_against' => 1])->assertOk()->assertJson(['status' => 'finished', 'winner_id' => $a->id]);

        $nul = GameRoom::create(['game' => 'football', 'host_id' => $a->id, 'guest_id' => $b->id, 'status' => 'playing', 'expires_at' => now()->addHour()]);
        $this->actingAs($a)->postJson(route('games.rooms.result', $nul), ['goals_for' => 2, 'goals_against' => 2]);
        $this->actingAs($b)->postJson(route('games.rooms.result', $nul), ['goals_for' => 2, 'goals_against' => 2])->assertJson(['status' => 'finished', 'winner_id' => null]);
    }

    public function test_l_abandon_donne_la_victoire_a_l_autre_joueur(): void
    {
        [$a, $b] = [$this->membre(), $this->membre()];
        $room = GameRoom::create(['game' => 'race', 'host_id' => $a->id, 'guest_id' => $b->id, 'status' => 'playing', 'expires_at' => now()->addHour()]);
        $this->actingAs($a)->postJson(route('games.rooms.result', $room), ['quit' => true])->assertOk()->assertJson(['status' => 'finished', 'winner_id' => $b->id]);
    }

    public function test_un_resultat_invalide_est_refuse(): void
    {
        [$a, $b] = [$this->membre(), $this->membre()];
        $room = GameRoom::create(['game' => 'race', 'host_id' => $a->id, 'guest_id' => $b->id, 'status' => 'playing', 'expires_at' => now()->addHour()]);
        $this->actingAs($a)->postJson(route('games.rooms.result', $room), ['time_ms' => 5])->assertStatus(422);   // trop court pour être vrai
        $outsider = $this->membre();
        $this->actingAs($outsider)->postJson(route('games.rooms.result', $room), ['time_ms' => 90000])->assertForbidden();
    }

    public function test_le_canal_de_la_salle_est_reserve_aux_deux_joueurs(): void
    {
        [$a, $b, $c] = [$this->membre(), $this->membre(), $this->membre()];
        $room = GameRoom::create(['game' => 'race', 'host_id' => $a->id, 'guest_id' => $b->id, 'status' => 'playing', 'expires_at' => now()->addHour()]);
        $cb = collect(\Illuminate\Support\Facades\Broadcast::getChannels() ?? [])->get('game.{roomId}');
        $this->assertNotNull($cb, 'canal déclaré');
        $this->assertTrue((bool) $cb($a, $room->id));
        $this->assertTrue((bool) $cb($b, $room->id));
        $this->assertFalse((bool) $cb($c, $room->id));
    }
}
