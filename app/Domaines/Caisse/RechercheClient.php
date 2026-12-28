<?php

namespace App\Domaines\Caisse;

use App\Domaines\Annuaire\EtatCompte;
use App\Domaines\Annuaire\Pg;
use App\Domaines\Annuaire\RecherchePg;
use App\Domaines\Argent\Mouvement;
use App\Domaines\Argent\Solde;
use App\Domaines\Argent\TypeMouvement;
use App\Domaines\Pians\Pians;
use App\Domaines\Reglages\Reglages;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Trouver le client en caisse (§ 7.1) : recherche tolérante.
 *
 * - par buque, fam's, prénom ou nom, sans se soucier des accents ni des
 *   majuscules (la base compare déjà sans accents) ;
 * - avec les petites fautes de frappe (« chacl » trouve « Chacal ») ;
 * - Cluny d'abord (voir RecherchePg), et pour un numéro la prom's la plus
 *   récente d'abord ;
 * - puis les clients servis dans l'heure à ce bar ;
 * - recherche vide : les clients servis dans l'heure, pour les resservir
 *   en un geste.
 *
 * Seuls les PG qui ont un compte dans l'entité du bar sont proposés. Les
 * comptes ZK restent visibles, pour que le serveur voie pourquoi c'est refusé.
 */
class RechercheClient
{
    /** Nombre de PG lus avant de ranger les résultats. */
    private const LOT = 50;

    /** @return Collection<int, Pg> */
    public function chercher(string $texte, Pians $bar, ?int $limite = null): Collection
    {
        $limite ??= (int) Reglages::valeur('caisse.resultats_recherche');
        $texte = trim($texte);
        $recents = $this->clientsRecents($bar);

        if ($texte === '') {
            return $this->garderCeuxQuiOntUnCompte(Pg::query()->whereKey($recents)->get(), $bar)
                ->sortBy(fn (Pg $pg) => array_search($pg->id, $recents, true))
                ->take($limite)
                ->values();
        }

        // Recherche commune du site : « 92 » ne trouve que la fam's 92 (et le 92-12), pas le 192.
        $trouves = $this->baseDeRecherche()->recherche($texte)->limit(self::LOT)->get();

        // Le lot est plein et presque personne n'y a de compte ici (bar MP, nom courant) :
        // on cherche seulement parmi ceux qui ont un compte, sinon le bon PG reste introuvable.
        if ($trouves->count() === self::LOT && $this->garderCeuxQuiOntUnCompte($trouves, $bar)->count() < $limite) {
            $trouves = $this->baseDeRecherche()->recherche($texte)
                ->whereIn('id', Solde::de($bar->entite)->pluck('pg_id'))
                ->limit(self::LOT)
                ->get();
        }

        if ($trouves->count() < $limite && mb_strlen($texte) >= 3 && ! RecherchePg::estUneFams($texte)) {
            $trouves = $trouves->merge($this->avecFautesDeFrappe($texte))->unique('id');
        }

        $mot = $this->normaliser($texte);

        $numero = RecherchePg::estUneFams($texte);

        return $this->garderCeuxQuiOntUnCompte($trouves, $bar)
            ->sortBy(fn (Pg $pg) => [
                RecherchePg::rangTbk($pg),
                $numero ? -(int) $pg->promo : 0,
                in_array($pg->id, $recents, true) ? 0 : 1,
                ($pg->fams === $texte || $this->normaliser((string) $pg->buque) === $mot) ? 0 : 1,
                str_starts_with($this->normaliser((string) $pg->buque), $mot) ? 0 : 1,
                -(int) $pg->promo,
                $this->normaliser($pg->nomAffiche()),
            ])
            ->take($limite)
            ->values();
    }

    /**
     * Les clients servis récemment à ce bar, le plus récent d'abord.
     *
     * @return list<int> identifiants des PG
     */
    public function clientsRecents(Pians $bar): array
    {
        return Mouvement::de($bar->entite)
            ->where('pians_id', $bar->id)
            ->where('type', TypeMouvement::Conso)
            ->where('enregistre_le', '>=', now()->subMinutes((int) Reglages::valeur('caisse.clients_recents_minutes')))
            // Par date (puis numéro) : l'index (bar, date) suffit, sans relire tout l'historique du bar.
            ->orderByDesc('enregistre_le')->orderByDesc('id')
            ->limit(200)
            ->pluck('pg_id')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();
    }

    private function baseDeRecherche(): Builder
    {
        return Pg::query()->whereIn('etat', [EtatCompte::Actif, EtatCompte::Desactive]);
    }

    /**
     * Fautes de frappe : distance d'édition de 1 (mots courts) ou 2 avec la
     * buque, le prénom ou le nom. On ne lit que trois colonnes, ça reste
     * rapide pour quelques milliers de PG.
     *
     * @return Collection<int, Pg>
     */
    private function avecFautesDeFrappe(string $texte): Collection
    {
        $cherche = $this->normaliser($texte);
        $tolerance = mb_strlen($cherche) <= 4 ? 1 : 2;

        $ids = $this->baseDeRecherche()
            ->select(['id', 'buque', 'prenom', 'nom'])
            ->get()
            ->filter(function (Pg $pg) use ($cherche, $tolerance) {
                $mots = preg_split('/\s+/', $this->normaliser($pg->buque.' '.$pg->prenom.' '.$pg->nom), -1, PREG_SPLIT_NO_EMPTY);
                foreach ($mots as $mot) {
                    // Comparer aussi le début du mot : « chacl » et « chacal ».
                    if (levenshtein($cherche, $mot) <= $tolerance || levenshtein($cherche, mb_substr($mot, 0, mb_strlen($cherche))) <= 1) {
                        return true;
                    }
                }

                return false;
            })
            ->pluck('id');

        return Pg::query()->whereKey($ids)->limit(20)->get();
    }

    /**
     * @param  Collection<int, Pg>  $pgs
     * @return Collection<int, Pg>
     */
    private function garderCeuxQuiOntUnCompte(Collection $pgs, Pians $bar): Collection
    {
        if ($pgs->isEmpty()) {
            return $pgs;
        }

        $avecCompte = Solde::de($bar->entite)->whereIn('pg_id', $pgs->pluck('id'))->pluck('pg_id')->map(fn ($id) => (int) $id)->all();

        return $pgs->filter(fn (Pg $pg) => in_array($pg->id, $avecCompte, true))->values();
    }

    private function normaliser(string $texte): string
    {
        return Str::lower(Str::ascii(trim($texte)));
    }
}
