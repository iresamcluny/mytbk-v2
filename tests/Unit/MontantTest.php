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

    public function test_un_montant_demesure_est_illisible_et_ne_plante_pas(): void
    {
        // Avant : (int) '99999999999999999' * 100 devenait un float, et le
        // type de retour ?int faisait une erreur 500 sur tout écran de saisie.
        $this->assertNull(Montant::lire('99999999999999999'));
        $this->assertNull(Montant::lire('9999999999999999999999999999,99'));
        $this->assertSame(99999999999, Montant::lire('999999999,99'));
    }

    public function test_les_espaces_insecables_d_un_telephone_sont_ignores(): void
    {
        $this->assertSame(100050, Montant::lire("1\u{00A0}000,50"));
        $this->assertSame(100050, Montant::lire("1\u{202F}000,50 €"));
        $this->assertSame(100050, Montant::lire("1\u{2009}000,50"));
    }
}
