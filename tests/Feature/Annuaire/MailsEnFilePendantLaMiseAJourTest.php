<?php

namespace Tests\Feature\Annuaire;

use App\Domaines\Annuaire\BienvenueNotification;
use App\Domaines\Annuaire\Pg;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Un mail de bienvenue mis dans la file AVANT une mise à jour n'a pas les
 * propriétés ajoutées depuis : le worker relit l'objet tel qu'il a été gardé.
 * Il doit partir quand même.
 */
class MailsEnFilePendantLaMiseAJourTest extends TestCase
{
    use RefreshDatabase;

    public function test_un_mail_de_bienvenue_garde_dans_la_file_avant_la_mise_a_jour_part_quand_meme(): void
    {
        $pg = Pg::factory()->create(['prenom' => 'Camille']);

        // Ce que la file gardait : l'objet sans « renvoi », qui n'existait pas.
        $classe = BienvenueNotification::class;
        $ancien = unserialize('O:'.strlen($classe).':"'.$classe.'":1:{s:2:"id";s:4:"abcd";}');

        $mail = $ancien->toMail($pg);

        $this->assertSame('Ton compte MyTBK vient d’être créé.', $mail->introLines[0]);
    }
}
