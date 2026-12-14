<?php

namespace Tests\Feature\Harpags;

use App\Domaines\Harpags\EcritureCsv;
use Tests\TestCase;

/**
 * Un export CSV s'ouvre dans un tableur : un texte saisi par quelqu'un
 * (motif, libellé, nom) ne doit jamais y devenir une formule.
 */
class EcritureCsvTest extends TestCase
{
    public function test_un_texte_qui_ressemble_a_une_formule_est_neutralise(): void
    {
        foreach (['=1+1', '+33 6', '-cmd', '@SOMME(A1)', '  =1+1', "\t=1+1", "\r=1+1", "\n=1+1"] as $texte) {
            $this->assertSame('"\''.$texte.'"', EcritureCsv::cellule($texte), 'Pas neutralisé : '.json_encode($texte));
        }
    }

    public function test_un_nombre_et_un_texte_normal_restent_tels_quels(): void
    {
        $this->assertSame('"-25,00"', EcritureCsv::cellule('-25,00'));
        $this->assertSame('"12"', EcritureCsv::cellule('12'));
        $this->assertSame('""', EcritureCsv::cellule(''));
        $this->assertSame('"Fût de blonde"', EcritureCsv::cellule('Fût de blonde'));
        $this->assertSame('"a = b"', EcritureCsv::cellule('a = b'));
        $this->assertSame('"dit ""bonjour"""', EcritureCsv::cellule('dit "bonjour"'));
    }
}
