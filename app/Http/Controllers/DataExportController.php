<?php
namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

class DataExportController extends Controller
{
    /** Copie des données personnelles (RGPD, art. 15 et 20), envoyée directement : jamais de fichier sur disque. */
    public function request(Request $request)
    {
        $user = Auth::user();

        $data = [
            'exported_at' => now()->toISOString(),
            'profile'     => $user->only(['first_name','last_name','username','email','phone','bio','birth_date','gender','current_city','hometown','website','relationship_status','language','created_at']),
            'privacy'     => $user->only(['privacy_profile','privacy_friends','privacy_posts_default','privacy_search_email','privacy_search_phone','who_can_add_friends','show_online_status','show_read_receipts']),
            'notification_preferences' => $user->notification_preferences,
            'work_education' => $user->workEducation()->get()->toArray(),
            'posts'       => $user->posts()->with('media')->get()->map(fn ($p) => [
                'id' => $p->id, 'content' => $p->content, 'type' => $p->type, 'privacy' => $p->privacy,
                'media' => $p->media->pluck('url'), 'created_at' => $p->created_at,
            ])->all(),
            'comments'    => \App\Models\Comment::where('user_id', $user->id)->get(['id', 'post_id', 'parent_id', 'content', 'created_at'])->toArray(),
            'reactions'   => \App\Models\Reaction::where('user_id', $user->id)->get(['reactable_type', 'reactable_id', 'type', 'created_at'])->toArray(),
            'friends'     => $user->friends()->get(['users.id', 'first_name', 'last_name'])->toArray(),
            'friend_lists'=> $user->friendLists()->with('friends:users.id,first_name,last_name')->get()->toArray(),
            'blocked_users' => $user->blockedUsers()->pluck('blocked_id')->all(),
            'saved_posts' => $user->savedPosts()->pluck('post_id')->all(),
            'messages'    => $user->sentMessages()->select('content', 'created_at', 'conversation_id')->get()->toArray(),
            'search_history' => $user->searchHistory()->get(['query', 'created_at'])->toArray(),
            'wallet_transactions' => \App\Models\WalletTransaction::whereIn('wallet_id', \App\Models\Wallet::where('user_id', $user->id)->select('id'))->get()->toArray(),
        ];

        $filename = "attasabook_data_{$user->id}_" . now()->format('Y-m-d') . '.json';
        $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR | JSON_PARTIAL_OUTPUT_ON_ERROR);

        return response()->streamDownload(fn () => print($json), $filename, ['Content-Type' => 'application/json']);
    }

    public function deactivate(Request $request)
    {
        $request->validate(['password' => 'required']);
        $user = Auth::user();
        abort_if($user->password === null, 422, 'Définissez d\'abord un mot de passe (Paramètres › Sécurité) pour effectuer cette action.');
        abort_unless(Hash::check($request->password, $user->password), 422, 'Mot de passe incorrect.');
        abort_if($user->hasAnyRole(['super-admin', 'admin']), 403, 'Un compte administrateur ne peut pas être désactivé ici.');
        $user->update(['is_active' => false]);
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        return response()->json(['deactivated' => true]);
    }
}
