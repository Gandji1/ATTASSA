<?php
namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\RegisterRequest;
use App\Models\SocialAccount;
use App\Models\Setting;
use App\Models\TrustedDevice;
use App\Models\User;
use App\Models\Wallet;
use App\Services\TwoFactorService;
use App\Support\Pays;
use App\Support\Phone;
use App\Support\SocialAuth;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Foundation\Auth\EmailVerificationRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Laravel\Socialite\Facades\Socialite;

class AuthController extends Controller
{
    /** Durée pendant laquelle un utilisateur peut saisir son code 2FA après avoir donné son mot de passe. */
    private const TWO_FACTOR_WINDOW_MINUTES = 10;
    private const LINK_COOKIE = 'social_link';

    public function __construct(private TwoFactorService $twoFactor) {}

    // ─── Pages ───────────────────────────────────────────────────────────────
    public function showLogin(Request $request)    { $this->rememberDestination($request); return view('auth.login'); }
    public function showRegister(Request $request) { $this->rememberDestination($request); return view('auth.register'); }

    /**
     * Un visiteur qui voulait agir sur une page (« ?next=/s/publication/5 ») y revient après connexion ou inscription.
     * Seul un chemin interne est accepté : jamais d'adresse extérieure (redirection ouverte).
     */
    private function rememberDestination(Request $request): void
    {
        $next = (string) $request->query('next', '');
        if ($next !== '' && preg_match('#^/(?![/\\\\])[^\r\n]*$#', $next) && strlen($next) <= 500) {
            $request->session()->put('url.intended', url($next));
        }
    }

    // ─── Inscription ─────────────────────────────────────────────────────────
    public function register(RegisterRequest $request)
    {
        $user = DB::transaction(function () use ($request) {
            $user = User::create([
                'first_name' => $request->first_name,
                'last_name'  => $request->last_name,
                'email'      => $request->email,
                'phone'      => $request->phone,
                'country'    => $request->country,
                'password'   => Hash::make($request->password),
                'gender'     => $request->gender,
                'birth_date' => $request->birth_date,
                'username'   => $this->generateUsername($request->first_name, $request->last_name),
                'interests'  => array_values(array_unique((array) $request->input('interests', []))) ?: null,
                'language'   => app()->getLocale(),
                'theme'      => 'orange',
            ]);
            Wallet::create(['user_id' => $user->id]);
            $user->assignRole('user');
            return $user;
        });

        // L'e-mail est facultatif : le lien de confirmation n'est envoyé que si l'administration l'exige (réglage « Vérification email »).
        if ($user->email && Setting::enabled('require_email_verification', false)) $user->sendEmailVerificationNotification();

        app(\App\Services\Dotation::class)->attribuer($user);
        app(\App\Services\Bienvenue::class)->envoyer($user);

        $request->session()->regenerate();
        Auth::login($user, true);

        return redirect()->intended(route('feed.index'))->with('success', __('app.welcome'));
    }

    // ─── Connexion ────────────────────────────────────────────────────────────
    public function login(LoginRequest $request)
    {
        // Identifiant : le numéro de téléphone (avec ou sans indicatif, espaces tolérés) ; l'e-mail et le pseudo restent acceptés.
        $login = trim((string) $request->login);
        $credentials = ['password' => $request->password];
        // On vérifie le mot de passe SANS ouvrir de session : tant que la 2FA n'est pas passée, personne n'est connecté.
        // Deux pays peuvent avoir le même numéro local : c'est le mot de passe qui désigne le compte.
        $user = $this->comptesPour($login)->first(fn (User $u) => Auth::guard()->getProvider()->validateCredentials($u, $credentials));

        if (! $user) {
            return back()->withErrors(['login' => __('auth.failed')])->onlyInput('login');
        }

        // La connexion reste ouverte sur l'appareil jusqu'à la déconnexion (cookie « se souvenir de moi » systématique).
        return $this->finishLogin($request, $user, true, true);
    }

    /**
     * Étapes communes à toute connexion réussie (mot de passe ou fournisseur social) :
     * suspension, réactivation, 2FA (sauf appareil de confiance), puis ouverture de la session.
     */
    private function finishLogin(Request $request, User $user, bool $remember, bool $viaPassword)
    {
        // Une suspension arrivée à échéance est levée au lieu de bloquer le compte pour toujours
        if ($user->is_banned && $user->banned_until && $user->banned_until->isPast()) {
            $user->forceFill(['is_banned' => false, 'ban_reason' => null, 'banned_until' => null])->save();
        }
        if ($user->is_banned) {
            $msg = $user->banned_until
                ? "Compte suspendu jusqu'au {$user->banned_until->format('d/m/Y H:i')}. Raison : {$user->ban_reason}"
                : "Compte suspendu définitivement. Raison : {$user->ban_reason}";
            return redirect()->route('auth.login')->withErrors(['login' => $msg])->with('banned_appeal', true);
        }

        if ($user->two_factor_enabled && ! TrustedDevice::recognises($user, $request->cookie(TrustedDevice::COOKIE))) {
            $request->session()->regenerate();
            session([
                '2fa_user_id'    => $user->id,
                '2fa_remember'   => $remember,
                '2fa_started_at' => now()->timestamp,
            ]);
            return redirect()->route('auth.2fa');
        }

        return $this->openSession($request, $user, $remember);
    }

    private function openSession(Request $request, User $user, bool $remember)
    {
        // Compte désactivé par son titulaire : se reconnecter (identité prouvée) le réactive
        if (! $user->is_active) $user->forceFill(['is_active' => true])->save();

        $request->session()->regenerate();   // nouvel identifiant de session : pas de fixation de session
        Auth::login($user, $remember);
        $user->touchLastSeen();
        return redirect()->intended(route('feed.index'));
    }

    // ─── 2FA ─────────────────────────────────────────────────────────────────
    public function show2fa()
    {
        abort_unless($this->pendingTwoFactorUser(), 403);
        return view('auth.two-factor');
    }

    public function verify2fa(Request $request)
    {
        $request->validate(['code' => 'required|string|max:20']);
        $user = $this->pendingTwoFactorUser();
        if (! $user) {
            $request->session()->forget(['2fa_user_id', '2fa_remember', '2fa_started_at']);
            return redirect()->route('auth.login')->withErrors(['login' => 'La vérification a expiré. Reconnectez-vous.']);
        }

        if (! $this->twoFactor->verify($user, $request->code)) {
            return back()->withErrors(['code' => 'Code invalide ou expiré.']);
        }

        $remember = (bool) session('2fa_remember', false);
        $request->session()->forget(['2fa_user_id', '2fa_remember', '2fa_started_at']);

        if ($request->boolean('trust_device')) {
            $plain = TrustedDevice::issue($user, (string) $request->userAgent(), $request->ip());
            Cookie::queue(Cookie::make(TrustedDevice::COOKIE, $plain, 60 * 24 * TrustedDevice::DAYS, '/', null, $request->isSecure(), true, false, 'lax'));
        }

        return $this->openSession($request, $user, $remember);
    }

    /** L'utilisateur qui a donné son mot de passe et doit encore passer la 2FA (null si absent ou expiré). */
    private function pendingTwoFactorUser(): ?User
    {
        $id = session('2fa_user_id');
        $at = (int) session('2fa_started_at', 0);
        if (! $id || $at < now()->subMinutes(self::TWO_FACTOR_WINDOW_MINUTES)->timestamp) return null;
        $user = User::find($id);
        return $user && $user->two_factor_enabled ? $user : null;
    }

    // ─── Mot de passe oublié ──────────────────────────────────────────────────
    public function sendResetLink(Request $request)
    {
        $request->validate(['email' => 'required|string|max:255']);
        // On peut saisir son numéro de téléphone ou son e-mail ; le lien part toujours à l'adresse e-mail enregistrée sur le compte
        $comptes = $this->comptesPour(trim((string) $request->input('email')));
        $user = $comptes->first(fn (User $u) => (bool) $u->email) ?? $comptes->first();
        if ($user && $user->email) {
            Password::sendResetLink(['email' => $user->email]);
        }
        // Même réponse que le compte existe ou non : on ne révèle pas quels comptes sont inscrits
        return back()->with('status', 'Si un compte correspond et possède une adresse e-mail, un lien de réinitialisation vient d\'être envoyé.');
    }

    public function resetPassword(Request $request)
    {
        $request->validate([
            'token'                 => 'required',
            'email'                 => 'required|email',
            'password'              => 'required|min:8|confirmed',
            'password_confirmation' => 'required',
        ]);

        $status = Password::reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            function ($user, $password) {
                $user->forceFill(['password' => Hash::make($password)])->setRememberToken(Str::random(60));
                $user->save();
                // Si le mot de passe a fuité, plus aucune session, jeton d'API ni appareil de confiance ne doit survivre
                $this->revokeAccess($user);
                event(new PasswordReset($user));
            }
        );

        return $status === Password::PASSWORD_RESET
            ? redirect()->route('auth.login')->with('status', __($status))
            : back()->withErrors(['email' => __($status)]);
    }

    /** Ferme toutes les sessions, révoque les jetons d'API et les appareils de confiance (sauf la session $keepSession). */
    public static function revokeAccess(User $user, ?string $keepSession = null): void
    {
        $user->tokens()->delete();
        $user->trustedDevices()->delete();
        DB::table('sessions')->where('user_id', $user->id)
            ->when($keepSession, fn ($q) => $q->where('id', '!=', $keepSession))->delete();
    }

    // ─── Vérification email ───────────────────────────────────────────────────
    public function verifyEmail(EmailVerificationRequest $request)
    {
        $request->fulfill();
        return redirect()->route('feed.index')->with('success', 'Email vérifié avec succès !');
    }

    public function resendVerification(Request $request)
    {
        if ($request->user()->hasVerifiedEmail()) return redirect()->route('feed.index');
        $request->user()->sendEmailVerificationNotification();
        return back()->with('status', 'Un nouveau lien de vérification a été envoyé.');
    }

    // ─── OAuth (Google, Apple) ────────────────────────────────────────────────
    public function redirectToProvider(Request $request, string $provider)
    {
        abort_unless(in_array($provider, SocialAuth::PROVIDERS, true), 404);
        if (! SocialAuth::configured($provider)) {
            return redirect()->route($request->user() ? 'settings.index' : 'auth.login')
                ->withErrors(['login' => SocialAuth::label($provider).' n\'est pas configuré sur ce site.']);
        }
        // Depuis les paramètres, le même parcours rattache le fournisseur au compte connecté
        $linking = $request->boolean('link') && $request->user();
        if ($request->boolean('link') && ! $request->user()) return redirect()->route('auth.login');
        if (! $linking && $request->user()) return redirect()->route('feed.index');

        $response = $this->driver($provider)->redirect();
        if ($linking) {
            session(['social_link' => ['user_id' => $request->user()->id, 'provider' => $provider, 'at' => now()->timestamp]]);
            // Apple revient par un POST inter-sites : le cookie de session « lax » n'est alors pas renvoyé, d'où ce cookie chiffré
            $response->withCookie(Cookie::make(self::LINK_COOKIE, Crypt::encryptString(json_encode(['u' => $request->user()->id, 'p' => $provider, 't' => now()->timestamp])), 10, '/', null, $request->isSecure(), true, false, $request->isSecure() ? 'none' : 'lax'));
        }
        return $response;
    }

    public function handleProviderCallback(Request $request, string $provider)
    {
        abort_unless(in_array($provider, SocialAuth::PROVIDERS, true), 404);
        $linkUserId = $this->pendingLinkUserId($request, $provider);
        $back       = fn (string $msg) => $linkUserId
            ? redirect()->route('settings.index')->withErrors(['social' => $msg])
            : redirect()->route('auth.login')->withErrors(['login' => $msg]);
        Cookie::queue(Cookie::forget(self::LINK_COOKIE));

        if (! SocialAuth::configured($provider)) return $back(SocialAuth::label($provider).' n\'est pas configuré sur ce site.');
        if ($request->has('error')) return $back('Connexion '.SocialAuth::label($provider).' annulée.');

        try {
            $socialUser = $this->driver($provider)->user();
        } catch (\Throwable $e) {
            report($e);
            return $back('Connexion '.SocialAuth::label($provider).' échouée. Réessayez.');
        }
        $providerId = (string) $socialUser->getId();
        if ($providerId === '') return $back('Réponse invalide du fournisseur.');

        $existing = SocialAccount::where('provider', $provider)->where('provider_id', $providerId)->first();

        // 1) Rattachement depuis les paramètres
        if ($linkUserId) {
            if ($existing && $existing->user_id !== $linkUserId) return $back('Ce compte '.SocialAuth::label($provider).' est déjà relié à un autre membre.');
            $user = User::find($linkUserId);
            if (! $user) return $back('Compte introuvable.');
            $this->storeSocialAccount($user, $provider, $socialUser);
            return redirect()->route('settings.index')->with('success', SocialAuth::label($provider).' relié à votre compte.');
        }

        // 2) Compte déjà relié → connexion
        if ($existing) {
            $this->storeSocialAccount($existing->user, $provider, $socialUser);
            return $this->finishLogin($request, $existing->user, true, false);
        }

        // 3) Première connexion avec ce fournisseur : on s'appuie sur l'e-mail, uniquement s'il est confirmé par le fournisseur
        $email = $socialUser->getEmail();
        if (! $email) return $back('Le fournisseur n\'a communiqué aucune adresse e-mail : inscrivez-vous avec votre numéro de téléphone.');
        $raw      = (array) ($socialUser->user ?? []);
        $verified = filter_var($raw['email_verified'] ?? $raw['verified_email'] ?? true, FILTER_VALIDATE_BOOLEAN);
        if (! $verified) return $back('Votre adresse e-mail n\'est pas confirmée chez '.SocialAuth::label($provider).'.');

        $user = User::where('email', $email)->first();
        if ($user) {
            if (! $user->email_verified_at) {
                // Compte local jamais confirmé : quelqu'un a pu s'inscrire avec l'e-mail d'autrui. Le titulaire légitime
                // vient de prouver qu'il possède l'adresse : on confirme, et on coupe tout accès obtenu avec l'ancien mot de passe.
                $user->forceFill(['email_verified_at' => now(), 'password' => null])->setRememberToken(Str::random(60));
                $user->save();
                self::revokeAccess($user);
            }
        } else {
            if (! Setting::enabled('allow_register', true)) return $back('Les inscriptions sont fermées pour le moment.');
            [$firstName, $lastName] = $this->splitName($socialUser->getName() ?: ($raw['name'] ?? 'Utilisateur Attasa'));
            $user = DB::transaction(function () use ($email, $firstName, $lastName, $socialUser) {
                $user = User::create([
                    'first_name'        => $firstName ?: 'Utilisateur',
                    'last_name'         => $lastName,
                    'email'             => $email,
                    'username'          => $this->generateUsername($firstName ?: 'utilisateur', $lastName),
                    'avatar'            => $socialUser->getAvatar(),
                    'is_active'         => true,
                    'language'          => app()->getLocale(),
                    'theme'             => 'orange',
                ]);
                // Le fournisseur a déjà confirmé l'adresse (email_verified_at n'est volontairement pas « fillable »)
                $user->forceFill(['email_verified_at' => now()])->save();
                Wallet::create(['user_id' => $user->id]);
                $user->assignRole('user');
                return $user;
            });
            app(\App\Services\Dotation::class)->attribuer($user);
            app(\App\Services\Bienvenue::class)->envoyer($user);
        }
        $this->storeSocialAccount($user, $provider, $socialUser);
        return $this->finishLogin($request, $user, true, false);
    }

    /** Détache un fournisseur ; un compte ne peut pas perdre sa dernière façon de se connecter. */
    public function unlinkProvider(Request $request, string $provider)
    {
        abort_unless(in_array($provider, SocialAuth::PROVIDERS, true), 404);
        $user    = $request->user();
        $account = $user->socialAccounts()->where('provider', $provider)->first();
        abort_unless($account, 404);
        $otherWays = $user->password !== null || $user->socialAccounts()->where('id', '!=', $account->id)->exists();
        abort_unless($otherWays, 422, 'Définissez d\'abord un mot de passe : ce serait sinon votre seule façon de vous connecter.');
        $account->delete();
        return response()->json(['success' => true]);
    }

    private function driver(string $provider)
    {
        // URL de retour par défaut : celle de ce site (surchargée par GOOGLE_REDIRECT_URI / APPLE_REDIRECT_URI)
        if (! config("services.$provider.redirect")) {
            config(["services.$provider.redirect" => route('auth.social.callback', $provider)]);
        }
        $driver = Socialite::driver($provider);
        // Apple revient par POST inter-sites : pas de session, nonce porté par un cookie chiffré
        return $provider === 'apple' ? $driver->stateless()->cookieNonce() : $driver;
    }

    private function pendingLinkUserId(Request $request, string $provider): ?int
    {
        $link = session('social_link');
        if (is_array($link) && ($link['provider'] ?? null) === $provider && ($link['at'] ?? 0) > now()->subMinutes(10)->timestamp) {
            session()->forget('social_link');
            return (int) $link['user_id'];
        }
        if ($cookie = $request->cookie(self::LINK_COOKIE)) {
            try {
                $d = json_decode(Crypt::decryptString($cookie), true);
                if (($d['p'] ?? null) === $provider && ($d['t'] ?? 0) > now()->subMinutes(10)->timestamp) return (int) $d['u'];
            } catch (\Throwable) {}
        }
        return null;
    }

    private function storeSocialAccount(User $user, string $provider, $socialUser): void
    {
        $user->socialAccounts()->updateOrCreate(
            ['provider' => $provider, 'provider_id' => (string) $socialUser->getId()],
            []   // on ne conserve volontairement aucun jeton du fournisseur : seul l'identifiant sert à reconnaître le membre
        );
    }

    // ─── Déconnexion ─────────────────────────────────────────────────────────
    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        return redirect()->route('auth.login');
    }

    // ─── Helpers ─────────────────────────────────────────────────────────────
    /** Comptes pouvant correspondre à l'identifiant saisi : e-mail, sinon téléphone, sinon pseudo. */
    private function comptesPour(string $login): \Illuminate\Support\Collection
    {
        if ($login === '') return collect();
        if (filter_var($login, FILTER_VALIDATE_EMAIL)) {
            return User::where('email', mb_strtolower($login))->limit(1)->get();
        }
        $candidates = Phone::candidates($login);
        $comptes = $candidates ? User::whereIn('phone', $candidates)->limit(1)->get() : collect();
        // Numéro tapé sans indicatif par un membre d'un autre pays que le pays par défaut
        if ($variantes = Pays::variantes($login)) {
            $comptes = $comptes->concat(User::whereIn('phone', $variantes)->whereNotIn('id', $comptes->pluck('id'))->limit(4)->get());
        }
        if ($comptes->isNotEmpty()) return $comptes;

        return User::where('username', ltrim($login, '@'))->limit(1)->get();
    }

    private function generateUsername(string $first, string $last): string
    {
        $base = Str::slug($first . '.' . $last, '.') ?: 'membre';
        $username = $base;
        $i = 1;
        while (\App\Support\MentionGroups::isReserved($username) || User::where('username', $username)->exists()) {
            $username = $base . $i++;
        }
        return $username;
    }

    private function splitName(string $name): array
    {
        $parts = explode(' ', trim($name), 2);
        return [$parts[0], $parts[1] ?? ''];
    }
}
