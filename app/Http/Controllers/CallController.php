<?php
namespace App\Http\Controllers;

use App\Models\Call;
use App\Models\Conversation;
use App\Models\User;
use App\Services\Calls\CallService;
use App\Services\LiveKit\LiveKitService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

class CallController extends Controller
{
    public function __construct(private CallService $calls, private LiveKitService $livekit) {}

    /** Lance un appel depuis une conversation : les autres participants reçoivent l'appel entrant. */
    public function initiate(Request $request)
    {
        $data = $request->validate(['conversation_id' => 'required|exists:conversations,id', 'type' => 'required|in:audio,video']);
        abort_unless($this->livekit->isConfigured(), 503, 'Les appels ne sont pas encore disponibles.');

        $call = $this->calls->initiate(Auth::user(), Conversation::findOrFail($data['conversation_id']), $data['type']);

        return response()->json(['id' => $call->id, 'type' => $call->type, 'status' => $call->status, 'url' => route('calls.show', $call)], 201);
    }

    /**
     * Appel entrant en attente pour moi.
     *
     * Filet de sécurité : la sonnerie passe normalement par le temps réel
     * (événement CallStarted sur le canal privé). Si Reverb n'est pas joignable,
     * ou si le navigateur vient d'ouvrir la page, le téléphone ne sonnerait
     * jamais. Le navigateur interroge donc aussi cette adresse régulièrement.
     */
    public function pending()
    {
        $me = Auth::user();

        $call = Call::where('is_room', false)
            ->where('status', 'ringing')
            ->where('created_at', '>', now()->subSeconds(CallService::RING_SECONDS))
            ->where('initiator_id', '!=', $me->id)
            ->whereHas('participants', fn ($q) => $q->where('user_id', $me->id)->where('status', 'invited'))
            ->with('initiator')
            ->latest('id')
            ->first();

        if (! $call) {
            return response()->json(['call' => null]);
        }

        return response()->json(['call' => [
            'id'              => $call->id,
            'type'            => $call->type,
            'duo'             => $call->conversation?->type === 'private',
            'conversation_id' => $call->conversation_id,
            'initiator'       => [
                'id'     => $call->initiator->id,
                'name'   => $call->initiator->full_name,
                'avatar' => $call->initiator->avatar_url,
            ],
        ]]);
    }

    /** Page d'appel (appelant ou appelé). « ?repondre=1 » : arrivée par le bouton Décrocher de la notification. */
    public function show(Request $request, Call $call)
    {
        abort_unless($this->isParticipant($call), 403);
        abort_if($call->is_room, 404);
        $repondre = $request->boolean('repondre') && $call->participants()->where('user_id', Auth::id())->where('status', 'invited')->exists();
        return view('calls.room', ['call' => $call, 'isRoom' => false, 'roomToken' => null, 'repondre' => $repondre]);
    }

    /** État de l'appel : l'appelant le consulte pendant la sonnerie, au cas où le temps réel serait coupé. */
    public function status(Call $call)
    {
        abort_unless($this->isParticipant($call), 403);
        return response()->json(['status' => $call->status]);
    }

    /** Bouton « Refuser » de la notification : lien signé, propre à une personne et à un appel, valable le temps de la sonnerie. */
    public function refuseFromNotification(Request $request, Call $call)
    {
        $this->calls->decline($call, User::findOrFail($request->integer('u')));
        return response()->json(['declined' => true]);
    }

    /** Jeton LiveKit pour rejoindre l'appel (publication audio/vidéo autorisée aux participants uniquement). */
    public function token(Request $request, Call $call)
    {
        abort_unless($this->livekit->isConfigured(), 503, 'Les appels ne sont pas encore disponibles.');
        $user = Auth::user();

        if ($call->is_room) {
            // Salon ouvert : le secret du lien fait office de droit d'entrée
            $request->validate(['room' => 'required|string']);
            abort_unless(hash_equals((string) $call->room_link_token, (string) $request->room), 403);
            abort_unless($call->status === 'active', 409, 'Ce salon est fermé.');
            $max = (int) config('services.livekit.call_room_max', 12);
            $deja = $call->participants()->where('user_id', $user->id)->where('status', 'joined')->exists();
            abort_if(! $deja && $call->participants()->where('status', 'joined')->count() >= $max, 409, 'Ce salon est complet.');
            $call->participants()->updateOrCreate(['user_id' => $user->id], ['status' => 'joined', 'joined_at' => now(), 'left_at' => null]);
        } else {
            abort_unless($this->isParticipant($call), 403);
            abort_unless(in_array($call->status, ['ringing', 'active'], true), 409, 'Cet appel est terminé.');
            $p = $call->participants()->where('user_id', $user->id)->first();
            // Pendant la sonnerie d'un appel à deux, l'appelé peut préparer la liaison, sans droit d'émettre ni de recevoir
            if ($request->boolean('preparation') && $p && $p->status === 'invited' && $call->status === 'ringing' && $call->conversation?->type === 'private') {
                return response()->json([
                    'url'   => $this->livekit->url(),
                    'token' => $this->livekit->waitingToken($user, $this->livekit->callRoom($call->id)),
                    'type'  => $call->type,
                ]);
            }
            // L'appelé ne peut entrer qu'après avoir décroché
            abort_unless($p && $p->status === 'joined', 403, 'Décrochez d\'abord.');
        }

        return response()->json([
            'url'   => $this->livekit->url(),
            'token' => $this->livekit->token($user, $this->livekit->callRoom($call->id), canPublish: true),
            'type'  => $call->type,
        ]);
    }

    public function join(Request $request, Call $call)
    {
        abort_if($call->is_room, 404);
        $this->calls->accept($call, Auth::user());
        // La liaison a été préparée pendant la sonnerie : ouvrir les droits d'émettre et de recevoir
        $admitted = $request->boolean('preparation')
            ? $this->livekit->admettre($this->livekit->callRoom($call->id), Auth::user())
            : null;
        return response()->json(['joined' => true, 'admitted' => $admitted, 'url' => route('calls.show', $call)]);
    }

    public function decline(Call $call)
    {
        $this->calls->decline($call, Auth::user());
        return response()->json(['declined' => true]);
    }

    public function end(Request $request, Call $call)
    {
        abort_unless($this->isParticipant($call), 403);
        // Diagnostic de la qualité : liaison directe ou par le serveur, temps d'aller-retour, attente après avoir décroché,
        // sortie du son. Aucune adresse. error_log : seul canal visible dans les journaux de production (LOG_LEVEL=error).
        if (in_array($request->input('voie'), ['direct', 'relais'], true)) {
            $borne = fn (string $cle) => min(60000, max(0, (int) $request->input($cle)));
            $sortie = in_array($request->input('sortie'), ['hp', 'ecouteur', 'bluetooth', 'filaire'], true) ? ' sortie='.$request->input('sortie') : '';
            $attente = $borne('delai') ? ' voix-apres-decrocher='.$borne('delai').'ms' : '';
            error_log(sprintf('[appel] n°%d %s voie=%s aller-retour=%dms%s%s', $call->id, $call->type, $request->input('voie'), $borne('rtt'), $attente, $sortie));
        }
        $this->calls->leave($call, Auth::user());
        return response()->json(['ended' => true]);
    }

    public function createRoom(Request $request)
    {
        $request->validate(['type' => 'nullable|in:audio,video']);
        abort_unless($this->livekit->isConfigured(), 503, 'Les appels ne sont pas encore disponibles.');
        $call = Call::create(['initiator_id' => Auth::id(), 'type' => $request->type ?? 'video', 'status' => 'active', 'is_room' => true, 'room_link_token' => Str::random(24), 'started_at' => now()]);
        $call->participants()->create(['user_id' => Auth::id(), 'status' => 'invited']);
        return response()->json(['room_url' => url('/rooms/'.$call->room_link_token), 'call_id' => $call->id], 201);
    }

    public function joinRoom(string $token)
    {
        $call = Call::where('room_link_token', $token)->where('is_room', true)->where('status', 'active')->firstOrFail();
        return view('calls.room', ['call' => $call, 'isRoom' => true, 'roomToken' => $token]);
    }

    private function isParticipant(Call $call): bool
    {
        return $call->initiator_id === Auth::id()
            || $call->participants()->where('user_id', Auth::id())->exists();
    }
}
