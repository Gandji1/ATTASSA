<?php

namespace Tests\Unit;

use App\Services\WordFilterService;
use PHPUnit\Framework\TestCase;

/** Nettoyage de la liste saisie par l'administrateur (sans base de données). */
class WordFilterServiceTest extends TestCase
{
    public function test_normalise_nettoie_la_liste(): void
    {
        $this->assertSame(['sot', 'mot composé'], WordFilterService::normalise(['  SOT ', 'sot', '', 'Mot Composé', str_repeat('x', 61)]));
    }

    public function test_normalise_limite_le_nombre_de_mots(): void
    {
        $liste = array_map(fn ($i) => "mot$i", range(1, 800));
        $this->assertCount(WordFilterService::MAX_WORDS, WordFilterService::normalise($liste));
    }
}
