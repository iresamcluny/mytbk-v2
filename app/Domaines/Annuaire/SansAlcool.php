<?php

namespace App\Domaines\Annuaire;

use App\Domaines\Amphis\Horloge;
use App\Domaines\Droits\Permission;
use App\Domaines\Historique\Historique;
use App\Domaines\Pians\Pians;
use App\Domaines\Reglages\Reglages;
use Carbon\Carbon;

/**
 * Le « sans alcool » encadré (§ 2.6).
 *
 * Trois façons d'y entrer :
 * - le PG s'y met lui-même, pour une durée choisie, avec (si il veut) une
 *   personne de confiance ;
 * - un PG qui a la permission « Mettre en sans alcool » l'impose : le PG
 *   concerné ne peut pas l'enlever ;
 * - un admin iresam le règle depuis la fiche PG (GestionComptes::definirDroitAlcool).
 *
 * Qui peut le lever (jamais le PG concerné lui-même, même admin) :
 * - un admin iresam, toujours ;
 * - la personne de confiance, avant la fin de la durée ;
 * - si c'est imposé : les PG qui ont la permission « Mettre en sans alcool ».
 *
 * Un quatrième cas, le « zockage » : le serveur bloque l'alcool d'un client
 * jusqu'à la fin de la soirée (réglage `alcoolemie.fin_de_soiree_heure`),
 * depuis l'alerte d'alcoolémie de la caisse. Il peut l'annuler lui-même.
 *
 * À la fin de la durée, il se lève tout seul (commande planifiée).
 * La caisse ne lit que `avec_alcool` : ici on ne change que cette colonne
 * et ses trois colonnes d'encadrement. Tout est noté dans l'historique.
 */
class SansAlcool
{
    /** Le PG se met lui-même en sans alcool. */
    public function passerSoiMeme(Pg $pg, int $jours, ?Pg $confiance): void
    {
        $this->verifierPossible($pg, $jours, $confiance);

        $this->appliquer($pg, $jours, $confiance, null);
        Historique::noter('compte.sans_alcool_volontaire', $pg, $this->details($jours, $confiance), $pg->id);
    }

    /** Un PG qui a la permission met quelqu'un d'autre en sans alcool, sans que celui-ci puisse l'enlever. */
    public function imposer(Pg $cible, Pg $auteur, int $jours, ?Pg $confiance): void
    {
        if (! $auteur->aLaPermission(Permission::ImposerSansAlcool)) {
            throw new SansAlcoolRefuse('Tu n’as pas le droit de mettre quelqu’un en « sans alcool ».');
        }
        if ($auteur->is($cible)) {
            throw new SansAlcoolRefuse('Pour toi-même, passe par « Mon compte ».');
        }
        $this->verifierPossible($cible, $jours, $confiance);

        $this->appliquer($cible, $jours, $confiance, $auteur->id);
        Historique::noter('compte.sans_alcool_impose', $cible, $this->details($jours, $confiance), $auteur->id);
    }

    /**
     * Le serveur « zocke » l'alcool d'un client jusqu'à la fin de la soirée.
     * Pas de personne de confiance ; le client ne peut pas l'enlever, et
     * le serveur qui l'a posé peut l'annuler (voir peutLever).
     */
    public function zocker(Pg $cible, Pg $serveur, Pians $bar): Carbon
    {
        if (! $serveur->aLaPermission(Permission::Buquer, $bar)) {
            throw new SansAlcoolRefuse("Tu n’es pas serveur de {$bar->nom}.");
        }
        if ($serveur->is($cible)) {
            throw new SansAlcoolRefuse('Tu ne peux pas zocker ton propre alcool.');
        }
        if (! $cible->avec_alcool) {
            throw new SansAlcoolRefuse('L’alcool de ce compte est déjà bloqué.');
        }

        $fin = $this->finDeSoiree();
        $cible->update([
            'avec_alcool' => false,
            'sans_alcool_jusqu_au' => $fin,
            'personne_confiance_id' => null,
            'sans_alcool_impose_par_id' => $serveur->id,
        ]);
        Historique::noter('compte.alcool_zocke', $cible, ['bar' => $bar->nom, 'jusqu_au' => $fin->toIso8601String()], $serveur->id);

        return $fin;
    }

    /** La prochaine heure de fin de soirée : aujourd'hui si elle n'est pas passée, sinon demain. */
    public function finDeSoiree(): Carbon
    {
        // L'heure de fin de soirée est celle de l'école, pas celle du serveur (UTC).
        $fin = Horloge::local(now())->startOfDay()->addHours((int) Reglages::valeur('alcoolemie.fin_de_soiree_heure'));
        $fin = Carbon::instance($fin)->utc();

        return $fin->isFuture() ? $fin : $fin->addDay();
    }

    /**
     * Ce compte est-il « zocké » ? Imposé par quelqu'un, avec une fin dans
     * les 24 h. (Un « sans alcool » imposé par un rôle dure au moins un jour
     * entier : voir `sans_alcool.duree_min_jours`.)
     */
    public function estZocke(Pg $pg): bool
    {
        return ! $pg->avec_alcool
            && $pg->sans_alcool_impose_par_id !== null
            && $pg->sans_alcool_jusqu_au !== null
            && $pg->sans_alcool_jusqu_au->lte(now()->addDay());
    }

    public function peutLever(Pg $auteur, Pg $cible): bool
    {
        if ($cible->avec_alcool || $auteur->is($cible)) {
            return false;
        }

        return $auteur->aLaPermission(Permission::GererComptes)
            || ($cible->sans_alcool_impose_par_id !== null && $cible->sans_alcool_impose_par_id === $auteur->id)
            || ($cible->personne_confiance_id !== null && $cible->personne_confiance_id === $auteur->id)
            || ($cible->sans_alcool_impose_par_id !== null && $auteur->aLaPermission(Permission::ImposerSansAlcool));
    }

    public function lever(Pg $cible, Pg $auteur): void
    {
        if ($cible->avec_alcool) {
            return;
        }
        if (! $this->peutLever($auteur, $cible)) {
            throw new SansAlcoolRefuse('Tu ne peux pas lever ce « sans alcool ».');
        }

        $this->effacer($cible);
        Historique::noter('compte.sans_alcool_leve', $cible, [], $auteur->id);
    }

    /**
     * Lève les « sans alcool » arrivés à la fin de leur durée.
     * Lancé chaque heure (routes/console.php).
     *
     * @return list<int> les PG concernés
     */
    public function leverLesTermines(): array
    {
        $ids = [];

        Pg::query()
            ->where('avec_alcool', false)
            ->whereNotNull('sans_alcool_jusqu_au')
            ->where('sans_alcool_jusqu_au', '<=', now())
            // Par numéro : chaque PG levé sort de la recherche, un simple each en sauterait au-delà de 1 000.
            ->eachById(function (Pg $pg) use (&$ids) {
                $this->effacer($pg);
                Historique::noter('compte.sans_alcool_termine', $pg);
                $ids[] = $pg->id;
            });

        return $ids;
    }

    /** Les PG dont ce PG est la personne de confiance et qui sont en sans alcool. */
    public function proteges(Pg $confiance)
    {
        return Pg::query()->where('personne_confiance_id', $confiance->id)->where('avec_alcool', false)->orderBy('buque')->get();
    }

    /** Les PG mis en sans alcool par un rôle. */
    public function imposes()
    {
        return Pg::query()->where('avec_alcool', false)->whereNotNull('sans_alcool_impose_par_id')->orderBy('buque')->get();
    }

    private function verifierPossible(Pg $pg, int $jours, ?Pg $confiance): void
    {
        $min = Reglages::valeur('sans_alcool.duree_min_jours');
        $max = Reglages::valeur('sans_alcool.duree_max_jours');
        if ($jours < $min || $jours > $max) {
            throw new SansAlcoolRefuse("La durée doit être entre $min et $max jours.");
        }
        if (! $pg->avec_alcool) {
            throw new SansAlcoolRefuse('Ce compte est déjà « sans alcool ».');
        }
        if ($confiance && ($confiance->is($pg) || ! $confiance->estActifSansZk() || $confiance->anonymise_le)) {
            throw new SansAlcoolRefuse('La personne de confiance doit être quelqu’un d’autre, avec un compte actif.');
        }
    }

    private function appliquer(Pg $pg, int $jours, ?Pg $confiance, ?int $imposeParId): void
    {
        $pg->update([
            'avec_alcool' => false,
            'sans_alcool_jusqu_au' => now()->addDays($jours),
            'personne_confiance_id' => $confiance?->id,
            'sans_alcool_impose_par_id' => $imposeParId,
        ]);
    }

    /** Remet le compte « avec alcool » et efface l'encadrement. */
    public function effacer(Pg $pg): void
    {
        $pg->update([
            'avec_alcool' => true,
            'sans_alcool_jusqu_au' => null,
            'personne_confiance_id' => null,
            'sans_alcool_impose_par_id' => null,
        ]);
    }

    /** Pas de nom dans l'historique : le numéro de compte suffit. */
    private function details(int $jours, ?Pg $confiance): array
    {
        return ['jours' => $jours, 'personne_confiance_id' => $confiance?->id];
    }
}
