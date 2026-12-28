<?php

namespace Tests\Feature\Annuaire;

use App\Domaines\Annuaire\Telephone;
use InvalidArgumentException;
use Tests\TestCase;

class TelephoneTest extends TestCase
{
    /** Copié depuis les contacts d'un téléphone : caractères invisibles autour, espaces insécables dedans. */
    public function test_un_numero_copie_depuis_les_contacts_est_accepte(): void
    {
        $this->assertSame('+33 6 12 34 56 78', app(Telephone::class)->normaliser("\u{202A}+33\u{00A0}6\u{202F}12 34 56 78\u{202C}"));
        $this->assertSame('06 12 34 56 78', app(Telephone::class)->normaliser(' 06 12 34 56 78 '));
    }

    public function test_ce_qui_n_est_pas_un_numero_reste_refuse(): void
    {
        $this->expectException(InvalidArgumentException::class);
        app(Telephone::class)->normaliser('06 12 <b>');
    }
}
