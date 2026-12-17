<?php

namespace Tests\Feature;

use App\Models\Friendship;
use App\Models\GameChallenge;
use App\Models\User;
use App\Models\UserBlock;
use App\Notifications\GameChallenge as GameChallengeNotification;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** Défis d'échecs via l'API « défi ouvert » de Lichess, catalogue sans faux jeux. */
class JeuxTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
    }

    private function amis(): array
    {
        [$a, $b] = [User::factory()->create(), User::factory()->create()];
        Friendship::create(['sender_id' => $a->id, 'receiver_id' => $b->id, 'status' => 'accepted']);
        return [$a, $b];
    }

    private function fakeLichess(): void
    {
        Http::fake(['lichess.org/api/challenge/open' => Http::response([
            'challenge' => ['id' => 'AbCd1234', 'url' => 'https://lichess.org/AbCd1234', 'status' => 'created'],
            'urlWhite'  => 'https://lichess.org/AbCd1234?color=white',
            'urlBlack'  => 'https://lichess.org/AbCd1234?color=black',
        ], 200)]);
    }

    public function test_le_catalogue_ne_contient_que_les_echecs_sans_faux_chiffres(): void
    {
        [$a] = $this->amis();
        $r = $this->actingAs($a)->get('/games')->assertOk();
        $r->assertSee('Échecs')->assertDontSee('joueurs actifs')->assertDontSee('Ludo')->assertDontSee('Quiz Afrique')->assertDontSee('Mots croisés');
        $this->actingAs($a)->get('/games/ludo')->assertNotFound();
        $this->actingAs($a)->get('/games/chess')->assertOk();
    }

    public function test_un_defi_cree_la_partie_chez_lichess_et_notifie_l_ami(): void
    {
        Notification::fake();
        $this->fakeLichess();
        [$a, $b] = $this->amis();

        $r = $this->actingAs($a)->postJson('/games/challenge', ['user_id' => $b->id, 'time_minutes' => 5, 'increment_seconds' => 3])->assertCreated();
        $this->assertSame('https://lichess.org/AbCd1234?color=white', $r->json('url'));

        $c = GameChallenge::firstOrFail();
        $this->assertSame('pending', $c->status);
        $this->assertSame('AbCd1234', $c->external_id);
        $this->assertSame(5, $c->time_minutes);
        Http::assertSent(fn ($req) => $req->url() === 'https://lichess.org/api/challenge/open'
            && $req['clock.limit'] == 300 && $req['clock.increment'] == 3 && $req['rated'] === 'false' && $req['variant'] === 'standard');
        Notification::assertSentTo($b, GameChallengeNotification::class, fn ($n) => $n->event === 'challenged');
    }

    public function test_defi_refuse_hors_amis_blocage_soi_meme_ou_doublon(): void
    {
        $this->fakeLichess();
        [$a, $b] = $this->amis();
        $etranger = User::factory()->create();

        $this->actingAs($a)->postJson('/games/challenge', ['user_id' => $etranger->id])->assertForbidden();
        $this->actingAs($a)->postJson('/games/challenge', ['user_id' => $a->id])->assertStatus(422);
        $this->actingAs($a)->postJson('/games/challenge', ['user_id' => $b->id, 'time_minutes' => 7])->assertStatus(422);
        $this->actingAs($a)->postJson('/games/challenge', ['user_id' => $b->id])->assertCreated();
        $this->actingAs($a)->postJson('/games/challenge', ['user_id' => $b->id])->assertStatus(422);   // doublon en attente

        UserBlock::create(['blocker_id' => $b->id, 'blocked_id' => $a->id]);
        GameChallenge::query()->delete();
        $this->actingAs($a)->postJson('/games/challenge', ['user_id' => $b->id])->assertForbidden();
        $this->assertSame(0, GameChallenge::count());
    }

    public function test_si_lichess_echoue_aucun_defi_n_est_enregistre(): void
    {
        Http::fake(['lichess.org/*' => Http::response('boom', 503)]);
        [$a, $b] = $this->amis();
        $this->actingAs($a)->postJson('/games/challenge', ['user_id' => $b->id])->assertStatus(502);
        $this->assertSame(0, GameChallenge::count());
    }

    public function test_une_reponse_lichess_vers_un_autre_domaine_est_rejetee(): void
    {
        Http::fake(['lichess.org/*' => Http::response([
            'challenge' => ['id' => 'x1'], 'urlWhite' => 'https://evil.example/phish', 'urlBlack' => 'https://lichess.org/x1?color=black',
        ], 200)]);
        [$a, $b] = $this->amis();
        $this->actingAs($a)->postJson('/games/challenge', ['user_id' => $b->id])->assertStatus(502);
        $this->assertSame(0, GameChallenge::count());
    }

    public function test_limite_de_defis_en_attente(): void
    {
        $this->fakeLichess();
        [$a] = $this->amis();
        foreach (range(1, 5) as $i) {
            $ami = User::factory()->create();
            Friendship::create(['sender_id' => $a->id, 'receiver_id' => $ami->id, 'status' => 'accepted']);
            $this->actingAs($a)->postJson('/games/challenge', ['user_id' => $ami->id])->assertCreated();
        }
        $sixieme = User::factory()->create();
        Friendship::create(['sender_id' => $a->id, 'receiver_id' => $sixieme->id, 'status' => 'accepted']);
        $this->actingAs($a)->postJson('/games/challenge', ['user_id' => $sixieme->id])->assertStatus(429);
    }

    public function test_accepter_donne_l_adresse_noire_et_notifie(): void
    {
        Notification::fake();
        $this->fakeLichess();
        [$a, $b] = $this->amis();
        $this->actingAs($a)->postJson('/games/challenge', ['user_id' => $b->id]);
        $c = GameChallenge::firstOrFail();

        $this->actingAs($a)->postJson("/games/challenges/{$c->id}/accept")->assertForbidden();   // le défieur ne s'auto-accepte pas
        $this->actingAs($b)->get("/games/challenges/{$c->id}")->assertOk()->assertSee('Accepter');
        $r = $this->actingAs($b)->postJson("/games/challenges/{$c->id}/accept")->assertOk();
        $this->assertSame('https://lichess.org/AbCd1234?color=black', $r->json('url'));
        $this->actingAs($b)->postJson("/games/challenges/{$c->id}/accept")->assertStatus(409);
        Notification::assertSentTo($a, GameChallengeNotification::class, fn ($n) => $n->event === 'accepted');
        $this->actingAs($a)->get("/games/challenges/{$c->id}")->assertOk()->assertSee('Défi accepté');
    }

    public function test_decliner_et_expiration(): void
    {
        Notification::fake();
        $this->fakeLichess();
        [$a, $b] = $this->amis();
        $this->actingAs($a)->postJson('/games/challenge', ['user_id' => $b->id]);
        $c = GameChallenge::firstOrFail();

        $this->actingAs($b)->postJson("/games/challenges/{$c->id}/decline")->assertOk();
        $this->assertSame('declined', $c->fresh()->status);
        Notification::assertSentTo($a, GameChallengeNotification::class, fn ($n) => $n->event === 'declined');

        $c2 = GameChallenge::create(['challenger_id' => $a->id, 'opponent_id' => $b->id, 'time_minutes' => 5, 'expires_at' => now()->subMinute(), 'external_id' => 'zz']);
        $this->actingAs($b)->postJson("/games/challenges/{$c2->id}/accept")->assertStatus(410);
        $this->assertSame('expired', $c2->effectiveStatus());
    }

    public function test_un_tiers_ne_voit_pas_le_defi_et_l_historique_est_reel(): void
    {
        $this->fakeLichess();
        [$a, $b] = $this->amis();
        $this->actingAs($a)->postJson('/games/challenge', ['user_id' => $b->id]);
        $c = GameChallenge::firstOrFail();

        $this->actingAs(User::factory()->create())->get("/games/challenges/{$c->id}")->assertForbidden();
        $this->actingAs($a)->get('/games')->assertOk()->assertSee($b->full_name)->assertSee('En attente');
        $this->actingAs($b)->get('/games')->assertOk()->assertSee('Défis reçus');
    }
}
