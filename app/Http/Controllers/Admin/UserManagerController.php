<?php
namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\ModerationService;
use App\Support\Audit;
use Illuminate\Http\Request;

class UserManagerController extends Controller
{
    public function index(Request $request) {
        $query = User::query()->withCount('warnings')->with('roles');
        if ($request->filled('q')) $query->where(fn($qb)=>$qb->whereLike('first_name', "%{$request->q}%")->orWhereLike('last_name', "%{$request->q}%")->orWhereLike('email', "%{$request->q}%")->orWhereLike('username', "%{$request->q}%"));
        if ($request->filled('status')) {
            match($request->status) {
                'banned'   => $query->where('is_banned',true),
                'verified' => $query->where('is_verified',true),
                'new'      => $query->whereDate('created_at',today()),
                'staff'    => $query->role(ModerationService::STAFF),
                'warned'   => $query->whereHas('warnings'),
                default    => null,
            };
        }
        $users = $query->latest()->paginate(30)->withQueryString();
        return view('admin.users.index', compact('users'));
    }

    /** @param days : nombre de jours de suspension ; absent ou 0 = définitif (administrateurs seulement) */
    public function ban(Request $request, User $user, ModerationService $moderation) {
        $data = $request->validate(['reason'=>'required|string|max:500', 'days'=>'nullable|integer|min:0|max:3650', 'until'=>'nullable|date|after:now']);
        $days = isset($data['until']) ? max(1, (int) ceil(now()->diffInDays(\Illuminate\Support\Carbon::parse($data['until']), false)))
            : (isset($data['days']) && (int) $data['days'] > 0 ? (int) $data['days'] : null);
        $moderation->ban($request->user(), $user, $data['reason'], $days);
        return response()->json(['banned'=>true, 'until'=>$user->fresh()->banned_until]);
    }

    public function unban(Request $request, User $user, ModerationService $moderation) {
        $moderation->assertCanActOn($request->user(), $user);
        $moderation->unban($request->user(), $user);
        return response()->json(['unbanned'=>true]);
    }

    public function verify(Request $request, User $user) {
        app(ModerationService::class)->assertCanActOn($request->user(), $user);
        $user->update(['is_verified'=>true]);
        Audit::log('verify_user', $user);
        return response()->json(['verified'=>true]);
    }

    public function warn(Request $request, User $user, ModerationService $moderation) {
        $data = $request->validate(['reason'=>'required|string|max:500']);
        $w = $moderation->warn($request->user(), $user, $data['reason']);
        return response()->json(['warned'=>true, 'warnings'=>$user->warnings()->count(), 'banned'=>$user->fresh()->is_banned]);
    }

    public function destroy(Request $request, User $user, ModerationService $moderation) {
        $moderation->destroyUser($request->user(), $user);
        return response()->json(['deleted'=>true]);
    }

    public function impersonate(User $user) {
        // SÉCURITÉ : réservé au super-admin, jamais sur un compte d'administration, journalisé
        abort_unless(auth()->user()->hasRole('super-admin'), 403);
        abort_if($user->hasRole(['super-admin','admin','moderator']), 403, 'Impossible de se connecter en tant qu\'administrateur.');
        Audit::log('impersonate', $user);
        session(['admin_id'=>auth()->id()]);
        auth()->login($user);
        return redirect('/');
    }

    public function stopImpersonate() {
        $adminId = session()->pull('admin_id');
        abort_unless($adminId, 403);
        auth()->loginUsingId($adminId);
        return redirect('/admin/users');
    }
}
