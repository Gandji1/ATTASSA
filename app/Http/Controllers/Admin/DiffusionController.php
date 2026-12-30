<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\EnvoyerDiffusion;
use App\Models\Diffusion;
use App\Models\User;
use App\Services\MessageEquipe;
use App\Support\Audit;
use App\Support\Pays;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Message à tous les membres : écrit une fois, reçu par chacun dans sa messagerie avec son nom. */
class DiffusionController extends Controller
{
    public function index(Request $request, MessageEquipe $messages)
    {
        $equipe = $messages->compte();
        $pays = $equipe
            ? Diffusion::destinataires($equipe->id, null)->whereNotNull('country')->selectRaw('country, count(*) as total')->groupBy('country')->orderByDesc('total')->pluck('total', 'country')
            : collect();

        return view('admin.messages.index', [
            'equipe'     => $equipe,
            'tous'       => $equipe ? Diffusion::destinataires($equipe->id, null)->count() : 0,
            'pays'       => $pays,
            'choisi'     => Pays::existe($request->query('country')) ? $request->query('country') : '',
            'historique' => Diffusion::with('author')->latest('id')->limit(15)->get(),
        ]);
    }

    public function store(Request $request, MessageEquipe $messages)
    {
        $data = $request->validate([
            'content' => 'required|string|max:2000',
            'country' => ['nullable', 'string', Rule::in(array_keys(Pays::INDICATIFS))],
            'greet'   => 'nullable|boolean',
        ], [], ['content' => 'message', 'country' => 'pays']);

        $equipe = $messages->compte();
        if (! $equipe) return back()->withInput()->with('error', __('Aucun compte super-administrateur actif pour envoyer le message.'));

        $country = $data['country'] ?? null;
        // Double clic ou page renvoyée : le même message ne part pas deux fois
        if (Diffusion::where('content', $data['content'])->where('country', $country)->where('created_at', '>', now()->subMinutes(5))->exists()) {
            return redirect()->route('admin.messages.index')->with('error', __('Ce message vient déjà d\'être envoyé.'));
        }

        $total = Diffusion::destinataires($equipe->id, $country)->count();
        if (! $total) return back()->withInput()->with('error', __('Aucun membre à qui envoyer ce message.'));

        $diffusion = Diffusion::create([
            'sender_id' => $equipe->id, 'author_id' => $request->user()->id, 'content' => $data['content'],
            'country' => $country, 'greet' => (bool) ($data['greet'] ?? false), 'total' => $total,
        ]);
        Audit::log('members_message', null, ['destinataires' => $total, 'pays' => $country]);
        EnvoyerDiffusion::dispatch($diffusion->id);

        return redirect()->route('admin.messages.index')->with('success', __('Message en cours d\'envoi à :n membres.', ['n' => $total]));
    }
}
