<?php

namespace App\Domaines\Sondages;

use Illuminate\Support\Carbon;

/** La forme de la réponse attendue, comme dans un formulaire en ligne. */
enum FormatReponse: string
{
    /** Des choix proposés (un seul ou plusieurs, voir sondages.choix_multiple). */
    case Choix = 'choix';
    case Texte = 'texte';
    case Paragraphe = 'paragraphe';
    case Nombre = 'nombre';
    case Date = 'date';

    public function libre(): bool
    {
        return $this !== self::Choix;
    }

    public function longueurMax(): int
    {
        return $this === self::Paragraphe ? 1000 : 200;
    }

    /**
     * Met une réponse saisie sous sa forme gardée : texte nettoyé, nombre avec
     * un point, date « AAAA-MM-JJ ».
     *
     * @throws SondageRefuse
     */
    public function lire(string $saisie): string
    {
        $saisie = trim($saisie);
        if ($saisie === '') {
            return '';
        }

        if ($this === self::Nombre) {
            // \p{Z} : aussi les espaces insécables que met un téléphone ou un tableur (« 1 000 »).
            $nombre = str_replace(',', '.', (string) preg_replace('/\p{Z}+/u', '', $saisie));
            if (! preg_match('/^-?\d{1,12}(\.\d{1,4})?$/', $nombre)) {
                throw new SondageRefuse('Réponds par un nombre (par exemple 12 ou 12,5).');
            }

            return $nombre;
        }

        if ($this === self::Date) {
            if (! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $saisie, $m) || ! checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
                throw new SondageRefuse('Réponds par une date.');
            }

            return $saisie;
        }

        if (mb_strlen($saisie) > $this->longueurMax()) {
            throw new SondageRefuse('Ta réponse est trop longue ('.$this->longueurMax().' caractères au plus).');
        }

        return $saisie;
    }

    /** La réponse gardée, telle qu'on l'affiche. */
    public function afficher(string $valeur): string
    {
        return match ($this) {
            self::Nombre => str_replace('.', ',', $valeur),
            self::Date => Carbon::parse($valeur)->format('d/m/Y'),
            default => $valeur,
        };
    }
}
