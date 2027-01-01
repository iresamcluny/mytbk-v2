<?php

namespace App\Domaines\Droits;

use App\Domaines\Annuaire\Pg;
use App\Domaines\Pians\Pians;
use App\Domaines\Reglages\Reglages;
use Illuminate\Database\Eloquent\Collection;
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
 * Un rôle sans pian's avec la permission « tous les bars » choisit en plus un
 * bar (bar()) : ses outils de bar travaillent sur celui-là.
 *
 * L'état est gardé dans la session du navigateur.
 */
class ModeService
{
    private const CLE_ROLE = 'mode_service.membre_role_id';

    private const CLE_ACTIVITE = 'mode_service.derniere_activite';

    private const CLE_BAR = 'mode_service.pians_id';

    public function activer(Pg $pg, MembreRole $appartenance): void
    {
        if ($appartenance->pg_id !== $pg->id) {
            throw new DroitRefuse('Ce rôle n’est pas le tien.');
        }

        if (! $appartenance->donneUnModeService()) {
            throw new DroitRefuse('Ce rôle n’a pas de mode service.');
        }

        // Reprendre le même rôle garde le bar ; changer de rôle l'oublie.
        if (Session::get(self::CLE_ROLE) !== $appartenance->id) {
            Session::forget(self::CLE_BAR);
        }
        Session::put(self::CLE_ROLE, $appartenance->id);
        Session::put(self::CLE_ACTIVITE, now()->timestamp);
    }

    public function quitter(): void
    {
        Session::forget([self::CLE_ROLE, self::CLE_ACTIVITE, self::CLE_BAR]);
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

    /**
     * Le bar sur lequel travaillent les outils de ce rôle : le sien, ou, pour
     * un rôle « tous les bars », celui qui a été choisi (null tant qu'aucun).
     */
    public function bar(MembreRole $appartenance): ?Pians
    {
        if ($appartenance->role->pians_id !== null) {
            return $appartenance->role->pians;
        }

        $id = (int) Session::get(self::CLE_BAR);

        return $id ? $this->barsAuChoix($appartenance)->firstWhere('id', $id) : null;
    }

    /** @return Collection<int, Pians> les bars qu'un rôle « tous les bars » peut choisir (vide pour les autres rôles) */
    public function barsAuChoix(MembreRole $appartenance): Collection
    {
        $role = $appartenance->role;

        if ($role->pians_id !== null || ! in_array(Permission::TousLesBars->value, $appartenance->niveau->permissions, true)) {
            return new Collection;
        }

        // Tout pian's actif qui vend (caisse, libre-service ou boutique) : un nouveau apparaît tout seul.
        return Pians::where('actif', true)
            ->where(fn ($q) => $q->where('a_une_caisse', true)->orWhere('libre_service', true)->orWhere('boutique', true))
            ->when($role->entite, fn ($q) => $q->where('entite', $role->entite))
            ->orderBy('nom')
            ->get();
    }

    public function choisirBar(Pg $pg, int $piansId): void
    {
        $appartenance = $this->actif($pg);

        if (! $appartenance || ! $this->barsAuChoix($appartenance)->contains('id', $piansId)) {
            throw new DroitRefuse('Ce rôle ne permet pas de choisir ce bar.');
        }

        Session::put(self::CLE_BAR, $piansId);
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
