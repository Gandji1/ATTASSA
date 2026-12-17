<?php
namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\RegisterRequest;
use App\Models\User;
use App\Models\Wallet;
use App\Services\TwoFactorService;
use App\Services\NotificationService;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Foundation\Auth\EmailVerificationRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Laravel\Socialite\Facades\Socialite;

class AuthController extends Controller
{
    public function __construct(
        private TwoFactorService    $twoFactor,
        private NotificationService $notifs,
    ) {}

    // ─── Pages ───────────────────────────────────────────────────────────────
    public function showLogin()   { return view('auth.login'); }
    public function showRegister(){ return view('auth.register'); }

    // ─── Inscription ─────────────────────────────────────────────────────────
    public function register(RegisterRequest $request)
    {
        $user = User::create([
            'first_name'        => $request->first_name,
            'last_name'         => $request->last_name,
            'email'             => $request->email,
            'phone'             => $request->phone,
            'password'          => Hash::make($request->password),
            'gender'            => $request->gender,
            'birth_date'        => $request->birth_date,
            'username'          => $this->generateUsername($request->first_name, $request->last_name),
            'language'          => app()->getLocale(),
            'theme'             => 'orange',
        ]);

        Wallet::create(['user_id' => $user->id]);
        $user->assignRole('user');
        $user->sendEmailVerificationNotification();
        Auth::login($user, true);

        return redirect()->route('feed.index')->with('success', __('app.welcome'));
    }

    // ─── Connexion ────────────────────────────────────────────────────────────
    public function login(LoginRequest $request)
    {
        $field = filter_var($request->login, FILTER_VALIDATE_EMAIL) ? 'email' : 'phone';
        $credentials = [$field => $request->login, 'password' => $request->password];

        if (!Auth::attempt($credentials, $request->boolean('remember'))) {
            return back()->withErrors(['login' => __('auth.failed')])->withInput();
        }

        $user = Auth::user();

        if ($user->is_banned) {
            Auth::logout();
            $msg = $user->banned_until
                ? "Compte suspendu jusqu'au {$user->banned_until->format('d/m/Y H:i')}. Raison : {$user->ban_reason}"
                : "Compte suspendu définitivement. Raison : {$user->ban_reason}";
            return back()->withErrors(['login' => $msg])->with('banned_appeal', true);
        }

        // Compte désactivé par son titulaire : se reconnecter (mot de passe vérifié) le réactive
        if (! $user->is_active) {
            $user->update(['is_active' => true]);
        }

        if ($user->two_factor_enabled) {
            session(['2fa_user_id' => $user->id]);
            Auth::logout();
            return redirect()->route('auth.2fa');
        }

        $deviceToken = $request->cookie('trusted_device');
        if ($deviceToken && $user->trustedDevices()->where('device_token', $deviceToken)->exists()) {
            $user->trustedDevices()->where('device_token', $deviceToken)->update(['last_used_at' => now()]);
        }

        $user->touchLastSeen();
        $request->session()->regenerate();
        return redirect()->intended(route('feed.index'));
    }

    // ─── 2FA ─────────────────────────────────────────────────────────────────
    public function show2fa()
    {
        abort_unless(session()->has('2fa_user_id'), 403);
        return view('auth.two-factor');
    }

    public function verify2fa(Request $request)
    {
        $request->validate(['code' => 'required|string']);
        $user = User::findOrFail(session('2fa_user_id'));

        if (!$this->twoFactor->verify($user, $request->code)) {
            return back()->withErrors(['code' => 'Code invalide ou expiré.']);
        }

        Auth::login($user, true);
        session()->forget('2fa_user_id');

        if ($request->boolean('trust_device')) {
            $token = Str::random(64);
            $user->trustedDevices()->create([
                'device_token' => $token,
                'device_name'  => $request->header('User-Agent'),
                'ip_address'   => $request->ip(),
            ]);
            cookie()->queue('trusted_device', $token, 60 * 24 * 30);
        }

        return redirect()->route('feed.index');
    }

    // ─── Mot de passe oublié ──────────────────────────────────────────────────
    public function sendResetLink(Request $request)
    {
        $request->validate(['email' => 'required|email']);
        $status = Password::sendResetLink($request->only('email'));
        return $status === Password::RESET_LINK_SENT
            ? back()->with('status', __($status))
            : back()->withErrors(['email' => __($status)]);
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
            $request->only('email','password','password_confirmation','token'),
            function ($user, $password) {
                $user->forceFill(['password' => Hash::make($password)])->setRememberToken(Str::random(60));
                $user->save();
                event(new PasswordReset($user));
            }
        );

        return $status === Password::PASSWORD_RESET
            ? redirect()->route('auth.login')->with('status', __($status))
            : back()->withErrors(['email' => __($status)]);
    }

    // ─── Vérification email ───────────────────────────────────────────────────
    public function verifyEmail(EmailVerificationRequest $request)
    {
        $request->fulfill();
        return redirect()->route('feed.index')->with('success', 'Email vérifié avec succès !');
    }

    public function resendVerification(Request $request)
    {
        $request->user()->sendEmailVerificationNotification();
        return back()->with('status', 'Un nouveau lien de vérification a été envoyé.');
    }

    // ─── OAuth ────────────────────────────────────────────────────────────────
    public function redirectToProvider(string $provider)
    {
        abort_unless(in_array($provider, ['google', 'apple']), 404);
        return Socialite::driver($provider)->redirect();
    }

    public function handleProviderCallback(string $provider)
    {
        try {
            $socialUser = Socialite::driver($provider)->user();
        } catch (\Exception $e) {
            return redirect()->route('auth.login')->withErrors(['login' => 'Connexion OAuth échouée.']);
        }

        $socialAccount = \App\Models\SocialAccount::where('provider', $provider)
            ->where('provider_id', $socialUser->getId())->first();

        if ($socialAccount) {
            $user = $socialAccount->user;
        } else {
            [$firstName, $lastName] = $this->splitName($socialUser->getName() ?? 'Utilisateur Attasa');
            $user = User::firstOrCreate(
                ['email' => $socialUser->getEmail()],
                [
                    'first_name'        => $firstName,
                    'last_name'         => $lastName,
                    'username'          => $this->generateUsername($firstName, $lastName),
                    'avatar'            => $socialUser->getAvatar(),
                    'email_verified_at' => now(),
                    'is_active'         => true,
                ]
            );
            if ($user->wasRecentlyCreated) {
                Wallet::create(['user_id' => $user->id]);
                $user->assignRole('user');
            }
            $user->socialAccounts()->updateOrCreate(
                ['provider' => $provider, 'provider_id' => $socialUser->getId()],
                ['token' => $socialUser->token, 'refresh_token' => $socialUser->refreshToken ?? null]
            );
        }

        Auth::login($user, true);
        return redirect()->route('feed.index');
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
    private function generateUsername(string $first, string $last): string
    {
        $base = Str::slug($first . '.' . $last);
        $username = $base;
        $i = 1;
        while (User::where('username', $username)->exists()) {
            $username = $base . $i++;
        }
        return $username;
    }

    private function splitName(string $name): array
    {
        $parts = explode(' ', $name, 2);
        return [$parts[0], $parts[1] ?? ''];
    }
}
