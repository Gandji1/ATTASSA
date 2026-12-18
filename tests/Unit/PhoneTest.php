<?php

namespace Tests\Unit;

use App\Support\Phone;
use Tests\TestCase;

class PhoneTest extends TestCase
{
    public function test_forme_canonique(): void
    {
        config(['app.phone_country_code' => '229']);
        foreach (['+229 01 97 44 15 42', '0197441542', '01-97-44-15-42', '00229 01 97 44 15 42', '2290197441542', '+229(01)97.44.15.42'] as $in) {
            $this->assertSame('+2290197441542', Phone::normalize($in), $in);
        }
        $this->assertSame('+22507123456', Phone::normalize('+225 07 12 34 56'));
    }

    public function test_indicatif_du_site_configurable(): void
    {
        config(['app.phone_country_code' => '225']);
        $this->assertSame('+2250712345678', Phone::normalize('07 12 34 56 78'));
    }

    public function test_saisies_invalides(): void
    {
        foreach (['', '  ', 'abc', '12', '+12', 'tel: 0197441542', str_repeat('9', 20)] as $in) {
            $this->assertNull(Phone::normalize($in), (string) $in);
        }
    }

    public function test_candidats_de_recherche(): void
    {
        config(['app.phone_country_code' => '229']);
        $c = Phone::candidates('01 97 44 15 42');
        $this->assertSame('+2290197441542', $c[0]);
        $this->assertContains('0197441542', $c);
        $this->assertSame([], Phone::candidates(''));
    }
}
