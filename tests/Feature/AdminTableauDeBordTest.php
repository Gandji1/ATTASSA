<?php

namespace Tests\Feature;

use App\Models\PlatformRevenue;
use App\Models\Post;
use App\Models\Report;
use App\Models\User;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Tableau de bord d'administration : statistiques par période, files à traiter, argent réservé aux admins. */
class AdminTableauDeBordTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
    }

    private function avec(string $role): User
    {
        $u = User::factory()->create(['last_seen_at' => now()]);
        $u->assignRole($role);
        return $u;
    }

    public function test_les_membres_simples_n_y_ont_pas_acces(): void
    {
        $this->actingAs($this->avec('user'))->get(route('admin.dashboard'))->assertForbidden();
    }

    public function test_admin_voit_chiffres_argent_et_publications_les_plus_vues(): void
    {
        $admin = $this->avec('super-admin'); $a = $this->avec('user'); $b = $this->avec('user');
        $p = Post::create(['user_id' => $a->id, 'content' => 'Contenu populaire', 'type' => 'text', 'privacy' => 'public', 'published_at' => now()]);
        $this->actingAs($b)->postJson('/posts/impressions', ['ids' => [$p->id]])->assertOk();
        PlatformRevenue::create(['source' => 'cadeau_live', 'gross' => 1000, 'payee_amount' => 800, 'commission' => 200]);
        Report::create(['reporter_id' => $b->id, 'reportable_type' => Post::class, 'reportable_id' => $p->id, 'reason' => 'spam', 'status' => 'pending']);

        $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk()
            ->assertSee('data-admin-money', false)->assertSee('Cadeaux de live')->assertSee('Contenu populaire')
            ->assertSee('data-admin-tasks', false);
        foreach ([7, 30, 90] as $d) $this->actingAs($admin)->get(route('admin.dashboard', ['days' => $d]))->assertOk()->assertSee("Activité sur $d jours");
        $this->actingAs($admin)->get(route('admin.dashboard', ['days' => 5]))->assertOk()->assertSee('Activité sur 30 jours');
    }

    public function test_le_moderateur_ne_voit_pas_l_argent(): void
    {
        $mod = $this->avec('moderator');
        PlatformRevenue::create(['source' => 'cadeau_live', 'gross' => 1000, 'payee_amount' => 800, 'commission' => 200]);
        $this->actingAs($mod)->get(route('admin.dashboard'))->assertOk()->assertDontSee('data-admin-money', false)->assertDontSee('Commissions Attasa');
    }
}
