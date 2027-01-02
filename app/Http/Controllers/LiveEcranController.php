<?php

namespace App\Http\Controllers;

use App\Models\Live;
use App\Models\User;
use App\Services\LiveKit\LiveKitService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Partage de l'écran d'un téléphone Android dans un live.
 *
 * Le navigateur ne sait pas capturer l'écran : l'application installée le fait. La page du live lui passe seulement un
 * code à usage unique ; l'application l'échange ici contre un jeton qui ne permet que d'émettre l'écran et le son.
 * Elle n'a ainsi jamais ni le mot de passe, ni la session de la personne.
 */
class LiveEcranController extends Controller
{
    public function __construct(private LiveKitService $livekit) {}

    private function cle(string $code): string { return 'live-ecran:'.hash('sha256', $code); }

    public function code(Live $live)
    {
        abort_unless($live->user_id === Auth::id(), 403);
        abort_unless($live->status === 'live', 409, 'Ce live n\'est pas en cours.');
        abort_unless($this->livekit->isConfigured(), 503, 'Les lives ne sont pas encore disponibles.');
        $code = Str::random(48);
        Cache::put($this->cle($code), ['live' => $live->id, 'user' => Auth::id()], now()->addMinutes(10));

        return response()->json(['code' => $code]);
    }

    /** Appelé par l'application Android, sans session : le code fait foi, une seule fois. */
    public function echange(Request $request)
    {
        $data = $request->validate(['code' => ['required', 'string', 'size:48']]);
        $billet = Cache::pull($this->cle($data['code']));
        abort_unless($billet, 410, 'Ce lien de partage a expiré. Revenez au live et touchez de nouveau « Partager ».');
        $live = Live::find($billet['live']);
        $user = User::find($billet['user']);
        abort_unless($live && $user && $live->status === 'live' && $live->user_id === $user->id, 409, 'Ce live est terminé.');
        abort_if($user->is_banned && ! ($user->banned_until && $user->banned_until->isPast()), 403, 'Compte suspendu.');

        return response()->json([
            'url'       => $this->livekit->url(),
            'token'     => $this->livekit->screenToken($user, $this->livekit->liveRoom($live->id)),
            'chemin'    => '/live/'.$live->id,
            'titre'     => (string) $live->title,
            'animateur' => trim($user->full_name.' (@'.$user->username.')'),
        ]);
    }

    public function destroy(Live $live)
    {
        abort_unless($live->user_id === Auth::id(), 403);
        $this->livekit->arreterEcran($this->livekit->liveRoom($live->id), $live->user_id);

        return response()->json(['ok' => true]);
    }
}
