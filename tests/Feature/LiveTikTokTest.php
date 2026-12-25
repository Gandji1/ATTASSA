<?php

namespace Tests\Feature;

use App\Events\LiveGiftEvent;
use App\Events\LiveReactionEvent;
use App\Events\LiveSignal;
use App\Events\LiveStateChanged;
use App\Models\Friendship;
use App\Models\Live;
use App\Models\LiveBadge;
use App\Models\LiveBattle;
use App\Models\LiveMessage;
use App\Models\Report;
use App\Models\User;
use App\Models\UserBlock;
use App\Models\Wallet;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Lives « façon TikTok » : cadeaux, combos, objectif, duels, modération, mode lent, épingle, live suivant, vignette, bilan. */
class LiveTikTokTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        Cache::flush();
        config(['services.livekit' => ['url' => 'wss://lk.test', 'api_url' => null, 'api_key' => 'APItestkey',
            'api_secret' => 'secret-de-test-assez-long-pour-hs256-0123456789', 'token_ttl' => 7200, 'call_room_max' => 12]]);
        Event::fake([LiveStateChanged::class, LiveSignal::class, LiveGiftEvent::class, LiveReactionEvent::class, \App\Events\LiveMessageEvent::class]);
        \Illuminate\Support\Facades\Http::fake();
    }

    private function live(User $host, string $privacy = 'public', string $status = 'live'): Live
    {
        return $host->lives()->create([
            'title' => 'Test', 'privacy' => $privacy, 'status' => $status, 'stream_key' => bin2hex(random_bytes(8)),
            'liveable_type' => User::class, 'liveable_id' => $host->id, 'started_at' => $status === 'live' ? now() : null,
        ]);
    }

    private function riche(float $solde = 100000): User
    {
        $u = User::factory()->create();
        if ($solde > 0) Wallet::forUser($u)->credit($solde, 'Recharge de test');
        return $u;
    }

    private function solde(User $u): float { return (float) Wallet::forUser($u)->fresh()->balance; }

    private function invite(Live $live, User $guest): void
    {
        $live->guests()->create(['user_id' => $guest->id, 'status' => 'joined', 'joined_at' => now()]);
    }

    // ── Cadeaux ─────────────────────────────────────────────────────────────

    public function test_un_spectateur_offre_un_cadeau_avec_combo_credite_l_hote_et_diffuse(): void
    {
        $host = $this->riche(0); $fan = $this->riche(10000);
        $live = $this->live($host);

        $r = $this->actingAs($fan)->postJson("/live/{$live->id}/badges", ['badge_type' => 'rocket', 'quantity' => 3])->assertOk()
            ->assertJsonPath('gift.gift', 'rocket')->assertJsonPath('gift.tier', 3)->assertJsonPath('gift.quantity', 3)
            ->assertJsonPath('gift.amount', 6000)->assertJsonPath('gift.sender.id', $fan->id)->assertJsonPath('gift.gifts_total', 6000);

        $this->assertEquals(4000, $r->json('balance'));
        $this->assertEquals(4000, $this->solde($fan));
        $this->assertEquals(4800, $this->solde($host), 'Le créateur reçoit sa part (80 %)');
        $this->assertDatabaseHas('live_badges', ['live_id' => $live->id, 'sender_id' => $fan->id, 'receiver_id' => $host->id, 'badge_type' => 'rocket', 'quantity' => 3]);
        $this->assertEquals(6000, (float) $live->fresh()->gifts_total);
        Event::assertDispatched(LiveGiftEvent::class, fn ($e) => $e->payload['gift'] === 'rocket' && $e->payload['quantity'] === 3);
    }

    public function test_cadeau_refuse_solde_insuffisant_hote_live_termine_bloque_ou_inconnu(): void
    {
        $host = $this->riche(0); $pauvre = $this->riche(50); $fan = $this->riche(); $bloque = $this->riche();
        UserBlock::create(['blocker_id' => $host->id, 'blocked_id' => $bloque->id]);
        $live = $this->live($host);

        $this->actingAs($pauvre)->postJson("/live/{$live->id}/badges", ['badge_type' => 'crown'])->assertStatus(400);
        $this->assertSame(0, LiveBadge::count());
        $this->assertEquals(50, $this->solde($pauvre));

        Wallet::forUser($host)->credit(5000, 'x');
        $this->actingAs($host)->postJson("/live/{$live->id}/badges", ['badge_type' => 'heart'])->assertStatus(422);
        $this->actingAs($bloque)->postJson("/live/{$live->id}/badges", ['badge_type' => 'heart'])->assertForbidden();
        $this->actingAs($fan)->postJson("/live/{$live->id}/badges", ['badge_type' => 'licorne'])->assertStatus(422);
        $this->actingAs($fan)->postJson("/live/{$live->id}/badges", ['badge_type' => 'heart', 'quantity' => 100])->assertStatus(422);
        $this->actingAs($fan)->postJson("/live/{$live->id}/badges", ['badge_type' => 'heart', 'quantity' => 0])->assertStatus(422);

        $live->update(['status' => 'ended']);
        $this->actingAs($fan)->postJson("/live/{$live->id}/badges", ['badge_type' => 'heart'])->assertStatus(409);
        $this->assertSame(0, LiveBadge::count());
        $this->assertEquals(100000, $this->solde($fan));
    }

    public function test_cadeau_sur_un_live_prive_est_refuse_a_un_inconnu(): void
    {
        $host = $this->riche(0); $inconnu = $this->riche();
        $live = $this->live($host, 'friends');
        $this->actingAs($inconnu)->postJson("/live/{$live->id}/badges", ['badge_type' => 'heart'])->assertForbidden();
        $this->assertEquals(100000, $this->solde($inconnu));
    }

    public function test_niveaux_de_fan_et_objectif_atteint(): void
    {
        $host = $this->riche(0); $fan = $this->riche();
        $live = $this->live($host);
        $this->actingAs($host)->patchJson("/live/{$live->id}/settings", ['goal_label' => 'Nouveau micro', 'goal_amount' => 1500])->assertOk()->assertJsonPath('goal.amount', 1500);

        $a = $this->actingAs($fan)->postJson("/live/{$live->id}/badges", ['badge_type' => 'crown'])->assertOk()->json('gift');
        $this->assertSame(2, $a['sender']['level']);   // 1000 ≥ 100 et ≥ 1000
        $this->assertTrue($a['level_up']);
        $this->assertFalse($a['goal_reached']);
        $this->assertEqualsWithDelta(0.6667, $a['goal']['progress'], 0.001);

        $b = $this->actingAs($fan)->postJson("/live/{$live->id}/badges", ['badge_type' => 'diamond'])->assertOk()->json('gift');
        $this->assertTrue($b['goal_reached']);
        $this->assertFalse($b['level_up']);

        $c = $this->actingAs($fan)->postJson("/live/{$live->id}/badges", ['badge_type' => 'heart'])->assertOk()->json('gift');
        $this->assertFalse($c['goal_reached'], 'L\'objectif n\'est célébré qu\'une fois');
    }

    public function test_les_meilleurs_donateurs_sont_classes(): void
    {
        $host = $this->riche(0); [$a, $b, $c] = [$this->riche(), $this->riche(), $this->riche()];
        $live = $this->live($host);
        $this->actingAs($a)->postJson("/live/{$live->id}/badges", ['badge_type' => 'heart']);
        $this->actingAs($b)->postJson("/live/{$live->id}/badges", ['badge_type' => 'crown']);
        $this->actingAs($c)->postJson("/live/{$live->id}/badges", ['badge_type' => 'star']);
        $top = $this->actingAs($a)->getJson("/live/{$live->id}/snapshot")->assertOk()->json('top_gifters');
        $this->assertSame([$b->id, $c->id, $a->id], array_column($top, 'id'));
        $this->assertEquals(1000, $top[0]['total']);
    }

    // ── Duels ───────────────────────────────────────────────────────────────

    public function test_duel_les_cadeaux_vont_au_bon_camp_et_le_gagnant_est_designe(): void
    {
        $host = $this->riche(0); $guest = $this->riche(0); $fan = $this->riche(); $live = $this->live($host);
        $this->invite($live, $guest);

        $this->actingAs($fan)->postJson("/live/{$live->id}/battle", ['opponent_id' => $guest->id])->assertForbidden();
        $this->actingAs($host)->postJson("/live/{$live->id}/battle", ['opponent_id' => $fan->id])->assertStatus(422);
        $this->actingAs($host)->postJson("/live/{$live->id}/battle", ['opponent_id' => $guest->id, 'duration' => 10])->assertStatus(422);
        $this->actingAs($host)->postJson("/live/{$live->id}/battle", ['opponent_id' => $guest->id, 'duration' => 60])->assertCreated()
            ->assertJsonPath('status', 'active')->assertJsonPath('opponent.id', $guest->id);
        $this->actingAs($host)->postJson("/live/{$live->id}/battle", ['opponent_id' => $guest->id])->assertStatus(409);

        $this->actingAs($fan)->postJson("/live/{$live->id}/badges", ['badge_type' => 'crown', 'to' => 'opponent'])->assertOk()
            ->assertJsonPath('gift.recipient_id', $guest->id)->assertJsonPath('gift.battle.opponent.score', 1000);
        $this->actingAs($fan)->postJson("/live/{$live->id}/badges", ['badge_type' => 'star'])->assertOk()->assertJsonPath('gift.battle.host.score', 250);
        $this->assertEquals(800, $this->solde($guest));
        $this->assertEquals(200, $this->solde($host));

        $this->travel(61)->seconds();
        $snap = $this->actingAs($fan)->getJson("/live/{$live->id}/snapshot")->assertOk()->json();
        $this->assertNull($snap['battle'], 'Un duel terminé n\'est plus « en cours »');
        $b = LiveBattle::first();
        $this->assertSame('ended', $b->status);
        $this->assertSame($guest->id, $b->winner_id);
        $this->actingAs($fan)->postJson("/live/{$live->id}/badges", ['badge_type' => 'heart', 'to' => 'opponent'])->assertOk()
            ->assertJsonPath('gift.recipient_id', $host->id);
    }

    public function test_match_a_quatre_chaque_camp_a_son_score_et_le_plus_gros_total_gagne(): void
    {
        $host = $this->riche(0); $a = $this->riche(0); $b = $this->riche(0); $c = $this->riche(0); $fan = $this->riche(); $live = $this->live($host);
        foreach ([$a, $b, $c] as $u) $this->invite($live, $u);

        $this->actingAs($host)->postJson("/live/{$live->id}/battle", ['opponent_ids' => [$a->id, $b->id, $c->id, $fan->id]])->assertStatus(422);
        $r = $this->actingAs($host)->postJson("/live/{$live->id}/battle", ['opponent_ids' => [$a->id, $b->id, $c->id], 'duration' => 60])
            ->assertCreated()->assertJsonPath('status', 'active')->json();
        $this->assertSame([$host->id, $a->id, $b->id, $c->id], array_column($r['sides'], 'id'), 'L\'hôte puis les trois adversaires');

        $this->actingAs($fan)->postJson("/live/{$live->id}/badges", ['badge_type' => 'crown', 'to_side' => $b->id])->assertOk()
            ->assertJsonPath('gift.recipient_id', $b->id);
        $this->actingAs($fan)->postJson("/live/{$live->id}/badges", ['badge_type' => 'star', 'to_side' => $a->id])->assertOk();
        $scores = collect($this->actingAs($fan)->getJson("/live/{$live->id}/snapshot")->json('battle.sides'))->pluck('score', 'id');
        $this->assertSame([0, 250, 1000, 0], [$scores[$host->id], $scores[$a->id], $scores[$b->id], $scores[$c->id]]);

        $this->travel(61)->seconds();
        $this->actingAs($fan)->getJson("/live/{$live->id}/snapshot")->assertOk();
        $this->assertSame($b->id, LiveBattle::first()->winner_id, 'Le camp qui a reçu le plus de cadeaux gagne');
    }

    public function test_duel_arrete_quand_l_invite_quitte_la_scene_et_fin_manuelle(): void
    {
        $host = $this->riche(0); $guest = $this->riche(0); $live = $this->live($host);
        $this->invite($live, $guest);
        $this->actingAs($host)->postJson("/live/{$live->id}/battle", ['opponent_id' => $guest->id])->assertCreated();
        $this->actingAs($host)->postJson("/live/{$live->id}/guests/{$guest->id}/remove")->assertOk();
        $this->assertSame('ended', LiveBattle::first()->status);

        $live->guests()->where('user_id', $guest->id)->update(['status' => 'joined']);
        $this->actingAs($host)->postJson("/live/{$live->id}/battle", ['opponent_id' => $guest->id])->assertCreated();
        $this->actingAs($host)->postJson("/live/{$live->id}/battle/end")->assertOk()->assertJsonPath('status', 'ended');
        $this->actingAs($host)->postJson("/live/{$live->id}/battle/end")->assertNotFound();

        // Match relancé : à la fin du temps, la manche suivante part toute seule (après une pause), et la victoire est comptée
        $fan = $this->riche();
        $this->actingAs($host)->postJson("/live/{$live->id}/battle", ['opponent_id' => $guest->id, 'duration' => 60, 'repeat' => true])->assertCreated()->assertJsonPath('auto_repeat', true);
        $this->actingAs($fan)->postJson("/live/{$live->id}/badges", ['badge_type' => 'heart', 'to_side' => $guest->id])->assertOk();
        $this->travel(61)->seconds();
        $suite = $this->actingAs($fan)->getJson("/live/{$live->id}/snapshot")->assertOk()->json('battle');
        $this->assertSame([2, 'active', $guest->id], [$suite['round'], $suite['status'], $suite['previous']['winner_id']]);
        $this->assertSame([0, 1], array_column($suite['sides'], 'wins'));
        $this->assertGreaterThan(0, $suite['starts_in']);
        // Arrêt pendant la pause : on revient au dernier résultat, et rien ne repart
        $this->actingAs($host)->postJson("/live/{$live->id}/battle/end")->assertOk()->assertJsonPath('round', 1)->assertJsonPath('status', 'ended');
        $this->travel(200)->seconds();
        $this->assertNull($this->actingAs($fan)->getJson("/live/{$live->id}/snapshot")->json('battle'));
    }

    // ── Cœurs ───────────────────────────────────────────────────────────────

    public function test_cœurs_en_rafale(): void
    {
        $host = $this->riche(0); $fan = $this->riche(0); $live = $this->live($host);
        $this->actingAs($fan)->postJson("/live/{$live->id}/react", ['type' => 'love', 'count' => 25])->assertOk()->assertJsonPath('likes', 25);
        $this->actingAs($fan)->postJson("/live/{$live->id}/react", ['type' => 'love'])->assertOk()->assertJsonPath('likes', 26);
        $this->actingAs($fan)->postJson("/live/{$live->id}/react", ['type' => 'love', 'count' => 31])->assertStatus(422);
        $this->actingAs($fan)->postJson("/live/{$live->id}/react", ['type' => 'love', 'count' => 0])->assertStatus(422);
        Event::assertDispatched(LiveReactionEvent::class, fn ($e) => $e->count === 25);
        $this->assertSame(26, $live->fresh()->reactions_count);
    }

    // ── Chat : silence, mode lent, épingle, suppression ─────────────────────

    public function test_silence_mode_lent_epingle_et_suppression(): void
    {
        $host = $this->riche(0); $mod = $this->riche(0); $a = $this->riche(0); $b = $this->riche(0);
        $live = $this->live($host);

        // Nomination d'un modérateur : l'hôte seul
        $this->actingAs($a)->postJson("/live/{$live->id}/moderators/{$mod->id}")->assertForbidden();
        $this->actingAs($host)->postJson("/live/{$live->id}/moderators/{$mod->id}")->assertOk()->assertJsonPath('moderator', true);
        $this->assertTrue($live->isModerator($mod));

        // Mode lent
        $this->actingAs($a)->patchJson("/live/{$live->id}/settings", ['slow_mode_seconds' => 10])->assertForbidden();
        $this->actingAs($mod)->patchJson("/live/{$live->id}/settings", ['slow_mode_seconds' => 10])->assertForbidden();
        $this->actingAs($host)->patchJson("/live/{$live->id}/settings", ['slow_mode_seconds' => 7])->assertStatus(422);
        $this->actingAs($host)->patchJson("/live/{$live->id}/settings", ['slow_mode_seconds' => 10])->assertOk()->assertJsonPath('slow_mode', 10);
        $m1 = $this->actingAs($a)->postJson("/live/{$live->id}/message", ['message' => 'Salut'])->assertOk()->json('id');
        $this->actingAs($a)->postJson("/live/{$live->id}/message", ['message' => 'Encore'])->assertStatus(429);
        $this->actingAs($mod)->postJson("/live/{$live->id}/message", ['message' => 'a'])->assertOk();
        $this->actingAs($mod)->postJson("/live/{$live->id}/message", ['message' => 'b'])->assertOk();
        $this->travel(11)->seconds();
        $this->actingAs($a)->postJson("/live/{$live->id}/message", ['message' => 'Encore'])->assertOk();
        $this->travelBack();

        // Épingle : modérateur oui, simple spectateur non
        $this->actingAs($b)->postJson("/live/{$live->id}/pin/{$m1}")->assertForbidden();
        $this->actingAs($mod)->postJson("/live/{$live->id}/pin/{$m1}")->assertOk()->assertJsonPath('pinned.content', 'Salut');
        $snap = $this->actingAs($b)->getJson("/live/{$live->id}/snapshot")->json();
        $this->assertSame('Salut', $snap['pinned']['content']);

        // Suppression d'un message : l'épingle saute avec
        $this->actingAs($b)->deleteJson("/live/{$live->id}/messages/{$m1}")->assertForbidden();
        $this->actingAs($mod)->deleteJson("/live/{$live->id}/messages/{$m1}")->assertOk();
        $this->assertNull($live->fresh()->pinned_message_id);
        $this->assertNull(LiveMessage::find($m1));

        // Silence
        $this->actingAs($b)->postJson("/live/{$live->id}/restrict/{$a->id}", ['type' => 'mute'])->assertForbidden();
        $this->actingAs($mod)->postJson("/live/{$live->id}/restrict/{$a->id}", ['type' => 'mute', 'minutes' => 5])->assertOk();
        $this->actingAs($a)->postJson("/live/{$live->id}/message", ['message' => 'je parle'])->assertForbidden();
        $this->assertTrue($this->actingAs($a)->getJson("/live/{$live->id}/snapshot")->json('muted'));
        $this->travel(6)->minutes();
        $this->actingAs($a)->postJson("/live/{$live->id}/message", ['message' => 'je parle'])->assertOk();
        $this->travelBack();

        $this->actingAs($mod)->postJson("/live/{$live->id}/restrict/{$b->id}", ['type' => 'mute'])->assertOk();
        $this->actingAs($mod)->deleteJson("/live/{$live->id}/restrict/{$b->id}", ['type' => 'mute'])->assertOk();
        $this->actingAs($b)->postJson("/live/{$live->id}/message", ['message' => 'de retour'])->assertOk();
    }

    public function test_garde_fous_de_moderation_et_expulsion(): void
    {
        $host = $this->riche(0); $mod = $this->riche(0); $mod2 = $this->riche(0); $a = $this->riche(0);
        $live = $this->live($host);
        $this->actingAs($host)->postJson("/live/{$live->id}/moderators/{$mod->id}")->assertOk();
        $this->actingAs($host)->postJson("/live/{$live->id}/moderators/{$mod2->id}")->assertOk();

        $this->actingAs($mod)->postJson("/live/{$live->id}/restrict/{$host->id}", ['type' => 'kick'])->assertForbidden();
        $this->actingAs($mod)->postJson("/live/{$live->id}/restrict/{$mod2->id}", ['type' => 'mute'])->assertForbidden();
        $this->actingAs($mod)->postJson("/live/{$live->id}/restrict/{$mod->id}", ['type' => 'mute'])->assertStatus(422);
        $this->actingAs($host)->postJson("/live/{$live->id}/restrict/{$mod2->id}", ['type' => 'mute'])->assertOk();

        // Expulsion : plus d'accès (page, jeton, cadeaux), plus dans la grille
        $this->actingAs($a)->postJson("/live/{$live->id}/token")->assertOk();
        $this->actingAs($mod)->postJson("/live/{$live->id}/restrict/{$a->id}", ['type' => 'kick'])->assertOk();
        $this->actingAs($a)->postJson("/live/{$live->id}/token")->assertForbidden();
        $this->actingAs($a)->get("/live/{$live->id}")->assertForbidden();
        $this->actingAs($a)->postJson("/live/{$live->id}/badges", ['badge_type' => 'heart'])->assertForbidden();
        $this->assertCount(0, Live::discoverFor($a));
        Event::assertDispatched(LiveSignal::class, fn ($e) => $e->type === 'kicked' && $e->data['user_id'] === $a->id);
        $this->assertNotNull(\App\Models\LiveViewer::where('user_id', $a->id)->first()->left_at);

        // Levée de l'expulsion
        $this->actingAs($mod)->deleteJson("/live/{$live->id}/restrict/{$a->id}", ['type' => 'kick'])->assertOk();
        $this->actingAs($a)->postJson("/live/{$live->id}/token")->assertOk();
    }

    public function test_nombre_maximum_de_moderateurs_et_retrait(): void
    {
        $host = $this->riche(0); $live = $this->live($host);
        $users = User::factory()->count(6)->create();
        foreach ($users->take(5) as $u) $this->actingAs($host)->postJson("/live/{$live->id}/moderators/{$u->id}")->assertOk();
        $this->actingAs($host)->postJson("/live/{$live->id}/moderators/{$users[5]->id}")->assertStatus(422);
        $this->actingAs($host)->postJson("/live/{$live->id}/moderators/{$users[0]->id}")->assertOk()->assertJsonPath('moderator', false);
        $this->actingAs($host)->postJson("/live/{$live->id}/moderators/{$users[5]->id}")->assertOk();
        $this->actingAs($host)->postJson("/live/{$live->id}/moderators/{$host->id}")->assertStatus(422);
    }

    public function test_commentaires_et_cœurs_peuvent_etre_coupes_par_l_hote(): void
    {
        $host = $this->riche(0); $a = $this->riche(0); $live = $this->live($host);
        $this->actingAs($host)->patchJson("/live/{$live->id}/settings", ['allow_comments' => false, 'allow_reactions' => false])->assertOk();
        $this->actingAs($a)->postJson("/live/{$live->id}/message", ['message' => 'x'])->assertForbidden();
        $this->actingAs($a)->postJson("/live/{$live->id}/react", ['type' => 'like'])->assertForbidden();
        Event::assertDispatched(LiveSignal::class, fn ($e) => $e->type === 'settings' && $e->data['allow_comments'] === false);
        $this->actingAs($host)->patchJson("/live/{$live->id}/settings", ['goal_amount' => 50])->assertStatus(422);
        $this->actingAs($host)->patchJson("/live/{$live->id}/settings", ['goal_amount' => 500, 'goal_label' => 'Un but'])->assertOk();
        $this->actingAs($host)->patchJson("/live/{$live->id}/settings", ['goal_amount' => null])->assertOk()->assertJsonPath('goal', null);
        $this->assertNull($live->fresh()->goal_label);
    }

    // ── Découverte, live suivant ────────────────────────────────────────────

    public function test_live_suivant_boucle_et_ignore_bloques_amis_seulement_et_termines(): void
    {
        $me = User::factory()->create();
        [$h1, $h2, $h3, $bloque, $inconnuPrive] = User::factory()->count(5)->create();
        Friendship::create(['sender_id' => $me->id, 'receiver_id' => $h3->id, 'status' => 'accepted']);
        UserBlock::create(['blocker_id' => $me->id, 'blocked_id' => $bloque->id]);
        $l1 = $this->live($h1); $l2 = $this->live($h2); $l3 = $this->live($h3, 'friends');
        $this->live($bloque); $this->live($inconnuPrive, 'friends'); $this->live($h1, 'public', 'ended');
        $l1->update(['total_viewers' => 50]); $l2->update(['total_viewers' => 10]);

        // Les amis d'abord, puis l'audience
        $this->assertSame([$l3->id, $l1->id, $l2->id], Live::discoverFor($me)->pluck('id')->all());

        $this->actingAs($me)->getJson("/live/next?current={$l3->id}")->assertOk()->assertJsonPath('id', $l1->id);
        $this->actingAs($me)->getJson("/live/next?current={$l2->id}")->assertOk()->assertJsonPath('id', $l3->id);
        $this->actingAs($me)->getJson("/live/next?current={$l3->id}&dir=prev")->assertOk()->assertJsonPath('id', $l2->id);
        $this->actingAs($me)->getJson("/live/next")->assertOk()->assertJsonPath('id', $l3->id);

        $this->actingAs($h1)->getJson("/live/next?current={$l1->id}")->assertOk()->assertJsonPath('id', $l2->id);
    }

    public function test_instantane_reserve_aux_personnes_autorisees(): void
    {
        $host = User::factory()->create(); $inconnu = User::factory()->create();
        $live = $this->live($host, 'only_me');
        $this->actingAs($inconnu)->getJson("/live/{$live->id}/snapshot")->assertForbidden();
        $s = $this->actingAs($host)->getJson("/live/{$live->id}/snapshot")->assertOk()->json();
        foreach (['status', 'viewers', 'likes', 'gifts_total', 'goal', 'pinned', 'top_gifters', 'battle', 'slow_mode', 'allow_comments', 'muted'] as $k) $this->assertArrayHasKey($k, $s);
    }

    // ── Vignette, bilan ─────────────────────────────────────────────────────

    public function test_vignette_hote_seulement_image_valide(): void
    {
        Storage::fake(media_disk());
        $host = User::factory()->create(); $autre = User::factory()->create(); $live = $this->live($host);
        $img = fn () => UploadedFile::fake()->image('v.jpg', 360, 640);

        $this->actingAs($autre)->postJson("/live/{$live->id}/thumbnail", ['image' => $img()])->assertForbidden();
        $this->actingAs($host)->postJson("/live/{$live->id}/thumbnail", ['image' => UploadedFile::fake()->create('x.pdf', 10, 'application/pdf')])->assertStatus(422);
        $r = $this->actingAs($host)->postJson("/live/{$live->id}/thumbnail", ['image' => $img()])->assertOk();
        $first = $live->fresh()->thumbnail;
        $this->assertNotEmpty($r->json('thumbnail'));
        Storage::disk(media_disk())->assertExists($first);

        $this->actingAs($host)->postJson("/live/{$live->id}/thumbnail", ['image' => $img()])->assertOk();
        Storage::disk(media_disk())->assertMissing($first);
    }

    public function test_bilan_de_fin_de_live(): void
    {
        $host = $this->riche(0); $fan = $this->riche(); $live = $this->live($host);
        $live->update(['started_at' => now()->subMinutes(12), 'total_viewers' => 40, 'peak_viewers' => 15]);
        $this->actingAs($fan)->postJson("/live/{$live->id}/badges", ['badge_type' => 'diamond', 'quantity' => 2])->assertOk();
        $this->actingAs($fan)->postJson("/live/{$live->id}/react", ['type' => 'love', 'count' => 12])->assertOk();
        $this->actingAs($fan)->postJson("/live/{$live->id}/message", ['message' => 'bravo'])->assertOk();

        $this->actingAs($fan)->postJson("/live/{$live->id}/end")->assertForbidden();
        $s = $this->actingAs($host)->postJson("/live/{$live->id}/end")->assertOk()->json('summary');
        $this->assertEqualsWithDelta(720, $s['duration_seconds'], 2);
        $this->assertSame(40, $s['total_viewers']);
        $this->assertSame(15, $s['peak_viewers']);
        $this->assertSame(12, $s['likes']);
        $this->assertEquals(1000, $s['gifts_total']);
        $this->assertSame(1, $s['comments']);
        $this->assertSame($fan->id, $s['top_gifters'][0]['id']);
        // Idempotent
        $this->actingAs($host)->postJson("/live/{$live->id}/end")->assertOk()->assertJsonPath('summary.likes', 12);
    }

    // ── Signalement d'un live ───────────────────────────────────────────────

    public function test_un_live_peut_etre_signale_et_coupe_par_la_moderation(): void
    {
        $host = User::factory()->create(); $viewer = User::factory()->create();
        $mod = User::factory()->create(); $mod->assignRole('moderator');
        $live = $this->live($host);

        $this->actingAs($host)->postJson('/reports', ['reportable_type' => Live::class, 'reportable_id' => $live->id, 'reason' => 'spam'])->assertStatus(422);
        $this->actingAs($viewer)->postJson('/reports', ['reportable_type' => Live::class, 'reportable_id' => $live->id, 'reason' => 'violence'])->assertSuccessful();
        $report = Report::first();
        $this->assertSame(Live::class, $report->reportable_type);

        $this->actingAs($mod)->postJson("/admin/reports/{$report->id}/resolve", ['action' => 'remove'])->assertOk();
        $this->assertSame('cancelled', $live->fresh()->status);
        Event::assertDispatched(LiveStateChanged::class, fn ($e) => $e->change === 'ended');
        $this->actingAs($viewer)->postJson("/live/{$live->id}/token")->assertForbidden();
    }

    public function test_calcul_du_niveau_de_fan(): void
    {
        $this->assertSame(0, Live::fanLevel(0));
        $this->assertSame(0, Live::fanLevel(99));
        $this->assertSame(1, Live::fanLevel(100));
        $this->assertSame(3, Live::fanLevel(5000));
        $this->assertSame(5, Live::fanLevel(1_000_000));
    }

    // ── Pages ───────────────────────────────────────────────────────────────

    public function test_les_pages_du_live_s_affichent_pour_hote_spectateur_et_live_termine(): void
    {
        $host = $this->riche(0); $fan = $this->riche(); $ami = User::factory()->create();
        Friendship::create(['sender_id' => $fan->id, 'receiver_id' => $ami->id, 'status' => 'accepted']);
        $live = $this->live($host);
        $live->update(['goal_label' => 'Micro', 'goal_amount' => 1000, 'pinned_message_id' => null]);
        $msg = $live->messages()->create(['user_id' => $fan->id, 'content' => 'Coucou <script>alert(1)</script>']);
        $this->live($ami);

        $r = $this->actingAs($fan)->get("/live/{$live->id}")->assertOk()->assertSee('lv-root', false)->assertSee('liveRoom', false);
        $r->assertDontSee('<script>alert(1)</script>', false);     // le contenu des messages est échappé dans le JSON de la page
        $this->actingAs($host)->get("/live/{$live->id}")->assertOk()->assertSee('Terminer le live', false);
        $this->actingAs($fan)->get('/live')->assertOk()->assertSee('lv-card-grid', false)->assertSee('AMI');
        $this->actingAs($host)->get('/live/create')->assertOk()->assertSee('liveStudio', false);

        $live->update(['status' => 'ended']);
        $this->actingAs($fan)->get("/live/{$live->id}")->assertOk()->assertSee('Le live est terminé');
    }

    public function test_un_live_programme_apparait_dans_la_liste_de_l_hote(): void
    {
        $host = User::factory()->create();
        $s = $this->live($host, 'public', 'scheduled');
        $s->update(['title' => 'Concert privé', 'scheduled_at' => now()->addDay()]);
        $this->actingAs($host)->get('/live')->assertOk()->assertSee('Concert privé');
    }

    public function test_creation_d_un_live_avec_objectif_et_reglages_et_filtre_de_mots(): void
    {
        $host = User::factory()->create();
        $r = $this->actingAs($host)->postJson('/live', [
            'title' => 'Mon live', 'privacy' => 'public', 'goal_label' => 'Un ampli', 'goal_amount' => 2500,
            'slow_mode_seconds' => 5, 'allow_comments' => true, 'allow_reactions' => false,
        ])->assertCreated();
        $live = Live::find($r->json('live_id'));
        $this->assertEquals(2500, (float) $live->goal_amount);
        $this->assertSame('Un ampli', $live->goal_label);
        $this->assertSame(5, $live->slow_mode_seconds);
        $this->assertFalse($live->allow_reactions);
        $this->actingAs($host)->postJson('/live', ['privacy' => 'public', 'goal_amount' => 10])->assertStatus(422);
        $this->actingAs($host)->postJson('/live', ['privacy' => 'public', 'slow_mode_seconds' => 7])->assertStatus(422);
    }

    // ── Notification « est en direct » ─────────────────────────────────────

    private function reseau(): array
    {
        $host = User::factory()->create();
        $ami = User::factory()->create(); $abonne = User::factory()->create(); $bloque = User::factory()->create(); $etranger = User::factory()->create();
        Friendship::create(['sender_id' => $ami->id, 'receiver_id' => $host->id, 'status' => 'accepted']);
        Friendship::create(['sender_id' => $host->id, 'receiver_id' => $bloque->id, 'status' => 'accepted']);
        \App\Models\Follow::create(['follower_id' => $abonne->id, 'following_id' => $host->id]);
        \App\Models\Follow::create(['follower_id' => $bloque->id, 'following_id' => $host->id]);
        UserBlock::create(['blocker_id' => $host->id, 'blocked_id' => $bloque->id]);
        return [$host, $ami, $abonne, $bloque, $etranger];
    }

    private function nbLiveStarted(User $u): int
    {
        return $u->notifications()->where('type', \App\Notifications\LiveStarted::class)->count();
    }

    public function test_un_live_public_previent_amis_et_abonnes_sauf_bloques(): void
    {
        [$host, $ami, $abonne, $bloque, $etranger] = $this->reseau();

        $this->actingAs($host)->postJson('/live', ['title' => 'Soirée', 'privacy' => 'public'])->assertCreated();

        $this->assertSame(1, $this->nbLiveStarted($ami));
        $this->assertSame(1, $this->nbLiveStarted($abonne));
        $this->assertSame(0, $this->nbLiveStarted($bloque));
        $this->assertSame(0, $this->nbLiveStarted($etranger));
        $this->assertSame(0, $this->nbLiveStarted($host));
        $data = $ami->notifications()->first()->data;
        $this->assertSame('live_started', $data['type']);
        $this->assertStringContainsString('Soirée', $data['message']);
    }

    public function test_un_live_amis_ne_previent_que_les_amis_et_seulement_moi_personne(): void
    {
        [$host, $ami, $abonne] = $this->reseau();
        $this->actingAs($host)->postJson('/live', ['privacy' => 'friends'])->assertCreated();
        $this->assertSame(1, $this->nbLiveStarted($ami));
        $this->assertSame(0, $this->nbLiveStarted($abonne));

        $this->actingAs($host)->postJson('/live', ['privacy' => 'only_me'])->assertCreated();
        $this->assertSame(1, $this->nbLiveStarted($ami), 'pas de nouvelle notification');
    }

    public function test_un_live_programme_previent_au_demarrage_une_seule_fois(): void
    {
        [$host, $ami] = $this->reseau();
        $r = $this->actingAs($host)->postJson('/live', ['privacy' => 'public', 'scheduled_at' => now()->addHour()->toDateTimeString()])->assertCreated();
        $this->assertSame(0, $this->nbLiveStarted($ami), 'rien tant que le live n\'a pas commencé');

        $id = $r->json('live_id');
        $this->actingAs($host)->postJson("/live/{$id}/start")->assertOk();
        $this->assertSame(1, $this->nbLiveStarted($ami));

        \App\Jobs\NotifyLiveStarted::dispatchSync($id);
        $this->assertSame(1, $this->nbLiveStarted($ami), 'une seule fois par live');
    }

    public function test_la_preference_lives_coupe_la_notification(): void
    {
        [$host, $ami] = $this->reseau();
        $this->actingAs($ami)->putJson('/settings/notifications', ['notifications' => ['lives' => false]])->assertOk();
        $this->actingAs($host)->postJson('/live', ['privacy' => 'public'])->assertCreated();
        $this->assertSame(0, $this->nbLiveStarted($ami));
    }
}
