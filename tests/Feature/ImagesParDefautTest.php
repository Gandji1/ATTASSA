<?php

namespace Tests\Feature;

use Tests\TestCase;

/** Toute image par défaut référencée par une vue ou un modèle existe, et son extension correspond à son contenu. */
class ImagesParDefautTest extends TestCase
{
    public function test_les_images_par_defaut_referencees_existent_et_ont_la_bonne_extension(): void
    {
        $fichiers = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(base_path('resources/views')));
        $sources = [];
        foreach ($fichiers as $f) { if ($f->isFile()) $sources[] = $f->getPathname(); }
        foreach (glob(base_path('app/Models/*.php')) as $m) { $sources[] = $m; }

        $refs = [];
        foreach ($sources as $src) {
            preg_match_all('#images/(default-[a-z\-]+\.[a-z]+|placeholder\.[a-z]+)#', file_get_contents($src), $m);
            foreach ($m[1] as $img) { $refs[$img] = basename($src); }
        }
        $this->assertNotEmpty($refs);
        foreach ($refs as $img => $utilise) {
            $chemin = public_path("images/{$img}");
            $this->assertFileExists($chemin, "{$img} (référencée dans {$utilise}) est introuvable");
            $contenu = file_get_contents($chemin);
            $estSvg = str_contains(substr($contenu, 0, 300), '<svg');
            $this->assertSame(str_ends_with($img, '.svg'), $estSvg, "{$img} : l'extension ne correspond pas au contenu (un SVG nommé .png ne s'affiche pas)");
        }
    }
}
