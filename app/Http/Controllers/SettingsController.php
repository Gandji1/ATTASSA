<?php
namespace App\Http\Controllers;

use App\Services\TwoFactorService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

class SettingsController extends Controller
{
    public function __construct(private TwoFactorService $twoFactor) {}

    public function index()
    {
        $user = Auth::user();
        return view('settings.index', [
            'user'          => $user,
            'blockedCount'  => $user->blockedUsers()->count(),
            'mutedCount'    => $user->mutedUsers()->count(),
            'sessions'      => $this->currentSessions(),
            'recoveryCount' => is_array($user->two_factor_recovery_codes) ? count($user->two_factor_recovery_codes) : 0,
            'trustedDevices'=> $user->trustedDevices()->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))->orderByDesc('last_used_at')->get(),
            'hasPassword'   => $user->password !== null,
            'socialLinked'  => $user->socialAccounts()->pluck('provider')->all(),
        ]);
    }

    public function notifications()
    {
        return view('settings.notifications');
    }

    /** Changement d'e-mail : mot de passe exigé, nouvelle vérification envoyée, ancien état « vérifié » retiré. */
    public function updateEmail(Request $request)
    {
        $user = Auth::user();
        $data = $request->validate([
            'email'    => 'required|email:rfc|max:190|unique:users,email,'.$user->id,
            'password' => 'required',
        ]);
        $this->confirmPassword($user, $data['password']);
        if (strtolower($data['email']) === strtolower($user->email)) {
            return response()->json(['success' => true, 'changed' => false]);
        }
        $user->forceFill(['email' => $data['email'], 'email_verified_at' => null])->save();
        $user->sendEmailVerificationNotification();
        return response()->json(['success' => true, 'changed' => true, 'message' => 'Un e-mail de confirmation vient d\'être envoyé à la nouvelle adresse.']);
    }

    public function updatePassword(Request $request)
    {
        $user  = Auth::user();
        $first = $user->password === null;      // compte créé via Google/Apple : premier mot de passe, rien à confirmer
        $request->validate([
            'current_password' => $first ? 'nullable' : 'required',
            'password'         => 'required|min:8|confirmed',
        ]);
        if (! $first) {
            $this->confirmPassword($user, (string) $request->current_password, 'Mot de passe actuel incorrect.');
            abort_if(Hash::check($request->password, $user->password), 422, 'Le nouveau mot de passe doit être différent de l\'ancien.');
        }
        $user->forceFill(['password' => Hash::make($request->password)])->setRememberToken(\Illuminate\Support\Str::random(60));
        $user->save();
        // Un changement de mot de passe déconnecte tous les autres appareils, révoque les jetons d'API et les appareils de confiance
        \App\Http\Controllers\Auth\AuthController::revokeAccess($user, $request->session()->getId());
        return response()->json(['success' => true]);
    }

    public function updatePrivacy(Request $request)
    {
        $validated = $request->validate([
            'privacy_profile'      => 'in:public,friends,only_me',
            'privacy_friends'      => 'in:public,friends,only_me',
            'privacy_posts_default'=> 'in:public,friends,only_me',
            'privacy_search_email' => 'in:everyone,friends,only_me',
            'privacy_search_phone' => 'in:everyone,friends,only_me',
            'who_can_add_friends'  => 'in:everyone,friends_of_friends',
            'show_online_status'   => 'boolean',
            'show_read_receipts'   => 'boolean',
            'reel_allow_duet'      => 'boolean',
            'reel_allow_stitch'    => 'boolean',
            'reel_allow_sound'     => 'boolean',
            'reel_allow_video_reply' => 'boolean',
        ]);
        Auth::user()->update($validated);
        return response()->json(['success' => true]);
    }

    public function updateTheme(Request $request)
    {
        $request->validate(['theme' => ['required', \Illuminate\Validation\Rule::in(array_keys(config('themes.themes')))]]);
        Auth::user()->update(['theme' => $request->theme]);
        return response()->json(['theme' => $request->theme]);
    }

    public function updateLanguage(Request $request)
    {
        $request->validate(['language' => 'required|in:fr,en,ar']);
        Auth::user()->update(['language' => $request->language]);
        cookie()->queue('locale', $request->language, 60 * 24 * 365);
        return redirect()->back()->with('success', 'Langue mise à jour.');
    }

    public function updateNotifications(Request $request)
    {
        $keys  = \App\Listeners\HonorNotificationPreferences::allKeys();
        $data  = $request->validate(['notifications' => 'required|array', 'notifications.*' => 'boolean']);
        // On ne garde que les clés connues, en booléens
        $prefs = collect($data['notifications'])->only($keys)->map(fn ($v) => (bool) $v)->all();
        Auth::user()->update(['notification_preferences' => $prefs]);
        return response()->json(['success' => true]);
    }

    public function enable2FA(Request $request)
    {
        $user = Auth::user();
        $request->validate(['password' => 'required']);
        $this->confirmPassword($user, $request->password);
        abort_if($user->two_factor_confirmed_at, 422, 'La double authentification est déjà active.');
        $secret = $this->twoFactor->generateSecret();
        $user->update(['two_factor_secret' => encrypt($secret)]);
        $uri = $this->twoFactor->getQrUrl($user, $secret);
        // QR code réel (image SVG) : l'URI otpauth:// seule n'est pas une image affichable
        return response()->json(['qr_url' => $this->twoFactor->qrDataUri($uri), 'otpauth' => $uri, 'secret' => $secret]);
    }

    public function confirm2FA(Request $request)
    {
        $request->validate(['code' => 'required|string']);
        $user = Auth::user();
        abort_unless($user->two_factor_secret && ! $user->two_factor_confirmed_at && $this->twoFactor->verify($user, $request->code, false), 422, 'Code invalide.');
        $codes = $this->twoFactor->generateRecoveryCodes();
        $user->update([
            'two_factor_recovery_codes' => $codes,
            'two_factor_confirmed_at'   => now(),
            'two_factor_last_step'      => (int) floor(time() / 30),   // le code qui vient de servir ne peut pas resservir à la connexion
        ]);
        return response()->json(['success' => true, 'recovery_codes' => $codes]);
    }

    public function disable2FA(Request $request)
    {
        $request->validate(['password' => 'required']);
        $user = Auth::user();
        $this->confirmPassword($user, $request->password);
        $user->trustedDevices()->delete();
        $user->update([
            'two_factor_secret'           => null,
            'two_factor_recovery_codes'   => null,
            'two_factor_confirmed_at'     => null,
        ]);
        return response()->json(['success' => true]);
    }

    public function regenerateRecoveryCodes(Request $request)
    {
        $request->validate(['password' => 'required']);
        $user = Auth::user();
        $this->confirmPassword($user, $request->password);
        abort_unless($user->two_factor_confirmed_at, 422, 'Activez d\'abord la double authentification.');
        $codes = $this->twoFactor->generateRecoveryCodes();
        $user->update(['two_factor_recovery_codes' => $codes]);
        return response()->json(['recovery_codes' => $codes]);
    }

    public function sessions()
    {
        return response()->json($this->currentSessions());
    }

    public function revokeSession(string $id)
    {
        abort_if($id === session()->getId(), 422, 'Utilisez « Se déconnecter » pour fermer cette session.');
        \DB::table('sessions')->where('id', $id)->where('user_id', Auth::id())->delete();
        return response()->json(['revoked' => true]);
    }

    public function revokeOtherSessions(Request $request)
    {
        $this->forgetOtherSessions($request);
        return response()->json(['revoked' => true]);
    }

    private function forgetOtherSessions(Request $request): void
    {
        \DB::table('sessions')->where('user_id', Auth::id())->where('id', '!=', $request->session()->getId())->delete();
    }

    /** Sessions de l'utilisateur (pilote « database ») : appareil, adresse IP, dernière activité. */
    private function currentSessions(): \Illuminate\Support\Collection
    {
        if (! \Schema::hasTable('sessions')) return collect();
        return \DB::table('sessions')->where('user_id', Auth::id())->orderByDesc('last_activity')->get()
            ->map(fn ($s) => [
                'id'            => $s->id,
                'ip_address'    => $s->ip_address,
                'device'        => $this->describeAgent((string) $s->user_agent),
                'last_activity' => \Carbon\Carbon::createFromTimestamp($s->last_activity)->diffForHumans(),
                'is_current'    => $s->id === session()->getId(),
            ]);
    }

    // ─── Appareils de confiance (2FA) ─────────────────────────────────────────
    public function revokeTrustedDevice(int $id)
    {
        $deleted = Auth::user()->trustedDevices()->where('id', $id)->delete();
        abort_unless($deleted, 404);
        return response()->json(['revoked' => true]);
    }

    public function revokeAllTrustedDevices()
    {
        Auth::user()->trustedDevices()->delete();
        return response()->json(['revoked' => true]);
    }

    /** Vérifie le mot de passe ; un compte social sans mot de passe doit d'abord en définir un. */
    private function confirmPassword(\App\Models\User $user, string $plain, string $error = 'Mot de passe incorrect.'): void
    {
        abort_if($user->password === null, 422, 'Définissez d\'abord un mot de passe (onglet Sécurité) pour effectuer cette action.');
        abort_unless(Hash::check($plain, $user->password), 422, $error);
    }

    private function describeAgent(string $ua): string
    {
        return \App\Models\TrustedDevice::describeAgent($ua);
    }

    public function deleteAccount(Request $request)
    {
        $request->validate(['password' => 'required', 'confirm' => 'required|in:SUPPRIMER']);
        $user = Auth::user();
        $this->confirmPassword($user, $request->password);
        // Un compte d'administration ne se supprime pas lui-même : on évite de décapiter la plateforme
        abort_if($user->hasAnyRole(['super-admin', 'admin']), 403, 'Un compte administrateur ne peut pas être supprimé ici. Contactez un autre super-administrateur.');
        $eraser = app(\App\Services\AccountEraser::class);
        $blockers = $eraser->blockers($user);
        if ($blockers) {
            return response()->json(['message' => $blockers[0], 'blockers' => $blockers], 422);
        }
        Auth::logout();
        $eraser->erase($user);
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        return response()->json(['deleted' => true]);
    }
}
