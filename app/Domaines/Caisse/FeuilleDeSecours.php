<?php

namespace App\Domaines\Caisse;

use App\Domaines\Amphis\Horloge;
use App\Domaines\Annuaire\LecteurTableur;
use App\Domaines\Annuaire\Pg;
use App\Domaines\Argent\Entite;
use App\Domaines\Argent\Journal;
use App\Domaines\Argent\Montant;
use App\Domaines\Argent\Mouvement;
use App\Domaines\Historique\Historique;
use App\Domaines\Pians\Pians;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Ramsey\Uuid\Uuid;

/**
 * Import des ventes notées sans le serveur : la feuille papier recopiée, ou le
 * fichier de copie qu'un PC de caisse a écrit pendant une coupure (mêmes
 * colonnes, plus le prix annoncé et l'identifiant de la vente).
 *
 * Tout ou rien à l'aperçu : une ligne illisible bloque. Une vente déjà
 * enregistrée est ignorée, donc réimporter un fichier ne buque pas deux fois.
 */
class FeuilleDeSecours
{
    /** Colonnes du modèle, dans l'ordre (mêmes titres dans resources/js/horsligne.js). */
    public const TITRES = ['Date', 'Heure', 'Client', 'Conso', 'Quantité', 'Prix unitaire', 'Identifiant'];

    /** Dans la colonne Quantité : la vente a été annulée sur la caisse. */
    public const ANNULE = 'annulé';

    public function __construct(private HorsLigne $horsLigne, private Journal $journal) {}

    /** Avec un bar, la ligne d'exemple reprend une de ses consos d'aujourd'hui. */
    public static function modeleCsv(?Pians $bar = null): string
    {
        $conso = ($bar ? Produit::enVente($bar)->value('nom') : null) ?? 'Kro';

        return "\u{FEFF}".implode(';', self::TITRES)."\r\n"
            .implode(';', ['26/12/2026', '22:15', 'Machin 92', str_replace(';', ',', $conso), '2', '', ''])."\r\n";
    }

    /**
     * @return array{erreur: ?string, lignes: list<array<string, mixed>>, ventes: array<string, array<string, mixed>>, erreurs: int, nouvelles: int, total_centimes: int}
     */
    public function apercu(Pians $bar, string $contenu): array
    {
        $donnees = LecteurTableur::lireCsv($contenu);
        $resultat = ['erreur' => null, 'lignes' => [], 'ventes' => [], 'erreurs' => 0, 'nouvelles' => 0, 'total_centimes' => 0];

        if ($donnees === []) {
            $resultat['erreur'] = 'Le fichier est vide.';
        } elseif ($manquantes = array_diff(['date', 'heure', 'client', 'conso', 'quantite'], array_keys(reset($donnees)))) {
            $resultat['erreur'] = 'Colonnes manquantes : '.implode(', ', $manquantes).'. Partir du modèle téléchargeable.';
        } elseif (count($donnees) > 2000) {
            $resultat['erreur'] = 'Plus de 2000 lignes : coupe le fichier.';
        }
        if ($resultat['erreur']) {
            return $resultat;
        }

        $produits = Produit::query()->where('pians_id', $bar->id)->get();
        $annulees = collect($donnees)
            ->filter(fn (array $l) => Str::lower(Str::ascii($l['quantite'])) === 'annule')
            ->pluck('identifiant')->filter()->flip();
        $vues = [];

        foreach ($donnees as $i => $ligne) {
            $identifiant = $ligne['identifiant'] ?? '';
            if ($identifiant !== '' && $annulees->has($identifiant)) {
                continue;
            }

            $erreurs = [];
            $heure = $this->heure($ligne['date'], $ligne['heure']);
            if (! $heure) {
                $erreurs[] = 'Date ou heure illisible (exemple : 26/12/2026 et 22:15).';
            } elseif ($heure->isFuture()) {
                $erreurs[] = 'Cette heure n’est pas encore passée : après minuit, c’est la date du lendemain.';
            }

            [$pg, $probleme] = $this->client($ligne['client'], $bar->entite);
            if ($probleme) {
                $erreurs[] = $probleme;
            }

            [$produit, $probleme] = $this->conso($ligne['conso'], $produits);
            if ($probleme) {
                $erreurs[] = $probleme;
            }

            $quantite = ctype_digit($ligne['quantite']) ? (int) $ligne['quantite'] : 0;
            if ($quantite < 1 || $quantite > 999) {
                $erreurs[] = 'Quantité illisible.';
            }

            $prix = null;
            if (($ligne['prix_unitaire'] ?? '') !== '') {
                $prix = Montant::lire($ligne['prix_unitaire']);
                if ($prix === null || $prix < 0) {
                    $erreurs[] = 'Prix illisible.';
                }
            }

            if ($identifiant !== '' && ! Str::isUuid($identifiant)) {
                $erreurs[] = 'Identifiant illisible : laisse la case vide.';
            }

            $resultat['lignes'][] = ['numero' => $i + 2, 'brut' => $ligne, 'pg' => $pg, 'produit' => $produit, 'erreurs' => $erreurs];

            if ($erreurs !== []) {
                $resultat['erreurs']++;

                continue;
            }

            // Sur papier, chaque ligne est une vente. Son identifiant vient de son contenu (et de son
            // rang parmi les lignes identiques) : réimporter la même feuille ne buque rien de plus.
            if ($identifiant === '') {
                $cle = implode('|', [$bar->id, $heure->getTimestamp(), $pg->id, $produit->id, $quantite]);
                $vues[$cle] = ($vues[$cle] ?? 0) + 1;
                $identifiant = Uuid::uuid5(Uuid::NAMESPACE_URL, "mytbk:secours:$cle:{$vues[$cle]}")->toString();
            }

            $resultat['ventes'][$identifiant] ??= ['pg' => $pg->id, 'heure' => $heure, 'panier' => [], 'deja' => false];
            $resultat['ventes'][$identifiant]['panier'][] = ['id' => $produit->id, 'qte' => $quantite, 'prix' => $prix];
        }

        $identifiants = array_keys($resultat['ventes']);
        $deja = VenteHorsLigne::whereIn('uuid', $identifiants)->pluck('uuid')
            ->merge(Mouvement::de($bar->entite)->whereIn('uuid', $identifiants)->pluck('uuid'))->flip();

        foreach ($resultat['ventes'] as $uuid => &$vente) {
            $vente['deja'] = $deja->has($uuid);
            if (! $vente['deja']) {
                $resultat['nouvelles']++;
                foreach ($vente['panier'] as $l) {
                    $resultat['total_centimes'] += $l['qte'] * ($l['prix'] ?? $produits->firstWhere('id', $l['id'])->prix_centimes);
                }
            }
        }

        return $resultat;
    }

    /**
     * @return array{enregistrees: int, refusees: int, ignorees: int}
     *
     * @throws BuquageRefuse
     */
    public function importer(Pians $bar, Pg $auteur, string $contenu): array
    {
        if (! $this->horsLigne->peutTraiter($auteur, $bar)) {
            throw new BuquageRefuse('Seul un zident du bar ou le trésorier peut importer une feuille.');
        }

        $apercu = $this->apercu($bar, $contenu);
        if ($apercu['erreur'] || $apercu['erreurs'] > 0) {
            throw new BuquageRefuse($apercu['erreur'] ?? 'Corrige les lignes en erreur avant d’importer.');
        }

        $bilan = ['enregistrees' => 0, 'refusees' => 0, 'ignorees' => 0];

        foreach ($apercu['ventes'] as $uuid => $vente) {
            if ($vente['deja']) {
                $bilan['ignorees']++;

                continue;
            }

            $panier = array_map(fn (array $l) => array_filter($l, fn ($v) => $v !== null), $vente['panier']);
            $retour = $this->horsLigne->enregistrer($uuid, $bar, null, $vente['pg'], $panier, $vente['heure'], $auteur, VenteHorsLigne::PAPIER);
            $bilan[$retour['statut'] === VenteHorsLigne::ENREGISTREE ? 'enregistrees' : 'refusees']++;
        }

        Historique::noter('hors_ligne.import', $bar, $bilan, $auteur->id);

        return $bilan;
    }

    private function heure(string $date, string $heure): mixed
    {
        if (preg_match('#^(\d{1,2})/(\d{1,2})/(\d{2}|\d{4})$#', trim($date), $d)) {
            $date = sprintf('%04d-%02d-%02d', strlen($d[3]) === 2 ? 2000 + $d[3] : $d[3], $d[2], $d[1]);
        }
        if (preg_match('/^(\d{1,2})\s*[h:]\s*(\d{2})?(?::\d{2})?$/i', trim($heure), $h)) {
            $heure = sprintf('%02d:%02d', $h[1], $h[2] ?? 0);
        }

        return Horloge::depuisLocal($date, $heure);
    }

    /** @return array{0: ?Pg, 1: ?string} */
    private function client(string $texte, Entite $entite): array
    {
        $texte = trim(preg_replace('/\s+/', ' ', $texte));

        if (preg_match('/^#(\d+)/', $texte, $m)) {
            $trouves = Pg::whereKey((int) $m[1])->get();
        } else {
            $trouves = Pg::query()->recherche($texte)->limit(30)->get()
                ->filter(fn (Pg $pg) => $this->journal->aUnCompte($entite, $pg->id))->values();

            // « Machin 92 » désigne Machin 92, même si la recherche large en trouve d'autres.
            $exacts = $trouves->filter(fn (Pg $pg) => in_array(Str::lower($texte), array_map(
                fn (string $s) => Str::lower(trim(preg_replace('/\s+/', ' ', $s))),
                [(string) $pg->buque, "$pg->buque $pg->fams", "$pg->buque $pg->fams $pg->promo"],
            ), true));
            if ($exacts->isNotEmpty()) {
                $trouves = $exacts->values();
            }
        }

        return match (true) {
            $texte === '' || $trouves->isEmpty() => [null, "Client introuvable : « $texte »."],
            $trouves->count() > 1 => [null, "Plusieurs PG correspondent à « $texte » : précise (buque fam’s prom’s)."],
            ! $this->journal->aUnCompte($entite, $trouves->first()->id) => [null, "« $texte » n’a pas de compte {$entite->libelle()}."],
            default => [$trouves->first(), null],
        };
    }

    /**
     * @param  Collection<int, Produit>  $produits
     * @return array{0: ?Produit, 1: ?string}
     */
    private function conso(string $texte, Collection $produits): array
    {
        if (preg_match('/^#(\d+)/', trim($texte), $m)) {
            $produit = $produits->firstWhere('id', (int) $m[1]);

            return $produit ? [$produit, null] : [null, "Conso introuvable : « $texte »."];
        }

        $nom = fn (string $s) => Str::lower(Str::ascii(trim($s)));
        $trouves = $produits->filter(fn (Produit $p) => $nom($p->nom) === $nom($texte));
        if ($trouves->count() > 1) {
            $trouves = $trouves->where('actif', true);
        }

        return $trouves->count() === 1
            ? [$trouves->first(), null]
            : [null, "Conso introuvable dans ce bar : « $texte » (écris son nom comme sur la tuile)."];
    }
}
