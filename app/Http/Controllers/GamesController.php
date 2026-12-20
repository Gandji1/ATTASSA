<?php
namespace App\Http\Controllers;

use App\Models\GameChallenge;
use App\Models\User;
use App\Services\Games\LichessClient;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Jeux : course de voitures et football (voir ArcadeController), échecs joués sur Lichess entre amis. Aucun faux compteur, aucun jeu fictif.
 */
class GamesController extends Controller
{
    private const MAX_OPEN_CHALLENGES = 5;
    private const TIME_CONTROLS = [1, 3, 5, 10, 15, 30];

    public function index()
    {
        $games = [
            ['id' => 'race', 'name' => 'Course de voitures', 'icon' => '🏎️', 'bg' => 'linear-gradient(135deg,#ef4444,#7c2d12)', 'url' => route('games.race'),
             'description' => 'Pilote sur un circuit, dérape dans les virages et bats tes amis en direct.', 'tag' => 'Seul ou à deux'],
            ['id' => 'football', 'name' => 'Football', 'icon' => '⚽', 'bg' => 'linear-gradient(135deg,#16a34a,#14532d)', 'url' => route('games.football'),
             'description' => 'Match 3 contre 3 : dribble, tire, marque. Invite un ami pour un vrai duel.', 'tag' => 'Seul ou à deux'],
            ['id' => 'chess', 'name' => 'Échecs', 'icon' => '♟️', 'bg' => 'linear-gradient(135deg,#475569,#0f172a)', 'url' => route('games.play', 'chess'),
             'description' => 'Défie un ami pour une partie sur Lichess (gratuit, sans inscription).', 'tag' => 'À deux'],
        ];
        return view('games.index', ['games' => $games] + $this->lobbyData());
    }

    public function play(string $gameId)
    {
        abort_unless($gameId === 'chess', 404);
        return view('games.play', ['game' => ['id' => 'chess', 'name' => 'Échecs']] + $this->lobbyData());
    }

    public function challenge(Request $request, LichessClient $lichess)
    {
        $data = $request->validate([
            'game_id'           => 'nullable|in:chess',
            'user_id'           => 'required|integer|exists:users,id',
            'time_minutes'      => 'nullable|integer|in:'.implode(',', self::TIME_CONTROLS),
            'increment_seconds' => 'nullable|integer|in:0,1,2,3,5,10',
        ]);
        $me     = Auth::user();
        $target = User::findOrFail($data['user_id']);

        abort_if($target->id === $me->id, 422, 'Vous ne pouvez pas vous défier vous-même.');
        abort_unless($me->friends()->where('users.id', $target->id)->exists(), 403, 'Vous ne pouvez défier que vos amis.');
        abort_if($me->hasBlockedUser($target) || $target->hasBlockedUser($me), 403);
        abort_if(GameChallenge::where('challenger_id', $me->id)->where('status', 'pending')->where('expires_at', '>', now())->count() >= self::MAX_OPEN_CHALLENGES,
            429, 'Trop de défis en attente : attendez des réponses avant d\'en lancer d\'autres.');
        abort_if(GameChallenge::where('challenger_id', $me->id)->where('opponent_id', $target->id)->where('status', 'pending')->where('expires_at', '>', now())->exists(),
            422, 'Un défi est déjà en attente pour cet ami.');

        $minutes = (int) ($data['time_minutes'] ?? 10);
        $incr    = (int) ($data['increment_seconds'] ?? 0);

        try {
            $partie = $lichess->openChallenge($minutes, $incr, 86400);
        } catch (\Throwable $e) {
            report($e);
            return response()->json(['message' => 'Lichess est momentanément injoignable. Réessayez dans quelques minutes.'], 502);
        }

        // Le défieur joue les blancs, l'ami les noirs.
        $challenge = GameChallenge::create([
            'challenger_id' => $me->id, 'opponent_id' => $target->id, 'external_id' => $partie['id'],
            'challenger_url' => $partie['white_url'], 'opponent_url' => $partie['black_url'],
            'time_minutes' => $minutes, 'increment_seconds' => $incr, 'expires_at' => now()->addDay(),
        ]);
        $target->notify(new \App\Notifications\GameChallenge($me, $challenge));

        return response()->json(['challenge_id' => $challenge->id, 'url' => $challenge->challenger_url], 201);
    }

    public function show(GameChallenge $challenge)
    {
        $me = Auth::id();
        abort_unless(in_array($me, [$challenge->challenger_id, $challenge->opponent_id], true), 403);
        return view('games.challenge', ['challenge' => $challenge->load('challenger', 'opponent'), 'isOpponent' => $challenge->opponent_id === $me]);
    }

    public function accept(GameChallenge $challenge)
    {
        abort_unless($challenge->opponent_id === Auth::id(), 403);
        abort_unless($challenge->status === 'pending', 409, 'Ce défi n\'est plus en attente.');
        abort_if($challenge->isExpired(), 410, 'Ce défi a expiré.');

        $challenge->update(['status' => 'accepted', 'responded_at' => now()]);
        $challenge->challenger->notify(new \App\Notifications\GameChallenge(Auth::user(), $challenge, 'accepted'));
        return response()->json(['url' => $challenge->opponent_url]);
    }

    public function decline(GameChallenge $challenge)
    {
        abort_unless($challenge->opponent_id === Auth::id(), 403);
        abort_unless($challenge->status === 'pending', 409, 'Ce défi n\'est plus en attente.');

        $challenge->update(['status' => 'declined', 'responded_at' => now()]);
        $challenge->challenger->notify(new \App\Notifications\GameChallenge(Auth::user(), $challenge, 'declined'));
        return response()->json(['declined' => true]);
    }

    private function lobbyData(): array
    {
        $me = Auth::user();
        return [
            'friends'   => $me->friends()->orderBy('first_name')->limit(200)->get(['users.id', 'users.first_name', 'users.last_name', 'users.username', 'users.avatar']),
            'received'  => GameChallenge::with('challenger')->where('opponent_id', $me->id)->where('status', 'pending')->where('expires_at', '>', now())->latest()->get(),
            'history'   => GameChallenge::with('challenger', 'opponent')->where(fn ($q) => $q->where('challenger_id', $me->id)->orWhere('opponent_id', $me->id))->latest()->limit(20)->get(),
            'timeControls' => self::TIME_CONTROLS,
        ];
    }
}
