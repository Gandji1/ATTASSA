<?php

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\Friendship;
use App\Models\Message;
use App\Models\User;
use App\Models\UserBlock;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/** Nouvelle conversation, groupes (rôles, membres, lien d'invitation), sortie, archives, recherche, épingles. */
class MessagerieGroupesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
    }

    private function membre(array $attrs = []): User
    {
        $u = User::factory()->create($attrs);
        $u->assignRole('user');
        return $u;
    }

    private function groupe(User $admin, array $membres, string $nom = 'Les copains'): Conversation
    {
        $id = $this->actingAs($admin)->postJson('/conversations/group', ['name' => $nom, 'member_ids' => collect($membres)->pluck('id')->all()])
            ->assertCreated()->json('conversation_id');
        return Conversation::findOrFail($id);
    }

    // ---- Nouvelle conversation ----

    public function test_les_amis_sont_proposes_sans_les_bloques_ni_les_suspendus(): void
    {
        // Noms et identifiants fixés : la recherche porte sur prénom, nom ET identifiant, et un nom
        // tiré au hasard par Faker pourrait contenir « Zoe » ou « Bob » et fausser le test.
        $moi = $this->membre(['first_name' => 'Moi', 'last_name' => 'Testeur', 'username' => 'moi_test']);
        $ami = $this->membre(['first_name' => 'Awadji', 'last_name' => 'Testeur', 'username' => 'awadji_test']);
        $bloque = $this->membre(['first_name' => 'Bobodji', 'last_name' => 'Testeur', 'username' => 'bobodji_test']);
        $banni = $this->membre(['first_name' => 'Cyrildji', 'last_name' => 'Testeur', 'username' => 'cyrildji_test', 'is_banned' => true]);
        $inconnu = $this->membre(['first_name' => 'Zoedji', 'last_name' => 'Testeur', 'username' => 'zoedji_test']);
        foreach ([$ami, $bloque, $banni] as $f) {
            Friendship::create(['sender_id' => $moi->id, 'receiver_id' => $f->id, 'status' => 'accepted']);
        }
        UserBlock::create(['blocker_id' => $moi->id, 'blocked_id' => $bloque->id]);

        $ids = collect($this->actingAs($moi)->getJson('/conversations/contacts')->assertOk()->json())->pluck('id');
        $this->assertSame([$ami->id], $ids->all());

        // La recherche trouve aussi les non-amis, jamais les bloqués ni soi-même.
        $res = collect($this->actingAs($moi)->getJson('/conversations/contacts?q=Zoedji')->assertOk()->json());
        $this->assertSame([$inconnu->id], $res->pluck('id')->all());
        $this->assertFalse($res->first()['is_friend']);
        $this->assertCount(0, $this->actingAs($moi)->getJson('/conversations/contacts?q=Bobodji')->json());
    }

    public function test_la_conversation_privee_est_unique_par_paire_et_rouvre_l_archive(): void
    {
        $a = $this->membre(); $b = $this->membre();
        $id1 = $this->actingAs($a)->postJson('/conversations/private', ['user_id' => $b->id])->assertCreated()->json('conversation_id');
        $this->actingAs($a)->postJson("/conversations/{$id1}/archive")->assertOk();
        $id2 = $this->actingAs($b)->postJson('/conversations/private', ['user_id' => $a->id])->assertOk()->json('conversation_id');
        $this->assertSame($id1, $id2);
        $this->actingAs($a)->postJson('/conversations/private', ['user_id' => $b->id])->assertOk();
        $this->assertSame(0, (int) \DB::table('conversation_participants')->where('conversation_id', $id1)->where('user_id', $a->id)->value('is_archived'));
        $this->assertSame(1, Conversation::where('type', 'private')->count());
    }

    public function test_pas_de_conversation_avec_soi_un_bloque_ou_un_compte_suspendu(): void
    {
        $a = $this->membre(); $b = $this->membre(); $banni = $this->membre(['is_banned' => true]);
        $this->actingAs($a)->postJson('/conversations/private', ['user_id' => $a->id])->assertStatus(422);
        $this->actingAs($a)->postJson('/conversations/private', ['user_id' => $banni->id])->assertStatus(422);
        UserBlock::create(['blocker_id' => $b->id, 'blocked_id' => $a->id]);
        $this->actingAs($a)->postJson('/conversations/private', ['user_id' => $b->id])->assertForbidden();
    }

    // ---- Création de groupe ----

    public function test_creation_de_groupe_createur_admin_et_garde_fous(): void
    {
        $moi = $this->membre(); $x = $this->membre(); $y = $this->membre(); $bloque = $this->membre(); $banni = $this->membre(['is_banned' => true]);
        $conv = $this->groupe($moi, [$x, $y]);
        $this->assertSame('admin', $conv->participants()->where('users.id', $moi->id)->first()->pivot->role);
        $this->assertSame(3, $conv->activeParticipants()->count());
        $this->assertNotNull($conv->link_token);

        UserBlock::create(['blocker_id' => $moi->id, 'blocked_id' => $bloque->id]);
        $this->actingAs($moi)->postJson('/conversations/group', ['name' => 'G', 'member_ids' => [$bloque->id]])->assertForbidden();
        $this->actingAs($moi)->postJson('/conversations/group', ['name' => 'G', 'member_ids' => [$banni->id]])->assertStatus(422);
        $this->actingAs($moi)->postJson('/conversations/group', ['name' => 'G', 'member_ids' => [$moi->id]])->assertStatus(422);
        $this->actingAs($moi)->postJson('/conversations/group', ['name' => 'G', 'member_ids' => [$x->id, $x->id]])->assertStatus(422);
        $this->actingAs($moi)->postJson('/conversations/group', ['name' => '', 'member_ids' => [$x->id]])->assertStatus(422);
        $this->assertSame(1, Conversation::where('type', 'group')->count());
    }

    // ---- Gestion du groupe ----

    public function test_seul_un_admin_modifie_ajoute_retire_et_promeut(): void
    {
        $adm = $this->membre(); $m = $this->membre(); $m2 = $this->membre(); $nouveau = $this->membre();
        $conv = $this->groupe($adm, [$m, $m2]);

        $this->actingAs($m)->postJson("/conversations/{$conv->id}/update", ['name' => 'Piraté'])->assertForbidden();
        $this->actingAs($m)->postJson("/conversations/{$conv->id}/members", ['member_ids' => [$nouveau->id]])->assertForbidden();
        $this->actingAs($m)->deleteJson("/conversations/{$conv->id}/members/{$m2->id}")->assertForbidden();
        $this->actingAs($m)->postJson("/conversations/{$conv->id}/members/{$m2->id}/role", ['role' => 'admin'])->assertForbidden();
        $this->actingAs($m)->postJson("/conversations/{$conv->id}/link/reset")->assertForbidden();

        $this->actingAs($adm)->postJson("/conversations/{$conv->id}/update", ['name' => 'Nouveau nom', 'description' => 'Notre groupe'])->assertOk()->assertJsonPath('name', 'Nouveau nom');
        $this->actingAs($adm)->postJson("/conversations/{$conv->id}/members", ['member_ids' => [$nouveau->id]])->assertOk()->assertJsonPath('added', 1);
        $this->assertTrue($conv->hasActiveMember($nouveau->id));
        $this->actingAs($adm)->postJson("/conversations/{$conv->id}/members/{$m->id}/role", ['role' => 'admin'])->assertOk();
        $this->assertTrue($conv->isAdminOf($m->id));
        // Un admin non créateur ne peut pas retirer un autre admin, ni rétrograder le créateur.
        $this->actingAs($m)->deleteJson("/conversations/{$conv->id}/members/{$adm->id}")->assertForbidden();
        $this->actingAs($m)->postJson("/conversations/{$conv->id}/members/{$adm->id}/role", ['role' => 'member'])->assertForbidden();
        $this->actingAs($m)->deleteJson("/conversations/{$conv->id}/members/{$m2->id}")->assertOk();
        $this->assertFalse($conv->hasActiveMember($m2->id));
        // Le créateur ne se retire pas lui-même par cette route.
        $this->actingAs($adm)->deleteJson("/conversations/{$conv->id}/members/{$adm->id}")->assertStatus(422);
    }

    public function test_un_membre_retire_ne_voit_plus_ni_ne_lit_ni_n_ecrit_et_peut_revenir(): void
    {
        $adm = $this->membre(); $m = $this->membre();
        $conv = $this->groupe($adm, [$m]);
        $this->actingAs($m)->postJson('/messages', ['conversation_id' => $conv->id, 'content' => 'salut'])->assertCreated();
        $this->actingAs($adm)->deleteJson("/conversations/{$conv->id}/members/{$m->id}")->assertOk();

        $this->actingAs($m)->getJson("/messages/{$conv->id}/messages")->assertForbidden();
        $this->actingAs($m)->get("/messages/{$conv->id}")->assertForbidden();
        $this->actingAs($m)->postJson('/messages', ['conversation_id' => $conv->id, 'content' => 'encore'])->assertForbidden();
        $this->actingAs($m)->getJson("/conversations/{$conv->id}/info")->assertForbidden();
        $this->assertFalse(\App\Models\Conversation::find($conv->id)->hasActiveMember($m->id));
        $this->assertStringNotContainsString('Les copains', $this->actingAs($m)->get('/messages')->getContent());

        $this->actingAs($adm)->postJson("/conversations/{$conv->id}/members", ['member_ids' => [$m->id]])->assertOk();
        $this->actingAs($m)->get("/messages/{$conv->id}")->assertOk();
    }

    public function test_le_dernier_admin_qui_part_transmet_le_role_et_le_dernier_membre_ferme_le_groupe(): void
    {
        $adm = $this->membre(); $m = $this->membre();
        $conv = $this->groupe($adm, [$m]);
        $this->actingAs($adm)->postJson("/conversations/{$conv->id}/leave")->assertOk();
        $this->assertTrue($conv->isAdminOf($m->id), 'le membre restant est promu administrateur');
        $this->actingAs($adm)->getJson("/conversations/{$conv->id}/info")->assertForbidden();
        $this->actingAs($m)->postJson("/conversations/{$conv->id}/leave")->assertOk();
        $this->assertFalse($conv->fresh()->is_active);
        $this->assertNull($conv->fresh()->link_token);
    }

    public function test_une_discussion_privee_ne_se_quitte_pas(): void
    {
        $a = $this->membre(); $b = $this->membre();
        $id = $this->actingAs($a)->postJson('/conversations/private', ['user_id' => $b->id])->json('conversation_id');
        $this->actingAs($a)->postJson("/conversations/{$id}/leave")->assertStatus(422);
        $this->actingAs($a)->postJson("/conversations/{$id}/update", ['name' => 'x'])->assertStatus(422);
    }

    public function test_un_groupe_garde_au_moins_un_admin(): void
    {
        $adm = $this->membre(); $m = $this->membre();
        $conv = $this->groupe($adm, [$m]);
        $this->actingAs($adm)->postJson("/conversations/{$conv->id}/members/{$adm->id}/role", ['role' => 'member'])->assertStatus(422);
    }

    // ---- Lien d'invitation ----

    public function test_adhesion_par_lien_et_regeneration(): void
    {
        $adm = $this->membre(); $m = $this->membre(); $visiteur = $this->membre();
        $conv = $this->groupe($adm, [$m]);
        $lien = $this->actingAs($adm)->getJson("/conversations/{$conv->id}/info")->assertOk()->json('invite_url');
        $this->assertNotNull($lien);
        // Un simple membre ne reçoit pas le lien.
        $this->assertNull($this->actingAs($m)->getJson("/conversations/{$conv->id}/info")->json('invite_url'));

        $token = basename($lien);
        $this->actingAs($visiteur)->get("/messages/join/{$token}")->assertOk()->assertSee('Les copains')->assertSee('Rejoindre le groupe');
        $this->actingAs($visiteur)->postJson("/messages/join/{$token}")->assertOk();
        $this->assertTrue($conv->hasActiveMember($visiteur->id));

        $nouveau = $this->actingAs($adm)->postJson("/conversations/{$conv->id}/link/reset")->assertOk()->json('invite_url');
        $this->assertNotSame($lien, $nouveau);
        $autre = $this->membre();
        $this->actingAs($autre)->postJson("/messages/join/{$token}")->assertNotFound();
        $this->actingAs($autre)->postJson('/messages/join/'.basename($nouveau))->assertOk();
        $this->actingAs($autre)->postJson('/messages/join/trop-court')->assertNotFound();
    }

    // ---- Recherche, archives, sourdine ----

    public function test_recherche_dans_les_messages_respecte_les_acces_et_les_suppressions(): void
    {
        $a = $this->membre(); $b = $this->membre(); $c = $this->membre();
        $id = $this->actingAs($a)->postJson('/conversations/private', ['user_id' => $b->id])->json('conversation_id');
        $vu = Message::create(['conversation_id' => $id, 'sender_id' => $b->id, 'type' => 'text', 'content' => 'rendez-vous au marché demain', 'sent_at' => now()]);
        Message::create(['conversation_id' => $id, 'sender_id' => $b->id, 'type' => 'text', 'content' => 'marché supprimé pour tous', 'sent_at' => now(), 'is_deleted_for_all' => true]);
        $cache = Message::create(['conversation_id' => $id, 'sender_id' => $b->id, 'type' => 'text', 'content' => 'marché supprimé pour moi', 'sent_at' => now()]);
        $cache->deletions()->create(['user_id' => $a->id]);

        $res = $this->actingAs($a)->getJson('/messages/search?q=marché')->assertOk()->json();
        $this->assertCount(1, $res);
        $this->assertSame($vu->id, $res[0]['message_id']);
        $this->assertSame($b->full_name, $res[0]['name']);
        $this->assertCount(0, $this->actingAs($c)->getJson('/messages/search?q=marché')->json(), 'un tiers ne trouve rien');
        $this->actingAs($a)->getJson('/messages/search?q=m')->assertStatus(422);
        // Les caractères % et _ sont littéraux.
        $this->assertCount(0, $this->actingAs($a)->getJson('/messages/search?q=%25%25')->json());
    }

    public function test_archiver_et_desarchiver_et_la_liste_des_archives(): void
    {
        $a = $this->membre(); $b = $this->membre();
        $id = $this->actingAs($a)->postJson('/conversations/private', ['user_id' => $b->id])->json('conversation_id');
        $this->actingAs($a)->postJson("/conversations/{$id}/archive", ['archived' => true])->assertOk()->assertJsonPath('archived', true);
        $this->actingAs($a)->get('/messages')->assertOk()->assertSee('Archivées (1)', false);
        $this->actingAs($a)->get('/messages?archived=1')->assertOk()->assertSee($b->full_name);
        // Un nouveau message de l'autre sort la conversation des archives.
        $this->actingAs($b)->postJson('/messages', ['conversation_id' => $id, 'content' => 'coucou'])->assertCreated();
        $this->assertSame(0, (int) \DB::table('conversation_participants')->where('conversation_id', $id)->where('user_id', $a->id)->value('is_archived'));
        $this->actingAs($a)->postJson("/conversations/{$id}/archive", ['archived' => false])->assertOk()->assertJsonPath('archived', false);
        $this->actingAs($a)->postJson("/conversations/{$id}/mute")->assertOk()->assertJsonPath('muted', true);
        $this->actingAs($a)->postJson("/conversations/{$id}/mute")->assertOk()->assertJsonPath('muted', false);
    }

    // ---- Épingles ----

    public function test_epingles_prive_pour_tous_groupe_pour_les_admins_et_limite(): void
    {
        $a = $this->membre(); $b = $this->membre();
        $id = $this->actingAs($a)->postJson('/conversations/private', ['user_id' => $b->id])->json('conversation_id');
        $m = Message::create(['conversation_id' => $id, 'sender_id' => $a->id, 'type' => 'text', 'content' => 'à épingler', 'sent_at' => now()]);
        $this->actingAs($b)->postJson("/message/{$m->id}/pin")->assertOk();
        $this->actingAs($a)->postJson("/message/{$m->id}/pin")->assertOk(); // idempotent, pas d'erreur de doublon
        $this->assertSame(1, \App\Models\PinnedMessage::count());
        $this->assertSame('à épingler', $this->actingAs($a)->getJson("/conversations/{$id}/info")->json('pinned.0.text'));
        $this->actingAs($a)->deleteJson("/message/{$m->id}/pin")->assertOk();
        $this->assertSame(0, \App\Models\PinnedMessage::count());

        $adm = $this->membre(); $membre = $this->membre();
        $conv = $this->groupe($adm, [$membre]);
        $mg = Message::create(['conversation_id' => $conv->id, 'sender_id' => $adm->id, 'type' => 'text', 'content' => 'annonce', 'sent_at' => now()]);
        $this->actingAs($membre)->postJson("/message/{$mg->id}/pin")->assertForbidden();
        $this->actingAs($adm)->postJson("/message/{$mg->id}/pin")->assertOk();
        $this->actingAs($membre)->deleteJson("/message/{$mg->id}/pin")->assertForbidden();
        $etranger = $this->membre();
        $this->actingAs($etranger)->postJson("/message/{$mg->id}/pin")->assertForbidden();

        foreach (range(1, 5) as $i) {
            $x = Message::create(['conversation_id' => $conv->id, 'sender_id' => $adm->id, 'type' => 'text', 'content' => "n°$i", 'sent_at' => now()]);
            $this->actingAs($adm)->postJson("/message/{$x->id}/pin")->assertStatus($i <= 4 ? 200 : 422);
        }
    }

    // ---- Pages ----

    public function test_les_pages_messages_s_affichent(): void
    {
        $adm = $this->membre(); $m = $this->membre();
        $conv = $this->groupe($adm, [$m]);
        $this->actingAs($adm)->get('/messages')->assertOk()->assertSee('Nouvelle conversation')->assertSee('Les copains');
        $this->actingAs($adm)->get("/messages/{$conv->id}")->assertOk()->assertSee('Quitter le groupe')->assertSee('Informations');
        $info = $this->actingAs($m)->getJson("/conversations/{$conv->id}/info")->assertOk()->json();
        $this->assertSame('member', $info['my_role']);
        $this->assertCount(2, $info['members']);
    }

    public function test_un_message_transfere_ignore_les_conversations_bloquees_et_les_messages_supprimes(): void
    {
        $a = $this->membre(); $b = $this->membre(); $c = $this->membre();
        $ab = $this->actingAs($a)->postJson('/conversations/private', ['user_id' => $b->id])->json('conversation_id');
        $ac = $this->actingAs($a)->postJson('/conversations/private', ['user_id' => $c->id])->json('conversation_id');
        $m = Message::create(['conversation_id' => $ab, 'sender_id' => $b->id, 'type' => 'text', 'content' => 'à partager', 'sent_at' => now()]);
        UserBlock::create(['blocker_id' => $c->id, 'blocked_id' => $a->id]);
        Cache::flush();
        $this->actingAs($a)->postJson("/message/{$m->id}/forward", ['conversation_ids' => [$ac]])->assertOk();
        $this->assertSame(0, Message::where('conversation_id', $ac)->count());
        $m->update(['is_deleted_for_all' => true]);
        $this->actingAs($a)->postJson("/message/{$m->id}/forward", ['conversation_ids' => [$ab]])->assertNotFound();
    }
}
