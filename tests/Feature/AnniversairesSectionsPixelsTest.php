<?php

namespace Tests\Feature;

use App\Jobs\BirthdayReminderJob;
use App\Models\Ad;
use App\Models\AdPixel;
use App\Models\AdPixelEvent;
use App\Models\BirthdayWish;
use App\Models\Conversation;
use App\Models\Friendship;
use App\Models\Group;
use App\Models\GroupSection;
use App\Models\Message;
use App\Models\Post;
use App\Models\User;
use App\Models\UserBlock;
use App\Models\Wallet;
use App\Notifications\BirthdayReminder;
use App\Notifications\BirthdayWishReceived;
use Carbon\Carbon;
use Database\Seeders\RolesSeeder;
use Database\Seeders\SettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Anniversaires (vœux), rubriques de groupe, pixels publicitaires, suppression de messages « pour moi ». */
class AnniversairesSectionsPixelsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        $this->seed(SettingsSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function membre(array $over = [], float $solde = 0): User
    {
        $u = User::factory()->create($over);
        $u->assignRole('user');
        Wallet::forUser($u);
        if ($solde > 0) Wallet::forUser($u)->credit($solde, 'Test');
        return $u->fresh();
    }

    private function amis(User $a, User $b): void
    {
        Friendship::create(['sender_id' => $a->id, 'receiver_id' => $b->id, 'status' => 'accepted', 'accepted_at' => now()]);
    }

    // ───── Anniversaires ─────

    public function test_voeux_a_un_ami_message_prive_notification_et_une_seule_fois_par_an(): void
    {
        Notification::fake();
        $moi = $this->membre();
        $ami = $this->membre(['birth_date' => now()->subYears(30)->toDateString()]);
        $this->amis($moi, $ami);

        $this->actingAs($moi)->postJson("/birthdays/{$ami->id}/wish", ['message' => 'Bonne fête, champion !'])->assertOk();

        $conv = Conversation::privateBetween($moi, $ami);
        $this->assertSame('Bonne fête, champion !', $conv->messages()->first()->content);
        $this->assertDatabaseHas('birthday_wishes', ['sender_id' => $moi->id, 'recipient_id' => $ami->id, 'year' => now()->year]);
        Notification::assertSentTo($ami, BirthdayWishReceived::class);

        // Deuxième envoi la même année : refusé, aucun doublon
        $this->actingAs($moi)->postJson("/birthdays/{$ami->id}/wish")->assertStatus(422);
        $this->assertSame(1, $conv->messages()->count());
        $this->assertSame(1, BirthdayWish::count());
    }

    public function test_message_par_defaut_et_page_anniversaires(): void
    {
        $moi = $this->membre();
        $ami = $this->membre(['first_name' => 'Fatou', 'birth_date' => now()->subYears(25)->toDateString()]);
        $this->amis($moi, $ami);
        $this->actingAs($moi)->get('/birthdays')->assertOk()->assertSee('Fatou')->assertSee('data-wish-send', false);

        $this->actingAs($moi)->postJson("/birthdays/{$ami->id}/wish")->assertOk();
        $this->assertStringContainsString('Joyeux anniversaire Fatou', BirthdayWish::first()->message);

        // Chez le destinataire : ses vœux reçus apparaissent
        $this->actingAs($ami)->get('/birthdays')->assertOk()->assertSee($moi->full_name);
    }

    public function test_voeux_refuses_hors_anniversaire_non_amis_blocage_et_soi_meme(): void
    {
        $moi = $this->membre();
        $pasAujourdhui = $this->membre(['birth_date' => now()->subYears(30)->addDays(3)->toDateString()]);
        $this->amis($moi, $pasAujourdhui);
        $this->actingAs($moi)->postJson("/birthdays/{$pasAujourdhui->id}/wish")->assertStatus(422);

        $inconnu = $this->membre(['birth_date' => now()->subYears(30)->toDateString()]);
        $this->actingAs($moi)->postJson("/birthdays/{$inconnu->id}/wish")->assertForbidden();

        $bloque = $this->membre(['birth_date' => now()->subYears(30)->toDateString()]);
        $this->amis($moi, $bloque);
        UserBlock::create(['blocker_id' => $bloque->id, 'blocked_id' => $moi->id]);
        $this->actingAs($moi)->postJson("/birthdays/{$bloque->id}/wish")->assertForbidden();

        $moiAnniv = $this->membre(['birth_date' => now()->subYears(20)->toDateString()]);
        $this->actingAs($moiAnniv)->postJson("/birthdays/{$moiAnniv->id}/wish")->assertStatus(422);
        $this->assertSame(0, BirthdayWish::count());
    }

    public function test_les_nes_un_29_fevrier_fetent_le_28_les_annees_non_bissextiles(): void
    {
        $u = $this->membre(['birth_date' => '2000-02-29']);
        Carbon::setTestNow('2025-02-28 10:00:00');
        $this->assertTrue($u->fresh()->isBirthdayOn(now()));
        $this->assertTrue(User::birthdayOn(now())->whereKey($u->id)->exists());
        Carbon::setTestNow('2025-03-01 10:00:00');
        $this->assertFalse(User::birthdayOn(now())->whereKey($u->id)->exists());
        Carbon::setTestNow('2024-02-28 10:00:00');                         // année bissextile : c'est le 29
        $this->assertFalse(User::birthdayOn(now())->whereKey($u->id)->exists());
        Carbon::setTestNow('2024-02-29 10:00:00');
        $this->assertTrue(User::birthdayOn(now())->whereKey($u->id)->exists());
    }

    public function test_rappel_quotidien_previent_les_amis_sauf_bloques_et_comptes_suspendus(): void
    {
        Notification::fake();
        $fete = $this->membre(['birth_date' => now()->subYears(30)->toDateString()]);
        $ami = $this->membre();
        $bloque = $this->membre();
        $this->amis($fete, $ami);
        $this->amis($fete, $bloque);
        UserBlock::create(['blocker_id' => $fete->id, 'blocked_id' => $bloque->id]);

        $suspendu = $this->membre(['birth_date' => now()->subYears(40)->toDateString(), 'is_banned' => true]);
        $amiSuspendu = $this->membre();
        $this->amis($suspendu, $amiSuspendu);

        (new BirthdayReminderJob)->handle();

        Notification::assertSentTo($ami, BirthdayReminder::class);
        Notification::assertNotSentTo($bloque, BirthdayReminder::class);
        Notification::assertNotSentTo($amiSuspendu, BirthdayReminder::class);
    }

    // ───── Rubriques de groupe ─────

    private function groupe(): array
    {
        $owner = $this->membre();
        $r = $this->actingAs($owner)->postJson('/groups', ['name' => 'Les Dev', 'privacy' => 'public'])->assertCreated();
        $g = Group::findOrFail($r->json('group_id'));
        $g->update(['approval' => 'auto']);
        return [$g->fresh(), $owner];
    }

    private function rejoindre(Group $g, User $u): User
    {
        $this->actingAs($u)->postJson("/groups/{$g->slug}/join")->assertOk();
        return $u;
    }

    private function publier(User $u, Group $g, string $texte, ?int $section = null)
    {
        return $this->actingAs($u)->postJson('/posts', array_filter(['content' => $texte, 'postable_type' => 'group', 'postable_id' => $g->id, 'group_section_id' => $section], fn ($v) => $v !== null));
    }

    public function test_seule_l_equipe_du_groupe_gere_les_rubriques(): void
    {
        [$g, $owner] = $this->groupe();
        $membre = $this->rejoindre($g, $this->membre());
        $etranger = $this->membre();

        $this->actingAs($membre)->postJson("/groups/{$g->slug}/sections", ['name' => 'Annonces'])->assertForbidden();
        $this->actingAs($etranger)->postJson("/groups/{$g->slug}/sections", ['name' => 'Annonces'])->assertForbidden();

        $r = $this->actingAs($owner)->postJson("/groups/{$g->slug}/sections", ['name' => 'Annonces', 'description' => 'Infos officielles'])->assertCreated();
        $id = $r->json('id');
        $this->actingAs($owner)->postJson("/groups/{$g->slug}/sections", ['name' => 'annonces'])->assertStatus(422);   // même nom, casse différente
        $this->actingAs($owner)->putJson("/groups/{$g->slug}/sections/{$id}", ['name' => 'Infos'])->assertOk();
        $this->assertSame('Infos', GroupSection::find($id)->name);
        $this->actingAs($membre)->deleteJson("/groups/{$g->slug}/sections/{$id}")->assertForbidden();
        $this->actingAs($owner)->deleteJson("/groups/{$g->slug}/sections/{$id}")->assertOk();
        $this->assertNull(GroupSection::find($id));
    }

    public function test_vingt_rubriques_au_maximum(): void
    {
        [$g, $owner] = $this->groupe();
        for ($i = 1; $i <= 20; $i++) GroupSection::create(['group_id' => $g->id, 'name' => "R$i", 'sort_order' => $i]);
        $this->actingAs($owner)->postJson("/groups/{$g->slug}/sections", ['name' => 'De trop'])->assertStatus(422);
    }

    public function test_publier_dans_une_rubrique_filtrer_et_supprimer_la_rubrique(): void
    {
        [$g, $owner] = $this->groupe();
        $membre = $this->rejoindre($g, $this->membre());
        $sec = GroupSection::create(['group_id' => $g->id, 'name' => 'Emplois', 'sort_order' => 1]);
        $autre = GroupSection::create(['group_id' => $g->id, 'name' => 'Sorties', 'sort_order' => 2]);

        $this->publier($membre, $g, 'Offre dev PHP', $sec->id)->assertCreated();
        $this->publier($membre, $g, 'Sortie vélo samedi', $autre->id)->assertCreated();
        $this->publier($membre, $g, 'Salut tout le monde')->assertCreated();
        $this->assertSame($sec->id, Post::where('content', 'Offre dev PHP')->first()->group_section_id);
        $this->assertNull(Post::where('content', 'Salut tout le monde')->first()->group_section_id);

        $this->actingAs($membre)->get("/groups/{$g->slug}?section={$sec->id}")->assertOk()
            ->assertSee('Offre dev PHP')->assertDontSee('Sortie vélo samedi')->assertDontSee('Salut tout le monde');
        $this->actingAs($membre)->get("/groups/{$g->slug}")->assertOk()->assertSee('Offre dev PHP')->assertSee('Sortie vélo samedi')->assertSee('Salut tout le monde');

        // Supprimer la rubrique : les publications restent, sans rubrique
        $this->actingAs($owner)->deleteJson("/groups/{$g->slug}/sections/{$sec->id}")->assertOk();
        $this->assertNull(Post::where('content', 'Offre dev PHP')->first()->group_section_id);
        $this->actingAs($membre)->get("/groups/{$g->slug}")->assertSee('Offre dev PHP');
    }

    public function test_une_rubrique_d_un_autre_groupe_est_refusee(): void
    {
        [$g1, $o1] = $this->groupe();
        [$g2] = $this->groupe();
        $sec2 = GroupSection::create(['group_id' => $g2->id, 'name' => 'Ailleurs', 'sort_order' => 1]);
        $this->publier($o1, $g1, 'Intrus', $sec2->id)->assertStatus(422);
        $this->assertSame(0, Post::where('content', 'Intrus')->count());
    }

    public function test_classer_une_publication_apres_coup_equipe_ou_auteur_seulement(): void
    {
        [$g, $owner] = $this->groupe();
        $auteur = $this->rejoindre($g, $this->membre());
        $tiers = $this->rejoindre($g, $this->membre());
        $sec = GroupSection::create(['group_id' => $g->id, 'name' => 'Aide', 'sort_order' => 1]);
        $post = Post::findOrFail($this->publier($auteur, $g, 'Besoin d\'aide')->assertCreated()->json('id') ?? Post::where('content', 'Besoin d\'aide')->value('id'));

        $this->actingAs($tiers)->postJson("/groups/{$g->slug}/posts/{$post->id}/section", ['section_id' => $sec->id])->assertForbidden();
        $this->actingAs($auteur)->postJson("/groups/{$g->slug}/posts/{$post->id}/section", ['section_id' => $sec->id])->assertOk();
        $this->assertSame($sec->id, $post->fresh()->group_section_id);
        $this->actingAs($owner)->postJson("/groups/{$g->slug}/posts/{$post->id}/section", ['section_id' => null])->assertOk();
        $this->assertNull($post->fresh()->group_section_id);
        // Rubrique inexistante dans ce groupe
        $this->actingAs($owner)->postJson("/groups/{$g->slug}/posts/{$post->id}/section", ['section_id' => 999999])->assertStatus(422);
    }

    // ───── Pixels publicitaires ─────

    private function creerPixel(User $u): AdPixel
    {
        $r = $this->actingAs($u)->postJson('/ads/pixels', ['name' => 'Boutique'])->assertCreated();
        return AdPixel::where('pixel_id', $r->json('pixel_id'))->firstOrFail();
    }

    public function test_creation_page_et_limite_de_pixels(): void
    {
        $u = $this->membre();
        $p = $this->creerPixel($u);
        $this->assertStringStartsWith('px', $p->pixel_id);
        $this->assertSame(64, strlen($p->token));
        $this->actingAs($u)->get('/ads/pixels')->assertOk()->assertSee($p->pixel_id)->assertSee('Boutique')->assertSee($p->token);
        $this->assertArrayNotHasKey('token', $p->toArray());

        for ($i = 0; $i < 4; $i++) $this->actingAs($u)->postJson('/ads/pixels', ['name' => "P$i"])->assertCreated();
        $this->actingAs($u)->postJson('/ads/pixels', ['name' => 'Sixième'])->assertStatus(422);
        $this->actingAs($u)->postJson('/ads/pixels', [])->assertStatus(422);
    }

    public function test_le_jeton_et_la_gestion_sont_reserves_au_proprietaire(): void
    {
        $u = $this->membre();
        $p = $this->creerPixel($u);
        $autre = $this->membre();
        $this->actingAs($autre)->get('/ads/pixels')->assertOk()->assertDontSee($p->pixel_id)->assertDontSee($p->token);
        $this->actingAs($autre)->deleteJson("/ads/pixels/{$p->id}")->assertForbidden();
        $this->actingAs($autre)->postJson("/ads/pixels/{$p->id}/rotate")->assertForbidden();

        $ancien = $p->token;
        $this->actingAs($u)->postJson("/ads/pixels/{$p->id}/rotate")->assertOk();
        $this->assertNotSame($ancien, $p->fresh()->token);
        $this->actingAs($u)->deleteJson("/ads/pixels/{$p->id}")->assertOk();
        $this->assertNull(AdPixel::find($p->id));
    }

    public function test_le_script_est_servi_sans_session_et_ne_pose_aucun_cookie(): void
    {
        $p = $this->creerPixel($this->membre());
        auth()->logout();
        $r = $this->get("/px/{$p->pixel_id}.js")->assertOk();
        $this->assertStringContainsString('application/javascript', $r->headers->get('Content-Type'));
        $this->assertStringContainsString(json_encode($p->pixel_id), $r->getContent());
        $this->assertStringContainsString('window.atx', str_replace('w.atx', 'window.atx', $r->getContent()));
        $this->assertEmpty($r->headers->getCookies());
        $this->get('/px/pxinexistant000000000.js')->assertNotFound();
    }

    public function test_un_evenement_navigateur_est_enregistre_avec_une_image_1x1(): void
    {
        $p = $this->creerPixel($this->membre());
        auth()->logout();
        $r = $this->get("/px/{$p->pixel_id}/event?ev=Purchase&v=15000&cur=xof&vid=abcdef123456&u=".urlencode('https://boutique.test/merci'))->assertOk();
        $this->assertSame('image/gif', $r->headers->get('Content-Type'));
        $this->assertEmpty($r->headers->getCookies());

        $e = AdPixelEvent::firstOrFail();
        $this->assertSame('Purchase', $e->event);
        $this->assertEquals(15000, $e->value);
        $this->assertSame('XOF', $e->currency);
        $this->assertSame('https://boutique.test/merci', $e->url);
        $this->assertSame(64, strlen($e->visitor_hash));
        $this->assertStringNotContainsString('127.0.0.1', $e->visitor_hash);
        $this->assertSame(1, $p->fresh()->events_count);
        $this->assertNotNull($p->fresh()->last_event_at);
    }

    public function test_evenements_invalides_ou_inconnus_ne_sont_pas_comptes(): void
    {
        $p = $this->creerPixel($this->membre());
        auth()->logout();
        $this->get("/px/{$p->pixel_id}/event?ev=<script>")->assertStatus(200);          // image renvoyée, rien enregistré
        $this->get("/px/{$p->pixel_id}/event?ev=Purchase&v=abc")->assertStatus(200);
        $this->get("/px/pxinexistant000000000/event?ev=PageView")->assertStatus(200);   // une image dans tous les cas : pas d'énumération
        $this->assertSame(0, AdPixelEvent::count());
        $this->call('HEAD', "/px/{$p->pixel_id}/event?ev=PageView")->assertOk();
        $this->assertSame(0, AdPixelEvent::count());
        $this->assertSame(0, $p->fresh()->events_count);
    }

    public function test_un_appel_serveur_exige_le_jeton_secret(): void
    {
        $p = $this->creerPixel($this->membre());
        auth()->logout();
        $this->post("/px/{$p->pixel_id}/event", ['ev' => 'Purchase', 'v' => 500])->assertStatus(401);
        $this->post("/px/{$p->pixel_id}/event", ['ev' => 'Purchase', 'v' => 500], ['Authorization' => 'Bearer mauvais'])->assertStatus(401);
        $this->assertSame(0, AdPixelEvent::count());
        $this->post("/px/{$p->pixel_id}/event", ['ev' => 'Purchase', 'v' => 500, 'cur' => 'XOF', 'vid' => 'client-0001'], ['Authorization' => 'Bearer '.$p->token])->assertOk();
        $this->assertSame(1, AdPixelEvent::where('event', 'Purchase')->count());
    }

    public function test_attribution_au_clic_sur_la_publicite_et_statistiques(): void
    {
        $annonceur = $this->membre([], 20000);
        $r = $this->actingAs($annonceur)->postJson('/ads/campaigns', [
            'name' => 'Promo', 'objective' => 'traffic', 'total_budget' => 5000, 'starts_at' => now()->toDateString(),
            'headline' => 'Soldes', 'destination_url' => 'https://boutique.test/promo?x=1#haut',
        ])->assertCreated();
        $ad = Ad::firstOrFail();

        $this->actingAs($this->membre())->get("/ads/ad/{$ad->id}/click")
            ->assertRedirect("https://boutique.test/promo?x=1&atx={$ad->id}#haut");

        $p = $this->creerPixel($annonceur);
        auth()->logout();
        $this->get("/px/{$p->pixel_id}/event?ev=Purchase&v=2500&cur=XOF&vid=visiteur-0001&ad={$ad->id}")->assertOk();
        $this->get("/px/{$p->pixel_id}/event?ev=Purchase&vid=visiteur-0002&ad=987654")->assertOk();   // pub inconnue : ignorée, événement gardé
        $this->assertSame($ad->id, AdPixelEvent::where('value', 2500)->first()->ad_id);
        $this->assertNull(AdPixelEvent::whereNull('value')->first()->ad_id);

        $this->actingAs($annonceur)->get('/ads/pixels')->assertOk()->assertSee('Purchase')->assertSee('Soldes');
    }

    // ───── Messages : suppression « pour moi » ─────

    private function duo(): array
    {
        [$a, $b] = [$this->membre(), $this->membre()];
        $conv = Conversation::privateBetween($a, $b);
        return [$a, $b, $conv];
    }

    private function msg(User $u, Conversation $c, string $txt): Message
    {
        return $c->messages()->create(['sender_id' => $u->id, 'type' => 'text', 'content' => $txt, 'sent_at' => now()]);
    }

    public function test_le_destinataire_peut_supprimer_un_message_pour_lui_seulement(): void
    {
        [$a, $b, $c] = $this->duo();
        $m = $this->msg($a, $c, 'Message de A');

        $this->actingAs($b)->deleteJson("/message/{$m->id}")->assertOk();
        $this->assertDatabaseHas('message_deletions', ['message_id' => $m->id, 'user_id' => $b->id]);
        $this->assertCount(0, $this->actingAs($b)->getJson("/messages/{$c->id}/messages")->json('data'));
        $this->assertCount(1, $this->actingAs($a)->getJson("/messages/{$c->id}/messages")->json('data'));   // l'expéditeur le voit toujours
        $this->assertFalse($m->fresh()->is_deleted_for_all);
    }

    public function test_supprimer_pour_tous_est_reserve_a_l_auteur_et_efface_la_piece_jointe(): void
    {
        Storage::fake(media_disk());
        [$a, $b, $c] = $this->duo();
        Storage::disk(media_disk())->put('messages/2025/01/fichier.pdf', 'contenu');
        $m = $c->messages()->create(['sender_id' => $a->id, 'type' => 'file', 'content' => 'Voici', 'attachment' => 'messages/2025/01/fichier.pdf', 'attachment_name' => 'fichier.pdf', 'sent_at' => now()]);

        $this->actingAs($b)->deleteJson("/message/{$m->id}?for_all=1")->assertForbidden();
        $this->assertFalse($m->fresh()->is_deleted_for_all);

        $this->actingAs($a)->deleteJson("/message/{$m->id}?for_all=1")->assertOk();
        $m->refresh();
        $this->assertTrue($m->is_deleted_for_all);
        $this->assertNull($m->content);
        $this->assertNull($m->attachment);
        Storage::disk(media_disk())->assertMissing('messages/2025/01/fichier.pdf');
        // Il reste la mention « Ce message a été supprimé », sans rien du contenu
        $vu = $this->actingAs($b)->getJson("/messages/{$c->id}/messages")->json('data');
        $this->assertTrue($vu[0]['is_deleted_for_all']);
        $this->assertNull($vu[0]['content']);
        $this->assertNull($vu[0]['attachment_url']);
    }

    public function test_un_etranger_ne_peut_supprimer_aucun_message(): void
    {
        [$a, $b, $c] = $this->duo();
        $m = $this->msg($a, $c, 'Privé');
        $this->actingAs($this->membre())->deleteJson("/message/{$m->id}")->assertForbidden();
        $this->assertSame(0, $m->deletions()->count());
    }

    public function test_apercu_de_la_liste_suit_les_suppressions_de_chacun(): void
    {
        [$a, $b, $c] = $this->duo();
        $this->msg($a, $c, 'Premier message');
        $dernier = $this->msg($a, $c, 'Dernier message secret');

        $this->actingAs($b)->get('/messages')->assertSee('Dernier message secret');
        $this->actingAs($b)->deleteJson("/message/{$dernier->id}")->assertOk();
        $this->actingAs($b)->get('/messages')->assertSee('Premier message')->assertDontSee('Dernier message secret');
        $this->actingAs($a)->get('/messages')->assertSee('Dernier message secret');
    }

    public function test_un_blocage_coupe_l_envoi_de_messages_prives(): void
    {
        [$a, $b, $c] = $this->duo();
        UserBlock::create(['blocker_id' => $b->id, 'blocked_id' => $a->id]);
        $this->actingAs($a)->postJson('/messages', ['conversation_id' => $c->id, 'content' => 'Coucou'])->assertForbidden();
        $this->actingAs($b)->postJson('/messages', ['conversation_id' => $c->id, 'content' => 'Je réponds'])->assertForbidden();
        $this->actingAs($a)->postJson('/conversations/private', ['user_id' => $b->id])->assertForbidden();
        $this->assertSame(0, Message::count());
    }
}
