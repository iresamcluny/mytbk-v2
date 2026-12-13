<?php

namespace App\Domaines\Rechargement;

use App\Domaines\Annuaire\BlocageNegatss;
use App\Domaines\Annuaire\Pg;
use App\Domaines\Argent\Canal;
use App\Domaines\Argent\Entite;
use App\Domaines\Argent\Exceptions\OperationRefusee;
use App\Domaines\Argent\Journal;
use App\Domaines\Argent\Mouvement;
use App\Domaines\Argent\NouvelleEcriture;
use App\Domaines\Droits\Permission;
use App\Domaines\Historique\Historique;

/**
 * Recharger un compte. L'argent passe uniquement par `Journal` ; ici on ne
 * fait que vérifier le droit, garder la trace (qui, mode, référence) et lever
 * le blocage automatique des negat'ss quand le compte n'est plus négatif.
 *
 * La trace est dans le journal lui-même : type (mode), opérateur (qui a saisi)
 * et motif (« Chèque n° 123 », « Virement du 12/12 »…). Les exports compta
 * harpag's (canal harpags ou prestataire) la reprennent donc sans rien de plus.
 * Se défait par `Journal::annuler` (contre-écriture), jamais par modification.
 */
class Rechargements
{
    public function __construct(private Journal $journal, private BlocageNegatss $blocages) {}

    /**
     * Rechargement saisi à la main par une personne (liquide, chèque, virement, CB chez les harpag's).
     *
     * @throws OperationRefusee
     */
    public function saisir(Pg $operateur, Pg $client, Entite $entite, ModeRechargement $mode, int $montantCentimes, ?string $reference = null, ?string $uuid = null): Mouvement
    {
        if (! $mode->estManuel()) {
            throw new OperationRefusee('Ce mode de rechargement ne se saisit pas à la main.');
        }
        if (! $operateur->aLaPermission(Permission::FaireRechargementsManuels)) {
            throw new OperationRefusee('Tu n\'as pas le droit de faire des rechargements à l\'ancienne.');
        }
        // L'appro liquide du compte 2 (MP) a sa propre permission, déjà existante.
        if ($mode === ModeRechargement::Liquide && $entite === Entite::Mp && ! $operateur->aLaPermission(Permission::ApproLiquideMp)) {
            throw new OperationRefusee('Il faut le droit « Appro liquide MP » pour recharger le compte MP en liquide.');
        }

        return $this->crediter($client, $entite, $mode, $montantCentimes, Canal::Harpags, $operateur->id, $reference, $uuid);
    }

    /**
     * Paiement en ligne confirmé par le prestataire. La référence (identifiant
     * du paiement chez le prestataire) rend l'appel rejouable sans doublon.
     *
     * @throws OperationRefusee
     */
    public function crediterPaiementEnLigne(Pg $client, int $montantCentimes, string $referencePaiement): Mouvement
    {
        return $this->crediter(
            $client, Entite::Asso, ModeRechargement::HelloAsso, $montantCentimes, Canal::Prestataire, null,
            $referencePaiement, $this->uuidDeReference('helloasso', $referencePaiement),
        );
    }

    private function crediter(Pg $client, Entite $entite, ModeRechargement $mode, int $montantCentimes, Canal $canal, ?int $operateurId, ?string $reference, ?string $uuid): Mouvement
    {
        if ($montantCentimes <= 0) {
            throw new OperationRefusee('Le montant d\'un rechargement doit être positif.');
        }
        if (! in_array($entite, $mode->entitesAutorisees(), true)) {
            throw new OperationRefusee("{$mode->libelle()} n'est pas permis sur le compte {$entite->libelle()}.");
        }
        $reference = $reference !== null ? trim($reference) : null;
        if ($mode->referenceObligatoire() && ($reference === null || $reference === '')) {
            throw new OperationRefusee("{$mode->libelle()} : la référence est obligatoire (numéro de chèque, date et libellé du virement…).");
        }

        $mouvement = $this->journal->enregistrer(new NouvelleEcriture(
            entite: $entite,
            pgId: $client->id,
            type: $mode->typeMouvement(),
            montantCentimes: $montantCentimes,
            canal: $canal,
            operateurPgId: $operateurId,
            motif: trim($mode->libelle().($reference ? ' : '.$reference : '')),
            uuid: $uuid,
        ));

        Historique::noter('rechargement.fait', $client, [
            'mode' => $mode->value,
            'entite' => $entite->value,
            'montant_centimes' => $montantCentimes,
            'reference' => $reference,
            'mouvement_id' => $mouvement->id,
        ], $operateurId);

        // Le blocage automatique du negat'ss se lève dès que le compte n'est plus négatif.
        $this->blocages->lever();

        return $mouvement;
    }

    /** Un uuid stable pour une référence : le même paiement ne crédite qu'une fois. */
    private function uuidDeReference(string $prefixe, string $reference): string
    {
        $h = md5($prefixe.':'.$reference);

        return sprintf('%s-%s-4%s-a%s-%s', substr($h, 0, 8), substr($h, 8, 4), substr($h, 13, 3), substr($h, 17, 3), substr($h, 20, 12));
    }
}
