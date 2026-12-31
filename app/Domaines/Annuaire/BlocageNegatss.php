<?php

namespace App\Domaines\Annuaire;

use App\Domaines\Amphis\Horloge;
use App\Domaines\Argent\Entite;
use App\Domaines\Argent\Solde;
use App\Domaines\Notifications\Avis;
use App\Domaines\Notifications\TypeNotification;
use App\Domaines\Reglages\Reglages;
use Carbon\CarbonImmutable;

/**
 * Le négatif est limité à une seule soirée (§ 3.3) : un compte encore négatif
 * à l'heure de coupure (réglage argent.heure_blocage_negatss, 3 h par défaut)
 * passe « ZK » ; il est débloqué dès qu'il n'est plus négatif. Asso et MP sont
 * indépendants : un négatif MP ne bloque pas le compte Asso, et inversement.
 *
 * Seuls les blocages posés ici sont levés ici : on les reconnaît à leur motif.
 * Un ZK mis par le PG ou par un admin n'est jamais levé automatiquement.
 * Aucun argent ne bouge : on ne change que le ZK du compte.
 */
class BlocageNegatss
{
    public const MOTIF = 'Solde négatif à l’heure de blocage (automatique)';

    public function __construct(private GestionComptes $comptes) {}

    /**
     * Bloque les comptes encore négatifs, Asso et MP chacun de leur côté.
     *
     * @return list<int> le PG de chaque compte bloqué (deux fois s'il est négatif des deux côtés)
     */
    public function appliquer(): array
    {
        $bloques = [];

        foreach (Entite::cases() as $entite) {
            Pg::query()
                ->whereIn('id', $this->enNegatif($entite))
                ->actifSansZk($entite)
                // Par numéro : chaque PG traité sort de la recherche, un simple each en sauterait au-delà de 1 000.
                ->eachById(function (Pg $pg) use ($entite, &$bloques) {
                    $this->comptes->changerZk($pg, $entite, true, self::MOTIF, null);
                    $compte = 'compte '.$entite->libelle();
                    $pg->notify(new Avis(TypeNotification::Compte, "Ton $compte est bloqué (ZK)", "Ton $compte est encore en négatif à l’heure de blocage : il est bloqué. Recharge-le, il se débloque tout seul.", route('accueil')));
                    $bloques[] = $pg->id;
                });
        }

        return $bloques;
    }

    /**
     * Débloque les comptes bloqués par `appliquer` qui ne sont plus négatifs.
     *
     * @return list<int> le PG de chaque compte débloqué
     */
    public function lever(): array
    {
        $leves = [];

        foreach (Entite::cases() as $entite) {
            Pg::query()
                ->where($entite->colonneZk(), true)
                ->where($entite->colonneMotifZk(), self::MOTIF)
                ->whereNotIn('id', $this->enNegatif($entite))
                // Par numéro : chaque PG traité sort de la recherche, un simple each en sauterait au-delà de 1 000.
                ->eachById(function (Pg $pg) use ($entite, &$leves) {
                    $this->debloquer($pg, $entite);
                    $leves[] = $pg->id;
                });
        }

        return $leves;
    }

    /**
     * Débloque les comptes d'un seul PG bloqués par `appliquer` et qui ne sont
     * plus négatifs (appelé juste après un rechargement : pas besoin
     * d'attendre la tâche planifiée).
     */
    public function leverPour(Pg $pg): bool
    {
        $pg->refresh();
        $leve = false;

        foreach (Entite::cases() as $entite) {
            if (! $pg->estZk($entite) || $pg->motifZk($entite) !== self::MOTIF
                || Solde::de($entite)->whereKey($pg->id)->where('solde_centimes', '<', 0)->exists()) {
                continue;
            }

            $this->debloquer($pg, $entite);
            $leve = true;
        }

        return $leve;
    }

    private function debloquer(Pg $pg, Entite $entite): void
    {
        $this->comptes->changerZk($pg, $entite, false, null, null);
        $compte = 'compte '.$entite->libelle();
        $pg->notify(new Avis(TypeNotification::Compte, "Ton $compte est débloqué", "Ton $compte n’est plus en négatif : il est débloqué.", route('accueil')));
    }

    /** Est-ce l'heure de coupure ? (réglage en heures, 0 à 23 ; jamais avant un report) */
    public function estLHeure(): bool
    {
        return $this->reporteAu() === null
            && Horloge::local(now())->hour === (int) Reglages::valeur('argent.heure_blocage_negatss');
    }

    /** @return list<int> les PG dont ce compte est négatif */
    private function enNegatif(Entite $entite): array
    {
        return Solde::de($entite)->where('solde_centimes', '<', 0)->pluck('pg_id')->all();
    }

    /** Le jour du premier blocage quand il est repoussé (réglage argent.blocage_negatss_des_le), sinon null. */
    public function reporteAu(): ?string
    {
        $jour = (string) Reglages::valeur('argent.blocage_negatss_des_le');

        return $jour !== '' && Horloge::aujourdhui() < $jour ? $jour : null;
    }

    /** La prochaine coupure, comme on l'écrit au PG : « 3 h », ou « 3 h le 05/01 » pendant un report. */
    public function echeance(): string
    {
        $heure = (int) Reglages::valeur('argent.heure_blocage_negatss').' h';
        $jour = $this->reporteAu();

        return $jour === null ? $heure : $heure.' le '.CarbonImmutable::parse($jour)->format('d/m');
    }
}
