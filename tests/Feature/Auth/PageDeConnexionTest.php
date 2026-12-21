<?php

namespace Tests\Feature\Auth;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PageDeConnexionTest extends TestCase
{
    use RefreshDatabase;

    public function test_les_textes_de_la_page_de_connexion(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertSee('Problème de compte ? Va mettre un bonus à un Zt I-RESAM')
            ->assertDontSee('Avec ton mail et ton mot de passe')
            ->assertDontSee('Pas encore de compte ?');
    }

    public function test_la_touche_entree_envoie_le_formulaire_meme_hors_d_un_champ(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertSee('x-on:keydown.enter.window', false)
            ->assertSee('x-ref="formulaire"', false);
    }
}
