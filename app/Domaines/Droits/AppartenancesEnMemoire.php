<?php

namespace App\Domaines\Droits;

use App\Domaines\Annuaire\Pg;
use Illuminate\Database\Eloquent\Collection;

/**
 * Les rôles de chaque PG (avec leur niveau), lus UNE fois par requête web (ou
 * par tâche de la file, ou par commande) au lieu de trois requêtes à chaque
 * vérification de droit. Rien n'est gardé d'une requête à l'autre : un droit
 * retiré vaut dès la suivante.
 *
 * Tout est vidé dès qu'un Role, un Niveau ou un MembreRole est enregistré ou
 * supprimé (trait VideLesDroitsEnMemoire) et quand une transaction est annulée.
 * On n'écrit donc jamais dans roles, niveaux ou membres_role sans passer par le
 * modèle (pas de DB::table, pas de ->update() sur une requête).
 */
class AppartenancesEnMemoire
{
    /** @var array<int, Collection<int, MembreRole>> */
    private array $parPg = [];

    /** @return Collection<int, MembreRole> */
    public function de(Pg $pg): Collection
    {
        if ($pg->id === null) {
            return new Collection;
        }

        return $this->parPg[$pg->id] ??= MembreRole::with('role.pians', 'niveau')->where('pg_id', $pg->id)->get();
    }

    public function oublier(): void
    {
        $this->parPg = [];
    }
}
