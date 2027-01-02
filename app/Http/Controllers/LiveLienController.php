<?php

namespace App\Http\Controllers;

use App\Events\LiveSignal;
use App\Models\Live;
use App\Services\Live\LienDiffuse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

/** Lien diffusé dans un live : l'animateur le lance, commande la lecture et le retire ; les spectateurs suivent. */
class LiveLienController extends Controller
{
    public function store(Request $request, Live $live, LienDiffuse $liens)
    {
        $this->animateur($live);
        $data = $request->validate(['url' => 'required|string|max:2000']);
        $lien = $liens->analyser($data['url']);
        if ($lien['title'] !== '') $lien['title'] = app(\App\Services\WordFilterService::class)->apply($lien['title'], 'url');

        $live->update([
            'lien' => $lien + ['id' => Str::random(8), 'playing' => true, 'position' => $lien['start'], 'at' => microtime(true)],
            'liens' => array_slice(array_merge((array) $live->liens, [[
                'url' => $lien['url'], 'title' => $lien['title'] ?: $lien['provider'], 'provider' => $lien['provider'],
                't' => $live->started_at ? max(0, (int) $live->started_at->diffInSeconds(now())) : 0,
            ]]), -50),
        ]);

        return $this->diffuser($live);
    }

    /** Lecture, pause ou saut de l'animateur, et rappel régulier de sa position. */
    public function update(Request $request, Live $live)
    {
        $this->animateur($live);
        $data = $request->validate(['id' => 'required|string|max:20', 'playing' => 'required|boolean', 'position' => 'required|numeric|min:0|max:864000']);
        // Un rappel parti avant un changement de lien ne doit pas s'appliquer au nouveau
        abort_unless(($live->lien['id'] ?? null) === $data['id'], 409, 'Ce lien n\'est plus diffusé.');
        $live->update(['lien' => array_merge($live->lien, ['playing' => (bool) $data['playing'], 'position' => round((float) $data['position'], 2), 'at' => microtime(true)])]);

        return $this->diffuser($live);
    }

    public function destroy(Live $live)
    {
        $this->animateur($live);
        $live->update(['lien' => null]);

        return $this->diffuser($live);
    }

    private function animateur(Live $live): void
    {
        abort_unless($live->user_id === Auth::id(), 403, 'Seul l\'animateur peut diffuser un lien.');
        abort_unless($live->status === 'live', 409, 'Le live n\'est pas en cours.');
    }

    private function diffuser(Live $live)
    {
        $etat = LienDiffuse::etat($live);
        broadcast(new LiveSignal($live, 'lien', ['lien' => $etat]));

        return response()->json(['lien' => $etat]);
    }
}
