<?php

namespace Tests\Feature;

use App\Models\Hashtag;
use App\Models\Poll;
use App\Models\PollVote;
use App\Models\Post;
use App\Models\TrendingTopic;
use App\Models\User;
use App\Models\UserBlock;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Tests\TestCase;

/** Sondages (création, vote, visibilité) et calcul des hashtags tendance. */
class SondagesEtTendancesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
    }

    private function membre(): User
    {
        return tap(User::factory()->create(), fn ($u) => $u->assignRole('user'));
    }

    private function sondage(User $auteur, array $over = []): Poll
    {
        $this->actingAs($auteur)->postJson('/posts', array_merge([
            'content' => 'Quel est le meilleur fruit ?', 'privacy' => 'public', 'poll_options' => ['Mangue', 'Ananas', 'Papaye'],
        ], $over))->assertCreated();
        return Poll::latest('id')->firstOrFail();
    }

    // ───── Création ─────

    public function test_creer_un_sondage_depuis_le_formulaire_de_publication(): void
    {
        $a = $this->membre();
        $poll = $this->sondage($a, ['poll_ends_at' => now()->addDay()->toDateTimeString(), 'poll_multiple' => 1]);

        $post = Post::findOrFail($poll->post_id);
        $this->assertSame('poll', $post->type);
        $this->assertSame('Quel est le meilleur fruit ?', $poll->question);
        $this->assertTrue($poll->multiple_choice);
        $this->assertTrue($poll->ends_at->isFuture());
        $this->assertSame(['Mangue', 'Ananas', 'Papaye'], $poll->options->pluck('text')->all());
        $this->assertSame([0, 1, 2], $poll->options->pluck('sort_order')->all());
    }

    public function test_un_sondage_demande_une_question_et_deux_options_differentes(): void
    {
        $a = $this->membre();
        $this->actingAs($a)->postJson('/posts', ['content' => 'Q ?', 'privacy' => 'public', 'poll_options' => ['Seule']])->assertStatus(422)->assertJsonValidationErrors('poll_options');
        $this->actingAs($a)->postJson('/posts', ['content' => 'Q ?', 'privacy' => 'public', 'poll_options' => ['Oui', ' oui ']])->assertStatus(422);
        $this->actingAs($a)->postJson('/posts', ['content' => '', 'privacy' => 'public', 'poll_options' => ['A', 'B']])->assertStatus(422);
        $this->actingAs($a)->postJson('/posts', ['content' => 'Q ?', 'privacy' => 'public', 'poll_options' => ['A', 'B'], 'poll_ends_at' => now()->subDay()->toDateTimeString()])->assertStatus(422);
        $this->actingAs($a)->postJson('/posts', ['content' => 'Q ?', 'privacy' => 'public', 'poll_options' => ['1', '2', '3', '4', '5', '6', '7']])->assertStatus(422);
        $this->assertSame(0, Poll::count());
    }

    // ───── Vote ─────

    public function test_vote_unique_definitif_et_decompte_exact(): void
    {
        $poll = $this->sondage($this->membre());
        [$o1, $o2] = [$poll->options[0], $poll->options[1]];
        $v = $this->membre();

        $r = $this->actingAs($v)->postJson("/polls/{$poll->id}/vote", ['option_id' => $o1->id])->assertOk();
        $this->assertSame([$o1->id], $r->json('my_votes'));
        $this->assertSame(1, $r->json('total'));
        $this->assertSame(100, $r->json('options.0.percentage'));

        // Revoter (même option ou autre) : refusé, rien ne change
        $this->actingAs($v)->postJson("/polls/{$poll->id}/vote", ['option_id' => $o1->id])->assertStatus(409);
        $this->actingAs($v)->postJson("/polls/{$poll->id}/vote", ['option_id' => $o2->id])->assertStatus(409);
        $this->assertSame(1, PollVote::count());
        $this->assertSame(1, $o1->fresh()->votes_count);
        $this->assertSame(0, $o2->fresh()->votes_count);

        $this->actingAs($this->membre())->postJson("/polls/{$poll->id}/vote", ['option_id' => $o2->id])->assertOk();
        $this->assertSame(2, $this->actingAs($v)->getJson("/polls/{$poll->id}/results")->json('total'));
    }

    public function test_choix_multiples_se_cochent_et_se_decochent_sans_double_compte(): void
    {
        $poll = $this->sondage($this->membre(), ['poll_multiple' => 1]);
        [$o1, $o2] = [$poll->options[0], $poll->options[1]];
        $v = $this->membre();

        $this->actingAs($v)->postJson("/polls/{$poll->id}/vote", ['option_id' => $o1->id])->assertOk();
        $r = $this->actingAs($v)->postJson("/polls/{$poll->id}/vote", ['option_id' => $o2->id])->assertOk();
        $this->assertEqualsCanonicalizing([$o1->id, $o2->id], $r->json('my_votes'));
        $this->assertSame(1, $r->json('voters'));
        $this->assertSame(2, $r->json('total'));

        $r = $this->actingAs($v)->postJson("/polls/{$poll->id}/vote", ['option_id' => $o1->id])->assertOk();   // décocher
        $this->assertSame([$o2->id], $r->json('my_votes'));
        $this->assertSame(0, $o1->fresh()->votes_count);
        $this->assertSame(1, $o2->fresh()->votes_count);
    }

    public function test_sondage_termine_et_option_etrangere_refuses(): void
    {
        $poll = $this->sondage($this->membre());
        $autre = $this->sondage($this->membre(), ['content' => 'Autre ?', 'poll_options' => ['X', 'Y']]);
        $v = $this->membre();
        $this->actingAs($v)->postJson("/polls/{$poll->id}/vote", ['option_id' => $autre->options[0]->id])->assertStatus(422);

        $poll->update(['ends_at' => now()->subMinute()]);
        $this->actingAs($v)->postJson("/polls/{$poll->id}/vote", ['option_id' => $poll->options[0]->id])->assertStatus(422);
        $this->assertSame(0, PollVote::count());
    }

    public function test_on_ne_vote_pas_a_un_sondage_qu_on_ne_peut_pas_voir(): void
    {
        $auteur = $this->membre();
        $poll = $this->sondage($auteur, ['privacy' => 'only_me']);
        $v = $this->membre();
        $this->actingAs($v)->postJson("/polls/{$poll->id}/vote", ['option_id' => $poll->options[0]->id])->assertNotFound();
        $this->actingAs($v)->getJson("/polls/{$poll->id}/results")->assertNotFound();

        $public = $this->sondage($auteur, ['content' => 'Public ?', 'poll_options' => ['A', 'B']]);
        UserBlock::create(['blocker_id' => $auteur->id, 'blocked_id' => $v->id]);
        $this->actingAs($v)->postJson("/polls/{$public->id}/vote", ['option_id' => $public->options[0]->id])->assertNotFound();
    }

    public function test_le_sondage_s_affiche_avec_ses_options_et_mon_vote_apres_rechargement(): void
    {
        $poll = $this->sondage($this->membre());
        $v = $this->membre();
        $this->actingAs($v)->postJson("/polls/{$poll->id}/vote", ['option_id' => $poll->options[1]->id])->assertOk();

        $html = $this->actingAs($v)->get(route('posts.show', $poll->post_id))->assertOk()->getContent();
        $this->assertStringContainsString('data-poll="'.$poll->id.'"', $html);
        $this->assertStringContainsString('Mangue', $html);
        $this->assertStringContainsString('Papaye', $html);
        $this->assertStringContainsString('['.$poll->options[1]->id.']', str_replace([' ', "\n"], '', html_entity_decode($html)));
    }

    // ───── Tendances ─────

    private function publier(User $u, string $texte, string $privacy = 'public', ?\DateTimeInterface $date = null): Post
    {
        $this->actingAs($u)->postJson('/posts', ['content' => $texte, 'privacy' => $privacy])->assertCreated();
        $p = Post::latest('id')->firstOrFail();
        if ($date) $p->forceFill(['created_at' => $date])->save();
        return $p;
    }

    public function test_les_tendances_comptent_les_publications_publiques_recentes(): void
    {
        $u = $this->membre();
        foreach (['Match ce soir #football', 'Quel but #football #Abidjan', 'Encore du #football'] as $t) $this->publier($u, $t);
        $this->publier($u, 'Concert #musique');
        $this->publier($u, 'Secret #prive', 'only_me');
        $this->publier($u, 'Vieux post #ancien', 'public', now()->subDays(3));

        $this->artisan('hashtags:trending')->assertSuccessful();

        $liste = TrendingTopic::where('type', 'hashtag')->pluck('count', 'topic')->all();
        ksort($liste);
        $this->assertEquals(['abidjan' => 1, 'football' => 3, 'musique' => 1], $liste);   // ni privé ni ancien
        $this->assertSame('football', $this->actingAs($u)->getJson('/hashtags/trending')->json('0.topic'));
    }

    public function test_le_recalcul_remplace_les_anciennes_tendances_et_le_flux_les_affiche(): void
    {
        $u = $this->membre();
        TrendingTopic::create(['topic' => 'perime', 'type' => 'hashtag', 'count' => 99]);
        $this->publier($u, 'Salut #nouveau');
        $this->artisan('hashtags:trending')->assertSuccessful();
        $this->assertNull(TrendingTopic::where('topic', 'perime')->first());
        $this->actingAs($u)->get('/')->assertOk()->assertSee('data-trending', false)->assertSee('#nouveau');
    }

    public function test_une_publication_supprimee_ne_compte_plus(): void
    {
        $u = $this->membre();
        $p = $this->publier($u, 'Éphémère #fugace');
        $p->delete();
        $this->artisan('hashtags:trending')->assertSuccessful();
        $this->assertSame(0, TrendingTopic::count());
    }
}
