<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\SocialAccount;
use App\Models\TrustedDevice;
use App\Models\User;
use App\Models\UserBlock;
use App\Models\Wallet;
use App\Services\TwoFactorService;
use Database\Seeders\RolesSeeder;
use Database\Seeders\SettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialUser;
use Tests\TestCase;

/** Authentification & compte : 2FA, appareils de confiance, connexion sociale, réglages du site appliqués. */
class CompteEtAuthTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'JBSWY3DPEHPK3PXP';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        $this->seed(SettingsSeeder::class);
        Cache::flush();
        $this->withoutMiddleware(ThrottleRequests::class);
    }

    private function membre(array $over = []): User
    {
        $u = User::factory()->create($over);
        $u->assignRole('user');
        Wallet::forUser($u);
        return $u;
    }

    private function avec2fa(array $over = []): User
    {
        return tap($this->membre($over), fn (User $u) => $u->forceFill([
            'two_factor_secret' => encrypt(self::SECRET), 'two_factor_confirmed_at' => now(),
            'two_factor_recovery_codes' => ['AAAA-BBBB', 'CCCC-DDDD'],
        ])->save());
    }

    private function totp(int $offset = 0): string
    {
        $svc = app(TwoFactorService::class);
        $m = new \ReflectionMethod($svc, 'computeTotp');
        $m->setAccessible(true);
        return $m->invoke($svc, self::SECRET, (int) floor(time() / 30) + $offset);
    }

    private function enAttente2fa(User $u, int $minutesAgo = 0): array
    {
        return ['2fa_user_id' => $u->id, '2fa_remember' => false, '2fa_started_at' => now()->subMinutes($minutesAgo)->timestamp];
    }

    // ───── 2FA ─────

    public function test_connexion_avec_2fa_n_ouvre_aucune_session_avant_le_code(): void
    {
        $u = $this->avec2fa();
        $this->post('/login', ['login' => $u->email, 'password' => 'password'])->assertRedirect(route('auth.2fa'))->assertSessionHas('2fa_user_id', $u->id);
        $this->assertGuest();
    }

    public function test_code_valide_ouvre_la_session_et_un_code_ne_sert_qu_une_fois(): void
    {
        $u = $this->avec2fa();
        $code = $this->totp();
        $this->withSession($this->enAttente2fa($u))->post('/two-factor', ['code' => $code])->assertRedirect(route('feed.index'));
        $this->assertAuthenticatedAs($u);

        auth()->logout();
        // Rejeu du même code (même pas de 30 s) : refusé
        $this->withSession($this->enAttente2fa($u))->post('/two-factor', ['code' => $code])->assertSessionHasErrors('code');
        $this->assertGuest();
    }

    public function test_code_invalide_refuse(): void
    {
        $u = $this->avec2fa();
        $this->withSession($this->enAttente2fa($u))->post('/two-factor', ['code' => '000000'])->assertSessionHasErrors('code');
        $this->assertGuest();
    }

    public function test_la_verification_2fa_expire_apres_dix_minutes(): void
    {
        $u = $this->avec2fa();
        $this->withSession($this->enAttente2fa($u, 11))->post('/two-factor', ['code' => $this->totp()])->assertRedirect(route('auth.login'));
        $this->assertGuest();
        $this->withSession($this->enAttente2fa($u, 11))->get('/two-factor')->assertForbidden();
    }

    public function test_code_de_secours_sert_une_fois_sans_tenir_compte_de_la_casse(): void
    {
        $u = $this->avec2fa();
        $this->withSession($this->enAttente2fa($u))->post('/two-factor', ['code' => 'aaaa-bbbb'])->assertRedirect(route('feed.index'));
        $this->assertAuthenticatedAs($u);
        $this->assertSame(['CCCC-DDDD'], $u->fresh()->two_factor_recovery_codes);

        auth()->logout();
        $this->withSession($this->enAttente2fa($u))->post('/two-factor', ['code' => 'AAAA-BBBB'])->assertSessionHasErrors('code');
    }

    // ───── Appareils de confiance ─────

    public function test_appareil_de_confiance_dispense_de_2fa_et_seule_l_empreinte_est_stockee(): void
    {
        $u = $this->avec2fa();
        $r = $this->withSession($this->enAttente2fa($u))->post('/two-factor', ['code' => $this->totp(), 'trust_device' => 1]);
        $plain = $r->getCookie(TrustedDevice::COOKIE)->getValue();
        $this->assertSame(64, strlen($plain));

        $device = $u->trustedDevices()->first();
        $this->assertSame(hash('sha256', $plain), $device->device_token);
        $this->assertNotSame($plain, $device->device_token);
        $this->assertTrue($device->expires_at->isFuture());

        auth()->logout();
        // Reconnexion depuis cet appareil : pas de 2FA
        $this->withCookie(TrustedDevice::COOKIE, $plain)->post('/login', ['login' => $u->email, 'password' => 'password'])->assertRedirect(route('feed.index'));
        $this->assertAuthenticatedAs($u);
    }

    public function test_appareil_expire_ou_retire_redemande_la_2fa(): void
    {
        $u = $this->avec2fa();
        $plain = TrustedDevice::issue($u, 'Mozilla/5.0 (Linux) Chrome', '127.0.0.1');

        $u->trustedDevices()->update(['expires_at' => now()->subMinute()]);
        $this->withCookie(TrustedDevice::COOKIE, $plain)->post('/login', ['login' => $u->email, 'password' => 'password'])->assertRedirect(route('auth.2fa'));
        $this->assertSame(0, $u->trustedDevices()->count());   // l'appareil expiré est purgé

        $plain = TrustedDevice::issue($u, 'Mozilla/5.0 (Linux) Chrome', '127.0.0.1');
        $u->trustedDevices()->delete();
        $this->withCookie(TrustedDevice::COOKIE, $plain)->post('/login', ['login' => $u->email, 'password' => 'password'])->assertRedirect(route('auth.2fa'));
    }

    public function test_un_appareil_de_confiance_d_un_autre_membre_ne_dispense_pas(): void
    {
        $a = $this->avec2fa();
        $b = $this->avec2fa();
        $plain = TrustedDevice::issue($a, 'Chrome', '127.0.0.1');
        $this->withCookie(TrustedDevice::COOKIE, $plain)->post('/login', ['login' => $b->email, 'password' => 'password'])->assertRedirect(route('auth.2fa'));
    }

    public function test_dix_appareils_maximum_les_plus_anciens_sont_retires(): void
    {
        $u = $this->avec2fa();
        for ($i = 0; $i < 12; $i++) TrustedDevice::issue($u, "UA $i", '127.0.0.1');
        $this->assertSame(10, $u->trustedDevices()->count());
    }

    public function test_reglages_liste_et_retire_les_appareils_de_confiance(): void
    {
        $u = $this->avec2fa();
        TrustedDevice::issue($u, 'Mozilla/5.0 (Windows NT 10.0) Firefox/120', '10.0.0.1');
        TrustedDevice::issue($u, 'Mozilla/5.0 (Android) Chrome/120', '10.0.0.2');
        $this->actingAs($u)->get('/settings')->assertOk()->assertSee('Firefox · Windows', false)->assertSee('Chrome · Android', false);

        $id = $u->trustedDevices()->first()->id;
        $autre = $this->avec2fa();
        $oAutre = TrustedDevice::issue($autre, 'X', '1.1.1.1');
        $this->actingAs($u)->deleteJson('/settings/trusted-devices/'.$autre->trustedDevices()->first()->id)->assertNotFound();   // pas celui d'un autre
        $this->actingAs($u)->deleteJson("/settings/trusted-devices/{$id}")->assertOk();
        $this->assertSame(1, $u->trustedDevices()->count());
        $this->actingAs($u)->deleteJson('/settings/trusted-devices')->assertOk();
        $this->assertSame(0, $u->trustedDevices()->count());
        $this->assertSame(1, $autre->trustedDevices()->count());
    }

    public function test_changer_le_mot_de_passe_coupe_les_autres_acces(): void
    {
        $u = $this->avec2fa();
        TrustedDevice::issue($u, 'Chrome', '127.0.0.1');
        $u->createToken('mobile');
        DB::table('sessions')->insert(['id' => 'autre-appareil', 'user_id' => $u->id, 'ip_address' => '1.2.3.4', 'user_agent' => 'Chrome', 'payload' => '', 'last_activity' => time()]);

        $this->actingAs($u)->putJson('/settings/password', ['current_password' => 'password', 'password' => 'nouveau-secret-1', 'password_confirmation' => 'nouveau-secret-1'])->assertOk();

        $this->assertSame(0, $u->trustedDevices()->count());
        $this->assertSame(0, $u->tokens()->count());
        $this->assertDatabaseMissing('sessions', ['id' => 'autre-appareil']);
        $this->assertTrue(Hash::check('nouveau-secret-1', $u->fresh()->password));
    }

    public function test_reinitialisation_du_mot_de_passe_revoque_tout(): void
    {
        $u = $this->avec2fa();
        TrustedDevice::issue($u, 'Chrome', '127.0.0.1');
        DB::table('sessions')->insert(['id' => 'vole', 'user_id' => $u->id, 'ip_address' => '1.2.3.4', 'user_agent' => 'Chrome', 'payload' => '', 'last_activity' => time()]);
        $token = app('auth.password.broker')->createToken($u);

        $this->post('/reset-password', ['token' => $token, 'email' => $u->email, 'password' => 'tout-neuf-123', 'password_confirmation' => 'tout-neuf-123'])->assertRedirect(route('auth.login'));

        $this->assertSame(0, $u->trustedDevices()->count());
        $this->assertDatabaseMissing('sessions', ['id' => 'vole']);
        $this->assertTrue(Hash::check('tout-neuf-123', $u->fresh()->password));
    }

    public function test_mot_de_passe_oublie_ne_revele_pas_si_l_adresse_existe(): void
    {
        $u = $this->membre();
        $a = $this->post('/forgot-password', ['email' => $u->email]);
        $b = $this->post('/forgot-password', ['email' => 'inconnu@example.com']);
        $a->assertSessionHasNoErrors();
        $b->assertSessionHasNoErrors();
        $this->assertSame(session('status'), $a->getSession()->get('status'));
        $this->assertSame($a->getSession()->get('status'), $b->getSession()->get('status'));
    }

    public function test_2fa_qr_code_est_une_vraie_image_svg(): void
    {
        $u = $this->membre();
        $r = $this->actingAs($u)->postJson('/settings/2fa/enable', ['password' => 'password'])->assertOk();
        $this->assertStringStartsWith('data:image/svg+xml;base64,', $r->json('qr_url'));
        $this->assertStringContainsString('<svg', base64_decode(substr($r->json('qr_url'), strlen('data:image/svg+xml;base64,'))));
        $this->assertStringStartsWith('otpauth://totp/', $r->json('otpauth'));
    }

    public function test_activation_2fa_confirmation_par_code_et_codes_de_secours(): void
    {
        $u = $this->membre();
        $secret = $this->actingAs($u)->postJson('/settings/2fa/enable', ['password' => 'password'])->json('secret');
        $svc = app(TwoFactorService::class);
        $m = new \ReflectionMethod($svc, 'computeTotp'); $m->setAccessible(true);
        $code = $m->invoke($svc, $secret, (int) floor(time() / 30));

        $this->actingAs($u)->postJson('/settings/2fa/confirm', ['code' => '123456'])->assertStatus(422);
        $r = $this->actingAs($u)->postJson('/settings/2fa/confirm', ['code' => $code])->assertOk();
        $this->assertCount(8, $r->json('recovery_codes'));
        $this->assertTrue($u->fresh()->two_factor_enabled);
        // Désactiver : mot de passe exigé, appareils retirés
        TrustedDevice::issue($u, 'Chrome', '127.0.0.1');
        $this->actingAs($u)->deleteJson('/settings/2fa', ['password' => 'faux'])->assertStatus(422);
        $this->actingAs($u)->deleteJson('/settings/2fa', ['password' => 'password'])->assertOk();
        $this->assertFalse($u->fresh()->two_factor_enabled);
        $this->assertSame(0, $u->trustedDevices()->count());
    }

    // ───── Connexion : suspension, session ─────

    public function test_suspension_echue_est_levee_a_la_connexion(): void
    {
        $u = $this->membre(['is_banned' => true, 'banned_until' => now()->subDay(), 'ban_reason' => 'x']);
        $this->post('/login', ['login' => $u->email, 'password' => 'password'])->assertRedirect(route('feed.index'));
        $this->assertFalse($u->fresh()->is_banned);
    }

    public function test_compte_suspendu_ne_se_connecte_pas(): void
    {
        $u = $this->membre(['is_banned' => true, 'banned_until' => now()->addDay(), 'ban_reason' => 'Spam']);
        $this->post('/login', ['login' => $u->email, 'password' => 'password'])->assertRedirect(route('auth.login'))->assertSessionHasErrors('login');
        $this->assertGuest();
    }

    public function test_compte_desactive_est_reactive_par_la_connexion(): void
    {
        $u = $this->membre(['is_active' => false]);
        $this->post('/login', ['login' => $u->email, 'password' => 'password'])->assertRedirect(route('feed.index'));
        $this->assertTrue($u->fresh()->is_active);
    }

    public function test_mauvais_mot_de_passe_ne_connecte_pas(): void
    {
        $u = $this->membre();
        $this->post('/login', ['login' => $u->email, 'password' => 'mauvais-mdp'])->assertSessionHasErrors('login');
        $this->assertGuest();
    }

    // ───── Connexion sociale ─────

    private function social(string $id, ?string $email, array $raw = [], string $provider = 'google'): void
    {
        config(["services.$provider.client_id" => 'cid', "services.$provider.client_secret" => 'sec']);
        $su = (new SocialUser())->map(['id' => $id, 'name' => 'Awa Koné', 'email' => $email, 'avatar' => 'https://exemple.test/a.jpg']);
        $su->user = $raw ?: ['email_verified' => true];
        $driver = \Mockery::mock();
        $driver->shouldReceive('stateless')->andReturnSelf();
        $driver->shouldReceive('cookieNonce')->andReturnSelf();
        $driver->shouldReceive('user')->andReturn($su);
        Socialite::shouldReceive('driver')->with($provider)->andReturn($driver);
    }

    public function test_premiere_connexion_google_cree_un_compte_verifie_sans_stocker_de_jeton(): void
    {
        $this->social('g-1', 'awa@example.com');
        $this->get('/auth/google/callback')->assertRedirect(route('feed.index'));
        $u = User::where('email', 'awa@example.com')->firstOrFail();
        $this->assertAuthenticatedAs($u);
        $this->assertNotNull($u->email_verified_at);
        $this->assertNull($u->password);
        $this->assertTrue($u->hasRole('user'));
        $this->assertNotNull(Wallet::where('user_id', $u->id)->first());
        $acc = SocialAccount::where('user_id', $u->id)->firstOrFail();
        $this->assertSame('g-1', $acc->provider_id);
        $this->assertNull($acc->token);
    }

    public function test_compte_deja_relie_se_reconnecte_sans_doublon(): void
    {
        $u = $this->membre();
        SocialAccount::create(['user_id' => $u->id, 'provider' => 'google', 'provider_id' => 'g-2']);
        $this->social('g-2', 'autre-adresse@example.com');
        $this->get('/auth/google/callback')->assertRedirect(route('feed.index'));
        $this->assertAuthenticatedAs($u);
        $this->assertSame(1, User::count());
    }

    public function test_e_mail_deja_inscrit_et_confirme_est_relie_au_compte_existant(): void
    {
        $u = $this->membre(['email' => 'awa@example.com']);
        $this->social('g-3', 'awa@example.com');
        $this->get('/auth/google/callback')->assertRedirect(route('feed.index'));
        $this->assertAuthenticatedAs($u);
        $this->assertTrue(Hash::check('password', $u->fresh()->password));   // le mot de passe du vrai titulaire reste valable
        $this->assertSame(1, $u->socialAccounts()->count());
    }

    public function test_prise_de_controle_via_inscription_non_confirmee_est_neutralisee(): void
    {
        // Un tiers s'est inscrit avec l'e-mail de la victime (jamais confirmé) et connaît le mot de passe
        $squat = $this->membre(['email' => 'victime@example.com', 'email_verified_at' => null]);
        TrustedDevice::issue($squat, 'Chrome', '9.9.9.9');
        DB::table('sessions')->insert(['id' => 'attaquant', 'user_id' => $squat->id, 'ip_address' => '9.9.9.9', 'user_agent' => 'x', 'payload' => '', 'last_activity' => time()]);

        $this->social('g-4', 'victime@example.com');
        $this->get('/auth/google/callback')->assertRedirect(route('feed.index'));

        $squat->refresh();
        $this->assertNotNull($squat->email_verified_at);
        $this->assertNull($squat->password);                                    // l'ancien mot de passe ne marche plus
        $this->assertDatabaseMissing('sessions', ['id' => 'attaquant']);        // ni la session de l'attaquant
        $this->assertSame(0, $squat->trustedDevices()->count());
        $this->post('/logout');
        $this->post('/login', ['login' => 'victime@example.com', 'password' => 'password'])->assertSessionHasErrors('login');
    }

    public function test_e_mail_non_confirme_chez_le_fournisseur_ou_absent_est_refuse(): void
    {
        $this->social('g-5', 'x@example.com', ['email_verified' => false]);
        $this->get('/auth/google/callback')->assertRedirect(route('auth.login'))->assertSessionHasErrors('login');
        $this->assertGuest();
        $this->assertSame(0, User::count());

        $this->social('g-6', null);
        $this->get('/auth/google/callback')->assertRedirect(route('auth.login'))->assertSessionHasErrors('login');
        $this->assertSame(0, User::count());
    }

    public function test_connexion_sociale_respecte_la_suspension(): void
    {
        $banni = $this->membre(['is_banned' => true, 'banned_until' => null, 'ban_reason' => 'Fraude']);
        SocialAccount::create(['user_id' => $banni->id, 'provider' => 'google', 'provider_id' => 'g-7']);
        $this->social('g-7', $banni->email);
        $this->get('/auth/google/callback')->assertRedirect(route('auth.login'))->assertSessionHasErrors('login');
        $this->assertGuest();
    }

    public function test_connexion_sociale_respecte_la_2fa(): void
    {
        $u = $this->avec2fa();
        SocialAccount::create(['user_id' => $u->id, 'provider' => 'google', 'provider_id' => 'g-8']);
        $this->social('g-8', $u->email);
        $this->get('/auth/google/callback')->assertRedirect(route('auth.2fa'));
        $this->assertGuest();
    }

    public function test_inscription_fermee_bloque_la_creation_par_connexion_sociale(): void
    {
        Setting::set('allow_register', '0');
        $this->social('g-9', 'nouveau@example.com');
        $this->get('/auth/google/callback')->assertRedirect(route('auth.login'))->assertSessionHasErrors('login');
        $this->assertSame(0, User::count());
    }

    public function test_fournisseur_non_configure_redirige_sans_erreur_500(): void
    {
        config(['services.apple.client_id' => null]);
        $this->get('/auth/apple')->assertRedirect(route('auth.login'))->assertSessionHasErrors('login');
        $this->get('/auth/apple/callback')->assertRedirect(route('auth.login'));
        $this->get('/auth/facebook')->assertNotFound();
        $this->get('/login')->assertOk()->assertDontSee(route('auth.social', 'apple'), false);
    }

    public function test_apple_passe_par_le_mode_sans_session(): void
    {
        $this->social('a-1', 'apple@example.com', ['email_verified' => 'true'], 'apple');
        $this->post('/auth/apple/callback')->assertRedirect(route('feed.index'));   // retour Apple en POST inter-sites
        $this->assertSame(1, SocialAccount::where('provider', 'apple')->count());
    }

    public function test_rattacher_puis_dissocier_un_fournisseur_depuis_les_reglages(): void
    {
        $u = $this->membre();
        $this->social('g-10', 'perso@example.com');
        $this->actingAs($u)->withSession(['social_link' => ['user_id' => $u->id, 'provider' => 'google', 'at' => now()->timestamp]])
            ->get('/auth/google/callback')->assertRedirect(route('settings.index'));
        $this->assertSame(1, $u->socialAccounts()->count());

        // Un compte Google déjà pris par quelqu'un d'autre ne peut pas être rattaché
        $autre = $this->membre();
        $this->actingAs($autre)->withSession(['social_link' => ['user_id' => $autre->id, 'provider' => 'google', 'at' => now()->timestamp]])
            ->get('/auth/google/callback')->assertRedirect(route('settings.index'))->assertSessionHasErrors('social');
        $this->assertSame(0, $autre->socialAccounts()->count());

        $this->actingAs($u)->deleteJson('/settings/social/google')->assertOk();
        $this->assertSame(0, $u->socialAccounts()->count());
    }

    public function test_on_ne_peut_pas_dissocier_sa_seule_facon_de_se_connecter(): void
    {
        $u = $this->membre(['password' => null]);
        SocialAccount::create(['user_id' => $u->id, 'provider' => 'google', 'provider_id' => 'g-11']);
        $this->actingAs($u)->deleteJson('/settings/social/google')->assertStatus(422);
        $this->assertSame(1, $u->socialAccounts()->count());

        // Après avoir défini un mot de passe (sans mot de passe actuel), c'est possible
        $this->actingAs($u)->putJson('/settings/password', ['password' => 'premier-mdp-1', 'password_confirmation' => 'premier-mdp-1'])->assertOk();
        $this->actingAs($u)->deleteJson('/settings/social/google')->assertOk();
    }

    public function test_compte_social_sans_mot_de_passe_doit_en_definir_un_avant_les_actions_sensibles(): void
    {
        $u = $this->membre(['password' => null]);
        $r = $this->actingAs($u)->postJson('/settings/2fa/enable', ['password' => 'x'])->assertStatus(422);
        $this->assertStringContainsString('Définissez', $r->json('message'));
        $this->actingAs($u)->deleteJson('/settings/account', ['password' => 'x', 'confirm' => 'SUPPRIMER'])->assertStatus(422);
        $this->assertNotNull(User::find($u->id));
    }

    // ───── Réglages du site appliqués ─────

    public function test_maintenance_bloque_les_membres_mais_pas_l_equipe_ni_la_connexion(): void
    {
        Setting::set('maintenance_mode', '1');
        $membre = $this->membre();
        $admin = $this->membre();
        $admin->assignRole('admin');

        $this->actingAs($membre)->get('/')->assertStatus(503)->assertSee('Maintenance en cours');
        $this->actingAs($membre)->getJson('/marketplace')->assertStatus(503);
        auth()->logout();
        $this->get('/login')->assertOk();                                       // l'équipe doit pouvoir se connecter
        $this->actingAs($admin)->get('/')->assertOk();
        Setting::set('maintenance_mode', '0');
        $this->actingAs($membre)->get('/')->assertOk();
    }

    public function test_inscription_fermee_ferme_la_page_et_le_formulaire(): void
    {
        Setting::set('allow_register', '0');
        $this->get('/register')->assertStatus(403)->assertSee('Inscriptions fermées');
        $this->post('/register', ['first_name' => 'A', 'last_name' => 'B', 'phone' => '+22901974415', 'password' => 'abcdefgh1', 'password_confirmation' => 'abcdefgh1'])->assertStatus(403);
        $this->assertSame(0, User::where('email', 'a@b.test')->count());
        Setting::set('allow_register', '1');
        $this->get('/register')->assertOk();
    }

    public function test_inscription_par_telephone_ouvre_la_session_sans_rien_confirmer(): void
    {
        \Illuminate\Support\Facades\Notification::fake();
        $this->post('/register', ['first_name' => 'Awa', 'last_name' => 'Koné', 'phone' => '01 97 44 15 42', 'password' => 'abcdefgh1', 'password_confirmation' => 'abcdefgh1'])->assertRedirect(route('feed.index'));
        $u = User::where('phone', '+2290197441542')->firstOrFail();
        $this->assertNull($u->email);
        $this->assertAuthenticatedAs($u);
        $this->assertTrue($u->hasRole('user'));
        // Aucun blocage : le fil s'ouvre tout de suite
        $this->actingAs($u)->get('/')->assertOk();
        \Illuminate\Support\Facades\Notification::assertNotSentTo($u, \App\Notifications\VerifyEmailQueued::class);
    }

    public function test_e_mail_facultatif_a_l_inscription_et_verification_seulement_si_exigee(): void
    {
        \Illuminate\Support\Facades\Notification::fake();
        $this->post('/register', ['first_name' => 'Awa', 'last_name' => 'Koné', 'phone' => '+22507000111', 'email' => 'Awa2@Example.com', 'password' => 'abcdefgh1', 'password_confirmation' => 'abcdefgh1'])->assertRedirect(route('feed.index'));
        $u = User::where('email', 'awa2@example.com')->firstOrFail();
        \Illuminate\Support\Facades\Notification::assertNotSentTo($u, \App\Notifications\VerifyEmailQueued::class);

        // Exigée dans l'administration : le lien est envoyé
        \Illuminate\Support\Facades\Auth::logout();
        Setting::set('require_email_verification', '1');
        $this->post('/register', ['first_name' => 'Ben', 'last_name' => 'K', 'phone' => '+22507000222', 'email' => 'ben@example.com', 'password' => 'abcdefgh1', 'password_confirmation' => 'abcdefgh1'])->assertRedirect(route('feed.index'));
        \Illuminate\Support\Facades\Notification::assertSentTo(User::where('email', 'ben@example.com')->firstOrFail(), \App\Notifications\VerifyEmailQueued::class);
    }

    public function test_le_telephone_est_obligatoire_valide_et_unique_a_l_inscription(): void
    {
        $base = ['first_name' => 'Awa', 'last_name' => 'K', 'password' => 'abcdefgh1', 'password_confirmation' => 'abcdefgh1'];
        $this->post('/register', $base + ['email' => 'seul@example.com'])->assertSessionHasErrors('phone');
        $this->post('/register', $base + ['phone' => 'abc'])->assertSessionHasErrors('phone');
        $this->post('/register', $base + ['phone' => '123'])->assertSessionHasErrors('phone');
        $this->post('/register', $base + ['phone' => '+229 01 97 44 15 42'])->assertRedirect(route('feed.index'));
        \Illuminate\Support\Facades\Auth::logout();
        // Même numéro écrit autrement : refusé
        $this->post('/register', $base + ['phone' => '0197441542'])->assertSessionHasErrors('phone');
        $this->post('/register', $base + ['phone' => '00229 0197441542'])->assertSessionHasErrors('phone');
    }

    public function test_le_pays_choisi_donne_l_indicatif_et_la_connexion_retrouve_le_numero_sans_indicatif(): void
    {
        $base = ['first_name' => 'Awa', 'last_name' => 'K', 'password' => 'abcdefgh1', 'password_confirmation' => 'abcdefgh1'];
        $this->get('/register')->assertOk()->assertSee('name="country"', false)->assertDontSee('name="email"', false);
        $this->post('/register', $base + ['country' => 'CI', 'phone' => '07 07 12 34 56'])->assertRedirect(route('feed.index'));
        $u = User::where('phone', '+2250707123456')->firstOrFail();
        $this->assertSame('CI', $u->country);
        \Illuminate\Support\Facades\Auth::logout();
        // Le « 0 » national ne fait pas partie du numéro international dans certains pays
        $this->post('/register', $base + ['country' => 'FR', 'phone' => '06 12 34 56 78'])->assertRedirect(route('feed.index'));
        $this->assertSame('FR', User::where('phone', '+33612345678')->firstOrFail()->country);
        \Illuminate\Support\Facades\Auth::logout();
        $this->post('/register', $base + ['country' => 'ZZ', 'phone' => '0197441542'])->assertSessionHasErrors('country');

        // Même numéro local au Togo et au Niger : le mot de passe désigne le compte
        $tg = $this->membre(['email' => null, 'phone' => '+22890112233', 'password' => \Illuminate\Support\Facades\Hash::make('secret-togo')]);
        $ne = $this->membre(['email' => null, 'phone' => '+22790112233', 'password' => \Illuminate\Support\Facades\Hash::make('secret-niger')]);
        foreach ([[$tg, 'secret-togo'], [$ne, 'secret-niger']] as [$compte, $mot]) {
            \Illuminate\Support\Facades\Auth::logout();
            $this->post('/login', ['login' => '90 11 22 33', 'password' => $mot])->assertRedirect(route('feed.index'));
            $this->assertAuthenticatedAs($compte);
        }
        \Illuminate\Support\Facades\Auth::logout();
        $this->post('/login', ['login' => '90 11 22 33', 'password' => 'mauvais-mot'])->assertSessionHasErrors('login');
        $this->assertGuest();
    }

    public function test_connexion_par_numero_de_telephone_quel_que_soit_le_format_et_session_persistante(): void
    {
        $u = $this->membre(['email' => null, 'phone' => '+2290197441542', 'password' => \Illuminate\Support\Facades\Hash::make('secret-123')]);
        foreach (['+229 01 97 44 15 42', '0197441542', '01-97-44-15-42', '00229 0197441542', '2290197441542'] as $saisie) {
            \Illuminate\Support\Facades\Auth::logout();
            $rep = $this->post('/login', ['login' => $saisie, 'password' => 'secret-123']);
            $rep->assertRedirect(route('feed.index'));
            $this->assertAuthenticatedAs($u);
            // Cookie « se souvenir de moi » posé sans rien cocher : la connexion survit à la fin de la session
            $this->assertTrue(collect($rep->headers->getCookies())->contains(fn ($c) => str_starts_with($c->getName(), 'remember_web_') && $c->getExpiresTime() > now()->addYear()->timestamp), "cookie persistant absent pour $saisie");
        }
        \Illuminate\Support\Facades\Auth::logout();
        $this->post('/login', ['login' => '0197441542', 'password' => 'faux-mot-de-passe'])->assertSessionHasErrors('login');
        $this->assertGuest();
    }

    public function test_l_ancien_identifiant_e_mail_fonctionne_encore(): void
    {
        $u = $this->membre(['email' => 'vieux@example.com', 'password' => \Illuminate\Support\Facades\Hash::make('secret-123')]);
        $this->post('/login', ['login' => 'Vieux@Example.com', 'password' => 'secret-123'])->assertRedirect(route('feed.index'));
        $this->assertAuthenticatedAs($u);
    }

    public function test_mot_de_passe_oublie_par_telephone_envoie_a_l_e_mail_du_compte(): void
    {
        \Illuminate\Support\Facades\Notification::fake();
        $u = $this->membre(['email' => 'oubli2@example.com', 'phone' => '+2290197441599']);
        $this->post('/forgot-password', ['email' => '01 97 44 15 99'])->assertRedirect();
        \Illuminate\Support\Facades\Notification::assertSentTo($u, \App\Notifications\ResetPasswordQueued::class);
    }

    public function test_e_mail_non_confirme_est_renvoye_vers_la_page_de_verification(): void
    {
        Setting::set('require_email_verification', '1');
        $u = $this->membre(['email_verified_at' => null]);
        $this->actingAs($u)->get('/')->assertRedirect(route('verification.notice'));
        $this->actingAs($u)->getJson('/marketplace')->assertStatus(403)->assertJsonPath('verification_required', true);
        $this->actingAs($u)->get(route('verification.notice'))->assertOk();
        $this->actingAs($u)->post('/logout')->assertRedirect();

        // Désactivé dans l'administration : plus de blocage
        Setting::set('require_email_verification', '0');
        $this->actingAs($u)->get('/')->assertOk();
    }

    public function test_un_lien_de_verification_valide_debloque_le_compte(): void
    {
        Setting::set('require_email_verification', '1');
        $u = $this->membre(['email_verified_at' => null]);
        $url = \Illuminate\Support\Facades\URL::temporarySignedRoute('verification.verify', now()->addHour(), ['id' => $u->id, 'hash' => sha1($u->email)]);
        $this->actingAs($u)->get($url)->assertRedirect(route('feed.index'));
        $this->assertNotNull($u->fresh()->email_verified_at);
        $this->actingAs($u)->get('/')->assertOk();
    }

    public function test_compte_sans_e_mail_n_est_pas_bloque_par_la_verification(): void
    {
        Setting::set('require_email_verification', '1');
        $u = $this->membre(['email' => null, 'phone' => '+22507000000', 'email_verified_at' => null]);
        $this->actingAs($u)->get('/')->assertOk();
    }

    public function test_module_desactive_est_ferme_et_masque_dans_la_navigation(): void
    {
        $u = $this->membre();
        $this->actingAs($u)->get('/marketplace')->assertOk();
        $this->actingAs($u)->get('/')->assertSee(route('marketplace.index'), false);

        Setting::set('marketplace_enabled', '0');
        $this->actingAs($u)->get('/marketplace')->assertStatus(403)->assertSee('Fonctionnalité indisponible');
        $this->actingAs($u)->getJson('/marketplace')->assertStatus(403);
        $this->actingAs($u)->get('/')->assertDontSee(route('marketplace.index'), false);
        $this->actingAs($u)->get('/jobs')->assertOk();     // les autres modules restent ouverts

        foreach (['jobs' => 'jobs.index', 'reels' => 'reels.index', 'watch' => 'watch.index', 'wallet' => 'wallet.index', 'ads' => 'ads.dashboard', 'lives' => 'lives.index', 'stories' => 'stories.index'] as $flag => $name) {
            Setting::set($flag.'_enabled', '0');
            $this->actingAs($u)->get(route($name))->assertStatus(403);
        }
    }

    public function test_retour_de_paiement_et_webhooks_restent_ouverts_meme_si_le_portefeuille_est_coupe(): void
    {
        Setting::set('wallet_enabled', '0');
        $this->assertNotSame(403, $this->actingAs($this->membre())->get(route('wallet.topup.return'))->status());   // un paiement déjà fait doit pouvoir se solder
    }

    public function test_un_reglage_modifie_par_l_admin_s_applique_aussitot(): void
    {
        $admin = $this->membre();
        $admin->assignRole('admin');
        $u = $this->membre();
        $this->actingAs($u)->get('/marketplace')->assertOk();   // met la valeur en cache

        $this->actingAs($admin)->putJson('/admin/settings', ['settings' => ['marketplace_enabled' => '0']])->assertOk();
        $this->actingAs($u)->get('/marketplace')->assertStatus(403);
        $this->actingAs($admin)->putJson('/admin/settings', ['settings' => ['marketplace_enabled' => '1']])->assertOk();
        $this->actingAs($u)->get('/marketplace')->assertOk();
    }

    public function test_le_seeder_ne_ecrase_pas_les_choix_de_l_administrateur(): void
    {
        Setting::set('jobs_enabled', '0');
        $this->seed(SettingsSeeder::class);
        $this->assertFalse(Setting::enabled('jobs_enabled'));
        $this->assertSame('boolean', Setting::where('key', 'jobs_enabled')->first()->type);
    }

    public function test_les_valeurs_texte_des_interrupteurs_sont_lues_correctement(): void
    {
        foreach (['0' => false, 'false' => false, '1' => true, 'true' => true, 'on' => true] as $raw => $expected) {
            Setting::set('lives_enabled', $raw);
            $this->assertSame($expected, Setting::enabled('lives_enabled'), "valeur « $raw »");
        }
        $this->assertTrue(Setting::enabled('reglage_inexistant', true));
    }

    public function test_un_nouvel_inscrit_recoit_le_message_de_bienvenue_sans_remplir_la_messagerie_de_l_equipe(): void
    {
        $equipe = $this->membre(['first_name' => 'Équipe']);
        \Spatie\Permission\Models\Role::findOrCreate('super-admin', 'web');
        $equipe->assignRole('super-admin');
        $this->post('/register', ['first_name' => 'Awa', 'last_name' => 'K', 'password' => 'abcdefgh1', 'password_confirmation' => 'abcdefgh1', 'country' => 'BJ', 'phone' => '0197000001'])
            ->assertRedirect(route('feed.index'));
        $awa = User::where('first_name', 'Awa')->firstOrFail();

        $message = \App\Models\Message::where('sender_id', $equipe->id)->firstOrFail();
        $this->assertStringContainsString('Bonjour Awa', $message->content);
        $this->assertStringContainsString(route('installer'), $message->content);
        $this->assertTrue($message->conversation->participants()->where('users.id', $awa->id)->exists());
        // La discussion n'encombre pas la liste de l'équipe tant que le membre n'a pas répondu
        $this->actingAs($equipe)->getJson('/messages/liste')->assertOk()->assertJsonCount(0);
        $this->actingAs($awa)->getJson('/messages/liste')->assertOk()->assertJsonCount(1);

        // Coupé depuis l'administration : plus aucun message
        \App\Models\Setting::set('welcome_message_enabled', '0');
        \Illuminate\Support\Facades\Auth::logout();
        $this->post('/register', ['first_name' => 'Kofi', 'last_name' => 'K', 'password' => 'abcdefgh1', 'password_confirmation' => 'abcdefgh1', 'country' => 'BJ', 'phone' => '0197000002']);
        $this->assertSame(1, \App\Models\Message::where('sender_id', $equipe->id)->count());
    }
}
