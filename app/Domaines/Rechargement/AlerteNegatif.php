<?php

namespace App\Domaines\Rechargement;

use App\Domaines\Amphis\Horloge;
use App\Domaines\Annuaire\BlocageNegatss;
use App\Domaines\Annuaire\EtatCompte;
use App\Domaines\Annuaire\Pg;
use App\Domaines\Argent\Entite;
use App\Domaines\Argent\Solde;
use App\Domaines\Historique\Historique;
use App\Domaines\Reglages\Reglages;

/**
 * Prévenir le PG qui est en négatif (§ 3.3) : un compte encore négatif à
 * l'heure de coupure (3 h) passe ZK. On le lui dit sur l'accueil, et par un
 * mail de rappel une fois par soirée (réglages argent.rappel_negatss_actif et
 * argent.heure_rappel_negatss). Aucun argent ne bouge ici.
 */
class AlerteNegatif
{
    /** Un mail au plus par PG sur cette durée (une soirée). */
    private const HEURES_ENTRE_DEUX_MAILS = 20;

    /**
     * Les comptes négatifs d'un PG, ou null s'il n'est négatif nulle part.
     *
     * @return array{comptes: list<array{entite: Entite, solde: int, zk: bool, bloque: bool}>, heure: int, echeance: string}|null zk : compte bloqué ; bloque : par le blocage automatique
     */
    public function pour(Pg $pg): ?array
    {
        $comptes = [];
        foreach (Entite::cases() as $entite) {
            $solde = Solde::de($entite)->whereKey($pg->id)->value('solde_centimes');
            if ($solde !== null && $solde < 0) {
                $comptes[] = ['entite' => $entite, 'solde' => (int) $solde, 'zk' => $pg->estZk($entite), 'bloque' => $pg->estZk($entite) && $pg->motifZk($entite) === BlocageNegatss::MOTIF];
            }
        }

        if ($comptes === []) {
            return null;
        }

        return [
            'comptes' => $comptes,
            'heure' => (int) Reglages::valeur('argent.heure_blocage_negatss'),
            'echeance' => app(BlocageNegatss::class)->echeance(),
        ];
    }

    public function estLHeure(): bool
    {
        return (int) Reglages::valeur('argent.rappel_negatss_actif') === 1
            && Horloge::local(now())->hour === (int) Reglages::valeur('argent.heure_rappel_negatss');
    }

    /**
     * Envoie le mail de rappel aux PG en négatif (actifs, avec un mail), une fois
     * par soirée. Un compte déjà ZK n'est pas rappelé.
     *
     * @return int le nombre de PG prévenus
     */
    public function prevenir(): int
    {
        $ids = [];
        foreach (Entite::cases() as $entite) {
            $ids = [...$ids, ...Solde::de($entite)->where('solde_centimes', '<', 0)->pluck('pg_id')->all()];
        }

        $deja = Historique::query()
            ->where('action', 'negatif.prevenu')
            ->where('sujet_type', 'Pg')
            ->where('created_at', '>=', now()->subHours(self::HEURES_ENTRE_DEUX_MAILS))
            ->pluck('sujet_id')
            ->all();

        $prevenus = 0;
        Pg::query()
            ->whereIn('id', array_diff(array_unique($ids), $deja))
            ->where('etat', EtatCompte::Actif->value)
            ->whereNull('anonymise_le')
            ->whereNotNull('email')
            ->each(function (Pg $pg) use (&$prevenus) {
                $alerte = $this->pour($pg);
                $comptes = array_values(array_filter($alerte['comptes'] ?? [], fn ($c) => ! $c['zk']));
                if ($comptes === []) {
                    return;
                }
                $pg->notify(new NegatifNotification($comptes, $alerte['echeance']));
                Historique::noter('negatif.prevenu', $pg, ['comptes' => array_map(fn ($c) => $c['entite']->libelle(), $comptes)], null);
                $prevenus++;
            });

        return $prevenus;
    }
}
