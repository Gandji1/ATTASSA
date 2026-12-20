<?php

namespace Tests\Feature;

use App\Events\NewMessageAlert;
use App\Jobs\SendPushNotificationJob;
use App\Models\Conversation;
use App\Models\Friendship;
use App\Models\Hashtag;
use App\Models\Message;
use App\Models\PushSubscription;
use App\Models\User;
use App\Notifications\HashtagPostPublished;
use App\Notifications\Mentioned;
use App\Notifications\NewPostPublished;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/**
 * Notifications que le membre doit réellement recevoir : nouveau message (alerte temps réel sur son canal personnel + push),
 * nouvelle publication d'un ami ou d'un compte suivi, hashtag suivi, mentions dans publications et commentaires.
 */
class NotificationsPublicationsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        Cache::flush();
        \Illuminate\Support\Facades\Storage::fake(media_disk());
        config(['webpush.public_key' => 'BPublicKeyDeTest', 'webpush.private_key' => 'cleprivee']);
    }

    private function membre(): User
    {
        $u = User::factory()->create(['email_verified_at' => now()]); $u->assignRole('user');
        return $u;
    }

    private function amis(User $a, User $b): void
    {
        Friendship::create(['sender_id' => $a->id, 'receiver_id' => $b->id, 'status' => 'accepted']);
    }

    private function suivre(User $suiveur, User $suivi): void
    {
        DB::table('follows')->insert(['follower_id' => $suiveur->id, 'following_id' => $suivi->id, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function publier(User $u, array $d = [])
    {
        return $this->actingAs($u)->postJson('/posts', $d + ['content' => 'Bonjour tout le monde', 'privacy' => 'public']);
    }

    public function test_un_nouveau_message_alerte_le_destinataire_sur_son_canal_personnel(): void
    {
        Event::fake([NewMessageAlert::class]);
        [$a, $b] = [$this->membre(), $this->membre()];
        $conv = Conversation::privateBetween($a, $b);
        Message::create(['conversation_id' => $conv->id, 'sender_id' => $a->id, 'type' => 'text', 'content' => 'Salut !', 'sent_at' => now()]);

        Event::assertDispatched(NewMessageAlert::class, fn ($e) => $e->userId === $b->id && $e->alert['body'] === 'Salut !' && $e->alert['url'] === '/messages/'.$conv->id);
        Event::assertNotDispatched(NewMessageAlert::class, fn ($e) => $e->userId === $a->id);
    }

    public function test_pas_d_alerte_pour_une_conversation_en_sourdine(): void
    {
        Event::fake([NewMessageAlert::class]);
        [$a, $b] = [$this->membre(), $this->membre()];
        $conv = Conversation::privateBetween($a, $b);
        DB::table('conversation_participants')->where('conversation_id', $conv->id)->where('user_id', $b->id)->update(['is_muted' => true]);
        Message::create(['conversation_id' => $conv->id, 'sender_id' => $a->id, 'type' => 'text', 'content' => 'Salut', 'sent_at' => now()]);
        Event::assertNotDispatched(NewMessageAlert::class);
    }

    public function test_le_push_part_pour_un_membre_inactif_avec_un_appareil_abonne(): void
    {
        Bus::fake([SendPushNotificationJob::class]);
        [$a, $b] = [$this->membre(), $this->membre()];
        $b->update(['last_seen_at' => now()->subHour()]);
        PushSubscription::create(['user_id' => $b->id, 'endpoint' => 'https://push.test/x', 'endpoint_hash' => PushSubscription::hashOf('https://push.test/x'), 'p256dh' => 'k', 'auth' => 'a']);
        $conv = Conversation::privateBetween($a, $b);
        Message::create(['conversation_id' => $conv->id, 'sender_id' => $a->id, 'type' => 'text', 'content' => 'Tu es là ?', 'sent_at' => now()]);
        Bus::assertDispatched(SendPushNotificationJob::class, fn ($j) => $j->userId === $b->id && $j->data['body'] === 'Tu es là ?');
    }

    public function test_le_compteur_de_messages_non_lus(): void
    {
        [$a, $b] = [$this->membre(), $this->membre()];
        $conv = Conversation::privateBetween($a, $b);
        Message::create(['conversation_id' => $conv->id, 'sender_id' => $a->id, 'type' => 'text', 'content' => 'Un', 'sent_at' => now()]);
        Message::create(['conversation_id' => $conv->id, 'sender_id' => $a->id, 'type' => 'text', 'content' => 'Deux', 'sent_at' => now()]);
        $this->actingAs($b)->getJson('/messages/unread-count')->assertOk()->assertJson(['count' => 2]);
        $this->actingAs($a)->getJson('/messages/unread-count')->assertOk()->assertJson(['count' => 0]);
        $this->actingAs($b)->postJson("/messages/{$conv->id}/read")->assertOk();
        $this->actingAs($b)->getJson('/messages/unread-count')->assertJson(['count' => 0]);
    }

    public function test_les_amis_et_abonnes_sont_prevenus_d_une_nouvelle_publication(): void
    {
        [$auteur, $ami, $abonne, $inconnu] = [$this->membre(), $this->membre(), $this->membre(), $this->membre()];
        $this->amis($auteur, $ami);
        $this->suivre($abonne, $auteur);

        $this->publier($auteur)->assertCreated();

        foreach ([$ami, $abonne] as $u) {
            $n = $u->notifications()->where('type', NewPostPublished::class)->first();
            $this->assertNotNull($n, 'prévenu');
            $this->assertStringContainsString($auteur->full_name.' a publié', $n->data['message']);
            $this->assertStringContainsString('Bonjour tout le monde', $n->data['message']);
        }
        $this->assertSame(0, $inconnu->notifications()->count());
        $this->assertSame(0, $auteur->notifications()->count(), 'jamais soi-même');
    }

    public function test_une_publication_reservee_aux_amis_ne_previent_pas_les_simples_abonnes(): void
    {
        [$auteur, $ami, $abonne] = [$this->membre(), $this->membre(), $this->membre()];
        $this->amis($auteur, $ami);
        $this->suivre($abonne, $auteur);
        $this->publier($auteur, ['privacy' => 'friends'])->assertCreated();
        $this->assertSame(1, $ami->notifications()->where('type', NewPostPublished::class)->count());
        $this->assertSame(0, $abonne->notifications()->count());
    }

    public function test_une_publication_privee_ne_previent_personne(): void
    {
        [$auteur, $ami] = [$this->membre(), $this->membre()];
        $this->amis($auteur, $ami);
        $this->publier($auteur, ['privacy' => 'only_me'])->assertCreated();
        $this->assertSame(0, $ami->notifications()->count());
    }

    public function test_pas_de_spam_une_alerte_par_auteur_dans_la_fenetre(): void
    {
        [$auteur, $ami] = [$this->membre(), $this->membre()];
        $this->amis($auteur, $ami);
        $this->publier($auteur, ['content' => 'Un'])->assertCreated();
        $this->publier($auteur, ['content' => 'Deux'])->assertCreated();
        $this->publier($auteur, ['content' => 'Trois'])->assertCreated();
        $this->assertSame(1, $ami->notifications()->where('type', NewPostPublished::class)->count());
    }

    public function test_un_membre_bloque_n_est_pas_prevenu(): void
    {
        [$auteur, $ami] = [$this->membre(), $this->membre()];
        $this->amis($auteur, $ami);
        DB::table('user_blocks')->insert(['blocker_id' => $auteur->id, 'blocked_id' => $ami->id, 'created_at' => now(), 'updated_at' => now()]);
        $this->publier($auteur)->assertCreated();
        $this->assertSame(0, $ami->notifications()->count());
    }

    public function test_la_categorie_peut_etre_coupee_dans_les_preferences(): void
    {
        [$auteur, $ami] = [$this->membre(), $this->membre()];
        $this->amis($auteur, $ami);
        $ami->update(['notification_preferences' => ['new_posts' => false]]);
        $this->publier($auteur)->assertCreated();
        $this->assertSame(0, $ami->notifications()->count());
    }

    public function test_une_publication_mentionnant_un_ami_ne_le_previent_qu_une_fois(): void
    {
        [$auteur, $ami] = [$this->membre(), $this->membre()];
        $this->amis($auteur, $ami);
        $this->publier($auteur, ['content' => 'Merci @'.$ami->username.' !'])->assertCreated();
        $this->assertSame(1, $ami->notifications()->count(), 'la mention suffit');
        $this->assertSame(Mentioned::class, $ami->notifications()->first()->type);
    }

    public function test_suivre_un_hashtag_previent_des_nouvelles_publications(): void
    {
        [$auteur, $lecteur] = [$this->membre(), $this->membre()];
        $this->publier($auteur, ['content' => 'Premier #football'])->assertCreated();
        $tag = Hashtag::where('name', 'football')->firstOrFail();

        $this->actingAs($lecteur)->postJson('/hashtag/football/follow')->assertOk()->assertJson(['following' => true]);
        $this->actingAs($lecteur)->get('/hashtag/football')->assertOk()->assertSee('Suivi', false);

        $autre = $this->membre();
        $this->publier($autre, ['content' => 'Super match #football'])->assertCreated();
        $n = $lecteur->notifications()->where('type', HashtagPostPublished::class)->first();
        $this->assertNotNull($n);
        $this->assertStringContainsString('#football', $n->data['message']);

        $this->actingAs($lecteur)->postJson('/hashtag/football/follow')->assertOk()->assertJson(['following' => false]);
        $this->assertSame(0, DB::table('hashtag_follows')->where('hashtag_id', $tag->id)->count());
    }

    public function test_une_publication_programmee_previent_a_l_heure_dite(): void
    {
        [$auteur, $ami] = [$this->membre(), $this->membre()];
        $this->amis($auteur, $ami);
        $post = \App\Models\Post::factory()->create(['user_id' => $auteur->id, 'postable_type' => User::class, 'postable_id' => $auteur->id, 'privacy' => 'public', 'published_at' => now()->addHour()]);
        \App\Jobs\NotifyNewPostAudience::dispatchSync($post->id, true);
        $this->assertSame(0, $ami->notifications()->count(), 'pas avant l\'heure');
        $post->update(['published_at' => now()->subMinute()]);
        Cache::flush();
        \App\Jobs\NotifyNewPostAudience::dispatchSync($post->id, true);
        $this->assertSame(1, $ami->notifications()->count());
    }

    public function test_mention_dans_un_commentaire_previent_le_membre(): void
    {
        [$auteur, $cite] = [$this->membre(), $this->membre()];
        $id = $this->publier($auteur)->json('id');
        $this->actingAs($auteur)->postJson("/posts/{$id}/comments", ['content' => 'Regarde ça @'.$cite->username.' #astuce'])->assertCreated();
        $n = $cite->notifications()->where('type', Mentioned::class)->first();
        $this->assertNotNull($n);
        $this->assertStringContainsString('commentaire', $n->data['message']);
    }

    public function test_l_invitation_push_n_apparait_que_si_les_cles_existent(): void
    {
        $u = $this->membre();
        $this->actingAs($u)->get(route("feed.index"))->assertOk()->assertSee('data-push-prompt', false);
        config(['webpush.public_key' => null]);
        $this->actingAs($u)->get(route("feed.index"))->assertOk()->assertDontSee('data-push-prompt', false);
    }

    public function test_le_worker_ecoute_la_file_configuree(): void
    {
        $script = file_get_contents(base_path('docker/entrypoint.sh'));
        $this->assertStringContainsString('${REDIS_QUEUE:-default}', $script, 'sinon notifications, e-mails et push restent bloqués dans la file');
    }

    public function test_la_liste_json_de_la_cloche_puis_le_compteur_retombe_a_zero(): void
    {
        [$auteur, $ami] = [$this->membre(), $this->membre()];
        $this->amis($auteur, $ami);
        $this->publier($auteur)->assertCreated();
        $this->actingAs($ami)->getJson('/notifications/count')->assertJson(['count' => 1]);

        $liste = $this->actingAs($ami)->getJson('/notifications?format=json&per_page=20')->assertOk();
        $liste->assertJsonPath('unread_count', 1)->assertJsonPath('data.0.read_at', null);
        $this->assertStringContainsString('a publié', $liste->json('data.0.data.message'));

        $this->actingAs($ami)->postJson('/notifications/mark-all-read')->assertOk();
        $this->actingAs($ami)->getJson('/notifications/count')->assertJson(['count' => 0]);
    }

    public function test_ouvrir_la_page_des_notifications_remet_le_compteur_a_zero_mais_garde_le_repere(): void
    {
        [$auteur, $ami] = [$this->membre(), $this->membre()];
        $this->amis($auteur, $ami);
        $this->publier($auteur)->assertCreated();
        $this->actingAs($ami)->get('/notifications')->assertOk()->assertSee('border-l-4', false);
        $this->actingAs($ami)->getJson('/notifications/count')->assertJson(['count' => 0]);
    }
}
