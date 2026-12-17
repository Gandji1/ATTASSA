<?php
namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class DataExportController extends Controller
{
    public function request(Request $request)
    {
        $user = Auth::user();

        // Préparer les données
        $data = [
            'profile' => $user->only(['first_name','last_name','email','phone','bio','birth_date','gender','current_city','hometown','website','created_at']),
            'posts'   => $user->posts()->with('media')->get()->map(fn($p) => [
                'id'        => $p->id,
                'content'   => $p->content,
                'type'      => $p->type,
                'privacy'   => $p->privacy,
                'created_at'=> $p->created_at,
            ])->toArray(),
            'friends' => $user->friends()->get(['id','first_name','last_name','email'])->toArray(),
            'messages'=> $user->sentMessages()->select('content','created_at','conversation_id')->get()->toArray(),
            'search_history' => $user->searchHistory()->pluck('query','created_at')->toArray(),
            'exported_at' => now()->toISOString(),
        ];

        $filename = "attasabook_data_{$user->id}_" . now()->format('Y-m-d') . '.json';
        // Envoyé directement, sans fichier intermédiaire : le disque d'un conteneur
        // de production est éphémère, et l'export contient des données personnelles.
        $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

        return response()->streamDownload(fn () => print($json), $filename, [
            'Content-Type' => 'application/json',
        ]);
    }

    public function deactivate(Request $request)
    {
        $request->validate(['password' => 'required']);
        $user = Auth::user();
        abort_unless(\Hash::check($request->password, $user->password), 400, 'Mot de passe incorrect.');
        $user->update(['is_active' => false]);
        Auth::logout();
        $request->session()->invalidate();
        return response()->json(['deactivated' => true]);
    }
}
