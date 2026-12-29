<?php

namespace App\Http\Middleware;

use App\Support\Televersements;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;

/**
 * Remplace « _televersements[attachments.0] = identifiant » par le fichier déjà reçu par morceaux : la validation et la
 * publication le voient comme un fichier joint ordinaire. Il n'est effacé que si la publication réussit.
 */
class JoindreTeleversements
{
    public function handle(Request $request, Closure $next)
    {
        $envois = $request->input('_televersements');
        if (! is_array($envois) || ! $request->user()) return $next($request);

        $membre = $request->user()->id;
        $fichiers = $request->files->all();
        $joints = [];
        foreach (array_slice($envois, 0, 25, true) as $champ => $id) {
            abort_unless(is_string($id) && preg_match('/^(attachments|video|clips|media)(\.\d{1,2})?$/', (string) $champ), 422, 'Envoi invalide.');
            $fiche = Televersements::fiche($membre, $id);
            // 410 : l'application oublie cet envoi et le refait au prochain essai (serveur redémarré, envoi trop ancien)
            abort_unless($fiche && $fiche['fini'], 410, 'Le fichier envoyé n\'est plus disponible : touchez « Publier » à nouveau.');
            $chemin = Televersements::chemin($membre, $id);
            Arr::set($fichiers, $champ, new UploadedFile($chemin, $fiche['nom'], mime_content_type($chemin) ?: null, null, true));
            $joints[] = $id;
        }
        foreach ($fichiers as $nom => $valeur) {
            if (is_array($valeur)) ksort($fichiers[$nom]);
            $request->files->set($nom, $fichiers[$nom]);
        }
        (function () { $this->convertedFiles = null; })->call($request);   // Laravel gardait l'ancienne liste en mémoire
        $request->request->remove('_televersements');

        $reponse = $next($request);
        if ($reponse->getStatusCode() < 300) foreach ($joints as $id) Televersements::supprimer($membre, $id);

        return $reponse;
    }
}
