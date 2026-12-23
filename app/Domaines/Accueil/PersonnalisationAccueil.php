<?php

namespace App\Domaines\Accueil;

use App\Domaines\Annuaire\Pg;
use App\Domaines\Boutique\Boutique;
use App\Domaines\Micromarche\Micromarche;
use App\Domaines\Rechargement\RechargementsEnLigne;
use App\Domaines\Reglages\Modules;
use App\Domaines\Usage\Usage;

/**
 * Ce que chaque PG choisit de voir sur son accueil : des raccourcis (dans
 * l'ordre qu'il veut) et des blocs qu'il peut cacher. Rien n'est caché ni
 * ajouté tant qu'il n'a rien choisi. Aucune de ces préférences ne donne un
 * droit : un raccourci n'apparaît que si la page est ouverte à ce PG.
 *
 * Les alertes (compte bloqué, négatif, annonces, sondages à voter,
 * notifications) ne se cachent jamais.
 */
class PersonnalisationAccueil
{
    /** Dispositions des raccourcis : clé => libellé. La première est celle par défaut. */
    public const DISPOSITIONS = [
        'boutons' => 'Des boutons à la suite',
        'liste' => 'Une liste, les uns sous les autres',
        'defilant' => 'Une bande qui défile sur le côté',
    ];

    /** Blocs qu'un PG peut cacher : clé => libellé. */
    public const BLOCS = [
        'salut' => 'Le « Sal’ss … ! » du haut de page',
        'consomme' => 'Le total consommé sous mes soldes',
        'mouvements' => 'Mes derniers mouvements',
        'exances' => 'L’exance du jour',
        'mode_service' => 'Mes rôles (accès au mode service)',
    ];

    /**
     * Tous les raccourcis possibles : clé => [libellé, icône, route].
     *
     * @return array<string, array{libelle: string, icone: string, route: string}>
     */
    public function catalogue(): array
    {
        return [
            'mes-buquages' => ['libelle' => 'Mes buquages', 'icone' => 'scale', 'route' => 'contestations'],
            'recharger' => ['libelle' => 'Recharger mon compte', 'icone' => 'credit-card', 'route' => 'recharger'],
            'envoyer' => ['libelle' => 'Envoyer à un PG', 'icone' => 'paper-airplane', 'route' => 'envoyer'],
            'micromarche' => ['libelle' => 'Micromarché', 'icone' => 'shopping-cart', 'route' => 'micromarche'],
            'boutique' => ['libelle' => 'C-vis', 'icone' => 'building-storefront', 'route' => 'boutique'],
            'mes-commandes' => ['libelle' => 'Mes commandes', 'icone' => 'ticket', 'route' => 'commandes.mes'],
            'annonces' => ['libelle' => 'Annonces', 'icone' => 'megaphone', 'route' => 'annonces'],
            'sondages' => ['libelle' => 'Sondages', 'icone' => 'chart-pie', 'route' => 'sondages'],
            'amphis' => ['libelle' => 'Amphis', 'icone' => 'calendar-days', 'route' => 'amphis'],
            'annuaire' => ['libelle' => 'Annuaire & Vcard', 'icone' => 'book-open', 'route' => 'annuaire'],
            'tuysse' => ['libelle' => 'Tuysse', 'icone' => 'academic-cap', 'route' => 'tuysse'],
            'qveur' => ['libelle' => 'Ressources', 'icone' => 'folder', 'route' => 'qveur'],
            'mon-pin' => ['libelle' => 'Mon PIN serveur', 'icone' => 'key', 'route' => 'mon-pin'],
        ];
    }

    /** Le raccourci est-il utilisable par ce PG (module allumé, droit, bar) ? */
    public function disponible(string $cle, Pg $pg): bool
    {
        return match ($cle) {
            'recharger' => app(RechargementsEnLigne::class)->ouvert(),
            'envoyer' => Modules::actif(Modules::ENVOIS),
            'micromarche' => Modules::actif(Modules::MICROMARCHE) && (bool) app(Micromarche::class)->bar(),
            'mes-commandes' => Modules::actif(Modules::COMMANDES),
            'sondages' => Modules::actif(Modules::SONDAGES),
            'amphis' => Modules::actif(Modules::AMPHIS),
            'boutique' => $pg->can('acheter-boutique') && (bool) app(Boutique::class)->pians(),
            'tuysse' => $pg->can('voir-tuysse'),
            'qveur' => $pg->can('voir-qveur'),
            'mon-pin' => $pg->aAccesCaisse(),
            default => array_key_exists($cle, $this->catalogue()),
        };
    }

    /**
     * Les raccourcis que ce PG peut encore choisir (disponibles, pas déjà pris).
     *
     * @return array<string, array{libelle: string, icone: string, route: string}>
     */
    public function proposes(Pg $pg): array
    {
        $pris = $this->choisis($pg);

        return array_filter(
            $this->catalogue(),
            fn (string $cle) => ! in_array($cle, $pris, true) && $this->disponible($cle, $pg),
            ARRAY_FILTER_USE_KEY,
        );
    }

    /**
     * Les clés choisies par le PG, dans son ordre, sans inconnue ni doublon.
     *
     * @return list<string>
     */
    public function choisis(Pg $pg): array
    {
        return array_values(array_unique(array_filter(
            (array) $pg->accueil_raccourcis,
            fn ($cle) => is_string($cle) && array_key_exists($cle, $this->catalogue()),
        )));
    }

    /**
     * Les raccourcis à afficher : choisis, dans l'ordre, et encore utilisables
     * (un module éteint ou un droit retiré fait disparaître le bouton).
     *
     * @return list<array{cle: string, libelle: string, icone: string, route: string}>
     */
    public function aAfficher(Pg $pg): array
    {
        $catalogue = $this->catalogue();

        return collect($this->choisis($pg))
            ->filter(fn (string $cle) => $this->disponible($cle, $pg))
            ->map(fn (string $cle) => ['cle' => $cle] + $catalogue[$cle])
            ->values()
            ->all();
    }

    public function disposition(Pg $pg): string
    {
        return array_key_exists((string) $pg->accueil_disposition, self::DISPOSITIONS) ? $pg->accueil_disposition : array_key_first(self::DISPOSITIONS);
    }

    public function blocVisible(Pg $pg, string $bloc): bool
    {
        return ! in_array($bloc, (array) $pg->accueil_blocs_caches, true);
    }

    /**
     * Enregistre les choix. Les clés inconnues sont ignorées ; un raccourci
     * qu'il ne peut pas avoir n'est pas enregistré.
     *
     * @param  list<string>  $raccourcis
     * @param  list<string>  $blocsCaches
     */
    public function enregistrer(Pg $pg, array $raccourcis, array $blocsCaches, string $disposition = 'boutons'): void
    {
        $catalogue = $this->catalogue();
        $raccourcis = array_values(array_unique(array_filter(
            $raccourcis,
            fn ($cle) => is_string($cle) && isset($catalogue[$cle]) && $this->disponible($cle, $pg),
        )));
        $blocsCaches = array_values(array_unique(array_filter(
            $blocsCaches,
            fn ($bloc) => is_string($bloc) && isset(self::BLOCS[$bloc]),
        )));

        // Mesure d'usage anonyme : ce que les PG ajoutent ou cachent (jamais qui).
        $usage = app(Usage::class);
        foreach (array_diff($raccourcis, $pg->accueil_raccourcis ?? []) as $cle) {
            $usage->compter(Usage::CHOIX, 'raccourci-ajoute:'.$cle);
        }
        foreach (array_diff($blocsCaches, $pg->accueil_blocs_caches ?? []) as $bloc) {
            $usage->compter(Usage::CHOIX, 'bloc-cache:'.$bloc);
        }

        $pg->forceFill([
            'accueil_raccourcis' => $raccourcis ?: null,
            'accueil_blocs_caches' => $blocsCaches ?: null,
            'accueil_disposition' => array_key_exists($disposition, self::DISPOSITIONS) && $disposition !== 'boutons' ? $disposition : null,
        ])->save();
    }
}
