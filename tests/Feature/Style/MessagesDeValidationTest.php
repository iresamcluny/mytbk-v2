<?php

namespace Tests\Feature\Style;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

/** Une règle sans traduction affichait « validation.regex », et un envoi de fichier raté une phrase en anglais. */
class MessagesDeValidationTest extends TestCase
{
    public function test_chaque_regle_de_laravel_a_son_message_en_francais(): void
    {
        $laravel = require base_path('vendor/laravel/framework/src/Illuminate/Translation/lang/en/validation.php');
        unset($laravel['custom'], $laravel['attributes']);

        $manquantes = array_diff(array_keys(Arr::dot($laravel)), array_keys(Arr::dot(require lang_path('fr/validation.php'))));

        $this->assertSame([], array_values($manquantes), 'À ajouter dans lang/fr/validation.php');
    }

    public function test_les_boutons_de_page_se_lisent_en_toutes_lettres(): void
    {
        // Lu par les lecteurs d'écran dans un attribut : « &laquo; » y serait épelé.
        $this->assertSame('Page précédente', __('pagination.previous'));
        $this->assertSame('Page suivante', __('pagination.next'));
    }

    public function test_une_date_a_venir_se_dit_en_francais(): void
    {
        $erreurs = Validator::make(['expire_le' => '2020-01-01'], ['expire_le' => 'date|after:today'])->errors();

        $this->assertSame('Le champ date d’expiration doit être une date après aujourd’hui.', $erreurs->first());
    }

    public function test_un_fichier_trop_lourd_se_dit_en_francais(): void
    {
        $erreurs = Validator::make(['files' => [UploadedFile::fake()->create('a.pdf', 3000)]], ['files.*' => 'max:2048'])->errors();

        $this->assertSame('Le fichier envoyé ne doit pas dépasser 2048 Ko.', $erreurs->first());
    }
}
