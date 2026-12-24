<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /**
     * Le client HTTP de test annonce « en-us » par défaut : les tests vérifient l'interface française,
     * donc on demande le français comme le ferait un visiteur de la zone (SetLocale lit cet en-tête).
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->withHeader('Accept-Language', 'fr-FR,fr;q=0.9');
    }
}
