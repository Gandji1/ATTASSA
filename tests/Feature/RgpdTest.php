<?php

namespace Tests\Feature;

use App\Models\Comment;
use App\Models\Conversation;
use App\Models\Friendship;
use App\Models\Group;
use App\Models\GroupMember;
use App\Models\Page;
use App\Models\PageAdmin;
use App\Models\Post;
use App\Models\PostMedia;
use App\Models\Reaction;
use App\Models\User;
use App\Models\Wallet;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Droit à l'effacement : suppression réelle des données personnelles, conservation comptable anonymisée. */
class RgpdTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
    }

    private function membre(array $attrs = []): User
    {
        $u = User::factory()->create(array_merge(['password' => Hash::make('mdp-secret-123')], $attrs));
        $u->assignRole('user');
        return $u;
    }

    private function supprimer(User $u)
    {
        return $this->actingAs($u)->deleteJson('/settings/account', ['password' => 'mdp-secret-123', 'confirm' => 'SUPPRIMER']);
    }

    public function test_la_suppression_efface_les_donnees_personnelles_et_les_fichiers(): void
    {
        Storage::fake('public');
        config(['filesystems.media' => 'public']);
        $moi = $this->membre(['email' => 'moi@example.com', 'phone' => '+22501020304', 'bio' => 'Ma bio', 'avatar' => 'avatars/moi.jpg']);
        $autre = $this->membre();
        Storage::disk('public')->put('avatars/moi.jpg', 'x');
        Storage::disk('public')->put('posts/images/a.jpg', 'x');
        Storage::disk('public')->put('posts/images/b.jpg', 'x');

        // Mes publications (avec média) et mes interactions sur une publication d'autrui.
        $mien = Post::factory()->create(['user_id' => $moi->id, 'postable_type' => User::class, 'postable_id' => $moi->id, 'privacy' => 'public']);
        PostMedia::create(['post_id' => $mien->id, 'type' => 'image', 'path' => 'posts/images/a.jpg']);
        $leur = Post::factory()->create(['user_id' => $autre->id, 'postable_type' => User::class, 'postable_id' => $autre->id, 'privacy' => 'public']);
        Comment::create(['post_id' => $leur->id, 'user_id' => $moi->id, 'content' => 'Beau post']);
        Comment::create(['post_id' => $leur->id, 'user_id' => $autre->id, 'content' => 'Merci']);
        Reaction::create(['user_id' => $moi->id, 'reactable_type' => Post::class, 'reactable_id' => $leur->id, 'type' => 'like']);
        $leur->update(['comments_count' => 2, 'reactions_count' => 1]);
        Friendship::create(['sender_id' => $moi->id, 'receiver_id' => $autre->id, 'status' => 'accepted', 'accepted_at' => now()]);

        // Un message envoyé dans une conversation qui continue d'exister.
        $conv = Conversation::create(['type' => 'private', 'created_by' => $moi->id]);
        $conv->participants()->attach([$moi->id, $autre->id]);
        $msg = $conv->messages()->create(['sender_id' => $moi->id, 'type' => 'text', 'content' => 'Secret', 'sent_at' => now()]);

        // Un portefeuille (solde nul) : la ligne et son historique restent, rattachés à un compte anonyme.
        $w = Wallet::forUser($moi);
        DB::table('wallet_transactions')->insert([
            'wallet_id' => $w->id, 'type' => 'credit', 'amount' => 1000, 'balance_after' => 1000,
            'description' => 'Recharge', 'reference' => 'ref-1', 'status' => 'completed', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $w->forceFill(['balance' => 0])->save();

        $this->supprimer($moi)->assertOk()->assertJsonPath('deleted', true);

        // Identité effacée
        $u = User::withTrashed()->find($moi->id);
        $this->assertNotNull($u->deleted_at);
        $this->assertNull($u->email);
        $this->assertNull($u->phone);
        $this->assertNull($u->bio);
        $this->assertNull($u->avatar);
        $this->assertNull($u->password);
        $this->assertSame('Compte', $u->first_name);
        $this->assertStringStartsWith('supprime_', $u->username);

        // Contenus effacés, fichiers compris
        $this->assertDatabaseMissing('posts', ['id' => $mien->id]);
        $this->assertDatabaseMissing('post_media', ['post_id' => $mien->id]);
        Storage::disk('public')->assertMissing('posts/images/a.jpg');
        Storage::disk('public')->assertMissing('avatars/moi.jpg');
        Storage::disk('public')->assertExists('posts/images/b.jpg');   // fichier d'autrui intact
        $this->assertDatabaseMissing('comments', ['user_id' => $moi->id]);
        $this->assertDatabaseMissing('reactions', ['user_id' => $moi->id]);
        $this->assertDatabaseMissing('friendships', ['sender_id' => $moi->id]);

        // Compteurs recalculés sur la publication d'autrui
        $this->assertSame(1, (int) $leur->fresh()->comments_count);
        $this->assertSame(0, (int) $leur->fresh()->reactions_count);

        // Message : contenu effacé pour tous, conversation conservée
        $this->assertTrue((bool) $msg->fresh()->is_deleted_for_all);
        $this->assertNull($msg->fresh()->content);

        // Comptabilité conservée
        $this->assertDatabaseHas('wallets', ['user_id' => $moi->id]);
        $this->assertDatabaseHas('wallet_transactions', ['wallet_id' => $w->id, 'reference' => 'ref-1']);

        // L'adresse e-mail est de nouveau disponible
        User::factory()->create(['email' => 'moi@example.com']);
        $this->assertSame(1, User::where('email', 'moi@example.com')->count());
    }

    public function test_pages_et_groupes_sont_transmis_ou_supprimes(): void
    {
        $moi = $this->membre();
        $relais = $this->membre();

        $page = Page::create(['user_id' => $moi->id, 'name' => 'Boutique', 'slug' => 'boutique-'.uniqid(), 'category' => 'shop', 'is_published' => true]);
        PageAdmin::create(['page_id' => $page->id, 'user_id' => $relais->id, 'role' => 'editor']);
        $pageSeule = Page::create(['user_id' => $moi->id, 'name' => 'Solo', 'slug' => 'solo-'.uniqid(), 'category' => 'shop', 'is_published' => true]);

        $groupe = Group::create(['user_id' => $moi->id, 'name' => 'Club', 'slug' => 'club-'.uniqid(), 'privacy' => 'public', 'is_active' => true]);
        GroupMember::create(['group_id' => $groupe->id, 'user_id' => $moi->id, 'role' => 'admin', 'status' => 'approved']);
        GroupMember::create(['group_id' => $groupe->id, 'user_id' => $relais->id, 'role' => 'member', 'status' => 'approved']);
        $groupeSeul = Group::create(['user_id' => $moi->id, 'name' => 'Seul', 'slug' => 'seul-'.uniqid(), 'privacy' => 'public', 'is_active' => true]);
        GroupMember::create(['group_id' => $groupeSeul->id, 'user_id' => $moi->id, 'role' => 'admin', 'status' => 'approved']);

        $this->supprimer($moi)->assertOk();

        $this->assertSame($relais->id, (int) $page->fresh()->user_id);
        $this->assertDatabaseHas('page_admins', ['page_id' => $page->id, 'user_id' => $relais->id, 'role' => 'admin']);
        $this->assertDatabaseMissing('pages', ['id' => $pageSeule->id]);

        $this->assertSame($relais->id, (int) $groupe->fresh()->user_id);
        $this->assertDatabaseHas('group_members', ['group_id' => $groupe->id, 'user_id' => $relais->id, 'role' => 'admin']);
        $this->assertSame(1, (int) $groupe->fresh()->members_count);
        $this->assertDatabaseMissing('groups', ['id' => $groupeSeul->id]);
    }

    public function test_un_solde_une_demande_de_retrait_ou_une_campagne_bloquent_la_suppression(): void
    {
        $u = $this->membre();
        $w = Wallet::forUser($u);
        $w->forceFill(['balance' => 500])->save();
        $this->supprimer($u)->assertStatus(422)->assertJsonStructure(['message', 'blockers']);
        $this->assertNotSoftDeleted($u);

        $w->forceFill(['balance' => 0])->save();
        DB::table('withdrawal_requests')->insert([
            'user_id' => $u->id, 'reference' => 'wd-1', 'amount' => 5000, 'fee' => 0, 'net_amount' => 5000, 'currency' => 'XOF',
            'destination' => '{}', 'status' => 'pending', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->supprimer($u)->assertStatus(422);
        $this->assertNotSoftDeleted($u);

        DB::table('withdrawal_requests')->where('user_id', $u->id)->update(['status' => 'paid']);
        $this->supprimer($u)->assertOk();
        $this->assertSoftDeleted($u);
    }

    public function test_mauvais_mot_de_passe_ou_confirmation_ne_supprime_rien(): void
    {
        $u = $this->membre();
        $this->actingAs($u)->deleteJson('/settings/account', ['password' => 'faux', 'confirm' => 'SUPPRIMER'])->assertStatus(422);
        $this->actingAs($u)->deleteJson('/settings/account', ['password' => 'mdp-secret-123', 'confirm' => 'oui'])->assertStatus(422);
        $this->assertNotSoftDeleted($u);
    }
}
