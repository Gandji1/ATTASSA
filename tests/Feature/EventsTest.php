<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\EventCoOrganizer;
use App\Models\EventGuest;
use App\Models\Friendship;
use App\Models\Page;
use App\Models\PageAdmin;
use App\Models\User;
use App\Models\UserBlock;
use App\Models\Wallet;
use App\Support\Ics;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Événements : visibilité, modification, annulation, capacité, invités, co-organisateurs, billets payants, export agenda. */
class EventsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
    }

    private function membre(): User
    {
        $u = User::factory()->create();
        $u->assignRole('user');
        return $u;
    }

    private function amis(User $a, User $b): void
    {
        Friendship::create(['sender_id' => $a->id, 'receiver_id' => $b->id, 'status' => 'accepted', 'accepted_at' => now()]);
    }

    private function evenement(User $org, array $attrs = []): Event
    {
        $e = Event::create(array_merge([
            'user_id' => $org->id, 'eventable_type' => User::class, 'eventable_id' => $org->id, 'title' => 'Soirée test',
            'slug' => 'soiree-'.uniqid(), 'type' => 'in_person', 'privacy' => 'public', 'location_name' => 'Abidjan',
            'starts_at' => now()->addDays(10), 'ends_at' => now()->addDays(10)->addHours(4),
        ], $attrs));
        EventGuest::create(['event_id' => $e->id, 'user_id' => $org->id, 'status' => 'going']);
        $e->recount();
        return $e;
    }

    private function payload(array $extra = []): array
    {
        return array_merge([
            'title' => 'Concert', 'type' => 'in_person', 'privacy' => 'public', 'location_name' => 'Palais',
            'starts_at' => now()->addDays(5)->format('Y-m-d H:i:s'),
        ], $extra);
    }

    public function test_creation_validation_et_organisateur_participant(): void
    {
        $org = $this->membre();
        $r = $this->actingAs($org)->postJson('/events', $this->payload())->assertCreated();
        $e = Event::findOrFail($r->json('event_id'));
        $this->assertSame('going', $e->userStatus($org->id));
        $this->assertSame(1, $e->going_count);

        $this->actingAs($org)->postJson('/events', $this->payload(['starts_at' => now()->subDay()->format('Y-m-d H:i:s')]))->assertStatus(422);
        $this->actingAs($org)->postJson('/events', $this->payload(['location_name' => null]))->assertStatus(422);
        $this->actingAs($org)->postJson('/events', $this->payload(['type' => 'online', 'location_name' => null]))->assertStatus(422);
        $this->actingAs($org)->postJson('/events', $this->payload(['ends_at' => now()->addDay()->format('Y-m-d H:i:s')]))->assertStatus(422);
        $this->actingAs($org)->postJson('/events', $this->payload(['is_paid' => 1]))->assertStatus(422); // ni prix ni lien
        $this->actingAs($org)->postJson('/events', $this->payload(['is_paid' => 1, 'ticket_price' => 5]))->assertStatus(422); // sous le minimum
        $this->actingAs($org)->postJson('/events', $this->payload(['is_paid' => 1, 'ticket_price' => 1000, 'ticket_url' => 'https://x.test']))->assertStatus(422);
        // Deux événements au même titre : slugs différents
        $b = $this->actingAs($org)->postJson('/events', $this->payload())->assertCreated()->json('slug');
        $this->assertNotSame($e->slug, $b);
        // Pages de formulaire
        $this->actingAs($org)->get('/events/create')->assertOk();
    }

    public function test_evenement_de_page_ou_groupe_reserve_aux_autorises(): void
    {
        $owner = $this->membre(); $editor = $this->membre(); $analyst = $this->membre();
        $page = Page::create(['user_id' => $owner->id, 'name' => 'P', 'slug' => 'p-'.uniqid(), 'category' => 'x', 'is_published' => true]);
        PageAdmin::create(['page_id' => $page->id, 'user_id' => $editor->id, 'role' => 'editor']);
        PageAdmin::create(['page_id' => $page->id, 'user_id' => $analyst->id, 'role' => 'analyst']);
        $base = $this->payload(['eventable_type' => 'page', 'eventable_id' => $page->id]);

        $this->actingAs($analyst)->postJson('/events', $base)->assertStatus(422);
        $this->actingAs($this->membre())->postJson('/events', $base)->assertStatus(422);
        $this->actingAs($editor)->postJson('/events', $this->payload(['eventable_type' => 'page', 'eventable_id' => $page->id, 'privacy' => 'friends']))->assertStatus(422);
        $r = $this->actingAs($editor)->postJson('/events', $base)->assertCreated();
        $e = Event::findOrFail($r->json('event_id'));
        $this->assertSame(Page::class, $e->eventable_type);
        $this->assertSame($page->id, (int) $e->eventable_id);
        // L'équipe de la page gère l'événement, même sans en être l'auteur
        $this->actingAs($owner)->putJson('/events/'.$e->slug, $this->payload(['title' => 'Renommé']))->assertOk();
        $this->actingAs($analyst)->putJson('/events/'.$e->slug, $this->payload(['title' => 'X']))->assertForbidden();
    }

    public function test_visibilite_public_amis_prive_et_blocages(): void
    {
        $org = $this->membre(); $ami = $this->membre(); $invite = $this->membre(); $tiers = $this->membre(); $bloque = $this->membre();
        $this->amis($org, $ami);
        UserBlock::create(['blocker_id' => $org->id, 'blocked_id' => $bloque->id]);
        $pub = $this->evenement($org); $fr = $this->evenement($org, ['privacy' => 'friends']); $pr = $this->evenement($org, ['privacy' => 'private']);
        EventGuest::create(['event_id' => $pr->id, 'user_id' => $invite->id, 'status' => 'invited']);

        foreach ([[$ami, [1, 1, 0]], [$invite, [1, 0, 1]], [$tiers, [1, 0, 0]], [$bloque, [0, 0, 0]], [$org, [1, 1, 1]]] as [$u, $att]) {
            foreach ([$pub, $fr, $pr] as $i => $e) {
                $this->actingAs($u)->get('/events/'.$e->slug)->assertStatus($att[$i] ? 200 : 404);
                $this->assertSame((bool) $att[$i], Event::visibleTo($u)->whereKey($e->id)->exists(), "visibleTo {$u->id} / $i");
            }
        }
        // Pas de RSVP, de billet, d'iCal ni de liste d'invités sur un événement qu'on ne voit pas
        $this->actingAs($tiers)->postJson('/events/'.$pr->slug.'/rsvp', ['status' => 'going'])->assertNotFound();
        $this->actingAs($tiers)->get('/events/'.$pr->slug.'/calendar.ics')->assertNotFound();
        $this->actingAs($tiers)->getJson('/events/'.$pr->slug.'/guests')->assertNotFound();
        // L'accueil ne liste que ce qui est visible
        $html = $this->actingAs($tiers)->get('/events')->assertOk();
        $this->assertTrue(Event::visibleTo($tiers)->count() === 1);
    }

    public function test_rsvp_comptage_capacite_et_evenement_passe_ou_annule(): void
    {
        $org = $this->membre(); $a = $this->membre(); $b = $this->membre(); $c = $this->membre();
        $e = $this->evenement($org, ['ticket_quantity' => 3]); // l'organisateur occupe 1 place

        $this->actingAs($a)->postJson("/events/{$e->slug}/rsvp", ['status' => 'going'])->assertOk()->assertJson(['counts' => ['going' => 2, 'interested' => 0]]);
        $this->actingAs($b)->postJson("/events/{$e->slug}/rsvp", ['status' => 'going'])->assertOk();
        $this->actingAs($c)->postJson("/events/{$e->slug}/rsvp", ['status' => 'going'])->assertStatus(422); // complet
        $this->actingAs($c)->postJson("/events/{$e->slug}/rsvp", ['status' => 'interested'])->assertOk()->assertJson(['counts' => ['going' => 3, 'interested' => 1]]);
        // Répondre « j'y vais » une 2e fois reste possible pour qui a déjà sa place
        $this->actingAs($a)->postJson("/events/{$e->slug}/rsvp", ['status' => 'going'])->assertOk();
        // Se retirer libère la place
        $this->actingAs($a)->postJson("/events/{$e->slug}/rsvp", ['status' => 'not_going'])->assertOk();
        $this->actingAs($c)->postJson("/events/{$e->slug}/rsvp", ['status' => 'going'])->assertOk();
        $this->assertSame(3, $e->fresh()->going_count);
        $this->actingAs($c)->postJson("/events/{$e->slug}/rsvp", ['status' => 'bof'])->assertStatus(422);

        // Passé / annulé : plus de réponse
        $passe = $this->evenement($org, ['starts_at' => now()->subDays(2), 'ends_at' => now()->subDay()]);
        $this->actingAs($a)->postJson("/events/{$passe->slug}/rsvp", ['status' => 'going'])->assertStatus(422);
        $annule = $this->evenement($org, ['is_cancelled' => true]);
        $this->actingAs($a)->postJson("/events/{$annule->slug}/rsvp", ['status' => 'going'])->assertStatus(422);
    }

    public function test_modification_notifie_les_invites_seulement_si_date_ou_lieu_changent(): void
    {
        $org = $this->membre(); $co = $this->membre(); $going = $this->membre(); $interested = $this->membre(); $tiers = $this->membre();
        $e = $this->evenement($org);
        EventCoOrganizer::create(['event_id' => $e->id, 'user_id' => $co->id]);
        EventGuest::create(['event_id' => $e->id, 'user_id' => $going->id, 'status' => 'going']);
        EventGuest::create(['event_id' => $e->id, 'user_id' => $interested->id, 'status' => 'interested']);

        $payload = $this->payload(['title' => 'Nouveau titre', 'location_name' => 'Abidjan', 'starts_at' => $e->starts_at->format('Y-m-d H:i:s'), 'ends_at' => $e->ends_at->format('Y-m-d H:i:s')]);
        $this->actingAs($tiers)->putJson("/events/{$e->slug}", $payload)->assertForbidden();
        $this->actingAs($co)->putJson("/events/{$e->slug}", $payload)->assertOk();
        $this->assertSame('Nouveau titre', $e->fresh()->title);
        $this->assertSame(0, $going->notifications()->count(), 'simple changement de titre : pas de notification');

        $payload['location_name'] = 'Bouaké';
        $this->actingAs($org)->putJson("/events/{$e->slug}", $payload)->assertOk();
        $this->assertSame(1, $going->notifications()->where('data->type', 'event_updated')->count());
        $this->assertSame(1, $interested->notifications()->count());
        $this->assertSame(0, $org->notifications()->count());

        // Date : dans le futur seulement ; capacité pas sous le nombre de participants
        $payload['starts_at'] = now()->subDay()->format('Y-m-d H:i:s'); unset($payload['ends_at']);
        $this->actingAs($org)->putJson("/events/{$e->slug}", $payload)->assertStatus(422);
        $payload['starts_at'] = $e->starts_at->format('Y-m-d H:i:s'); $payload['ticket_quantity'] = 1;
        $this->actingAs($org)->putJson("/events/{$e->slug}", $payload)->assertStatus(422);
        $this->actingAs($org)->get("/events/{$e->slug}/edit")->assertOk();
        $this->actingAs($tiers)->get("/events/{$e->slug}/edit")->assertForbidden();
    }

    public function test_annulation_et_retablissement(): void
    {
        $org = $this->membre(); $going = $this->membre(); $tiers = $this->membre();
        $e = $this->evenement($org);
        EventGuest::create(['event_id' => $e->id, 'user_id' => $going->id, 'status' => 'going']);

        $this->actingAs($tiers)->postJson("/events/{$e->slug}/cancel")->assertForbidden();
        $this->actingAs($org)->postJson("/events/{$e->slug}/cancel", ['reason' => 'Pluie'])->assertOk();
        $e->refresh();
        $this->assertTrue($e->is_cancelled);
        $this->assertSame('Pluie', $e->cancel_reason);
        $this->assertSame(1, $going->notifications()->where('data->type', 'event_cancelled')->count());
        $this->actingAs($org)->postJson("/events/{$e->slug}/cancel")->assertStatus(422);
        $this->actingAs($org)->putJson("/events/{$e->slug}", $this->payload())->assertStatus(422); // à rétablir d'abord
        $this->actingAs($going)->get("/events/{$e->slug}")->assertOk()->assertSee('annulé');
        // Un événement annulé n'est plus proposé à la découverte
        $this->assertSame(0, $this->actingAs($tiers)->get('/events')->viewData('upcoming')->count());

        $this->actingAs($org)->postJson("/events/{$e->slug}/restore")->assertOk();
        $this->assertFalse($e->fresh()->is_cancelled);
        $this->assertSame(1, $going->notifications()->where('data->type', 'event_restored')->count());
    }

    public function test_invitations_amis_seulement_sans_doublon_et_liste_des_invitables(): void
    {
        $org = $this->membre(); $ami = $this->membre(); $inconnu = $this->membre(); $bloque = $this->membre(); $deja = $this->membre();
        $this->amis($org, $ami); $this->amis($org, $bloque); $this->amis($org, $deja);
        UserBlock::create(['blocker_id' => $org->id, 'blocked_id' => $bloque->id]);
        $e = $this->evenement($org);
        EventGuest::create(['event_id' => $e->id, 'user_id' => $deja->id, 'status' => 'going']);

        $ids = collect($this->actingAs($org)->getJson("/events/{$e->slug}/invitable")->assertOk()->json())->pluck('id');
        $this->assertEquals([$ami->id], $ids->all());

        $r = $this->actingAs($org)->postJson("/events/{$e->slug}/invite", ['user_ids' => [$ami->id, $inconnu->id, $bloque->id, $deja->id]])->assertOk();
        $this->assertSame(1, $r->json('invited'));
        $this->assertSame(1, $ami->notifications()->where('data->type', 'event_invited')->count());
        $this->actingAs($org)->postJson("/events/{$e->slug}/invite", ['user_ids' => [$ami->id]])->assertOk()->assertJson(['invited' => 0]);
        $this->assertSame(1, $ami->notifications()->count());
        $this->assertSame(1, $e->fresh()->invited_count);
        // un invité qui répond n'est plus « invité »
        $this->actingAs($ami)->postJson("/events/{$e->slug}/rsvp", ['status' => 'going'])->assertOk();
        $this->assertSame(0, $e->fresh()->invited_count);
        $this->actingAs($inconnu)->postJson("/events/{$e->slug}/invite", ['user_ids' => [$ami->id]])->assertForbidden();
    }

    public function test_liste_des_participants_et_confidentialite_des_invites(): void
    {
        $org = $this->membre(); $a = $this->membre(); $b = $this->membre(); $bloqueParA = $this->membre();
        $e = $this->evenement($org);
        EventGuest::create(['event_id' => $e->id, 'user_id' => $a->id, 'status' => 'going']);
        EventGuest::create(['event_id' => $e->id, 'user_id' => $bloqueParA->id, 'status' => 'going']);
        EventGuest::create(['event_id' => $e->id, 'user_id' => $b->id, 'status' => 'invited']);
        UserBlock::create(['blocker_id' => $a->id, 'blocked_id' => $bloqueParA->id]);

        $names = collect($this->actingAs($a)->getJson("/events/{$e->slug}/guests?status=going")->assertOk()->json('data'))->pluck('id');
        $this->assertTrue($names->contains($org->id));
        $this->assertFalse($names->contains($bloqueParA->id), 'un compte bloqué n\'apparaît pas');
        // Les invités et indisponibles ne sont visibles que de l'équipe
        $this->actingAs($a)->getJson("/events/{$e->slug}/guests?status=invited")->assertForbidden();
        $this->assertCount(1, $this->actingAs($org)->getJson("/events/{$e->slug}/guests?status=invited")->assertOk()->json('data'));
    }

    public function test_co_organisateurs(): void
    {
        $org = $this->membre(); $co = $this->membre(); $tiers = $this->membre(); $bloque = $this->membre();
        UserBlock::create(['blocker_id' => $org->id, 'blocked_id' => $bloque->id]);
        $e = $this->evenement($org);

        $this->actingAs($tiers)->postJson("/events/{$e->slug}/co-organizers", ['user_id' => $co->id])->assertForbidden();
        $this->actingAs($org)->postJson("/events/{$e->slug}/co-organizers", ['user_id' => $org->id])->assertStatus(422);
        $this->actingAs($org)->postJson("/events/{$e->slug}/co-organizers", ['user_id' => $bloque->id])->assertStatus(422);
        $this->actingAs($org)->postJson("/events/{$e->slug}/co-organizers", ['user_id' => $co->id])->assertOk();
        $this->actingAs($org)->postJson("/events/{$e->slug}/co-organizers", ['user_id' => $co->id])->assertOk();
        $this->assertSame(1, $co->notifications()->count());
        // Le co-organisateur modifie, annule et invite mais ne gère pas l'équipe ni ne supprime
        $this->actingAs($co)->putJson("/events/{$e->slug}", $this->payload(['title' => 'Par co']))->assertOk();
        $this->actingAs($co)->postJson("/events/{$e->slug}/co-organizers", ['user_id' => $tiers->id])->assertForbidden();
        $this->actingAs($co)->deleteJson("/events/{$e->slug}")->assertForbidden();
        // Il peut se retirer lui-même, un tiers ne peut pas le retirer
        $this->actingAs($tiers)->deleteJson("/events/{$e->slug}/co-organizers/{$co->id}")->assertForbidden();
        $this->actingAs($co)->deleteJson("/events/{$e->slug}/co-organizers/{$co->id}")->assertOk();
        $this->actingAs($co)->putJson("/events/{$e->slug}", $this->payload())->assertForbidden();
    }

    public function test_billet_payant_debit_sequestre_et_reversement_a_l_organisateur(): void
    {
        $org = $this->membre(); $acheteur = $this->membre(); $pauvre = $this->membre();
        $e = $this->evenement($org, ['is_paid' => true, 'ticket_price' => 2000, 'ticket_quantity' => 2]);
        Wallet::forUser($acheteur)->credit(5000, 'test');

        // « J'y vais » sans billet refusé ; solde insuffisant refusé
        $this->actingAs($acheteur)->postJson("/events/{$e->slug}/rsvp", ['status' => 'going'])->assertStatus(422);
        $this->actingAs($pauvre)->postJson("/events/{$e->slug}/ticket")->assertStatus(400);
        $this->assertSame(1, $e->fresh()->going_count);

        $this->actingAs($acheteur)->postJson("/events/{$e->slug}/ticket")->assertOk()->assertJson(['ticket' => true]);
        $this->actingAs($acheteur)->postJson("/events/{$e->slug}/ticket")->assertOk(); // double clic
        $this->assertEquals(3000, (float) Wallet::forUser($acheteur)->balance);
        $this->assertEquals(0, (float) Wallet::forUser($org)->balance, 'séquestre : rien n\'est encore reversé');
        $this->assertSame(2, $e->fresh()->going_count);
        // Plus de place (organisateur + acheteur)
        Wallet::forUser($pauvre)->credit(5000, 'test');
        $this->actingAs($pauvre)->postJson("/events/{$e->slug}/ticket")->assertStatus(422);
        $this->assertEquals(5000, (float) Wallet::forUser($pauvre)->balance);

        // Avant le début : rien à reverser
        $this->artisan('events:settle-tickets')->assertSuccessful();
        $this->assertEquals(0, (float) Wallet::forUser($org)->balance);

        // L'événement commence : 95 % sont reversés, une seule fois
        $e->update(['starts_at' => now()->subHour(), 'ends_at' => now()->addHours(2)]);
        $this->artisan('events:settle-tickets')->assertSuccessful();
        $this->artisan('events:settle-tickets')->assertSuccessful();
        $this->assertEquals(1900, (float) Wallet::forUser($org)->balance);
        $this->assertSame(1, $org->notifications()->where('data->type', 'money_received')->count());
        // Le billet reversé n'est plus remboursable
        $guest = EventGuest::where(['event_id' => $e->id, 'user_id' => $acheteur->id])->first();
        $this->assertNotNull($guest->ticket_settled_at);
        $this->assertEquals(0.0, app(\App\Services\EventTicketService::class)->refund($guest));
    }

    public function test_remboursement_a_l_annulation_et_au_retrait(): void
    {
        $org = $this->membre(); $a = $this->membre(); $b = $this->membre();
        $e = $this->evenement($org, ['is_paid' => true, 'ticket_price' => 1500]);
        foreach ([$a, $b] as $u) { Wallet::forUser($u)->credit(3000, 'test'); $this->actingAs($u)->postJson("/events/{$e->slug}/ticket")->assertOk(); }
        $this->assertEquals(1500, (float) Wallet::forUser($a)->balance);

        // Retrait à plus de 24 h : remboursé, place libérée, pas de double remboursement
        $this->actingAs($a)->postJson("/events/{$e->slug}/rsvp", ['status' => 'not_going'])->assertOk();
        $this->assertEquals(3000, (float) Wallet::forUser($a)->balance);
        $this->actingAs($a)->postJson("/events/{$e->slug}/rsvp", ['status' => 'not_going'])->assertOk();
        $this->assertEquals(3000, (float) Wallet::forUser($a)->balance);
        // Il peut racheter ensuite (référence de portefeuille distincte)
        $this->actingAs($a)->postJson("/events/{$e->slug}/ticket")->assertOk();
        $this->assertEquals(1500, (float) Wallet::forUser($a)->balance);

        // Trop tard : à moins de 24 h, pas de retrait remboursé
        $e->update(['starts_at' => now()->addHours(5), 'ends_at' => now()->addHours(9)]);
        $this->actingAs($b)->postJson("/events/{$e->slug}/rsvp", ['status' => 'not_going'])->assertStatus(422);
        $this->actingAs($b)->postJson("/events/{$e->slug}/rsvp", ['status' => 'interested'])->assertStatus(422);

        // Annulation : tous remboursés, notifiés avec le montant ; rien reversé à l'organisateur
        $this->actingAs($org)->postJson("/events/{$e->slug}/cancel")->assertOk()->assertJson(['refunded' => 2]);
        $this->assertEquals(3000, (float) Wallet::forUser($a)->balance);
        $this->assertEquals(3000, (float) Wallet::forUser($b)->balance);
        $this->assertStringContainsString('remboursé', $b->notifications()->where('data->type', 'event_cancelled')->first()->data['message']);
        $e->update(['starts_at' => now()->subHour()]);
        $this->artisan('events:settle-tickets')->assertSuccessful();
        $this->assertEquals(0, (float) Wallet::forUser($org)->balance);
        // Achat impossible sur un événement annulé
        $this->actingAs($a)->postJson("/events/{$e->slug}/ticket")->assertStatus(422);
    }

    public function test_suppression_rembourse_les_billets_et_est_reservee(): void
    {
        $org = $this->membre(); $a = $this->membre(); $tiers = $this->membre(); $admin = $this->membre(); $admin->assignRole('admin');
        $e = $this->evenement($org, ['is_paid' => true, 'ticket_price' => 1000]);
        Wallet::forUser($a)->credit(1000, 'test');
        $this->actingAs($a)->postJson("/events/{$e->slug}/ticket")->assertOk();

        $this->actingAs($tiers)->deleteJson("/events/{$e->slug}")->assertForbidden();
        $this->actingAs($admin)->deleteJson("/events/{$e->slug}")->assertOk();
        $this->assertNull(Event::find($e->id));
        $this->assertEquals(1000, (float) Wallet::forUser($a)->balance);
        $this->artisan('events:settle-tickets')->assertSuccessful();
        $this->assertEquals(0, (float) Wallet::forUser($org)->balance);
    }

    public function test_prix_et_gratuite_avec_billets_vendus(): void
    {
        $org = $this->membre(); $a = $this->membre();
        $e = $this->evenement($org, ['is_paid' => true, 'ticket_price' => 1000]);
        Wallet::forUser($a)->credit(1000, 'test');
        $this->actingAs($a)->postJson("/events/{$e->slug}/ticket")->assertOk();
        $base = $this->payload(['starts_at' => $e->starts_at->format('Y-m-d H:i:s'), 'location_name' => 'Abidjan']);
        // Passer en gratuit alors que des billets sont vendus : refusé
        $this->actingAs($org)->putJson("/events/{$e->slug}", $base)->assertStatus(422);
        // Changer le prix reste possible : l'acheteur garde son prix payé
        $this->actingAs($org)->putJson("/events/{$e->slug}", $base + ['is_paid' => 1, 'ticket_price' => 1500])->assertOk();
        $this->assertEquals(1500, (float) $e->fresh()->ticket_price);
        $this->assertEquals(1000, (float) EventGuest::where('user_id', $a->id)->first()->ticket_amount);
    }

    public function test_export_agenda_ics(): void
    {
        $org = $this->membre();
        $e = $this->evenement($org, ['title' => 'Fête; avec, virgules', 'description' => "Ligne 1\nLigne 2 ".str_repeat('très long ', 20)]);
        $r = $this->actingAs($org)->get("/events/{$e->slug}/calendar.ics")->assertOk();
        $this->assertStringContainsString('text/calendar', $r->headers->get('Content-Type'));
        $body = $r->getContent();
        $this->assertStringStartsWith("BEGIN:VCALENDAR\r\n", $body);
        $this->assertStringContainsString('SUMMARY:Fête\\; avec\\, virgules', $body);
        $this->assertStringContainsString('STATUS:CONFIRMED', $body);
        $this->assertStringContainsString('DTSTART:'.$e->starts_at->copy()->utc()->format('Ymd\THis\Z'), $body);
        foreach (explode("\r\n", $body) as $line) $this->assertLessThanOrEqual(75, strlen($line), 'ligne repliée à 75 octets');
        $e->update(['is_cancelled' => true]);
        $this->assertStringContainsString('STATUS:CANCELLED', Ics::forEvent($e->fresh()));
    }

    public function test_rappels_ignorent_les_evenements_annules(): void
    {
        $org = $this->membre(); $g = $this->membre();
        $e = $this->evenement($org, ['starts_at' => now()->addDay()->setTime(12, 0), 'ends_at' => null]);
        EventGuest::create(['event_id' => $e->id, 'user_id' => $g->id, 'status' => 'going']);
        $this->artisan('events:send-reminders --days=1')->assertSuccessful();
        $this->assertSame(1, $g->notifications()->where('data->type', 'event_reminder')->count());
        $e->update(['is_cancelled' => true]);
        $this->artisan('events:send-reminders --days=1')->assertSuccessful();
        $this->assertSame(1, $g->notifications()->where('data->type', 'event_reminder')->count());
    }
}
