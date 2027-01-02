<?php

namespace App\Domaines\Droits;

use App\Domaines\Amphis\Horloge;
use App\Domaines\Historique\Historique;
use App\Domaines\Notifications\Avis;
use App\Domaines\Notifications\TypeNotification;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Ce qui se passe tout seul à la date d'un niveau, sans auteur (tâches
 * planifiées) :
 * - expiration : le lendemain de la date, les membres du niveau sortent du rôle ;
 * - rappel : les chef² du rôle sont prévenus qu'il faut vérifier les JC.
 *
 * Un niveau chef² n'expire jamais (GestionRoles le refuse, et on ne le relit
 * pas ici) : un rôle garde toujours son chef².
 */
class EcheancesDesNiveaux
{
    public function __construct(private GestionRoles $roles) {}

    /** @return int le nombre de membres sortis de leur rôle */
    public function expirer(): int
    {
        $sortis = 0;

        $niveaux = Niveau::with('role')->where('est_chef', false)->whereDate('expire_le', '<', Horloge::aujourdhui())->get();

        foreach ($niveaux as $niveau) {
            $pgIds = DB::transaction(function () use ($niveau) {
                $membres = $niveau->membres()->get();
                // Un par un, par le modèle : les droits gardés en mémoire sont oubliés.
                $membres->each->delete();
                // La date a servi : sans ça, le prochain membre ajouté serait retiré la nuit suivante.
                $niveau->update(['expire_le' => null]);

                $pgIds = $membres->pluck('pg_id')->all();
                Historique::noter('role.niveau_expire', $niveau->role, ['niveau' => $niveau->nom, 'pg_ids' => $pgIds]);

                return $pgIds;
            });

            if ($pgIds !== []) {
                $combien = count($pgIds) > 1 ? count($pgIds).' membres sont sortis' : '1 membre est sorti';
                $this->prevenirLesChefs($niveau, 'Un niveau a expiré', "Le niveau « {$niveau->nom} » du rôle {$niveau->role->nom} a expiré : $combien du rôle.");
            }

            $sortis += count($pgIds);
        }

        return $sortis;
    }

    /** @return int le nombre de niveaux rappelés */
    public function rappeler(): int
    {
        $aujourdhui = CarbonImmutable::parse(Horloge::aujourdhui());
        $niveaux = Niveau::with('role.pians')->whereDate('rappel_le', '<=', $aujourdhui->format('Y-m-d'))->get();
        $faits = 0;

        foreach ($niveaux as $niveau) {
            // Le prochain rappel est posé avant l'envoi : il ne part jamais deux fois.
            $prochain = null;
            if ($repetition = $niveau->rappel_repetition) {
                $prochain = CarbonImmutable::parse($niveau->rappel_le->format('Y-m-d'));
                do {
                    $prochain = $repetition->apres($prochain);
                } while ($prochain <= $aujourdhui);
            }
            $niveau->update(['rappel_le' => $prochain?->format('Y-m-d')]);

            // Le rôle d'un bar supprimé n'a plus rien à vérifier.
            if ($niveau->role->pians?->actif === false) {
                continue;
            }

            $this->prevenirLesChefs($niveau, 'Vérifie les JC', "Rappel : vérifie les JC du niveau « {$niveau->nom} » (rôle {$niveau->role->nom}).");
            $faits++;
        }

        return $faits;
    }

    private function prevenirLesChefs(Niveau $niveau, string $titre, string $texte): void
    {
        $chefs = $niveau->role->membres()->with('pg')->whereHas('niveau', fn ($q) => $q->where('est_chef', true))->get();

        foreach ($chefs as $chef) {
            $lien = $this->roles->peutGerer($chef->pg, $niveau->role) ? route('roles.gestion', $niveau->role) : route('accueil');
            $chef->pg->notify(new Avis(TypeNotification::Role, $titre, $texte, $lien));
        }
    }
}
