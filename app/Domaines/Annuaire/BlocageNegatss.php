<?php

namespace App\Domaines\Annuaire;

use App\Domaines\Amphis\Horloge;
use App\Domaines\Argent\Entite;
use App\Domaines\Argent\Solde;
use App\Domaines\Notifications\Avis;
use App\Domaines\Notifications\TypeNotification;
use App\Domaines\Reglages\Reglages;

/**
 * Le négatif est limité à une seule soirée (§ 3.3) : un compte encore négatif
 * à l'heure de coupure (réglage argent.heure_blocage_negatss, 3 h par défaut)
 * passe « ZK » ; il est débloqué dès que ses soldes ne sont plus négatifs.
 *
 * Seuls les blocages posés ici sont levés ici : on les reconnaît à leur motif.
 * Un ZK mis par le PG ou par un admin n'est jamais levé automatiquement.
 * Aucun argent ne bouge : on ne change que l'état du compte.
 */
class BlocageNegatss
{
    public const MOTIF = 'Solde négatif à l’heure de blocage (automatique)';

    public function __construct(private GestionComptes $comptes) {}

    /**
     * Bloque les comptes actifs encore négatifs, dans l'une ou l'autre entité.
     *
     * @return list<int> les PG bloqués
     */
    public function appliquer(): array
    {
        $bloques = [];

        Pg::query()
            ->whereIn('id', $this->enNegatif())
            ->where('etat', EtatCompte::Actif->value)
            ->each(function (Pg $pg) use (&$bloques) {
                $this->comptes->changerEtat($pg, EtatCompte::Bloque, self::MOTIF, null);
                $pg->notify(new Avis(TypeNotification::Compte, 'Compte bloqué (ZK)', 'Ton compte est encore en négatif à l’heure de blocage : il est bloqué. Recharge-le, il se débloque tout seul.', route('accueil')));
                $bloques[] = $pg->id;
            });

        return $bloques;
    }

    /**
     * Débloque les comptes bloqués par `appliquer` qui ne sont plus négatifs.
     *
     * @return list<int> les PG débloqués
     */
    public function lever(): array
    {
        $leves = [];

        Pg::query()
            ->where('etat', EtatCompte::Bloque->value)
            ->where('motif_etat', self::MOTIF)
            ->whereNotIn('id', $this->enNegatif())
            ->each(function (Pg $pg) use (&$leves) {
                $this->comptes->changerEtat($pg, EtatCompte::Actif, null, null);
                $this->prevenirDuDeblocage($pg);
                $leves[] = $pg->id;
            });

        return $leves;
    }

    /**
     * Débloque un seul PG s'il a été bloqué par `appliquer` et n'est plus
     * négatif nulle part (appelé juste après un rechargement : pas besoin
     * d'attendre la tâche planifiée).
     */
    public function leverPour(Pg $pg): bool
    {
        $pg->refresh();
        if ($pg->etat !== EtatCompte::Bloque || $pg->motif_etat !== self::MOTIF) {
            return false;
        }
        foreach (Entite::cases() as $entite) {
            if (Solde::de($entite)->whereKey($pg->id)->where('solde_centimes', '<', 0)->exists()) {
                return false;
            }
        }

        $this->comptes->changerEtat($pg, EtatCompte::Actif, null, null);
        $this->prevenirDuDeblocage($pg);

        return true;
    }

    private function prevenirDuDeblocage(Pg $pg): void
    {
        $pg->notify(new Avis(TypeNotification::Compte, 'Compte débloqué', 'Ton compte n’est plus en négatif : il est débloqué.', route('accueil')));
    }

    /** Est-ce l'heure de coupure ? (réglage en heures, 0 à 23) */
    public function estLHeure(): bool
    {
        return Horloge::local(now())->hour === (int) Reglages::valeur('argent.heure_blocage_negatss');
    }

    /** @return list<int> les PG dont le solde est négatif dans au moins une entité */
    private function enNegatif(): array
    {
        $ids = [];
        foreach (Entite::cases() as $entite) {
            $ids = [...$ids, ...Solde::de($entite)->where('solde_centimes', '<', 0)->pluck('pg_id')->all()];
        }

        return array_values(array_unique($ids));
    }
}
