<?php

namespace App\Domaines\Pians;

use App\Domaines\Annuaire\Pg;
use App\Domaines\Boutique\BoutiqueCommande;
use App\Domaines\Boutique\StatutBoutique;
use App\Domaines\Caisse\Caisse;
use App\Domaines\Caisse\VenteHorsLigne;
use App\Domaines\Commandes\Commande;
use App\Domaines\Droits\AppartenancesEnMemoire;
use App\Domaines\Historique\Historique;

/**
 * Supprimer (et restaurer) un bar, supprimer un poste de caisse. Réservé aux
 * admins iresam et à « Gérer les bars et caisses » : la route et l'écran le
 * vérifient.
 *
 * Un bar supprimé n'est jamais effacé de la base (`actif` = false) : les
 * buquages, le stock et les exports compta continuent de le nommer. Il
 * disparaît des listes, sa caisse et son mode service ne s'ouvrent plus, et on
 * peut le restaurer tel quel.
 */
class GestionPians
{
    public function __construct(private AppartenancesEnMemoire $appartenances) {}

    /** @throws SuppressionRefusee tant qu'il reste quelque chose à traiter pour ce bar */
    public function supprimer(Pg $auteur, Pians $pians): void
    {
        $this->verifierRienEnAttente($pians);

        $pians->update(['actif' => false]);
        // Un code d'enregistrement en attente ne doit plus servir.
        $pians->caisses()->update(['code_enrolement_hash' => null, 'code_enrolement_expire_le' => null]);
        $this->appartenances->oublier();

        Historique::noter('pians.supprime', $pians, [], $auteur->id);
    }

    public function restaurer(Pg $auteur, Pians $pians): void
    {
        $pians->update(['actif' => true]);
        $this->appartenances->oublier();

        Historique::noter('pians.restaure', $pians, [], $auteur->id);
    }

    /**
     * Un poste de caisse ne porte pas d'argent : il est effacé pour de bon.
     * Les buquages faits dessus restent.
     */
    public function supprimerCaisse(Pg $auteur, Caisse $caisse): void
    {
        Historique::noter('caisse.supprimee', $caisse, ['nom' => $caisse->nom], $auteur->id);

        $caisse->delete();
    }

    private function verifierRienEnAttente(Pians $pians): void
    {
        $attentes = array_filter([
            'des commandes en cours en cuisine' => Commande::query()->where('pians_id', $pians->id)->enCours()->exists(),
            'des commandes de l’e-boutique à livrer' => BoutiqueCommande::query()->where('pians_id', $pians->id)
                ->whereIn('statut', array_map(fn (StatutBoutique $s) => $s->value, StatutBoutique::enCours()))->exists(),
            'des ventes hors ligne à traiter' => VenteHorsLigne::query()->where('pians_id', $pians->id)
                ->where('statut', VenteHorsLigne::REFUSEE)->exists(),
        ]);

        if ($attentes !== []) {
            throw new SuppressionRefusee("{$pians->nom} a encore ".implode(' et ', array_keys($attentes)).' : termine-les avant de le supprimer.');
        }
    }
}
