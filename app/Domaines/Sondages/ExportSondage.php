<?php

namespace App\Domaines\Sondages;

use App\Domaines\Annuaire\Pg;
use App\Domaines\Harpags\EcritureCsv;

/**
 * Export CSV des résultats d'un sondage (§ 5 quater).
 *
 * - Résultats : un tableau par choix, puis la participation. Jamais de nom.
 * - Détail « qui a voté quoi » : seulement pour un vote PUBLIC. Un vote
 *   anonyme n'a aucun lien entre le PG et son bulletin : il n'y a rien à exporter.
 */
class ExportSondage
{
    public function __construct(private Sondages $sondages) {}

    public function resultats(Sondage $sondage): string
    {
        $r = $this->sondages->resultats($sondage);

        $csv = EcritureCsv::entete(['Choix', 'Votes', 'Part des votants (%)']);
        foreach ($r['choix'] as $choix) {
            $csv .= EcritureCsv::ligne([$choix['libelle'], $choix['votes'], $choix['pourcentage']]);
        }
        $csv .= EcritureCsv::ligne([]);
        $csv .= EcritureCsv::ligne(['Votants', $r['votants']]);
        $csv .= EcritureCsv::ligne(['PG visés', $r['vises']]);
        $csv .= EcritureCsv::ligne(['Votes après la clôture (non comptés)', $r['hors_delai']]);

        return $csv;
    }

    /** @throws SondageRefuse pour un vote anonyme */
    public function detail(Sondage $sondage): string
    {
        if ($sondage->anonyme) {
            throw new SondageRefuse('Ce vote est anonyme : on ne sait pas qui a voté quoi.');
        }

        $csv = EcritureCsv::entete(['Buque', 'Fam’s', 'Promo', 'Prénom', 'Nom', 'Choix', 'Après la clôture']);
        $choix = $sondage->choix()->pluck('libelle', 'id');

        BulletinSondage::query()->where('sondage_id', $sondage->id)->whereNotNull('pg_id')->get()
            ->map(fn (BulletinSondage $b) => [Pg::find($b->pg_id), $b])
            ->sortBy(fn (array $ligne) => mb_strtolower((string) $ligne[0]?->buque.$ligne[0]?->nom.$ligne[1]->choix_id))
            ->each(function (array $ligne) use (&$csv, $choix) {
                [$pg, $bulletin] = $ligne;
                $csv .= EcritureCsv::ligne([
                    $pg?->buque, $pg?->fams, $pg?->promo, $pg?->prenom, $pg?->nom,
                    $choix[$bulletin->choix_id] ?? '',
                    $bulletin->hors_delai ? 'oui' : 'non',
                ]);
            });

        return $csv;
    }
}
