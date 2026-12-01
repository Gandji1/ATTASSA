<?php
namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class GamesController extends Controller
{
    // Catalogue de jeux (iframe intégrables via API partenaires)
    private array $catalog = [
        ['id'=>'chess',      'name'=>'Échecs',           'description'=>'Jouez aux échecs contre vos amis',      'icon'=>'https://img.icons8.com/color/96/chess.png',           'players'=>12450, 'url'=>'https://lichess.org/embed'],
        ['id'=>'crossword',  'name'=>'Mots croisés',     'description'=>'Testez votre vocabulaire',               'icon'=>'https://img.icons8.com/color/96/crossword.png',       'players'=>8320,  'url'=>null],
        ['id'=>'quiz',       'name'=>'Quiz Afrique',     'description'=>'Culture générale sur l\'Afrique',        'icon'=>'https://img.icons8.com/color/96/quiz.png',            'players'=>23100, 'url'=>null],
        ['id'=>'puzzle',     'name'=>'Puzzle',           'description'=>'Puzzles photos de vos amis',             'icon'=>'https://img.icons8.com/color/96/puzzle.png',          'players'=>5670,  'url'=>null],
        ['id'=>'trivia',     'name'=>'Trivia',           'description'=>'Questions et réponses en temps réel',    'icon'=>'https://img.icons8.com/color/96/test-passed.png',     'players'=>18930, 'url'=>null],
        ['id'=>'ludo',       'name'=>'Ludo',             'description'=>'Le classique jeu de plateau africain',   'icon'=>'https://img.icons8.com/color/96/dice.png',            'players'=>34200, 'url'=>null],
    ];

    public function index()
    {
        $user           = Auth::user();
        $games          = $this->catalog;
        $recentActivity = collect(); // À connecter à un vrai système d'activité

        return view('games.index', compact('games', 'recentActivity'));
    }

    public function play(string $gameId)
    {
        $game = collect($this->catalog)->firstWhere('id', $gameId);
        abort_unless($game, 404);

        return view('games.play', compact('game'));
    }

    public function challenge(Request $request)
    {
        $request->validate(['game_id' => 'required|string', 'user_id' => 'required|exists:users,id']);
        $target = \App\Models\User::findOrFail($request->user_id);
        // Envoyer notif de défi
        // $target->notify(new \App\Notifications\GameChallenge(Auth::user(), $request->game_id));
        return response()->json(['challenged' => true]);
    }
}
