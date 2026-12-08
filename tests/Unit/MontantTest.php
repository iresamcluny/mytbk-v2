<?php

namespace Tests\Unit;

use App\Domaines\Argent\Montant;
use PHPUnit\Framework\TestCase;

class MontantTest extends TestCase
{
    public function test_formater(): void
    {
        $this->assertSame('12,50 €', Montant::formater(1250));
        $this->assertSame('−4,50 €', Montant::formater(-450));
        $this->assertSame('0,05 €', Montant::formater(5));
        $this->assertSame('1 234,00 €', Montant::formater(123400));
    }

    public function test_lire_sans_jamais_passer_par_un_float(): void
    {
        $this->assertSame(1250, Montant::lire('12,50'));
        $this->assertSame(1250, Montant::lire('12.5'));
        $this->assertSame(1200, Montant::lire('12'));
        $this->assertSame(-450, Montant::lire('-4,50 €'));
        $this->assertSame(1990, Montant::lire('19,90'));
        $this->assertNull(Montant::lire('12,505'));
        $this->assertNull(Montant::lire('douze'));
    }
}
