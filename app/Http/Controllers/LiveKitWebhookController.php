<?php

namespace App\Http\Controllers;

use App\Models\Call;
use App\Models\Live;
use App\Models\LiveViewer;
use App\Models\User;
use App\Services\Calls\CallService;
use App\Services\LiveKit\LiveKitService;
use Illuminate\Http\Request;

/**
 * Webhooks LiveKit (participant_left, room_finished…). La signature est vérifiée sur le corps brut ;
 * c'est le serveur LiveKit qui fait foi sur qui est réellement connecté (fermeture d'onglet, coupure réseau).
 */
class LiveKitWebhookController extends Controller
{
    public function __invoke(Request $request, LiveKitService $livekit, CallService $calls)
    {
        if (! $livekit->verifyWebhook($request->getContent(), $request->header('Authorization'))) {
            return response()->json(['message' => 'Signature invalide.'], 401);
        }

        $payload = json_decode($request->getContent(), true) ?: [];
        $event   = $payload['event'] ?? '';
        $room    = $payload['room']['name'] ?? '';
        $userId  = $livekit->userIdFromIdentity($payload['participant']['identity'] ?? null);

        if (preg_match('/^live-(\d+)$/', $room, $m)) {
            if ($event === 'participant_left' && $userId) {
                // Le départ d'une ancienne connexion arrive parfois après que la personne s'est déjà reconnectée
                // (montée sur scène, coupure de réseau, page rechargée) : elle est toujours là, on la garde dans la liste
                if ($livekit->inRoom($room, $userId) !== true) {
                    LiveViewer::where('live_id', (int) $m[1])->where('user_id', $userId)->whereNull('left_at')->update(['left_at' => now()]);
                }
            } elseif ($event === 'participant_joined' && $userId) {
                // Retour après une coupure, sans repasser par l'application : la personne réapparaît dans la liste
                $live = Live::find((int) $m[1]);
                $user = User::find($userId);
                if ($live && $user && $live->status === 'live' && $live->canBeWatchedBy($user)) {
                    $live->marquerPresent($user);
                }
            } elseif ($event === 'room_finished') {
                LiveViewer::where('live_id', (int) $m[1])->whereNull('left_at')->update(['left_at' => now()]);
            }
        } elseif (preg_match('/^call-(\d+)$/', $room, $m)) {
            $call = Call::find((int) $m[1]);
            if ($call && $event === 'participant_left' && $userId && ($user = User::find($userId))) {
                // Déconnexion détectée par LiveKit : on ne raccroche pas un appelé qui n'a pas encore décroché, ni une personne
                // dont la connexion vient seulement d'être remplacée (elle est toujours dans la salle)
                $p = $call->participants()->where('user_id', $userId)->first();
                $droits = $payload['participant']['permission'] ?? null;
                $remplacee = ($payload['participant']['disconnectReason'] ?? null) === 'DUPLICATE_IDENTITY'
                    || (is_array($droits) && empty($droits['canPublish']));   // simple présence d'attente, pendant la sonnerie
                if ($p && $p->status === 'joined' && ! $remplacee && ! $livekit->present($room, $userId)) {
                    $calls->leave($call, $user);
                }
            }
        }

        return response()->json(['ok' => true]);
    }
}
