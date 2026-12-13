<?php

namespace Tests\Feature\Micromarche;

use App\Domaines\Micromarche\CodeBarres128;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

/**
 * Le Code 128 des articles sans code-barres du micromarché. Les modules
 * attendus viennent d'un encodeur indépendant (python-barcode) : le départ B,
 * les caractères, la somme de contrôle modulo 103, puis l'arrêt.
 */
class CodeBarres128Test extends TestCase
{
    public function test_les_modules_sont_ceux_d_un_encodeur_de_reference(): void
    {
        $this->assertSame(
            '11010010000101110110001011101100010110001110100110111001001110011011001110010111101000101100011101011',
            CodeBarres128::modules('MMK-12'),
        );
        $this->assertSame('1101001000010100011000100010110001100011101011', CodeBarres128::modules('A'));
    }

    public function test_un_code_commence_par_le_depart_b_et_finit_par_l_arret(): void
    {
        $modules = CodeBarres128::modules('MMK-7');

        $this->assertStringStartsWith('11010010000', $modules);
        $this->assertStringEndsWith('1100011101011', $modules);
        // 11 modules par caractère (départ, 5 caractères, contrôle) + 13 pour l'arrêt.
        $this->assertSame(11 * 7 + 13, strlen($modules));
        $this->assertMatchesRegularExpression('/^[01]+$/', $modules);
    }

    public function test_le_svg_a_une_marge_blanche_et_un_texte_pour_les_lecteurs_d_ecran(): void
    {
        $svg = CodeBarres128::svg('MMK-12');

        $this->assertStringContainsString('viewBox="0 0 '.(strlen(CodeBarres128::modules('MMK-12')) + 20).' 60"', $svg);
        $this->assertStringContainsString('aria-label="Code-barres MMK-12"', $svg);
        $this->assertStringContainsString('<path d="M10 0h', $svg);
    }

    public function test_un_caractere_impossible_est_refuse(): void
    {
        $this->expectException(InvalidArgumentException::class);
        CodeBarres128::modules("é\u{0}");
    }

    public function test_un_code_vide_est_refuse(): void
    {
        $this->expectException(InvalidArgumentException::class);
        CodeBarres128::modules('');
    }
}
