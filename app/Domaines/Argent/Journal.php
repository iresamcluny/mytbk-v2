<?php

namespace App\Domaines\Argent;

use App\Domaines\Annuaire\Pg;
use App\Domaines\Argent\Exceptions\CompteEnAbsence;
use App\Domaines\Argent\Exceptions\OperationRefusee;
use App\Domaines\Argent\Exceptions\SoldeInsuffisant;
use App\Domaines\Notifications\Avis;
use App\Domaines\Notifications\TypeNotification;
use App\Domaines\Pians\Pians;
use App\Domaines\Reglages\Reglages;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * LE SEUL ENDROIT où l'argent bouge (§ 3.1 et § 10.1).
 *
 * Toute écriture passe par ici. Les règles appliquées :
 *
 * 1. Montants en centimes entiers, jamais 0.
 * 2. Le sens du montant correspond au type (une conso est un débit…).
 * 3. Le type est permis dans l'entité (pas de recharge CB sur le compte 2).
 * 4. Un bar ou un service ne touche que le compte de SON entité.
 * 5. Le PG doit avoir un compte (une ligne `soldes`) dans l'entité.
 * 6. Jamais sous le découvert autorisé (réglage par entité), sauf exception
 *    explicite (contestation bancaire).
 * 7. Un double envoi (même uuid) n'est enregistré qu'une fois.
 * 8. Une ligne n'est jamais modifiée : on annule par contre-écriture, une
 *    seule fois par mouvement (contrainte d'unicité en base).
 * 9. Le mouvement et le solde changent dans la même transaction, avec un
 *    verrou sur la ligne du solde : deux opérations simultanées ne se
 *    marchent pas dessus.
 * 10. Mode absence : si le PG a bloqué les débits de ce compte, une conso
 *    ou un envoi est refusé (voir TypeMouvement::refuseEnModeAbsence).
 * 11. Le détail d'un buquage (lignes) n'existe que pour une conso, et la
 *    somme des lignes est égale au montant débité. Il est enregistré dans
 *    la même transaction que le mouvement.
 * 12. Un envoi entre PG (envoyer) : le débit et le crédit sont enregistrés
 *    ensemble ou pas du tout, et jamais l'expéditeur ne passe en négatif.
 *
 * Ce qui n'est PAS ici : QUI a le droit de faire l'opération (permissions,
 * délais d'annulation…). C'est vérifié avant d'appeler le journal.
 *
 * Toute modification de ce fichier demande un test (voir AGENTS.md) et la
 * relecture des responsables de la zone argent (CODEOWNERS).
 */
class Journal
{
    /**
     * Ouvre le compte d'un PG dans une entité (solde à 0).
     * Sans effet si le compte existe déjà.
     */
    public function ouvrirCompte(Entite $entite, int $pgId): void
    {
        Solde::de($entite)->firstOrCreate(['pg_id' => $pgId], ['solde_centimes' => 0]);
    }

    public function aUnCompte(Entite $entite, int $pgId): bool
    {
        return Solde::de($entite)->whereKey($pgId)->exists();
    }

    /**
     * Mode absence : bloque (ou débloque) les débits du compte d'un PG dans une
     * entité. Le compte 1 et le compte 2 se règlent séparément. Le solde et
     * les mouvements ne bougent pas. Qui a le droit de le faire et l'historique
     * sont gérés par l'appelant (GestionComptes).
     *
     * @return bool true si l'état a changé
     *
     * @throws OperationRefusee si le PG n'a pas de compte dans l'entité
     */
    public function changerModeAbsence(Entite $entite, int $pgId, bool $actif): bool
    {
        return DB::connection($entite->connexion())->transaction(function () use ($entite, $pgId, $actif) {
            $solde = Solde::de($entite)->whereKey($pgId)->lockForUpdate()->first();

            if (! $solde) {
                throw new OperationRefusee("Ce PG n'a pas de compte {$entite->libelle()}.");
            }

            if (($solde->absence_depuis !== null) === $actif) {
                return false;
            }

            Solde::de($entite)->whereKey($pgId)->update(['absence_depuis' => $actif ? now() : null]);

            return true;
        });
    }

    public function enModeAbsence(Entite $entite, int $pgId): bool
    {
        return Solde::de($entite)->whereKey($pgId)->whereNotNull('absence_depuis')->exists();
    }

    /** Solde en centimes, ou null si le PG n'a pas de compte dans l'entité. */
    public function solde(Entite $entite, int $pgId): ?int
    {
        return Solde::de($entite)->whereKey($pgId)->value('solde_centimes');
    }

    /**
     * Enregistre un mouvement et met à jour le solde.
     *
     * @throws OperationRefusee si une règle d'argent refuse l'opération
     */
    public function enregistrer(NouvelleEcriture $e): Mouvement
    {
        $this->verifierAvantEcriture($e);

        // Double envoi : le même uuid renvoie le mouvement déjà enregistré.
        $existant = $this->trouverParUuid($e);
        if ($existant) {
            return $existant;
        }

        try {
            $mouvement = DB::connection($e->entite->connexion())->transaction(function () use ($e) {
                $solde = Solde::de($e->entite)->whereKey($e->pgId)->lockForUpdate()->first();

                if (! $solde) {
                    throw new OperationRefusee("Ce PG n'a pas de compte {$e->entite->libelle()}.");
                }

                if ($e->montantCentimes < 0 && $e->type->refuseEnModeAbsence() && $solde->absence_depuis !== null) {
                    throw new CompteEnAbsence("Ce PG a mis son compte {$e->entite->libelle()} en mode absence : aucun débit possible.");
                }

                $nouveauSolde = $solde->solde_centimes + $e->montantCentimes;

                if ($e->montantCentimes < 0 && ! $e->autoriserSousLeDecouvert) {
                    $plancher = -$this->decouvertAutorise($e->entite);
                    if ($nouveauSolde < $plancher) {
                        throw new SoldeInsuffisant(sprintf(
                            'Solde insuffisant : le compte %s passerait à %s, sous le découvert autorisé (%s).',
                            $e->entite->libelle(),
                            Montant::formater($nouveauSolde),
                            Montant::formater($plancher),
                        ));
                    }
                }

                $maintenant = now();

                $mouvement = (new Mouvement)->setConnection($e->entite->connexion());
                $mouvement->fill([
                    'uuid' => $e->uuid,
                    'entite' => $e->entite,
                    'pg_id' => $e->pgId,
                    'type' => $e->type,
                    'montant_centimes' => $e->montantCentimes,
                    'operateur_pg_id' => $e->operateurPgId,
                    'canal' => $e->canal,
                    'pians_id' => $e->piansId,
                    'caisse_id' => $e->caisseId,
                    'motif' => $e->motif,
                    'lien_uuid' => $e->lienUuid,
                    'lot_id' => $e->lotId,
                    'annule_mouvement_id' => $e->annuleMouvementId,
                    'effectue_le' => $e->effectueLe ?? $maintenant,
                    'enregistre_le' => $maintenant,
                ]);
                $mouvement->save();

                foreach ($e->lignes as $ligne) {
                    BuquageLigne::de($e->entite)->create([
                        'mouvement_id' => $mouvement->id,
                        'produit_id' => $ligne->produitId,
                        'libelle' => $ligne->libelle,
                        'quantite' => $ligne->quantite,
                        'prix_unitaire_centimes' => $ligne->prixUnitaireCentimes,
                        'degre_dixiemes' => $ligne->degreDixiemes,
                        'volume_cl' => $ligne->volumeCl,
                    ]);
                }

                Solde::de($e->entite)->whereKey($e->pgId)->update([
                    'solde_centimes' => $nouveauSolde,
                    'modifie_le' => $maintenant,
                ]);

                return $mouvement;
            });
        } catch (QueryException $exception) {
            // Deux envois simultanés du même uuid : le second heurte la
            // contrainte d'unicité. On renvoie le mouvement du premier.
            $existant = $this->trouverParUuid($e);
            if ($existant) {
                return $existant;
            }
            throw $exception;
        }

        $this->prevenirDuBuquage($mouvement);

        return $mouvement;
    }

    /**
     * Avis « tu as été buqué », pour les PG qui l'ont demandé dans Mon compte.
     * Les buquages de harpag's ont déjà leur propre avis. Un avis qui ne part
     * pas ne doit jamais faire échouer un buquage.
     */
    private function prevenirDuBuquage(Mouvement $m): void
    {
        if (! in_array($m->type, [TypeMouvement::Conso, TypeMouvement::BuquageLibre], true) || $m->montant_centimes >= 0) {
            return;
        }

        try {
            $pg = Pg::query()->whereKey($m->pg_id)->where('notifications_buquage', true)->first();
            if (! $pg) {
                return;
            }

            $ou = $m->pians_id ? Pians::query()->whereKey($m->pians_id)->value('nom') : null;
            $pg->notify(new Avis(
                TypeNotification::Buquage,
                'Buquage de '.Montant::formater(-$m->montant_centimes),
                'Ton compte '.$m->entite->libelle().' a été buqué de '.Montant::formater(-$m->montant_centimes).($ou ? ' ('.$ou.')' : '').'.',
                route('accueil'),
            ));
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    /**
     * Annule un mouvement par contre-écriture (montant opposé).
     * Le mouvement d'origine n'est jamais touché. Une seule annulation par
     * mouvement : une seconde tentative est refusée.
     *
     * @throws OperationRefusee
     */
    public function annuler(Mouvement $origine, Canal $canal, ?int $operateurPgId, ?string $motif = null, ?string $uuid = null): Mouvement
    {
        if ($origine->type === TypeMouvement::Annulation) {
            throw new OperationRefusee("On n'annule pas une annulation.");
        }

        if (Mouvement::de($origine->entite)->where('annule_mouvement_id', $origine->id)->exists()) {
            throw new OperationRefusee('Ce mouvement a déjà été annulé.');
        }

        $ecriture = new NouvelleEcriture(
            entite: $origine->entite,
            pgId: $origine->pg_id,
            type: TypeMouvement::Annulation,
            montantCentimes: -$origine->montant_centimes,
            canal: $canal,
            operateurPgId: $operateurPgId,
            piansId: $origine->pians_id,
            motif: $motif,
            uuid: $uuid,
            annuleMouvementId: $origine->id,
        );

        try {
            return $this->enregistrer($ecriture);
        } catch (QueryException) {
            // L'unicité de annule_mouvement_id est la vraie garantie « une
            // annulation ne compte qu'une fois » : si deux annulations arrivent
            // en même temps, la seconde échoue ici et rien n'est enregistré.
            throw new OperationRefusee('Ce mouvement a déjà été annulé.');
        }
    }

    /**
     * Envoi d'argent d'un PG à un autre, dans la même entité (§ 3.9) : un débit
     * de l'expéditeur et un crédit du destinataire, enregistrés ensemble ou pas
     * du tout (une seule transaction), reliés par lien_uuid, avec leur ligne
     * dans `envois`.
     *
     * - Jamais de négatif : le solde de l'expéditeur doit couvrir le montant
     *   (le découvert autorisé ne compte pas ici).
     * - Mode absence de l'expéditeur : refusé.
     * - Les deux soldes sont verrouillés, toujours dans le même ordre (numéro
     *   de PG croissant) : deux envois croisés au même moment ne se bloquent
     *   pas, et deux envois du même PG passent l'un après l'autre.
     * - Même uuid = même envoi : un double clic n'envoie qu'une fois.
     *
     * Les mouvements ne nomment personne (« Envoi à un autre PG ») : les noms
     * et le motif sont dans la ligne `envois`, effacée à l'anonymisation.
     * Qui a le droit d'envoyer, l'état des comptes, le mot de passe : vérifié
     * avant, par EnvoisEntrePg.
     *
     * @throws OperationRefusee
     */
    public function envoyer(Entite $entite, int $expediteurId, int $destinataireId, int $centimes, ?string $motif = null, ?string $uuid = null, bool $aVerifier = false): EnvoiEntrePg
    {
        if ($centimes <= 0) {
            throw new OperationRefusee('Le montant d’un envoi doit être positif.');
        }
        if ($expediteurId === $destinataireId) {
            throw new OperationRefusee('On ne s’envoie pas d’argent à soi-même.');
        }
        $uuid ??= (string) Str::uuid();

        try {
            return DB::connection($entite->connexion())->transaction(function () use ($entite, $expediteurId, $destinataireId, $centimes, $motif, $uuid, $aVerifier) {
                $soldes = Solde::de($entite)->whereIn('pg_id', [$expediteurId, $destinataireId])
                    ->orderBy('pg_id')->lockForUpdate()->get()->keyBy('pg_id');

                // Lu après le verrou : un second envoi du même uuid voit le premier.
                $existant = $this->envoiExistant($entite, $uuid, $expediteurId, $destinataireId, $centimes);
                if ($existant) {
                    return $existant;
                }

                $expediteur = $soldes[$expediteurId] ?? null;
                if (! $expediteur) {
                    throw new OperationRefusee("Tu n'as pas de compte {$entite->libelle()}.");
                }
                if (! isset($soldes[$destinataireId])) {
                    throw new OperationRefusee("Ce PG n'a pas de compte {$entite->libelle()}.");
                }
                if ($expediteur->absence_depuis !== null) {
                    throw new CompteEnAbsence("Ton compte {$entite->libelle()} est en mode absence : aucun débit possible.");
                }
                if ($expediteur->solde_centimes < $centimes) {
                    throw new SoldeInsuffisant(sprintf(
                        'Solde insuffisant : ton compte %s est à %s. Un envoi ne peut jamais te mettre en négatif.',
                        $entite->libelle(),
                        Montant::formater($expediteur->solde_centimes),
                    ));
                }

                $debit = $this->enregistrer(new NouvelleEcriture(
                    entite: $entite,
                    pgId: $expediteurId,
                    type: TypeMouvement::Envoi,
                    montantCentimes: -$centimes,
                    canal: Canal::Mytbk,
                    operateurPgId: $expediteurId,
                    motif: 'Envoi à un autre PG',
                    lienUuid: $uuid,
                ));
                $credit = $this->enregistrer(new NouvelleEcriture(
                    entite: $entite,
                    pgId: $destinataireId,
                    type: TypeMouvement::Envoi,
                    montantCentimes: $centimes,
                    canal: Canal::Mytbk,
                    operateurPgId: $expediteurId,
                    motif: 'Reçu d’un autre PG',
                    lienUuid: $uuid,
                ));

                $envoi = (new EnvoiEntrePg)->setConnection($entite->connexion());
                $envoi->fill([
                    'uuid' => $uuid,
                    'entite' => $entite,
                    'expediteur_pg_id' => $expediteurId,
                    'destinataire_pg_id' => $destinataireId,
                    'montant_centimes' => $centimes,
                    'motif' => $motif,
                    'debit_mouvement_id' => $debit->id,
                    'credit_mouvement_id' => $credit->id,
                    'a_verifier' => $aVerifier,
                    'cree_le' => now(),
                ]);
                $envoi->save();

                return $envoi;
            });
        } catch (QueryException $exception) {
            // Deux envois simultanés du même uuid : le second heurte la
            // contrainte d'unicité, rien n'est enregistré pour lui.
            $existant = $this->envoiExistant($entite, $uuid, $expediteurId, $destinataireId, $centimes);
            if ($existant) {
                return $existant;
            }
            throw $exception;
        }
    }

    /**
     * Annule un envoi entre PG (§ 3.9 : par le trésorier, si le destinataire
     * est d'accord) : une contre-écriture sur chacun des deux mouvements, dans
     * la même transaction. Le destinataire rend l'argent d'abord : si ça le
     * mettait sous le découvert autorisé, rien ne bouge.
     * Qui a le droit : vérifié avant, par EnvoisEntrePg.
     *
     * @throws OperationRefusee
     */
    public function annulerEnvoi(EnvoiEntrePg $envoi, int $operateurPgId, string $motif): EnvoiEntrePg
    {
        $entite = $envoi->entite;

        return DB::connection($entite->connexion())->transaction(function () use ($envoi, $entite, $operateurPgId, $motif) {
            // Même ordre de verrous que pour envoyer : les soldes, puis l'envoi.
            Solde::de($entite)->whereIn('pg_id', [$envoi->expediteur_pg_id, $envoi->destinataire_pg_id])
                ->orderBy('pg_id')->lockForUpdate()->get();
            $ligne = EnvoiEntrePg::de($entite)->whereKey($envoi->id)->lockForUpdate()->firstOrFail();

            if ($ligne->annule_le !== null) {
                throw new OperationRefusee('Cet envoi a déjà été annulé.');
            }

            $texte = 'Annulation d’un envoi entre PG : '.$motif;
            $this->annuler(Mouvement::de($entite)->findOrFail($ligne->credit_mouvement_id), Canal::Tresorerie, $operateurPgId, $texte);
            $this->annuler(Mouvement::de($entite)->findOrFail($ligne->debit_mouvement_id), Canal::Tresorerie, $operateurPgId, $texte);

            $ligne->forceFill([
                'annule_le' => now(),
                'annule_par_pg_id' => $operateurPgId,
                'motif_annulation' => $motif,
            ])->save();

            return $ligne;
        });
    }

    private function envoiExistant(Entite $entite, string $uuid, int $expediteurId, int $destinataireId, int $centimes): ?EnvoiEntrePg
    {
        $existant = EnvoiEntrePg::de($entite)->where('uuid', $uuid)->first();

        if ($existant && ($existant->expediteur_pg_id !== $expediteurId || $existant->destinataire_pg_id !== $destinataireId || $existant->montant_centimes !== $centimes)) {
            throw new OperationRefusee('Cet identifiant d’opération est déjà utilisé pour une autre opération.');
        }

        return $existant;
    }

    /**
     * Recalcule le solde d'un PG à partir de ses mouvements.
     */
    public function soldeRecalcule(Entite $entite, int $pgId): int
    {
        return (int) Mouvement::de($entite)->where('pg_id', $pgId)->sum('montant_centimes');
    }

    /**
     * Vérifie que chaque solde en cache est égal à la somme des mouvements,
     * et que la somme des soldes est égale à la somme des mouvements.
     *
     * Les deux lectures se font dans une même transaction : elles voient la
     * base au même instant (InnoDB, lecture répétable). Sans ça, un buquage
     * enregistré entre les deux était pris pour un écart.
     *
     * @return list<array{pg_id: int, en_cache: int, recalcule: int}> les écarts (vide = tout va bien)
     */
    public function ecarts(Entite $entite): array
    {
        [$sommes, $soldes] = DB::connection($entite->connexion())->transaction(fn () => [
            Mouvement::de($entite)
                ->selectRaw('pg_id, SUM(montant_centimes) as total')
                ->groupBy('pg_id')
                ->pluck('total', 'pg_id'),
            Solde::de($entite)->get(),
        ]);

        $ecarts = [];

        foreach ($soldes as $solde) {
            $recalcule = (int) ($sommes[$solde->pg_id] ?? 0);
            if ($recalcule !== $solde->solde_centimes) {
                $ecarts[] = ['pg_id' => $solde->pg_id, 'en_cache' => $solde->solde_centimes, 'recalcule' => $recalcule];
            }
            unset($sommes[$solde->pg_id]);
        }

        // Des mouvements pour un PG sans ligne de solde : c'est aussi un écart.
        foreach ($sommes as $pgId => $total) {
            $ecarts[] = ['pg_id' => (int) $pgId, 'en_cache' => 0, 'recalcule' => (int) $total];
        }

        return $ecarts;
    }

    public function decouvertAutorise(Entite $entite): int
    {
        return (int) Reglages::valeur($entite->cleReglageDecouvert());
    }

    private function verifierAvantEcriture(NouvelleEcriture $e): void
    {
        if ($e->montantCentimes === 0) {
            throw new OperationRefusee('Un mouvement de 0 € ne s’enregistre pas.');
        }

        $sens = $e->type->sens();
        if ($sens === 'debit' && $e->montantCentimes > 0) {
            throw new OperationRefusee("Un mouvement « {$e->type->libelle()} » est forcément un débit.");
        }
        if ($sens === 'credit' && $e->montantCentimes < 0) {
            throw new OperationRefusee("Un mouvement « {$e->type->libelle()} » est forcément un crédit.");
        }

        if (! in_array($e->entite, $e->type->entitesAutorisees(), true)) {
            throw new OperationRefusee("Un mouvement « {$e->type->libelle()} » est interdit sur le compte {$e->entite->libelle()}.");
        }

        if ($e->lignes !== []) {
            if ($e->type !== TypeMouvement::Conso) {
                throw new OperationRefusee('Seule une conso a un détail de buquage.');
            }
            $total = array_sum(array_map(fn (LigneBuquage $l) => $l->totalCentimes(), $e->lignes));
            if ($total !== -$e->montantCentimes) {
                throw new OperationRefusee('Le détail du buquage ne correspond pas au montant débité.');
            }
        }

        if ($e->piansId !== null) {
            $pians = Pians::find($e->piansId);
            if (! $pians) {
                throw new OperationRefusee('Bar ou service inconnu.');
            }
            if ($pians->entite !== $e->entite) {
                throw new OperationRefusee('Ce bar ou service ne peut débiter que le compte de son entité.');
            }
        }
    }

    private function trouverParUuid(NouvelleEcriture $e): ?Mouvement
    {
        $existant = Mouvement::de($e->entite)->where('uuid', $e->uuid)->first();

        if ($existant && ($existant->pg_id !== $e->pgId || $existant->montant_centimes !== $e->montantCentimes)) {
            throw new OperationRefusee('Cet identifiant d’opération est déjà utilisé pour une autre opération.');
        }

        return $existant;
    }
}
