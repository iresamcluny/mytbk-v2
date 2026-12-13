<?php

namespace App\Domaines\Commandes;

use App\Domaines\Annuaire\Pg;
use App\Domaines\Argent\Montant;
use App\Domaines\Droits\Permission;
use App\Domaines\Historique\Historique;
use App\Domaines\Pians\Pians;

/**
 * Les options de la carte d'un service de commandes (« sans oignon »,
 * « + bacon ») : créer, modifier, masquer ou réafficher, changer l'ordre.
 * Elles sont modifiables par celui qui gère la carte du service (permission
 * « gérer les consos »), comme un zident modifie la liste de ses consos (§ 5).
 *
 * Une option n'est jamais supprimée : les anciennes commandes la citent.
 * Les prix sont des centimes entiers.
 */
class OptionsDeCarte
{
    /** @throws CommandeRefusee */
    public function enregistrer(Pians $service, Pg $auteur, string $nom, ?string $groupe, string $supplement, ?OptionCommande $option = null): OptionCommande
    {
        $this->exiger($service, $auteur);

        $nom = trim($nom);
        if ($nom === '' || mb_strlen($nom) > 60) {
            throw new CommandeRefusee('Donne un nom à l’option (60 caractères au plus).');
        }

        $groupe = trim((string) $groupe) ?: null;
        if ($groupe !== null && mb_strlen($groupe) > 40) {
            throw new CommandeRefusee('Le titre du paquet d’options tient en 40 caractères au plus.');
        }

        $centimes = trim($supplement) === '' ? 0 : Montant::lire($supplement);
        if ($centimes === null || $centimes < 0 || $centimes > 10000) {
            throw new CommandeRefusee('Le supplément est un prix entre 0 et 100 €, par exemple 0,50.');
        }

        $valeurs = ['nom' => $nom, 'groupe' => $groupe, 'supplement_centimes' => $centimes];

        if ($option) {
            $this->verifierDuService($service, $option);
            $option->update($valeurs);
            Historique::noter('commande.option_modifiee', $option, $valeurs, $auteur->id);

            return $option;
        }

        $ordre = (int) OptionCommande::query()->where('pians_id', $service->id)->max('ordre') + 1;
        $option = OptionCommande::create($valeurs + ['pians_id' => $service->id, 'ordre' => $ordre]);
        Historique::noter('commande.option_creee', $option, $valeurs, $auteur->id);

        return $option;
    }

    /** Masque une option (elle n'est plus proposée) ou la réaffiche. */
    public function masquer(Pians $service, Pg $auteur, OptionCommande $option, bool $masquer): void
    {
        $this->exiger($service, $auteur);
        $this->verifierDuService($service, $option);

        if ($option->actif === $masquer) {
            $option->update(['actif' => ! $masquer]);
            Historique::noter($masquer ? 'commande.option_masquee' : 'commande.option_reaffichee', $option, [], $auteur->id);
        }
    }

    /** Monte ou descend une option dans son paquet (-1 = plus haut). */
    public function deplacer(Pians $service, Pg $auteur, OptionCommande $option, int $sens): void
    {
        $this->exiger($service, $auteur);
        $this->verifierDuService($service, $option);

        $voisines = OptionCommande::query()->where('pians_id', $service->id)
            ->when($option->groupe === null, fn ($q) => $q->whereNull('groupe'), fn ($q) => $q->where('groupe', $option->groupe))
            ->orderBy('ordre')->orderBy('nom')->orderBy('id')->get()->values();

        $position = $voisines->search(fn (OptionCommande $o) => $o->id === $option->id);
        $cible = $position + ($sens < 0 ? -1 : 1);
        if ($position === false || $cible < 0 || $cible >= $voisines->count()) {
            return;
        }

        // On renumérote le paquet : les ordres restent distincts, même si des anciens étaient à égalité.
        $liste = $voisines->all();
        [$liste[$position], $liste[$cible]] = [$liste[$cible], $liste[$position]];
        foreach ($liste as $rang => $o) {
            if ($o->ordre !== $rang) {
                $o->update(['ordre' => $rang]);
            }
        }
    }

    /** Toutes les options du service, y compris masquées, par paquet. */
    public function toutes(Pians $service)
    {
        return OptionCommande::query()->where('pians_id', $service->id)
            ->orderBy('groupe')->orderBy('ordre')->orderBy('nom')->get();
    }

    private function exiger(Pians $service, Pg $auteur): void
    {
        if (! $auteur->aLaPermission(Permission::GererProduits, $service)) {
            throw new CommandeRefusee('Il faut gérer la carte de ce service.');
        }
        if (! ServiceCommandes::de($service)) {
            throw new CommandeRefusee("{$service->nom} ne prend pas de commandes.");
        }
    }

    private function verifierDuService(Pians $service, OptionCommande $option): void
    {
        if ($option->pians_id !== $service->id) {
            throw new CommandeRefusee('Cette option n’est pas de ce service.');
        }
    }
}
