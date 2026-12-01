<?php
namespace App\Http\Controllers\Admin;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;

class UserManagerController extends Controller
{
    public function index(Request $request) {
        $query = User::query();
        if ($request->filled('q')) $query->where(fn($qb)=>$qb->where('first_name','like',"%{$request->q}%")->orWhere('last_name','like',"%{$request->q}%")->orWhere('email','like',"%{$request->q}%"));
        if ($request->filled('status')) {
            match($request->status) {
                'banned'   => $query->where('is_banned',true),
                'verified' => $query->where('is_verified',true),
                'new'      => $query->whereDate('created_at',today()),
                default    => null,
            };
        }
        $users = $query->latest()->paginate(30);
        return view('admin.users.index', compact('users'));
    }

    public function ban(Request $request, User $user) {
        $request->validate(['reason'=>'required|string|max:500','until'=>'nullable|date|after:now']);
        $user->update(['is_banned'=>true,'ban_reason'=>$request->reason,'banned_until'=>$request->until]);
        return response()->json(['banned'=>true]);
    }

    public function unban(User $user) {
        $user->update(['is_banned'=>false,'ban_reason'=>null,'banned_until'=>null]);
        return response()->json(['unbanned'=>true]);
    }

    public function verify(User $user) {
        $user->update(['is_verified'=>true]);
        return response()->json(['verified'=>true]);
    }

    public function warn(Request $request, User $user) {
        $request->validate(['reason'=>'required|string|max:500']);
        $user->warnings()->create(['issued_by'=>auth()->id(),'reason'=>$request->reason]);
        $user->notify(new \App\Notifications\UserWarning($request->reason));
        return response()->json(['warned'=>true]);
    }

    public function destroy(User $user) {
        $user->delete();
        return response()->json(['deleted'=>true]);
    }

    public function impersonate(User $user) {
        // SÉCURITÉ : réservé au super-admin, jamais sur un compte d'administration, journalisé
        abort_unless(auth()->user()->hasRole('super-admin'), 403);
        abort_if($user->hasRole(['super-admin','admin','moderator']), 403, 'Impossible de se connecter en tant qu\'administrateur.');
        \App\Models\ActivityLog::create([
            'user_id' => auth()->id(), 'action' => 'admin_impersonate',
            'loggable_type' => User::class, 'loggable_id' => $user->id,
            'ip_address' => request()->ip(), 'user_agent' => request()->userAgent(),
        ]);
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
