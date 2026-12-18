<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * Un bouton ne doit jamais recharger la page « comme si tout allait bien » quand le serveur a refusé l'action :
 * les vues passent par act() (qui affiche l'erreur) et pas par fetch(...).then(() => location.reload()).
 */
class VuesSansEchecSilencieuxTest extends TestCase
{
    public function test_aucune_vue_ne_recharge_apres_un_fetch_sans_verifier_la_reponse(): void
    {
        $fautives = [];
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(base_path('resources/views')));
        foreach ($it as $f) {
            if (! $f->isFile() || ! str_ends_with($f->getFilename(), '.blade.php')) continue;
            foreach (file($f->getPathname()) as $n => $ligne) {
                if (preg_match('/fetch\(.*\)\.then\(\(\)\s*=>\s*(location\.reload|window\.location)/', $ligne)
                    || preg_match("/\.then\(\(\)\s*=>\s*alert\('(Erreur|Sauvegardé)/", $ligne)) {
                    $fautives[] = str_replace(base_path().'/', '', $f->getPathname()).':'.($n + 1);
                }
            }
        }
        $this->assertSame([], $fautives, "Ces lignes ignorent la réponse du serveur :\n".implode("\n", $fautives));
    }
}
