<?php

namespace Tests\Feature;

use App\Jobs\SendPushNotificationJob;
use App\Mail\NotificationMail;
use App\Models\Conversation;
use App\Models\PushSubscription;
use App\Models\User;
use App\Notifications\Mentioned;
use App\Notifications\MoneyReceived;
use App\Notifications\NewFollower;
use App\Services\Push\PushTransport;
use App\Services\PushService;
use App\Support\NotificationChannels;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** Notifications : canaux e-mail et push choisis par le membre, désinscription en un clic, push des messages. */
class NotificationsCanauxTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        Cache::flush();
        \Illuminate\Support\Facades\Storage::fake(media_disk());   // jamais d'écriture sur le vrai disque pendant les tests
        config(['webpush.public_key' => 'BPublicKeyDeTest', 'webpush.private_key' => 'cleprivee']);
    }

    private function membre(array $attrs = []): User
    {
        $u = User::factory()->create($attrs + ['email_verified_at' => now()]); $u->assignRole('user');
        return $u;
    }

    private function abonner(User $u, string $endpoint = null): PushSubscription
    {
        $endpoint ??= 'https://push.example.test/send/'.bin2hex(random_bytes(6));
        return PushSubscription::create(['user_id' => $u->id, 'endpoint' => $endpoint, 'endpoint_hash' => PushSubscription::hashOf($endpoint), 'p256dh' => 'k', 'auth' => 'a']);
    }

    /** Transport factice : mémorise les envois, déclare « expirés » les endpoints demandés. */
    private function fauxTransport(array $expires = []): object
    {
        $t = new class($expires) implements PushTransport {
            public array $envois = [];
            public function __construct(public array $expires) {}
            public function send(array $subscriptions, string $payload): array
            {
                $this->envois[] = ['subs' => array_column($subscriptions, 'endpoint'), 'payload' => json_decode($payload, true)];
                return array_values(array_intersect(array_column($subscriptions, 'endpoint'), $this->expires));
            }
        };
        $this->app->instance(PushTransport::class, $t);
        return $t;
    }

    // ---------- E-mail ----------

    public function test_pas_d_email_par_defaut_pour_les_notifications_sociales(): void
    {
        Mail::fake(); Bus::fake([SendPushNotificationJob::class]);
        $u = $this->membre(); $a = $this->membre();
        $u->notify(new Mentioned($a, 'Julie vous a mentionné', '/posts/1'));
        Mail::assertNothingQueued();
    }

    public function test_email_si_le_membre_l_a_demande_avec_lien_de_desinscription_et_limitation(): void
    {
        Mail::fake(); Bus::fake([SendPushNotificationJob::class]);
        $u = $this->membre(['notification_preferences' => ['email_tags' => true]]); $a = $this->membre();
        $u->notify(new Mentioned($a, 'Julie vous a mentionné', '/posts/1'));
        Mail::assertQueued(NotificationMail::class, function (NotificationMail $m) use ($u) {
            $this->assertStringContainsString('Julie vous a mentionné', $m->texte);
            $this->assertSame(url('/posts/1'), $m->lien);
            $this->assertStringContainsString('signature=', $m->desinscription);
            return $m->hasTo($u->email);
        });
        // Rafale : un seul e-mail par type dans la fenêtre
        $u->notify(new Mentioned($a, 'Autre mention', '/posts/2'));
        Mail::assertQueued(NotificationMail::class, 1);
    }

    public function test_pas_d_email_a_une_adresse_non_verifiee_ni_si_la_categorie_est_coupee(): void
    {
        Mail::fake(); Bus::fake([SendPushNotificationJob::class]);
        $a = $this->membre();
        $this->membre(['email_verified_at' => null, 'notification_preferences' => ['email_tags' => true]])->notify(new Mentioned($a, 'M', '/x'));
        $this->membre(['notification_preferences' => ['tags' => false, 'email_tags' => true]])->notify(new Mentioned($a, 'M', '/x'));
        Mail::assertNothingQueued();
    }

    public function test_l_argent_recu_est_envoye_par_email_par_defaut(): void
    {
        Mail::fake(); Bus::fake([SendPushNotificationJob::class]);
        $u = $this->membre(); $a = $this->membre();
        $u->notify(new MoneyReceived($a, 5000, 'transfer'));
        Mail::assertQueued(NotificationMail::class, fn ($m) => $m->categorie === 'payments');
    }

    public function test_le_lien_de_desinscription_fonctionne_sans_connexion_et_refuse_une_signature_falsifiee(): void
    {
        $u = $this->membre(['notification_preferences' => ['email_tags' => true]]);
        $url = NotificationChannels::unsubscribeUrl($u, 'tags');
        $this->get($url)->assertOk()->assertSee('data-unsubscribed', false);
        $this->assertFalse($u->fresh()->notification_preferences['email_tags']);

        $this->get(str_replace('signature=', 'signature=x', $url))->assertForbidden();
        $autre = $this->membre();
        $this->get(preg_replace('#/'.$u->id.'/#', '/'.$autre->id.'/', $url))->assertForbidden();   // signature liée au membre
        $this->get(\Illuminate\Support\Facades\URL::signedRoute('notifications.unsubscribe', ['user' => $u->id, 'key' => 'inconnue']))->assertNotFound();
    }

    // ---------- Push ----------

    public function test_abonnement_push_enregistre_et_retire(): void
    {
        $u = $this->membre();
        $corps = ['endpoint' => 'https://push.example.test/abc', 'keys' => ['p256dh' => 'P', 'auth' => 'A']];
        $this->actingAs($u)->postJson('/push/subscribe', $corps)->assertCreated()->assertJson(['devices' => 1]);
        $this->actingAs($u)->postJson('/push/subscribe', $corps)->assertCreated()->assertJson(['devices' => 1]);   // idempotent
        $this->actingAs($u)->postJson('/push/subscribe', ['endpoint' => 'http://pas-https.test/x', 'keys' => ['p256dh' => 'P', 'auth' => 'A']])->assertStatus(422);
        $this->actingAs($u)->postJson('/push/subscribe', ['endpoint' => 'https://push.example.test/abc'])->assertStatus(422);
        // Le navigateur passe à un autre compte : l'abonnement suit
        $v = $this->membre();
        $this->actingAs($v)->postJson('/push/subscribe', $corps)->assertCreated();
        $this->assertSame(0, $u->pushSubscriptions()->count());
        $this->assertSame(1, $v->pushSubscriptions()->count());
        $this->actingAs($v)->deleteJson('/push/subscribe', ['endpoint' => 'https://push.example.test/abc'])->assertOk();
        $this->assertSame(0, $v->pushSubscriptions()->count());
        $this->assertNotContains('endpoint', array_keys(PushSubscription::first()?->toArray() ?? []));
    }

    public function test_sans_cles_vapid_la_fonction_est_desactivee(): void
    {
        config(['webpush.public_key' => null, 'webpush.private_key' => null]);
        $this->actingAs($this->membre())->postJson('/push/subscribe', ['endpoint' => 'https://push.example.test/abc', 'keys' => ['p256dh' => 'P', 'auth' => 'A']])->assertNotFound();
        $this->assertFalse(PushService::configured());
    }

    public function test_une_notification_declenche_un_push_selon_les_preferences(): void
    {
        $t = $this->fauxTransport();
        $u = $this->membre(); $a = $this->membre();
        $this->abonner($u);

        $u->notify(new Mentioned($a, 'Julie vous a mentionné', '/posts/9'));
        $this->assertCount(1, $t->envois);
        $this->assertSame('Julie vous a mentionné', $t->envois[0]['payload']['body']);
        $this->assertSame('/posts/9', $t->envois[0]['payload']['url'], 'seul un chemin du site est transmis');

        // « Nouveaux abonnés » : push coupé par défaut
        $u->notify(new NewFollower($a));
        $this->assertCount(1, $t->envois);
        // … mais activable
        $u->update(['notification_preferences' => ['push_new_followers' => true]]);
        $u->fresh()->notify(new NewFollower($a));
        $this->assertCount(2, $t->envois);
        // Catégorie coupée : ni cloche ni push
        $u->update(['notification_preferences' => ['tags' => false]]);
        $u->fresh()->notify(new Mentioned($a, 'Encore', '/posts/10'));
        $this->assertCount(2, $t->envois);
        $this->assertSame(3, $u->notifications()->count(), "la notification coupée n'a pas été enregistrée");
    }

    public function test_un_appareil_expire_est_retire(): void
    {
        $u = $this->membre(); $a = $this->membre();
        $mort = $this->abonner($u, 'https://push.example.test/mort');
        $vivant = $this->abonner($u, 'https://push.example.test/vivant');
        $this->fauxTransport(['https://push.example.test/mort']);
        $u->notify(new Mentioned($a, 'Salut', '/posts/1'));
        $this->assertNull(PushSubscription::find($mort->id));
        $this->assertNotNull(PushSubscription::find($vivant->id));
    }

    public function test_une_panne_du_service_push_ne_casse_rien(): void
    {
        $this->app->instance(PushTransport::class, new class implements PushTransport {
            public function send(array $s, string $p): array { throw new \RuntimeException('réseau coupé'); }
        });
        $u = $this->membre(); $this->abonner($u);
        $this->assertSame(0, app(PushService::class)->send($u, ['title' => 'T', 'body' => 'B']));
        $u->notify(new Mentioned($this->membre(), 'ok', '/x'));
        $this->assertSame(1, $u->notifications()->count());
    }

    // ---------- Messages ----------

    private function conversation(User $a, User $b): Conversation
    {
        return Conversation::privateBetween($a, $b);
    }

    public function test_un_message_envoye_a_un_membre_hors_ligne_declenche_un_push(): void
    {
        $t = $this->fauxTransport();
        $a = $this->membre(); $b = $this->membre(['last_seen_at' => now()->subHour()]);
        $this->abonner($b);
        $c = $this->conversation($a, $b);
        $this->actingAs($a)->postJson('/messages', ['conversation_id' => $c->id, 'content' => 'Tu viens ce soir ?'])->assertCreated();
        $this->assertCount(1, $t->envois);
        $p = $t->envois[0]['payload'];
        $this->assertSame($a->full_name, $p['title']);
        $this->assertSame('Tu viens ce soir ?', $p['body']);
        $this->assertSame('/messages/'.$c->id, $p['url']);
    }

    public function test_pas_de_push_si_actif_en_sourdine_ou_prefere_coupe(): void
    {
        $t = $this->fauxTransport();
        $a = $this->membre();
        $actif = $this->membre(['last_seen_at' => now()]);
        $sourdine = $this->membre(['last_seen_at' => now()->subHour()]);
        $coupe = $this->membre(['last_seen_at' => now()->subHour(), 'notification_preferences' => ['messages' => false]]);
        foreach ([$actif, $sourdine, $coupe] as $u) $this->abonner($u);
        $sansAppareil = $this->membre(['last_seen_at' => now()->subHour()]);

        foreach ([$actif, $sourdine, $coupe, $sansAppareil] as $b) {
            $c = $this->conversation($a, $b);
            if ($b->is($sourdine)) \DB::table('conversation_participants')->where('conversation_id', $c->id)->where('user_id', $b->id)->update(['is_muted' => true]);
            $this->actingAs($a)->postJson('/messages', ['conversation_id' => $c->id, 'content' => 'Coucou'])->assertCreated();
        }
        $this->assertCount(0, $t->envois);
    }

    public function test_un_message_avec_piece_jointe_affiche_un_libelle_neutre(): void
    {
        $t = $this->fauxTransport();
        $a = $this->membre(); $b = $this->membre(['last_seen_at' => now()->subHour()]); $this->abonner($b);
        $c = $this->conversation($a, $b);
        $img = \Illuminate\Http\UploadedFile::fake()->image('p.jpg', 40, 40);
        $this->actingAs($a)->post('/messages', ['conversation_id' => $c->id, 'attachments' => [$img]], ['Accept' => 'application/json'])->assertCreated();
        $this->assertSame('📷 Photo', $t->envois[0]['payload']['body']);
    }

    // ---------- Réglages ----------

    public function test_les_reglages_acceptent_les_canaux_et_ignorent_les_cles_inconnues(): void
    {
        $u = $this->membre();
        $this->actingAs($u)->putJson('/settings/notifications', ['notifications' => ['likes' => true, 'email_comments' => true, 'push_likes' => false, 'messages' => false, 'pirate' => true, 'email_messages' => true]])->assertOk();
        $this->assertSame(['likes' => true, 'email_comments' => true, 'push_likes' => false, 'messages' => false], $u->fresh()->notification_preferences);
    }

    public function test_la_page_des_reglages_propose_e_mail_et_push(): void
    {
        $r = $this->actingAs($this->membre())->get('/settings')->assertOk();
        $r->assertSee('data-notif-prefs', false)->assertSee('data-pref="email_comments"', false)->assertSee('data-pref="push_comments"', false)->assertSee('data-push-device', false);
        config(['webpush.public_key' => null, 'webpush.private_key' => null]);
        $this->actingAs($this->membre())->get('/settings')->assertOk()->assertSee('data-pref="email_comments"', false);
    }

    public function test_service_worker_et_commande_de_cles(): void
    {
        $sw = file_get_contents(public_path('sw.js'));
        $this->assertStringContainsString("addEventListener('push'", $sw);
        $this->assertStringContainsString("addEventListener('notificationclick'", $sw);
        $this->artisan('webpush:keys')->expectsOutputToContain('VAPID_PUBLIC_KEY=')->expectsOutputToContain('VAPID_PRIVATE_KEY=')->assertSuccessful();
    }
}
