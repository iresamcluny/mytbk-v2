<?php

namespace App\Domaines\Annuaire;

use App\Domaines\Amphis\Horloge;
use App\Domaines\Argent\Entite;
use App\Domaines\Argent\Journal;
use App\Domaines\Argent\Mouvement;
use App\Domaines\Argent\Solde;
use App\Domaines\Historique\Historique;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Création de comptes en masse par import CSV (§ 2.5).
 *
 * Même principe que l'import de buquages :
 * 1. aperçu obligatoire : chaque ligne est OK, en avertissement ou en erreur ;
 * 2. tout ou rien : s'il reste une erreur, rien n'est importé ;
 * 3. le lot est enregistré au nom de l'auteur avec le fichier d'origine,
 *    et il est annulable d'un bloc ;
 * 4. le même fichier importé deux fois est détecté.
 */
class ImportDeComptes
{
    /** Colonnes du modèle téléchargeable, dans l'ordre. */
    public const COLONNES = ['nom', 'prenom', 'buque', 'fams', 'promo', 'tbk', 'mail', 'entites', 'groupe'];

    /** Longueur des colonnes de texte de la table `pg` et du nom d'un groupe. */
    private const LONGUEUR_MAX = 255;

    public function __construct(private Journal $journal) {}

    public static function modeleCsv(): string
    {
        return "\u{FEFF}".implode(';', ['Nom', 'Prénom', 'Buque', "Fam's", 'Promo', "Tabagn's", 'Mail', 'Entités', 'Groupe'])."\r\n"
            .implode(';', ['Dupont', 'Jean', 'Machin', '92-123', '225', 'Cl', 'jean.dupont@ensam.eu', 'asso,mp', 'Promo 225'])."\r\n";
    }

    /**
     * Analyse le fichier sans rien enregistrer.
     *
     * @return array{lignes: list<LigneImport>, erreur_globale: ?string, totaux: array{lignes: int, ok: int, avertissements: int, erreurs: int}}
     */
    public function apercu(string $contenu): array
    {
        $erreurGlobale = null;
        $lignes = [];

        $deja = ImportComptes::where('empreinte_fichier', hash('sha256', $contenu))->whereNull('annule_le')->first();
        if ($deja) {
            $quand = Horloge::afficher($deja->created_at, 'd/m/Y à H:i');
            $erreurGlobale = "Ce fichier a déjà été importé le {$quand} (lot n° {$deja->id}).";
        }

        $donnees = LecteurTableur::lireCsv($contenu);
        if ($donnees === []) {
            $erreurGlobale ??= 'Le fichier est vide ou illisible.';
        } elseif ($manquantes = array_diff(['nom', 'prenom', 'mail'], array_keys(reset($donnees)))) {
            $erreurGlobale ??= 'Colonnes obligatoires manquantes : '.implode(', ', $manquantes).'. Partir du modèle téléchargeable.';
        }

        $mailsVus = [];
        $buquesVues = [];

        foreach ($donnees as $i => $valeurs) {
            $ligne = new LigneImport($i + 2, $valeurs);
            $mail = mb_strtolower($ligne->valeur('mail'));

            if ($ligne->valeur('nom') === '' || $ligne->valeur('prenom') === '') {
                $ligne->erreurs[] = 'Nom et prénom obligatoires.';
            }

            // Au-delà, MariaDB refuserait la ligne au moment d'importer, après un aperçu sans erreur.
            foreach (['nom', 'prenom', 'buque', 'fams', 'promo', 'tbk', 'groupe'] as $colonne) {
                if (mb_strlen($ligne->valeur($colonne)) > self::LONGUEUR_MAX) {
                    $ligne->erreurs[] = "Texte trop long dans la colonne « $colonne » (".self::LONGUEUR_MAX.' caractères au plus).';
                }
            }

            if (! filter_var($mail, FILTER_VALIDATE_EMAIL)) {
                $ligne->erreurs[] = 'Mail invalide.';
            } elseif (isset($mailsVus[$mail])) {
                $ligne->erreurs[] = "Mail en double dans le fichier (ligne {$mailsVus[$mail]}).";
            } elseif (Pg::where('email', $mail)->exists()) {
                $ligne->erreurs[] = 'Un compte existe déjà avec ce mail.';
            }
            $mailsVus[$mail] ??= $ligne->numero;

            if ($ligne->valeur('buque') !== '' && $ligne->valeur('fams') !== '') {
                $cle = mb_strtolower($ligne->valeur('buque').'|'.$ligne->valeur('fams'));
                if (isset($buquesVues[$cle])) {
                    $ligne->erreurs[] = "Buque et fam's en double dans le fichier (ligne {$buquesVues[$cle]}).";
                } elseif (Pg::where('buque', $ligne->valeur('buque'))->where('fams', $ligne->valeur('fams'))->exists()) {
                    $ligne->erreurs[] = "Un compte existe déjà avec cette buque et ce fam's.";
                }
                $buquesVues[$cle] ??= $ligne->numero;
            }

            $ligne->entites = $this->lireEntites($ligne->valeur('entites'), $ligne);

            if ($ligne->valeur('groupe') !== '' && ! Groupe::where('nom', $ligne->valeur('groupe'))->exists()) {
                $ligne->avertissements[] = "Le groupe « {$ligne->valeur('groupe')} » sera créé.";
            }

            $lignes[] = $ligne;
        }

        $compte = fn (string $statut) => count(array_filter($lignes, fn (LigneImport $l) => $l->statut() === $statut));

        return [
            'lignes' => $lignes,
            'erreur_globale' => $erreurGlobale,
            'totaux' => [
                'lignes' => count($lignes),
                'ok' => $compte('ok'),
                'avertissements' => $compte('avertissement'),
                'erreurs' => $compte('erreur'),
            ],
        ];
    }

    /**
     * Importe tout le fichier, ou rien.
     *
     * @throws RuntimeException s'il reste une erreur dans l'aperçu
     */
    public function importer(string $contenu, string $nomFichier, Pg $auteur, ?Carbon $expireLe = null, bool $envoyerIdentifiants = true): ImportComptes
    {
        // Des milliers de comptes d'un coup : les 30 secondes de PHP ne suffisent pas, et s'arrêter
        // après la création laisserait des PG sans compte Asso / MP et sans mail.
        if (! app()->runningInConsole()) {
            set_time_limit(600);
        }

        $apercu = $this->apercu($contenu);

        if ($apercu['erreur_globale'] || $apercu['totaux']['erreurs'] > 0) {
            throw new RuntimeException('Le fichier contient des erreurs : rien n’a été importé. Corrige-le et recommence.');
        }

        // Une seule transaction dans chaque base : si la page est coupée en route, rien n'est créé et on
        // recommence. Sinon des comptes resteraient sans solde ni mail, et le fichier serait refusé
        // (« un compte existe déjà avec ce mail »).
        return DB::transaction(fn () => DB::connection(Entite::Mp->connexion())->transaction(function () use ($apercu, $contenu, $nomFichier, $auteur, $expireLe, $envoyerIdentifiants) {
            $import = ImportComptes::create([
                'auteur_pg_id' => $auteur->id,
                'nom_fichier' => $nomFichier,
                'empreinte_fichier' => hash('sha256', $contenu),
                'contenu_fichier' => $contenu,
                'nombre_comptes' => count($apercu['lignes']),
                'expire_le' => $expireLe,
            ]);

            foreach ($apercu['lignes'] as $ligne) {
                $pg = Pg::create([
                    'nom' => $ligne->valeur('nom'),
                    'prenom' => $ligne->valeur('prenom'),
                    'buque' => $ligne->valeur('buque') ?: null,
                    'fams' => $ligne->valeur('fams') ?: null,
                    'promo' => $ligne->valeur('promo') ?: null,
                    'tbk' => ReunionTabagns::nomActuel($ligne->valeur('tbk')),
                    'email' => mb_strtolower($ligne->valeur('mail')),
                    'etat' => EtatCompte::Actif,
                    'expire_le' => $expireLe,
                    'import_id' => $import->id,
                ]);

                if ($ligne->valeur('groupe') !== '') {
                    $groupe = Groupe::firstOrCreate(
                        ['nom' => $ligne->valeur('groupe')],
                        ['type' => $expireLe ? TypeGroupe::Evenement : TypeGroupe::Libre],
                    );
                    // Le compte vient d'être créé : pas besoin de relire tous les membres (très lent pour toute une promo).
                    $groupe->membres()->attach($pg->id);
                }

                foreach ($ligne->entites as $entite) {
                    $this->journal->ouvrirCompte($entite, $pg->id);
                }
                if ($envoyerIdentifiants) {
                    // La file est dans la même base : le mail part si, et seulement si, l'import est gardé.
                    $pg->notify(new BienvenueNotification);
                }
            }

            Historique::noter('import_comptes.fait', $import, ['comptes' => $import->nombre_comptes], $auteur->id);

            return $import;
        }));
    }

    /**
     * Annule un lot d'un bloc. Les comptes sans aucune trace (ni mouvement,
     * ni rôle) sont supprimés ; les autres sont désactivés, car on ne supprime
     * jamais un compte qui a de l'historique.
     *
     * @return array{supprimes: int, desactives: int}
     */
    public function annuler(ImportComptes $import, Pg $auteur): array
    {
        if ($import->annule_le) {
            throw new RuntimeException('Ce lot est déjà annulé.');
        }

        $supprimes = 0;
        $desactives = 0;

        foreach ($import->comptes()->get() as $pg) {
            $aUneTrace = $pg->appartenances()->exists()
                || Mouvement::de(Entite::Asso)->where('pg_id', $pg->id)->exists()
                || Mouvement::de(Entite::Mp)->where('pg_id', $pg->id)->exists();

            if ($aUneTrace) {
                app(GestionComptes::class)->changerEtat($pg, EtatCompte::Desactive, "Annulation du lot d'import n° {$import->id}", $auteur->id);
                $desactives++;

                continue;
            }

            foreach (Entite::cases() as $entite) {
                Solde::de($entite)->whereKey($pg->id)->delete();
            }
            $pg->groupes()->detach();
            DB::table('password_reset_tokens')->where('email', $pg->email)->delete();
            $pg->delete();
            $supprimes++;
        }

        $import->update(['annule_le' => now(), 'annule_par_pg_id' => $auteur->id]);
        Historique::noter('import_comptes.annule', $import, ['supprimes' => $supprimes, 'desactives' => $desactives], $auteur->id);

        return ['supprimes' => $supprimes, 'desactives' => $desactives];
    }

    /** @return list<Entite> */
    private function lireEntites(string $texte, LigneImport $ligne): array
    {
        if (trim($texte) === '') {
            return [Entite::Asso];
        }

        $entites = [];
        foreach (preg_split('/[\s,+\/]+/', mb_strtolower(trim($texte))) as $morceau) {
            $entite = match ($morceau) {
                'asso', '1' => Entite::Asso,
                'mp', '2' => Entite::Mp,
                '' => null,
                default => false,
            };
            if ($entite === false) {
                $ligne->erreurs[] = "Entité inconnue : « $morceau » (attendu : asso, mp).";
            } elseif ($entite) {
                $entites[$entite->value] = $entite;
            }
        }

        return array_values($entites);
    }
}
