<?php

namespace App\Http\Controllers;

use App\Models\GameRoom;
use App\Models\User;
use App\Notifications\GameRoomInvited;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Jeux d'arcade jouables dans le navigateur : course de voitures et football.
 * Seul, contre l'ordinateur ; à deux, en invitant un ami (les deux joueurs se retrouvent en temps réel dans une salle).
 * Pas de mise d'argent : le jeu est un divertissement.
 */
class ArcadeController extends Controller
{
    private const MAX_OPEN_INVITES = 5;
    public const INVITE_MINUTES = 60;

    public function show(string $game)
    {
        abort_unless(isset(GameRoom::GAMES[$game]), 404);
        return view('games.arcade', ['game' => $game, 'gameName' => GameRoom::GAMES[$game]] + $this->lobby());
    }

    public function invite(Request $request)
    {
        $data = $request->validate([
            'game'    => 'required|in:'.implode(',', array_keys(GameRoom::GAMES)),
            'user_id' => 'required|integer|exists:users,id',
            'laps'    => 'nullable|integer|in:1,3,5',
            'minutes' => 'nullable|integer|in:2,3,5',
        ]);
        $me = Auth::user();
        $target = User::findOrFail($data['user_id']);

        abort_if($target->id === $me->id, 422, 'Vous ne pouvez pas vous inviter vous-même.');
        abort_unless($me->friends()->where('users.id', $target->id)->exists(), 403, 'Vous ne pouvez inviter que vos amis.');
        abort_if($me->hasBlockedUser($target) || $target->hasBlockedUser($me), 403);
        abort_if(GameRoom::where('host_id', $me->id)->where('status', 'waiting')->where('expires_at', '>', now())->count() >= self::MAX_OPEN_INVITES,
            429, 'Trop d\'invitations en attente : attendez des réponses.');

        $room = GameRoom::create([
            'game' => $data['game'], 'host_id' => $me->id, 'guest_id' => $target->id,
            'settings' => $data['game'] === 'race' ? ['laps' => (int) ($data['laps'] ?? 3)] : ['minutes' => (int) ($data['minutes'] ?? 3)],
            'expires_at' => now()->addMinutes(self::INVITE_MINUTES),
        ]);
        $target->notify(new GameRoomInvited($me, $room));

        return response()->json(['room_id' => $room->id, 'url' => route('games.rooms.show', $room)], 201);
    }

    public function room(GameRoom $room)
    {
        abort_unless($room->hasPlayer(Auth::id()), 403);
        $room->load('host', 'guest');
        $moi = Auth::id();
        return view('games.room', [
            'room' => $room, 'isHost' => $room->host_id === $moi, 'opponent' => $room->opponentOf($moi), 'status' => $room->effectiveStatus(),
        ]);
    }

    public function accept(GameRoom $room)
    {
        abort_unless($room->guest_id === Auth::id(), 403);
        abort_unless($room->effectiveStatus() === 'waiting', 409, 'Cette invitation n\'est plus valable.');
        $room->update(['status' => 'playing', 'started_at' => now()]);
        $room->host->notify(new GameRoomInvited(Auth::user(), $room, 'accepted'));
        return response()->json(['status' => 'playing']);
    }

    public function decline(GameRoom $room)
    {
        abort_unless($room->guest_id === Auth::id(), 403);
        abort_unless($room->effectiveStatus() === 'waiting', 409, 'Cette invitation n\'est plus valable.');
        $room->update(['status' => 'declined']);
        $room->host->notify(new GameRoomInvited(Auth::user(), $room, 'declined'));
        return response()->json(['status' => 'declined']);
    }

    /** Statut de la salle (l'hôte attend l'acceptation de son ami : filet de sécurité si le temps réel est coupé). */
    public function status(GameRoom $room)
    {
        abort_unless($room->hasPlayer(Auth::id()), 403);
        return response()->json(['status' => $room->effectiveStatus(), 'winner_id' => $room->winner_id]);
    }

    /**
     * Chaque joueur annonce son résultat (course : temps total ou null s'il n'a pas fini ; football : buts marqués/encaissés).
     * Le vainqueur est fixé quand les deux ont répondu ; un joueur qui abandonne laisse la victoire à l'autre au bout d'un délai.
     */
    public function result(Request $request, GameRoom $room)
    {
        abort_unless($room->hasPlayer(Auth::id()), 403);
        abort_unless(in_array($room->status, ['playing', 'finished'], true), 409);
        $data = $request->validate([
            'time_ms' => 'nullable|integer|min:1000|max:3600000',   // course
            'goals_for' => 'nullable|integer|min:0|max:99',          // football
            'goals_against' => 'nullable|integer|min:0|max:99',
            'quit' => 'nullable|boolean',
        ]);

        return DB::transaction(function () use ($room, $data) {
            $room = GameRoom::lockForUpdate()->findOrFail($room->id);
            if ($room->status === 'finished') return response()->json(['status' => 'finished', 'winner_id' => $room->winner_id]);

            $results = $room->results ?? [];
            $results[(string) Auth::id()] = $data + ['at' => now()->toIso8601String()];
            $room->results = $results;

            $winner = $this->decide($room, $results);
            if ($winner !== false) {
                $room->fill(['status' => 'finished', 'winner_id' => $winner, 'finished_at' => now()]);
            }
            $room->save();
            return response()->json(['status' => $room->status, 'winner_id' => $room->winner_id]);
        });
    }

    /** @return int|null|false  identifiant du vainqueur, null = égalité, false = pas encore décidé */
    private function decide(GameRoom $room, array $results): int|null|false
    {
        $h = $results[(string) $room->host_id] ?? null;
        $g = $results[(string) $room->guest_id] ?? null;

        // Abandon d'un joueur : l'autre gagne tout de suite
        if ($h && ! empty($h['quit'])) return $room->guest_id;
        if ($g && ! empty($g['quit'])) return $room->host_id;
        if (! $h || ! $g) return false;

        if ($room->game === 'race') {
            $th = $h['time_ms'] ?? null; $tg = $g['time_ms'] ?? null;
            if ($th && $tg) return $th === $tg ? null : ($th < $tg ? $room->host_id : $room->guest_id);
            if ($th) return $room->host_id;
            if ($tg) return $room->guest_id;
            return null;
        }
        // Football : le score de l'hôte fait foi (c'est lui qui fait tourner le match) ; on recoupe avec celui de l'invité
        $hf = (int) ($h['goals_for'] ?? 0); $ha = (int) ($h['goals_against'] ?? 0);
        return $hf === $ha ? null : ($hf > $ha ? $room->host_id : $room->guest_id);
    }

    private function lobby(): array
    {
        $me = Auth::user();
        return [
            'friends'  => $me->friends()->orderBy('first_name')->limit(200)->get(['users.id', 'users.first_name', 'users.last_name', 'users.username', 'users.avatar']),
            'received' => GameRoom::with('host')->where('guest_id', $me->id)->where('status', 'waiting')->where('expires_at', '>', now())->latest()->get(),
            'history'  => GameRoom::with('host', 'guest')->where(fn ($q) => $q->where('host_id', $me->id)->orWhere('guest_id', $me->id))->latest()->limit(15)->get(),
        ];
    }
}
