<?php
namespace App\Http\Controllers;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class NotificationController extends Controller
{
    public function index(Request $request) {
        $user = Auth::user();
        // Liste déroulante de la cloche : même données en JSON (les non lues le restent dans la réponse)
        if ($request->query('format') === 'json' || $request->expectsJson()) {
            $page = $user->notifications()->latest()->paginate(min(50, max(1, (int) $request->query('per_page', 20))));
            return response()->json([
                'data' => collect($page->items())->map(fn ($n) => [
                    'id' => $n->id, 'data' => $n->data, 'read_at' => $n->read_at, 'created_at' => $n->created_at->toIso8601String(), 'human_time' => $n->created_at->diffForHumans(),
                ])->values(),
                'unread_count' => $user->unreadNotifications()->count(),
            ]);
        }
        $notifications = $user->notifications()->latest()->paginate(30);
        // Ouvrir la page = les avoir vues : le compteur de la cloche retombe à zéro. Les lignes déjà chargées gardent leur repère « non lu » pour cet affichage.
        // Sauf quand l'application prépare la page pour le hors ligne : personne ne l'a encore regardée
        if (! $request->headers->has('X-Attasa-Prefetch')) $user->unreadNotifications()->update(['read_at' => now()]);
        return view('notifications.index', compact('notifications'));
    }

    public function markRead(string $id) {
        Auth::user()->notifications()->where('id',$id)->first()?->markAsRead();
        return response()->json(['read'=>true]);
    }

    public function markAllRead() {
        Auth::user()->unreadNotifications->markAsRead();
        return response()->json(['read'=>true]);
    }

    public function destroy(string $id) {
        Auth::user()->notifications()->where('id',$id)->delete();
        return response()->json(['deleted'=>true]);
    }

    public function count() {
        return response()->json(['count'=>Auth::user()->unreadNotifications()->count()]);
    }

    /** Lien « ne plus recevoir ce type d'e-mail » (signé, utilisable sans être connecté). */
    public function unsubscribeEmail(Request $request, \App\Models\User $user, string $key)
    {
        abort_unless(in_array($key, \App\Support\NotificationChannels::channelKeys(), true), 404);
        $prefs = is_array($user->notification_preferences) ? $user->notification_preferences : [];
        $prefs['email_'.$key] = false;
        $user->forceFill(['notification_preferences' => $prefs])->save();
        return view('notifications.unsubscribed');
    }
}
