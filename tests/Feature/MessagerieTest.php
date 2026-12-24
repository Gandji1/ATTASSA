<?php

namespace Tests\Feature;

use App\Events\MessageReactionChanged;
use App\Events\MessagesRead;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/** Accusés de lecture et réactions aux messages. */
class MessagerieTest extends TestCase
{
    use RefreshDatabase;

    private function duo(): array
    {
        $this->seed(RolesSeeder::class);
        [$a, $b] = [User::factory()->create(), User::factory()->create()];
        $conv = Conversation::create(['type' => 'private', 'created_by' => $a->id]);
        $conv->participants()->attach([$a->id, $b->id]);
        return [$a, $b, $conv];
    }

    private function envoyer(User $u, Conversation $c, string $txt = 'Salut'): Message
    {
        return $c->messages()->create(['sender_id' => $u->id, 'type' => 'text', 'content' => $txt, 'sent_at' => now()]);
    }

    public function test_la_lecture_enregistre_les_accuses_et_les_diffuse(): void
    {
        Event::fake([MessagesRead::class]);
        [$a, $b, $c] = $this->duo();
        $m1 = $this->envoyer($a, $c); $m2 = $this->envoyer($a, $c); $mien = $this->envoyer($b, $c);

        $this->actingAs($b)->postJson("/messages/{$c->id}/read")->assertOk()->assertJsonPath('marked', 2);
        $this->actingAs($b)->postJson("/messages/{$c->id}/read")->assertOk()->assertJsonPath('marked', 0);   // idempotent

        $this->assertDatabaseHas('message_reads', ['message_id' => $m1->id, 'user_id' => $b->id]);
        $this->assertDatabaseMissing('message_reads', ['message_id' => $mien->id]);   // on ne « lit » pas ses propres messages
        Event::assertDispatched(MessagesRead::class, fn ($e) => $e->userId === $b->id && count($e->messageIds) === 2);
    }

    public function test_l_expediteur_voit_les_accuses_dans_la_liste(): void
    {
        [$a, $b, $c] = $this->duo();
        $m = $this->envoyer($a, $c);
        $this->actingAs($b)->postJson("/messages/{$c->id}/read");

        $r = $this->actingAs($a)->getJson("/messages/{$c->id}/messages")->assertOk();
        $this->assertSame($b->id, $r->json('data.0.reads.0.user_id'));
    }

    public function test_qui_desactive_ses_accuses_n_en_envoie_ni_n_en_voit(): void
    {
        [$a, $b, $c] = $this->duo();
        $m = $this->envoyer($a, $c);

        $b->update(['show_read_receipts' => false]);
        $this->actingAs($b)->postJson("/messages/{$c->id}/read")->assertOk()->assertJsonPath('marked', 0);
        $this->assertDatabaseCount('message_reads', 0);

        // Réciprocité : a lit un message de b ; b (accusés désactivés) ne voit rien.
        $mb = $this->envoyer($b, $c, 'Réponse');
        $this->actingAs($a)->postJson("/messages/{$c->id}/read");
        $liste = $this->actingAs($b)->getJson("/messages/{$c->id}/messages")->json('data');
        $this->assertEmpty(collect($liste)->firstWhere('id', $mb->id)['reads']);
    }

    public function test_un_non_participant_ne_peut_ni_lire_ni_reagir(): void
    {
        [$a, $b, $c] = $this->duo();
        $m = $this->envoyer($a, $c);
        $intrus = User::factory()->create();

        $this->actingAs($intrus)->postJson("/messages/{$c->id}/read")->assertForbidden();
        $this->actingAs($intrus)->postJson("/message/{$m->id}/react", ['emoji' => '👍'])->assertForbidden();
        $this->actingAs($intrus)->postJson("/message/{$m->id}/forward", ['conversation_ids' => [$c->id]])->assertForbidden();
    }

    public function test_reactions_ajout_remplacement_retrait(): void
    {
        Event::fake([MessageReactionChanged::class]);
        [$a, $b, $c] = $this->duo();
        $m = $this->envoyer($a, $c);

        $r = $this->actingAs($b)->postJson("/message/{$m->id}/react", ['emoji' => '👍'])->assertOk();
        $this->assertSame('👍', $r->json('reactions.0.emoji'));

        $r = $this->actingAs($b)->postJson("/message/{$m->id}/react", ['emoji' => '❤️'])->assertOk();
        $this->assertCount(1, $r->json('reactions'));
        $this->assertSame('❤️', $r->json('reactions.0.emoji'));

        $this->actingAs($a)->postJson("/message/{$m->id}/react", ['emoji' => '❤️']);
        $this->assertSame(2, $m->reactions()->count());

        $r = $this->actingAs($b)->postJson("/message/{$m->id}/react", ['emoji' => '❤️'])->assertOk();   // même emoji = retrait
        $this->assertCount(1, $r->json('reactions'));
        Event::assertDispatched(MessageReactionChanged::class, 4);
    }

    public function test_la_liste_contient_les_reactions_et_l_url_de_piece_jointe(): void
    {
        [$a, $b, $c] = $this->duo();
        $m = $this->envoyer($a, $c);
        $m->reactions()->create(['user_id' => $b->id, 'emoji' => '😂']);

        $r = $this->actingAs($a)->getJson("/messages/{$c->id}/messages")->assertOk();
        $this->assertSame('😂', $r->json('data.0.reactions.0.emoji'));
        $this->assertArrayHasKey('attachment_url', $r->json('data.0'));
    }

    public function test_la_page_conversation_s_affiche(): void
    {
        [$a, , $c] = $this->duo();
        $this->actingAs($a)->get("/messages/{$c->id}")->assertOk()->assertSee('messenger(');
    }

    public function test_un_message_vocal_part_en_audio_avec_sa_duree(): void
    {
        [$a, , $c] = $this->duo();
        \Illuminate\Support\Facades\Storage::fake(media_disk());

        // Le navigateur envoie un .webm : c'est une extension vidéo, mais le type MIME dit « audio »
        $r = $this->actingAs($a)->postJson('/messages', [
            'conversation_id' => $c->id,
            'attachments'     => [\Illuminate\Http\UploadedFile::fake()->createWithContent('vocal-1.webm', 'son')->mimeType('audio/webm')],
            'duration'        => 12,
        ])->assertCreated();

        $this->assertEquals('audio', $r->json('type'), 'un vocal est lu comme un son, pas comme une vidéo');
        $this->assertEquals(12, $r->json('duration'));
        $this->assertDatabaseHas('messages', ['conversation_id' => $c->id, 'type' => 'audio', 'duration' => 12]);
        // Le bouton micro est bien dans la conversation
        $this->actingAs($a)->get("/messages/{$c->id}")->assertOk()->assertSee('vocDemarrer()', false);
    }

    public function test_reglage_accuses_de_lecture(): void
    {
        [$a] = $this->duo();
        $this->actingAs($a)->putJson('/settings/privacy', ['show_read_receipts' => '0'])->assertOk();
        $this->assertFalse($a->fresh()->show_read_receipts);
    }
}
