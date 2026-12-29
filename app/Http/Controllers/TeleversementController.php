<?php

namespace App\Http\Controllers;

use App\Services\MediaService;
use App\Support\Televersements;
use Illuminate\Http\Request;

/** Envoi d'un gros fichier par morceaux, avec reprise. Le fichier assemblé est ensuite joint à la publication. */
class TeleversementController extends Controller
{
    public function store(Request $request)
    {
        $data = $request->validate(['nom' => 'required|string|max:255']);
        $id = Televersements::ouvrir($request->user()->id, $data['nom']);
        abort_unless($id, 503, 'Envoi impossible pour le moment : réessayez dans quelques minutes.');

        return response()->json(['id' => $id, 'recu' => 0], 201);
    }

    public function show(Request $request, string $id)
    {
        abort_unless(Televersements::fiche($request->user()->id, $id), 404);

        return response()->json(['recu' => Televersements::recu($request->user()->id, $id)]);
    }

    /** Ajoute un morceau à la position annoncée ; une autre position renvoie 409 avec la position attendue. */
    public function morceau(Request $request, string $id)
    {
        $membre = $request->user()->id;
        $fiche = Televersements::fiche($membre, $id);
        abort_unless($fiche, 404);
        abort_if($fiche['fini'], 409, 'Envoi déjà terminé.');
        $position = (int) $request->query('position', -1);
        $taille = (int) $request->header('Content-Length', 0);
        abort_if($taille > Televersements::MORCEAU_MAX, 413, 'Morceau trop gros.');
        abort_if(Televersements::quotaAtteint($membre, $taille), 413, 'Trop de fichiers en attente de publication : publiez-les ou réessayez demain.');
        $maximum = MediaService::limits()['video'] * 1048576;

        $sortie = fopen(Televersements::chemin($membre, $id), 'r+b');
        flock($sortie, LOCK_EX);
        try {
            $recu = fstat($sortie)['size'];
            if ($position !== $recu) return response()->json(['recu' => $recu], 409);
            fseek($sortie, $recu);
            $entree = $request->getContent(true);
            $ecrit = stream_copy_to_stream($entree, $sortie, Televersements::MORCEAU_MAX + 1);
            if ($ecrit > Televersements::MORCEAU_MAX || $recu + $ecrit > $maximum) {
                ftruncate($sortie, $recu);
                abort(413, 'Ce fichier dépasse '.MediaService::limits()['video'].' Mo.');
            }
            // Morceau incomplet (connexion coupée) : on n'en garde rien, il sera renvoyé entier
            if ($taille > 0 && $ecrit < $taille) { ftruncate($sortie, $recu); $ecrit = 0; }

            return response()->json(['recu' => $recu + $ecrit]);
        } finally {
            flock($sortie, LOCK_UN);
            fclose($sortie);
        }
    }

    public function terminer(Request $request, string $id)
    {
        $membre = $request->user()->id;
        $fiche = Televersements::fiche($membre, $id);
        abort_unless($fiche, 404);
        $data = $request->validate(['taille' => 'required|integer|min:1', 'nom' => 'nullable|string|max:255']);
        $recu = Televersements::recu($membre, $id);
        if ($recu !== (int) $data['taille']) return response()->json(['recu' => $recu], 409);
        Televersements::noter($membre, $id, ['nom' => ! empty($data['nom']) ? basename($data['nom']) : $fiche['nom'], 'fini' => true]);

        return response()->json(['recu' => $recu]);
    }

    public function destroy(Request $request, string $id)
    {
        Televersements::supprimer($request->user()->id, $id);

        return response()->noContent();
    }
}
