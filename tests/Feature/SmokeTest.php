<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Vérifie que chaque page principale répond.
 * Ces pages renvoyaient une erreur 500 avant les corrections : ce test
 * empêche la régression.
 */
class SmokeTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        $this->admin = User::factory()->create(['username' => 'admin.test']);
        $this->admin->assignRole('super-admin');
    }

    public static function pagesPubliques(): array
    {
        return [
            'connexion'   => ['/login'],
            'inscription' => ['/register'],
            'conditions'  => ['/terms'],
            'vie privée'  => ['/privacy'],
        ];
    }

    #[DataProvider('pagesPubliques')]
    public function test_les_pages_publiques_repondent(string $url): void
    {
        $this->get($url)->assertOk();
    }

    public static function pagesConnectees(): array
    {
        return [
            'fil'              => ['/'],
            'amis'             => ['/friends'],
            'messages'         => ['/messages'],
            'notifications'    => ['/notifications'],
            'recherche'        => ['/search?q=a'],
            'pages'            => ['/pages'],
            'groupes'          => ['/groups'],
            'événements'       => ['/events'],
            'lives'            => ['/live'],
            'lives (créer)'    => ['/live/create'],
            'lives (stats)'    => ['/live/stats'],
            'stories'          => ['/stories'],
            'reels'            => ['/reels'],
            'reels (créer)'    => ['/reels/create'],
            'watch'            => ['/watch'],
            'marketplace'      => ['/marketplace'],
            'marketplace (vendre)' => ['/marketplace/create'],
            'marketplace (mes annonces)' => ['/marketplace/selling'],
            'emplois'          => ['/jobs'],
            'candidatures'     => ['/jobs/applications'],
            'recruteur'        => ['/jobs/recruiter'],
            'publicités'       => ['/ads'],
            'créateur'         => ['/creator'],
            'portefeuille'     => ['/wallet'],
            'jeux'             => ['/games'],
            'anniversaires'    => ['/birthdays'],
            'paramètres'       => ['/settings'],
            'enregistrés'      => ['/saved'],
            'recours'          => ['/appeals'],
            'moyens de paiement' => ['/payment-methods'],
            'profil'           => ['/admin.test'],
            'profil (à propos)' => ['/admin.test/about'],
            'profil (amis)'    => ['/admin.test/friends'],
            'profil (photos)'  => ['/admin.test/photos'],
            'profil (vidéos)'  => ['/admin.test/videos'],
            'profil (audios)'  => ['/admin.test/audios'],
            'profil (modifier)' => ['/profile/edit'],
        ];
    }

    #[DataProvider('pagesConnectees')]
    public function test_les_pages_connectees_repondent(string $url): void
    {
        $this->actingAs($this->admin)->get($url)->assertOk();
    }

    public static function pagesAdmin(): array
    {
        return [
            'tableau de bord' => ['/admin'],
            'utilisateurs'    => ['/admin/users'],
            'modération'      => ['/admin/moderation'],
            'publicités'      => ['/admin/ads'],
            'groupes'         => ['/admin/groups'],
            'pages'           => ['/admin/pages'],
            'finances'        => ['/admin/finance'],
            'paramètres'      => ['/admin/settings'],
        ];
    }

    #[DataProvider('pagesAdmin')]
    public function test_les_pages_admin_repondent(string $url): void
    {
        $this->actingAs($this->admin)->get($url)->assertOk();
    }

    public function test_un_visiteur_est_renvoye_vers_la_connexion_pour_les_pages_privees(): void
    {
        $this->get('/messages')->assertRedirect('/login');
        $this->get('/wallet')->assertRedirect('/login');
        $this->get('/')->assertOk();   // l'accueil, lui, est ouvert : parcours en lecture seule
    }

    public function test_un_simple_membre_na_pas_acces_a_ladministration(): void
    {
        $membre = User::factory()->create();
        $membre->assignRole('user');

        $this->actingAs($membre)->get('/admin')->assertForbidden();
    }
}
