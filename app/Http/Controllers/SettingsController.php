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
        abort_unless(Hash::check($data['password'], $user->password), 422, 'Mot de passe incorrect.');
        if (strtolower($data['email']) === strtolower($user->email)) {
            return response()->json(['success' => true, 'changed' => false]);
        }
        $user->forceFill(['email' => $data['email'], 'email_verified_at' => null])->save();
        $user->sendEmailVerificationNotification();
        return response()->json(['success' => true, 'changed' => true, 'message' => 'Un e-mail de confirmation vient d\'être envoyé à la nouvelle adresse.']);
    }

    public function updatePassword(Request $request)
    {
        $request->validate([
            'current_password' => 'required',
            'password'         => 'required|min:8|confirmed',
        ]);
        $user = Auth::user();
        abort_unless(Hash::check($request->current_password, $user->password), 422, 'Mot de passe actuel incorrect.');
        abort_if(Hash::check($request->password, $user->password), 422, 'Le nouveau mot de passe doit être différent de l\'ancien.');
        $user->update(['password' => Hash::make($request->password)]);
        // Un changement de mot de passe déconnecte tous les autres appareils et révoque les jetons d'API
        $this->forgetOtherSessions($request);
        $user->tokens()->delete();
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
        ]);
        Auth::user()->update($validated);
        return response()->json(['success' => true]);
    }

    public function updateTheme(Request $request)
    {
        $request->validate(['theme' => 'required|in:orange,blue,dark,dark-blue']);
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
        $keys  = \App\Listeners\HonorNotificationPreferences::keys();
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
        abort_unless(Hash::check($request->password, $user->password), 422, 'Mot de passe incorrect.');
        abort_if($user->two_factor_confirmed_at, 422, 'La double authentification est déjà active.');
        $secret = $this->twoFactor->generateSecret();
        $user->update(['two_factor_secret' => encrypt($secret)]);
        $qrUrl  = $this->twoFactor->getQrUrl($user, $secret);
        return response()->json(['qr_url' => $qrUrl, 'secret' => $secret]);
    }

    public function confirm2FA(Request $request)
    {
        $request->validate(['code' => 'required|string']);
        $user = Auth::user();
        abort_unless($user->two_factor_secret && $this->twoFactor->verify($user, $request->code), 422, 'Code invalide.');
        $codes = $this->twoFactor->generateRecoveryCodes();
        $user->update([
            'two_factor_recovery_codes' => $codes,
            'two_factor_confirmed_at'   => now(),
        ]);
        return response()->json(['success' => true, 'recovery_codes' => $codes]);
    }

    public function disable2FA(Request $request)
    {
        $request->validate(['password' => 'required']);
        $user = Auth::user();
        abort_unless(Hash::check($request->password, $user->password), 422, 'Mot de passe incorrect.');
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
        abort_unless(Hash::check($request->password, $user->password), 422, 'Mot de passe incorrect.');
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

    private function describeAgent(string $ua): string
    {
        $os = match (true) {
            str_contains($ua, 'Windows') => 'Windows', str_contains($ua, 'Android') => 'Android',
            str_contains($ua, 'iPhone'), str_contains($ua, 'iPad') => 'iOS', str_contains($ua, 'Mac OS') => 'macOS',
            str_contains($ua, 'Linux') => 'Linux', default => 'Appareil inconnu',
        };
        $browser = match (true) {
            str_contains($ua, 'Edg/') => 'Edge', str_contains($ua, 'OPR/'), str_contains($ua, 'Opera') => 'Opera',
            str_contains($ua, 'Firefox') => 'Firefox', str_contains($ua, 'Chrome') => 'Chrome',
            str_contains($ua, 'Safari') => 'Safari', default => 'Navigateur',
        };
        return "$browser · $os";
    }

    public function deleteAccount(Request $request)
    {
        $request->validate(['password' => 'required', 'confirm' => 'required|in:SUPPRIMER']);
        $user = Auth::user();
        abort_unless(Hash::check($request->password, $user->password), 422, 'Mot de passe incorrect.');
        // Un compte d'administration ne se supprime pas lui-même : on évite de décapiter la plateforme
        abort_if($user->hasAnyRole(['super-admin', 'admin']), 403, 'Un compte administrateur ne peut pas être supprimé ici. Contactez un autre super-administrateur.');
        $user->tokens()->delete();
        \DB::table('sessions')->where('user_id', $user->id)->delete();
        Auth::logout();
        $user->delete();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        return response()->json(['deleted' => true]);
    }
}
