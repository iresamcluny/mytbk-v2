<?php

namespace App\Domaines\Droits;

use App\Domaines\Annuaire\Pg;
use App\Domaines\Reglages\Reglages;
use Illuminate\Support\Facades\Session;

/**
 * Mode PG / mode service (§ 2.2).
 *
 * - Mode PG (par défaut) : son compte, son solde.
 * - Mode service : les outils d'un de ses rôles (choisi dans un sélecteur).
 *   Pas de PIN : on est déjà connecté avec son compte.
 * - Retour automatique au mode PG après une période d'inactivité (réglage
 *   mode_service.inactivite_minutes), appliqué par le middleware
 *   RetourAutomatiqueModePg.
 *
 * L'état est gardé dans la session du navigateur.
 */
class ModeService
{
    private const CLE_ROLE = 'mode_service.membre_role_id';

    private const CLE_ACTIVITE = 'mode_service.derniere_activite';

    public function activer(Pg $pg, MembreRole $appartenance): void
    {
        if ($appartenance->pg_id !== $pg->id) {
            throw new DroitRefuse('Ce rôle n’est pas le tien.');
        }

        if (! $appartenance->donneUnModeService()) {
            throw new DroitRefuse('Ce rôle n’a pas de mode service.');
        }

        Session::put(self::CLE_ROLE, $appartenance->id);
        Session::put(self::CLE_ACTIVITE, now()->timestamp);
    }

    public function quitter(): void
    {
        Session::forget([self::CLE_ROLE, self::CLE_ACTIVITE]);
    }

    /** L'appartenance active en mode service, ou null en mode PG. */
    public function actif(?Pg $pg): ?MembreRole
    {
        $id = Session::get(self::CLE_ROLE);

        if (! $pg || ! $id) {
            return null;
        }

        // Le rôle, ou ses droits, ont pu lui être retirés entre-temps.
        $appartenance = app(AppartenancesEnMemoire::class)->de($pg)->firstWhere('id', (int) $id);
        if (! $appartenance?->donneUnModeService()) {
            $this->quitter();

            return null;
        }

        return $appartenance;
    }

    public function estEnModeService(): bool
    {
        return Session::has(self::CLE_ROLE);
    }

    /** À appeler à chaque requête : vrai si l'inactivité a dépassé le délai (et on est revenu en mode PG). */
    public function expirerSiInactif(): bool
    {
        if (! $this->estEnModeService()) {
            return false;
        }

        $limite = (int) Reglages::valeur('mode_service.inactivite_minutes') * 60;

        if (now()->timestamp - (int) Session::get(self::CLE_ACTIVITE, 0) > $limite) {
            $this->quitter();

            return true;
        }

        Session::put(self::CLE_ACTIVITE, now()->timestamp);

        return false;
    }
}
