<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AdminResetPasswordTest extends TestCase
{
    use RefreshDatabase;

    public function test_reinitialise_le_mot_de_passe_admin(): void
    {
        $this->seed(RolesSeeder::class);
        $u = User::factory()->create(['email' => 'admin@attasabook.com', 'password' => Hash::make('ancien-mot-de-passe')]);
        config(['app.admin_password' => 'NouveauMotDePasse-2026']);
        $this->artisan('admin:reset-password')->assertSuccessful();
        $this->assertTrue(Hash::check('NouveauMotDePasse-2026', $u->fresh()->password));
        $this->post('/login', ['login' => 'admin@attasabook.com', 'password' => 'NouveauMotDePasse-2026'])->assertRedirect();
        $this->assertAuthenticated();
    }

    public function test_refuse_un_mot_de_passe_trop_court(): void
    {
        config(['app.admin_password' => 'court']);
        $this->artisan('admin:reset-password')->assertFailed();
    }
}
