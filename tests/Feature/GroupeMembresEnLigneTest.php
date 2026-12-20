<?php

namespace Tests\Feature;

use App\Models\Group;
use App\Models\GroupMember;
use App\Models\User;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/** Groupes : nombre de membres connectés (actifs < 5 min, statut non masqué, membres approuvés uniquement). */
class GroupeMembresEnLigneTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        Cache::flush();
    }

    private function membre(array $x = []): User
    {
        $u = User::factory()->create($x);
        $u->assignRole('user');
        return $u;
    }

    private function groupe(User $owner, string $privacy = 'public'): Group
    {
        $g = Group::create(['user_id' => $owner->id, 'name' => 'Les Amis', 'slug' => 'amis-'.uniqid(), 'privacy' => $privacy]);
        GroupMember::create(['group_id' => $g->id, 'user_id' => $owner->id, 'role' => 'admin', 'status' => 'approved', 'approved_at' => now()]);
        return $g;
    }

    private function rejoindre(Group $g, User $u, string $status = 'approved'): void
    {
        GroupMember::create(['group_id' => $g->id, 'user_id' => $u->id, 'role' => 'member', 'status' => $status, 'approved_at' => now()]);
    }

    public function test_compte_les_membres_actifs_visibles_et_approuves(): void
    {
        $owner = $this->membre(['last_seen_at' => now()->subHour()]);
        $g = $this->groupe($owner);
        $enLigne = $this->membre(['last_seen_at' => now()->subMinute(), 'show_online_status' => true]);
        $ancien  = $this->membre(['last_seen_at' => now()->subMinutes(30), 'show_online_status' => true]);
        $cache   = $this->membre(['last_seen_at' => now(), 'show_online_status' => false]);
        $attente = $this->membre(['last_seen_at' => now(), 'show_online_status' => true]);
        $horsGroupe = $this->membre(['last_seen_at' => now(), 'show_online_status' => true]);
        foreach ([$enLigne, $ancien, $cache] as $u) $this->rejoindre($g, $u);
        $this->rejoindre($g, $attente, 'pending');

        $this->assertSame(1, $g->onlineMembersCount());
        $r = $this->actingAs($owner)->getJson(route('groups.online', $g))->assertOk()->json();
        $this->assertSame(1, $r['online']);
        $this->assertSame($enLigne->full_name, $r['faces'][0]['name']);
    }

    public function test_la_page_du_groupe_affiche_le_compteur(): void
    {
        $owner = $this->membre(['last_seen_at' => now(), 'show_online_status' => true]);
        $g = $this->groupe($owner);
        $m = $this->membre(['last_seen_at' => now(), 'show_online_status' => true]);
        $this->rejoindre($g, $m);
        $this->actingAs($m)->get(route('groups.show', $g))->assertOk()->assertSee('data-group-online', false)->assertSee('en ligne');
        $this->actingAs($m)->get(route('groups.members', $g))->assertOk()->assertSee('en ligne');
    }

    public function test_groupe_prive_non_membre_ne_voit_pas_le_compteur(): void
    {
        $owner = $this->membre();
        $g = $this->groupe($owner, 'private');
        $this->actingAs($this->membre())->getJson(route('groups.online', $g))->assertNotFound();
    }
}
