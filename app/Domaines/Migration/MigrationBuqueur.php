<?php

namespace App\Domaines\Migration;

use App\Domaines\Annuaire\EtatCompte;
use App\Domaines\Annuaire\LecteurTableur;
use App\Domaines\Annuaire\Pg;
use App\Domaines\Annuaire\ReunionTabagns;
use App\Domaines\Argent\Canal;
use App\Domaines\Argent\Entite;
use App\Domaines\Argent\Journal;
use App\Domaines\Argent\Mouvement;
use App\Domaines\Argent\NouvelleEcriture;
use App\Domaines\Argent\Solde;
use App\Domaines\Argent\TypeMouvement;
use App\Domaines\Historique\Historique;
use App\Domaines\Pians\Pians;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Reprise de l'ancienne base du Buqueur (buqueurv5), une seule fois, à la
 * bascule. Voir docs/guides/migrer-l-ancien-buqueur.md et docs/decisions.md.
 *
 * Ce qui est repris :
 * - les anciens comptes pian's (table `users`) → des pian's, dans l'entité
 *   de leur `harpagserie` (1 = Asso, 2 = MP). Les rôles se créent à la main ;
 * - les PG (table `pg`) → des PG, avec buque, fam's, tabagn's et promo.
 *   Prénom, nom et mail viennent du CSV de complément, s'il est fourni ;
 * - les soldes → un « report à nouveau » par compte non nul, arrondi au
 *   centime, passé par le Journal comme tout mouvement d'argent.
 *
 * Et, si on les demande (options de la commande) :
 * - l'annuaire de l'ancien MyTBK → rôles sans droit + niveaux (MigrationAnnuaire) ;
 * - les fûts de l'ancienne appli du foy's → articles de stock et stock (MigrationFuts).
 *
 * - tous les buquages → l'historique (`anciens_buquages`, MigrationHistorique),
 *   à part du journal : ils ne changent aucun solde.
 *
 * L'identifiant et le mot de passe sont repris pour que chacun se connecte
 * comme avant ; le mot de passe n'est gardé que haché.
 *
 * Ce qui n'est PAS repris : le sexe, le poids, les photos.
 *
 * Tout se fait dans une transaction sur les deux bases : en essai à blanc,
 * ou si les totaux ne correspondent pas, rien n'est enregistré.
 */
class MigrationBuqueur
{
    /** Connexion vers l'ancienne base, lue seulement. */
    public const CONNEXION = 'buqueur';

    public function __construct(private Journal $journal) {}

    /**
     * @param  bool  $essai  vrai = tout est annulé à la fin (essai à blanc)
     * @param  ?string  $csv  contenu du CSV de complément (prénom, nom, mail)
     * @param  ?string  $annuaire  contenu de l'annuaire de l'ancien MyTBK (boquettes-data.php ou son JSON)
     * @param  ?string  $foys  slug du pian's qui reçoit les fûts de l'ancienne appli du foy's
     * @param  ?int  $volumeFutCl  volume des fûts dont la désignation n'en donne pas (en cl)
     * @param  string  $fuseau  fuseau des dates de l'ancienne base
     */
    public function executer(bool $essai, ?string $csv = null, ?int $auteurPgId = null, ?string $annuaire = null, ?string $foys = null, ?int $volumeFutCl = null, string $fuseau = 'Europe/Paris'): RapportMigration
    {
        if (Pg::whereNotNull('ancien_id')->exists() || Pians::whereNotNull('ancien_id')->exists()) {
            throw new RuntimeException('La migration a déjà été faite : des comptes repris de l’ancien Buqueur existent déjà.');
        }

        // Les deux bases s'enregistrent l'une après l'autre (MP, puis principale). Une panne
        // entre les deux laisse des reports à nouveau sans PG : relancer les doublerait.
        foreach (Entite::cases() as $entite) {
            if (Mouvement::de($entite)->where('canal', Canal::Migration)->exists()) {
                throw new RuntimeException("Des soldes repris existent déjà sur le compte {$entite->libelle()} alors qu'aucun PG n'a été repris : une migration précédente s'est arrêtée au milieu. Restaure la sauvegarde faite juste avant la migration, puis relance.");
            }
        }

        // Lecture du fichier avant toute écriture : une erreur de fichier n'ouvre aucune transaction.
        $boquettes = $annuaire !== null ? app(MigrationAnnuaire::class)->lire($annuaire) : null;

        $rapport = new RapportMigration;
        $principale = DB::connection();
        $mp = DB::connection(Entite::Mp->connexion());

        $totauxAvant = $this->totauxDesSoldes();

        $principale->beginTransaction();
        $mp->beginTransaction();

        try {
            $this->migrerPians($rapport, $auteurPgId);
            $soldes = $this->migrerPg($rapport, $auteurPgId);
            $this->migrerSoldes($rapport, $soldes);
            app(MigrationHistorique::class)->reprendre($rapport, $fuseau);

            if ($csv !== null) {
                $this->completerAvecCsv($csv, $rapport, $auteurPgId);
            }

            if ($boquettes !== null) {
                app(MigrationAnnuaire::class)->reprendre($boquettes, $rapport, $auteurPgId);
            }

            if ($foys !== null) {
                $bar = Pians::where('slug', $foys)->first()
                    ?? throw new RuntimeException("Pian's introuvable pour les fûts du foy's : « $foys » (slug du pian's, créé par la migration ou à la main).");
                app(MigrationFuts::class)->reprendre($bar, $volumeFutCl, $rapport, $auteurPgId);
            }

            $this->verifier($rapport, $totauxAvant);

            Historique::noter('migration.buqueur', null, [
                'pians' => $rapport->piansCrees,
                'pg' => $rapport->pgCrees,
                'reports_asso' => $rapport->reports[Entite::Asso->value],
                'reports_mp' => $rapport->reports[Entite::Mp->value],
            ], $auteurPgId);
        } catch (Throwable $erreur) {
            $mp->rollBack();
            $principale->rollBack();
            throw $erreur;
        }

        if ($essai || ! $rapport->totauxIdentiques()) {
            $mp->rollBack();
            $principale->rollBack();

            return $rapport;
        }

        $mp->commit();
        $principale->commit();

        return $rapport;
    }

    private function migrerPians(RapportMigration $rapport, ?int $auteurPgId): void
    {
        foreach (DB::connection(self::CONNEXION)->table('users')->orderBy('id_pians')->get() as $ancien) {
            $entite = Entite::tryFrom((int) $ancien->harpagserie);
            if (! $entite) {
                throw new RuntimeException("Pian's n° {$ancien->id_pians} : harpagserie inconnue ({$ancien->harpagserie}).");
            }

            $slug = Str::slug($ancien->username) ?: 'pians';
            if (Pians::where('slug', $slug)->exists()) {
                $slug .= '-'.$ancien->id_pians;
            }

            $pians = Pians::create([
                'nom' => trim($ancien->pians_description) ?: $ancien->username,
                'slug' => $slug,
                'entite' => $entite,
                'a_une_caisse' => false,
                'actif' => true,
                'ancien_id' => $ancien->id_pians,
            ]);

            Historique::noter('pians.migre', $pians, ['ancien_id' => $ancien->id_pians], $auteurPgId);
            $rapport->piansCrees++;
        }
    }

    /**
     * @return list<array{pg_id: int, compte_1: mixed, compte_2: mixed, ancien_id: int}>
     */
    private function migrerPg(RapportMigration $rapport, ?int $auteurPgId): array
    {
        $soldes = [];
        $identites = [];

        foreach (DB::connection(self::CONNEXION)->table('pg')->orderBy('id_pg')->get() as $ancien) {
            $zkAsso = $this->motifDeBlocage($ancien, Entite::Asso);
            $zkMp = $this->motifDeBlocage($ancien, Entite::Mp);

            $pg = Pg::create([
                'buque' => trim($ancien->buque) ?: null,
                'fams' => trim($ancien->fams) ?: null,
                'tbk' => ReunionTabagns::nomActuel($ancien->tbk),
                'promo' => (int) $ancien->proms > 0 ? (string) $ancien->proms : null,
                'etat' => EtatCompte::Actif,
                'zk_asso' => $zkAsso !== null,
                'motif_zk_asso' => $zkAsso,
                'zk_mp' => $zkMp !== null,
                'motif_zk_mp' => $zkMp,
                'avec_alcool' => (int) $ancien->droit_qveur === 1,
                'ancien_id' => $ancien->id_pg,
            ]);

            $this->reprendreLaConnexion($pg, $ancien, $rapport);

            Historique::noter('compte.migre', $pg, ['ancien_id' => $ancien->id_pg, 'zk' => array_map(fn (Entite $e) => $e->libelle(), $pg->comptesZk())], $auteurPgId);

            $rapport->pgCrees++;
            $rapport->pgBloques += $pg->comptesZk() ? 1 : 0;
            $rapport->pgSansAlcool += $pg->avec_alcool ? 0 : 1;

            $cle = $this->cleIdentite($pg->buque, $pg->fams, $pg->promo).'|'.mb_strtolower((string) $pg->tbk);
            $identites[$cle] = ($identites[$cle] ?? 0) + 1;

            $soldes[] = [
                'pg_id' => $pg->id,
                'ancien_id' => (int) $ancien->id_pg,
                'compte_1' => $ancien->solde_compte_1,
                'compte_2' => $ancien->solde_compte_2,
            ];
        }

        $homonymes = Pg::whereNotNull('identifiant')->pluck('identifiant')
            ->countBy(fn (string $i) => mb_strtolower($i))->filter(fn (int $n) => $n > 1)->count();
        if ($homonymes > 0) {
            $rapport->avertissements[] = "$homonymes identifiant(s) porté(s) par plusieurs PG : chacun est reconnu à son mot de passe.";
        }

        $doublons = count(array_filter($identites, fn (int $n) => $n > 1));
        if ($doublons > 0) {
            $rapport->avertissements[] = "$doublons identité(s) buque + fam's + tabagn's + promo en double dans l'ancienne base (comptes repris tous les deux, à fusionner à la main).";
        }

        return $soldes;
    }

    /**
     * Identifiant et mot de passe de l'ancien MyTBK. L'ancienne base mêle des
     * mots de passe en clair et des empreintes bcrypt : les premiers sont
     * hachés ici, les secondes gardées telles quelles. Écrit sans passer par
     * le modèle, qui refuserait une empreinte d'un coût différent du sien.
     */
    private function reprendreLaConnexion(Pg $pg, object $ancien, RapportMigration $rapport): void
    {
        $identifiant = trim((string) ($ancien->username ?? ''));
        $motDePasse = (string) ($ancien->password ?? '');
        if ($identifiant === '' || $motDePasse === '') {
            return;
        }

        // « $2a$ » et « $2y$ » désignent le même calcul, PHP ne nomme que le second.
        $empreinte = preg_replace('/^\$2[ab]\$/', '\$2y\$', $motDePasse);
        if (password_get_info($empreinte)['algoName'] !== 'bcrypt') {
            $empreinte = Hash::make($motDePasse);
        }

        DB::table('pg')->where('id', $pg->id)->update(['identifiant' => $identifiant, 'password' => $empreinte]);
        $rapport->connexionsReprises++;
    }

    /**
     * Pourquoi ce compte était bloqué, ou null. Le ZK de l'ancien site était
     * posé compte par compte ; les débits interdits et le ZK temporaire
     * valaient pour les deux.
     */
    private function motifDeBlocage(object $ancien, Entite $entite): ?string
    {
        $motifs = [];

        if ((int) $ancien->{'compte_'.$entite->value.'_zk'} === 1) {
            $motifs[] = 'ZK dans l’ancien Buqueur';
        }

        if ((int) $ancien->autorise_debits === 0) {
            $motifs[] = 'Débits interdits dans l’ancien Buqueur';
        }

        if ($ancien->zkage_jusqua && Carbon::parse($ancien->zkage_jusqua, 'UTC')->isFuture()) {
            $motifs[] = 'ZK temporaire dans l’ancien Buqueur, jusqu’au '.Carbon::parse($ancien->zkage_jusqua, 'UTC')->timezone(config('app.timezone'))->format('d/m/Y H:i');
        }

        return $motifs ? implode(' ; ', $motifs) : null;
    }

    /**
     * @param  list<array{pg_id: int, compte_1: mixed, compte_2: mixed, ancien_id: int}>  $soldes
     */
    private function migrerSoldes(RapportMigration $rapport, array $soldes): void
    {
        // Un PG qui a déjà été buqué par un pian's MP a un compte MP, même à 0 €.
        $piansMp = DB::connection(self::CONNEXION)->table('users')->where('harpagserie', Entite::Mp->value)->pluck('id_pians');
        $actifsSurMp = DB::connection(self::CONNEXION)->table('buquage')
            ->whereIn('id_pians', $piansMp)
            ->distinct()
            ->pluck('id_pg')
            ->flip();

        // Contrôle indépendant : la somme calculée par l'ancienne base elle-même.
        $sommes = DB::connection(self::CONNEXION)->table('pg')->selectRaw('SUM(solde_compte_1) as compte_1, SUM(solde_compte_2) as compte_2')->first();
        foreach (Entite::cases() as $entite) {
            $rapport->sommeAncienneBaseCentimes[$entite->value] = (int) round((float) $sommes->{'compte_'.$entite->value} * 100);
        }

        foreach ($soldes as $ligne) {
            $this->reprendreSolde($rapport, Entite::Asso, $ligne['pg_id'], $ligne['compte_1'], true);
            $this->reprendreSolde($rapport, Entite::Mp, $ligne['pg_id'], $ligne['compte_2'], isset($actifsSurMp[$ligne['ancien_id']]));
        }
    }

    private function reprendreSolde(RapportMigration $rapport, Entite $entite, int $pgId, mixed $ancienSolde, bool $toujoursOuvrir): void
    {
        $centimes = $this->enCentimes($ancienSolde, $rapport);

        if ($centimes === 0 && ! $toujoursOuvrir) {
            return;
        }

        $this->journal->ouvrirCompte($entite, $pgId);
        $rapport->totalAncienCentimes[$entite->value] += $centimes;

        if ($centimes === 0) {
            return;
        }

        if ($centimes < -$this->journal->decouvertAutorise($entite)) {
            $rapport->sousLeDecouvert[$entite->value]++;
        }

        $this->journal->enregistrer(new NouvelleEcriture(
            entite: $entite,
            pgId: $pgId,
            type: TypeMouvement::ReportANouveau,
            montantCentimes: $centimes,
            canal: Canal::Migration,
            motif: 'Solde repris de l’ancien Buqueur',
            // Décision du 08/12/2026 (docs/decisions.md) : le solde de
            // l'ancienne base est repris tel quel, même sous le découvert.
            autoriserSousLeDecouvert: true,
        ));
        $rapport->reports[$entite->value]++;
    }

    /**
     * L'ancienne base stocke les soldes en nombres à virgule (float) : on
     * arrondit au centime le plus proche, et on compte les soldes arrondis.
     */
    private function enCentimes(mixed $euros, RapportMigration $rapport): int
    {
        $exact = (float) $euros * 100;
        $centimes = (int) round($exact);

        if (abs($exact - $centimes) > 0.01) {
            $rapport->soldesArrondis++;
        }

        return $centimes;
    }

    /**
     * Complète prénom, nom et mail des PG repris, à partir d'un CSV
     * (colonnes : buque, fams, promo, prenom, nom, mail). Le PG est retrouvé
     * par buque + fam's + promo. Une ligne qui ne trouve pas exactement un PG
     * est ignorée et signalée.
     */
    private function completerAvecCsv(string $csv, RapportMigration $rapport, ?int $auteurPgId): void
    {
        $lignes = LecteurTableur::lireCsv($csv);
        if (! $lignes) {
            throw new RuntimeException('Le CSV de complément est vide.');
        }
        if ($manquantes = array_diff(['buque', 'fams', 'promo'], array_keys(reset($lignes)))) {
            throw new RuntimeException('Colonnes manquantes dans le CSV de complément : '.implode(', ', $manquantes).'.');
        }

        $index = [];
        foreach (Pg::whereNotNull('ancien_id')->get(['id', 'buque', 'fams', 'promo']) as $pg) {
            $index[$this->cleIdentite($pg->buque, $pg->fams, $pg->promo)][] = $pg->id;
        }

        $mailsVus = [];

        foreach ($lignes as $i => $ligne) {
            $numero = $i + 2; // ligne 1 = en-têtes
            $trouves = $index[$this->cleIdentite($ligne['buque'], $ligne['fams'], $ligne['promo'])] ?? [];

            if (count($trouves) !== 1) {
                $rapport->avertissements[] = "CSV, ligne $numero : ".(count($trouves) === 0 ? 'aucun PG' : count($trouves).' PG').' avec cette buque, ces fam\'s et cette promo. Ligne ignorée.';

                continue;
            }

            $pg = Pg::find($trouves[0]);
            $modifs = array_filter([
                'prenom' => $ligne['prenom'] ?? '',
                'nom' => $ligne['nom'] ?? '',
            ], fn (string $v) => $v !== '');

            $mail = mb_strtolower($ligne['mail'] ?? '');
            if ($mail !== '') {
                if (! filter_var($mail, FILTER_VALIDATE_EMAIL)) {
                    $rapport->avertissements[] = "CSV, ligne $numero : mail invalide, non repris.";
                } elseif (isset($mailsVus[$mail]) || Pg::where('email', $mail)->exists()) {
                    $rapport->avertissements[] = "CSV, ligne $numero : mail déjà utilisé par un autre PG, non repris.";
                } else {
                    $modifs['email'] = $mail;
                    $mailsVus[$mail] = true;
                }
            }

            if ($modifs) {
                $pg->update($modifs);
                Historique::noter('compte.complete', $pg, ['champs' => array_keys($modifs)], $auteurPgId);
                $rapport->pgCompletesParCsv++;
            }
        }
    }

    private function cleIdentite(?string $buque, ?string $fams, ?string $promo): string
    {
        return mb_strtolower(trim((string) $buque)).'|'.mb_strtolower(trim((string) $fams)).'|'.trim((string) $promo);
    }

    /** @return array<int, int> somme des soldes en cache, par entité */
    private function totauxDesSoldes(): array
    {
        $totaux = [];
        foreach (Entite::cases() as $entite) {
            $totaux[$entite->value] = (int) Solde::de($entite)->sum('solde_centimes');
        }

        return $totaux;
    }

    /** @param array<int, int> $totauxAvant */
    private function verifier(RapportMigration $rapport, array $totauxAvant): void
    {
        foreach ($this->totauxDesSoldes() as $entite => $total) {
            $rapport->totalNouveauCentimes[$entite] = $total - $totauxAvant[$entite];
        }

        foreach (Entite::cases() as $entite) {
            if ($this->journal->ecarts($entite) !== []) {
                throw new RuntimeException("Écart entre soldes et mouvements sur le compte {$entite->libelle()} après migration : rien n'est enregistré.");
            }
        }

        // Chaque solde est arrondi d'un demi-centime au plus ; l'ancienne base additionne des nombres à virgule.
        $tolerance = $rapport->soldesArrondis + 1 + intdiv($rapport->pgCrees, 100);
        foreach (Entite::cases() as $entite) {
            $ecart = abs($rapport->sommeAncienneBaseCentimes[$entite->value] - $rapport->totalAncienCentimes[$entite->value]);
            if ($ecart > $tolerance) {
                $rapport->avertissements[] = "Compte {$entite->libelle()} : la somme calculée par l'ancienne base s'écarte de $ecart centime(s) du total repris, plus que les arrondis ne l'expliquent ($tolerance). À comprendre avant de confirmer.";
            }
        }

        if (! $rapport->totauxIdentiques()) {
            $rapport->avertissements[] = 'Les totaux de l’ancienne base et du nouveau journal ne correspondent pas : rien n’a été enregistré.';
        }
    }
}
