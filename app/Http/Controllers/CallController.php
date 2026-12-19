<?php
namespace App\Http\Controllers;

use App\Models\Call;
use App\Models\Conversation;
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

    /** Page d'appel (appelant ou appelé). */
    public function show(Call $call)
    {
        abort_unless($this->isParticipant($call), 403);
        abort_if($call->is_room, 404);
        return view('calls.room', ['call' => $call, 'isRoom' => false, 'roomToken' => null]);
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
            // L'appelé ne peut entrer qu'après avoir décroché
            abort_unless($p && $p->status === 'joined', 403, 'Décrochez d\'abord.');
        }

        return response()->json([
            'url'   => $this->livekit->url(),
            'token' => $this->livekit->token($user, $this->livekit->callRoom($call->id), canPublish: true),
            'type'  => $call->type,
        ]);
    }

    public function join(Call $call)
    {
        abort_if($call->is_room, 404);
        $this->calls->accept($call, Auth::user());
        return response()->json(['joined' => true, 'url' => route('calls.show', $call)]);
    }

    public function decline(Call $call)
    {
        $this->calls->decline($call, Auth::user());
        return response()->json(['declined' => true]);
    }

    public function end(Call $call)
    {
        abort_unless($this->isParticipant($call), 403);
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
