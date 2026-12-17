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
        return view('settings.index', ['user' => Auth::user()]);
    }

    public function updatePassword(Request $request)
    {
        $request->validate([
            'current_password' => 'required',
            'password'         => 'required|min:8|confirmed',
        ]);
        $user = Auth::user();
        abort_unless(Hash::check($request->current_password, $user->password), 400, 'Mot de passe actuel incorrect.');
        $user->update(['password' => Hash::make($request->password)]);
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
        $prefs = $request->validate(['notifications' => 'array']);
        Auth::user()->update(['notification_preferences' => $prefs['notifications']]);
        return response()->json(['success' => true]);
    }

    public function enable2FA()
    {
        $user   = Auth::user();
        $secret = $this->twoFactor->generateSecret();
        $user->update(['two_factor_secret' => encrypt($secret)]);
        $qrUrl  = $this->twoFactor->getQrUrl($user, $secret);
        return response()->json(['qr_url' => $qrUrl, 'secret' => $secret]);
    }

    public function confirm2FA(Request $request)
    {
        $request->validate(['code' => 'required|string']);
        $user = Auth::user();
        abort_unless($this->twoFactor->verify($user, $request->code), 400, 'Code invalide.');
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
        abort_unless(Hash::check($request->password, $user->password), 400, 'Mot de passe incorrect.');
        $user->update([
            'two_factor_secret'           => null,
            'two_factor_recovery_codes'   => null,
            'two_factor_confirmed_at'     => null,
        ]);
        return response()->json(['success' => true]);
    }

    public function sessions()
    {
        $sessions = \DB::table('sessions')
            ->where('user_id', Auth::id())
            ->latest('last_activity')
            ->get()
            ->map(fn($s) => [
                'id'            => $s->id,
                'ip_address'    => $s->ip_address,
                'user_agent'    => $s->user_agent,
                'last_activity' => \Carbon\Carbon::createFromTimestamp($s->last_activity)->diffForHumans(),
                'is_current'    => $s->id === session()->getId(),
            ]);
        return response()->json($sessions);
    }

    public function revokeSession(string $id)
    {
        \DB::table('sessions')->where('id', $id)->where('user_id', Auth::id())->delete();
        return response()->json(['revoked' => true]);
    }

    public function deleteAccount(Request $request)
    {
        $request->validate(['password' => 'required', 'confirm' => 'required|in:SUPPRIMER']);
        $user = Auth::user();
        abort_unless(Hash::check($request->password, $user->password), 400, 'Mot de passe incorrect.');
        Auth::logout();
        $user->delete();
        $request->session()->invalidate();
        return response()->json(['deleted' => true]);
    }
}
