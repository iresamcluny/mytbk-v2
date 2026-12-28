<?php

namespace App\Domaines\Annuaire;

use App\Domaines\Historique\Historique;
use InvalidArgumentException;

/**
 * Le numéro de téléphone d'un PG, pour l'annuaire. Facultatif.
 *
 * Qui le voit : tout PG connecté, sauf si le PG l'a masqué (choix à valider
 * par Adrien, voir docs/rgpd.md). Cette règle est dans UNE seule méthode,
 * Telephone::visible(), pour la changer en un seul endroit.
 *
 * L'historique note « modifié » ou « effacé », jamais le numéro.
 */
class Telephone
{
    /** Met en forme (« 06 12 34 56 78 » reste tel quel) et refuse ce qui n'est pas un numéro. */
    public function normaliser(?string $saisie): ?string
    {
        // Un numéro copié depuis les contacts d'un téléphone arrive souvent entouré de
        // caractères invisibles (sens d'écriture) et avec des espaces insécables.
        $numero = trim((string) preg_replace(['/\p{Cf}+/u', '/\p{Z}+/u'], ['', ' '], (string) $saisie));
        if ($numero === '') {
            return null;
        }

        if (! preg_match('/^\+?[0-9 .()\-]+$/D', $numero) || ! preg_match('/^\+?(?:\D*\d){6,15}\D*$/D', $numero)) {
            throw new InvalidArgumentException('Ce numéro n’est pas valide (exemple : 06 12 34 56 78 ou +33 6 12 34 56 78).');
        }

        return preg_replace('/\s+/', ' ', $numero);
    }

    public function enregistrer(Pg $pg, ?string $saisie, bool $masque, ?int $auteurPgId = null): void
    {
        $numero = $this->normaliser($saisie);
        $ancien = $pg->telephone;
        $ancienMasque = (bool) $pg->telephone_masque;

        $pg->forceFill(['telephone' => $numero, 'telephone_masque' => $masque])->save();

        if ($ancien !== $numero) {
            Historique::noter($numero === null ? 'annuaire.telephone_efface' : 'annuaire.telephone_modifie', $pg, [], $auteurPgId);
        }
        if ($ancienMasque !== $masque) {
            Historique::noter($masque ? 'annuaire.telephone_masque' : 'annuaire.telephone_affiche', $pg, [], $auteurPgId);
        }
    }

    /** Le numéro à montrer dans l'annuaire, ou null s'il n'y en a pas ou s'il est masqué. */
    public function visible(Pg $pg): ?string
    {
        if ($pg->anonymise_le || $pg->telephone_masque) {
            return null;
        }

        return $pg->telephone ?: null;
    }
}
