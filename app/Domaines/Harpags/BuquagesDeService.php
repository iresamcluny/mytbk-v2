<?php

namespace App\Domaines\Harpags;

use App\Domaines\Amphis\Horloge;
use App\Domaines\Annuaire\EtatCompte;
use App\Domaines\Annuaire\LecteurTableur;
use App\Domaines\Annuaire\Pg;
use App\Domaines\Argent\Canal;
use App\Domaines\Argent\Entite;
use App\Domaines\Argent\Exceptions\OperationRefusee;
use App\Domaines\Argent\Journal;
use App\Domaines\Argent\Montant;
use App\Domaines\Argent\Mouvement;
use App\Domaines\Argent\NouvelleEcriture;
use App\Domaines\Argent\TypeMouvement;
use App\Domaines\Contestations\Contestations;
use App\Domaines\Droits\MembreRole;
use App\Domaines\Droits\Permission;
use App\Domaines\Droits\Role;
use App\Domaines\Historique\Historique;
use App\Domaines\Pians\Pians;
use App\Domaines\Reglages\Reglages;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Buquer au nom d'un service (§ 4.1) : un harpag's débite des PG pour un
 * service (C-vis, bb, gala…), un par un ou par import CSV.
 *
 * Règles :
 * - il faut être membre du rôle (une série harpag's, liée à une entité) avec
 *   la permission « Buquer au nom d'un service » ;
 * - le service doit être autorisé pour ce rôle (réglé par l'admin) et être
 *   de la même entité : on ne débite jamais le compte de l'autre entité ;
 * - le journal enregistre trois choses distinctes : qui a saisi (le
 *   harpag's), le canal (harpag's) et le service bénéficiaire ;
 * - anti-négatif comme partout (découvert réglable), SAUF pour un compte
 *   bloqué ou désactivé, avec un motif obligatoire (§ 3.8) ;
 * - un import est tout ou rien, avec aperçu, fichier d'origine conservé,
 *   détection du double import, et annulable d'un bloc.
 *
 * L'argent passe uniquement par Journal.
 */
class BuquagesDeService
{
    /** Colonnes du modèle CSV, dans l'ordre. */
    public const COLONNES = ['identifiant', 'montant', 'description', 'motif'];

    private const LONGUEUR_DESCRIPTION = 120;

    private const LONGUEUR_MOTIF = 60;

    public function __construct(private Journal $journal) {}

    public static function modeleCsv(): string
    {
        return "\u{FEFF}".implode(';', ['Identifiant', 'Montant', 'Description', 'Motif'])."\r\n"
            .implode(';', ['Machin 92-123', '25,00', 'Pull taille M', ''])."\r\n";
    }

    // --- Droits et services autorisés ----------------------------------------

    public function peutBuquer(Pg $auteur, Role $role): bool
    {
        if ($role->entite === null) {
            return false;
        }

        $membre = MembreRole::with('niveau')->where('role_id', $role->id)->where('pg_id', $auteur->id)->first();

        return $membre !== null && in_array(Permission::BuquerPourUnService->value, $membre->niveau->permissions, true);
    }

    /** @return Collection<int, Pians> les services actifs autorisés pour ce rôle, de la même entité */
    public function servicesAutorises(Role $role): Collection
    {
        if ($role->entite === null) {
            return collect();
        }

        return Pians::query()
            ->whereIn('id', DB::table('services_harpags')->where('role_id', $role->id)->pluck('pians_id'))
            ->where('actif', true)
            ->where('entite', $role->entite->value)
            ->orderBy('nom')
            ->get();
    }

    public function autoriserService(Pg $admin, Role $role, Pians $service): void
    {
        $this->exigerAdmin($admin);

        if ($role->entite === null || $service->entite !== $role->entite) {
            throw new BuquageServiceRefuse('Le service doit être de la même entité que la série harpag’s.');
        }

        DB::table('services_harpags')->insertOrIgnore(['role_id' => $role->id, 'pians_id' => $service->id]);
        Historique::noter('harpags.service_autorise', $role, ['service' => $service->nom], $admin->id);
    }

    public function retirerService(Pg $admin, Role $role, Pians $service): void
    {
        $this->exigerAdmin($admin);

        if (DB::table('services_harpags')->where('role_id', $role->id)->where('pians_id', $service->id)->delete() > 0) {
            Historique::noter('harpags.service_retire', $role, ['service' => $service->nom], $admin->id);
        }
    }

    // --- Un buquage -----------------------------------------------------------

    /**
     * Débite un PG au nom d'un service.
     *
     * @param  ?string  $motif  obligatoire si le compte est bloqué ou désactivé
     *
     * @throws OperationRefusee
     */
    public function buquer(Pg $auteur, Role $role, Pians $service, Pg $cible, int $centimes, string $description, ?string $motif = null, ?string $uuid = null, ?int $lotId = null): Mouvement
    {
        $this->exigerDroit($auteur, $role);
        $this->exigerService($role, $service);

        $mouvement = $this->ecrire($auteur, $role, $service, $cible, $centimes, $description, $motif, $uuid, $lotId);

        // Un buquage seul prévient tout de suite les zidents du service ; un lot les prévient une fois, à la fin.
        if ($lotId === null) {
            app(Contestations::class)->prevenirLesZidents($service, 1, $centimes, $description);
        }

        return $mouvement;
    }

    /**
     * Écrit le buquage dans le journal après les règles d'argent (montant, compte,
     * anti-négatif, motif). Les DROITS sont vérifiés par l'appelant : le harpag's
     * qui buque pour un service (buquer), ou celui qui valide la liste d'un bar
     * (ListesDeBuquage).
     *
     * @throws OperationRefusee
     */
    public function ecrire(Pg $auteur, Role $role, Pians $service, Pg $cible, int $centimes, string $description, ?string $motif = null, ?string $uuid = null, ?int $lotId = null, bool $decouvertPermis = false): Mouvement
    {
        if ($service->entite !== $role->entite) {
            throw new BuquageServiceRefuse('Ce service n’est pas de la même entité que ta série : impossible de débiter l’autre compte.');
        }

        [$erreurs] = $this->controler($role->entite, $cible, $centimes, $description, $motif, decouvertPermis: $decouvertPermis);
        if ($erreurs) {
            throw new BuquageServiceRefuse($erreurs[0]);
        }

        $motif = trim((string) $motif);

        return $this->journal->enregistrer(new NouvelleEcriture(
            entite: $role->entite,
            pgId: $cible->id,
            type: TypeMouvement::BuquageService,
            montantCentimes: -$centimes,
            canal: Canal::Harpags,
            operateurPgId: $auteur->id,
            piansId: $service->id,
            motif: $this->libelle($service, $description, $motif),
            uuid: $uuid,
            lotId: $lotId,
            // Compte bloqué ou désactivé (§ 3.8) : le harpag's peut récupérer un negat'ss.
            autoriserSousLeDecouvert: $decouvertPermis || ! $cible->estActifSansZk($role->entite),
        ));
    }

    /** « Harpag's (C-vis) : Pull taille M », vu par le PG dans son historique. */
    public function libelle(Pians $service, string $description, string $motif = ''): string
    {
        $libelle = "Harpag's ({$service->nom}) : ".trim($description);
        if ($motif !== '') {
            $libelle .= " [motif : $motif]";
        }

        return mb_substr($libelle, 0, 255);
    }

    /**
     * Les règles sur un PG et un montant, sans rien enregistrer.
     *
     * @param  int  $dejaDebite  ce qui sera déjà débité à ce PG dans le même lot
     * @return array{0: list<string>, 1: list<string>} [erreurs, avertissements]
     */
    public function controler(Entite $entite, Pg $cible, int $centimes, string $description, ?string $motif, int $dejaDebite = 0, bool $decouvertPermis = false): array
    {
        $erreurs = [];
        $avertissements = [];
        $maximum = (int) Reglages::valeur('harpags.montant_max_centimes');
        $motif = trim((string) $motif);

        if ($centimes <= 0) {
            $erreurs[] = 'Le montant doit être supérieur à 0 €.';
        } elseif ($centimes > $maximum) {
            $erreurs[] = 'Le montant dépasse le maximum autorisé ('.Montant::formater($maximum).').';
        }

        if (trim($description) === '') {
            $erreurs[] = 'La description est obligatoire.';
        } elseif (mb_strlen(trim($description)) > self::LONGUEUR_DESCRIPTION) {
            $erreurs[] = 'La description est trop longue ('.self::LONGUEUR_DESCRIPTION.' caractères au plus).';
        }

        if (mb_strlen($motif) > self::LONGUEUR_MOTIF) {
            $erreurs[] = 'Le motif est trop long ('.self::LONGUEUR_MOTIF.' caractères au plus).';
        }

        if ($cible->anonymise_le || $cible->etat === EtatCompte::Archive) {
            $erreurs[] = 'Ce compte est archivé ou anonymisé.';

            return [$erreurs, $avertissements];
        }

        $solde = $this->journal->solde($entite, $cible->id);
        if ($solde === null) {
            $erreurs[] = "Ce PG n'a pas de compte {$entite->libelle()}.";

            return [$erreurs, $avertissements];
        }

        $actif = $cible->estActifSansZk($entite);
        if (! $actif) {
            if ($motif === '') {
                $erreurs[] = "Compte {$cible->libelleEtat($entite)} : un motif est obligatoire.";
            } else {
                $avertissements[] = "Compte {$cible->libelleEtat($entite)} : débité malgré tout, avec le motif « $motif ».";
            }
        }

        // Le mode absence n'arrête pas un buquage de harpag's (§ 3.8) : on le dit seulement.
        if ($this->journal->enModeAbsence($entite, $cible->id)) {
            $avertissements[] = 'Compte en mode absence : débité quand même.';
        }

        $apres = $solde - $dejaDebite - $centimes;
        if ($centimes > 0) {
            $sousLeDecouvert = $apres < -$this->journal->decouvertAutorise($entite);
            if ($actif && $sousLeDecouvert && $decouvertPermis) {
                $avertissements[] = 'Sous le découvert autorisé : le compte passera à '.Montant::formater($apres).'.';
            } elseif ($actif && $sousLeDecouvert) {
                $erreurs[] = 'Solde insuffisant : le compte passerait à '.Montant::formater($apres).', sous le découvert autorisé.';
            } elseif ($apres < 0) {
                $avertissements[] = 'Le compte passera à '.Montant::formater($apres).'.';
            }
        }

        return [$erreurs, $avertissements];
    }

    // --- Annuler ----------------------------------------------------------------

    /**
     * Annule un buquage fait seul (pas un lot) par contre-écriture.
     *
     * @throws OperationRefusee
     */
    public function annulerBuquage(Pg $auteur, Role $role, Mouvement $mouvement): Mouvement
    {
        $this->exigerDroit($auteur, $role);

        $estDeLaSerie = $mouvement->type === TypeMouvement::BuquageService
            && $mouvement->canal === Canal::Harpags
            && $mouvement->entite === $role->entite
            && $mouvement->operateur_pg_id !== null
            && MembreRole::where('role_id', $role->id)->where('pg_id', $mouvement->operateur_pg_id)->exists();

        if (! $estDeLaSerie) {
            throw new BuquageServiceRefuse('Ce buquage n’a pas été fait par ta série harpag’s.');
        }
        if ($mouvement->lot_id !== null) {
            throw new BuquageServiceRefuse("Ce buquage fait partie du lot n° {$mouvement->lot_id} : on annule le lot en entier.");
        }

        $annulation = $this->journal->annuler($mouvement, Canal::Harpags, $auteur->id, 'Annulation d’un buquage pour '.(Pians::find($mouvement->pians_id)?->nom ?? 'un service'));
        Historique::noter('harpags.buquage_annule', $role, ['mouvement' => $mouvement->id, 'entite' => $role->entite->value], $auteur->id);

        return $annulation;
    }

    /**
     * Annule tout un lot d'un coup.
     *
     * @return int le nombre de buquages annulés
     *
     * @throws OperationRefusee
     */
    public function annulerLot(Pg $auteur, LotBuquage $lot): int
    {
        $this->exigerDroit($auteur, $lot->role);

        return $this->defaireLot($auteur, $lot);
    }

    /**
     * Contre-écrit tout le lot. Les droits sont vérifiés par l'appelant
     * (annulerLot, ou ListesDeBuquage pour la liste d'un bar).
     *
     * @throws OperationRefusee
     */
    public function defaireLot(Pg $auteur, LotBuquage $lot): int
    {
        if ($lot->annule_le) {
            throw new BuquageServiceRefuse('Ce lot est déjà annulé.');
        }

        $entite = $lot->entite;

        $nombre = DB::connection($entite->connexion())->transaction(function () use ($lot, $auteur, $entite) {
            $origines = Mouvement::de($entite)
                ->where('lot_id', $lot->id)
                ->where('type', TypeMouvement::BuquageService->value)
                ->whereNotExists(fn ($q) => $q->from('mouvements as a')->whereColumn('a.annule_mouvement_id', 'mouvements.id'))
                ->get();

            foreach ($origines as $origine) {
                $this->journal->annuler($origine, Canal::Harpags, $auteur->id, "Annulation du lot n° {$lot->id}");
            }

            return $origines->count();
        });

        $lot->update(['annule_le' => now(), 'annule_par_pg_id' => $auteur->id]);
        Historique::noter('harpags.lot_annule', $lot, ['buquages' => $nombre], $auteur->id);

        return $nombre;
    }

    // --- Import CSV ---------------------------------------------------------------

    /**
     * Analyse le fichier sans rien enregistrer.
     *
     * @return array{lignes: list<LigneDeLot>, erreur_globale: ?string, totaux: array{lignes: int, ok: int, avertissements: int, erreurs: int, centimes: int}}
     */
    public function apercu(Role $role, Pians $service, string $contenu): array
    {
        $this->exigerService($role, $service);

        $erreurGlobale = null;
        $lignes = [];

        $deja = LotBuquage::select('id', 'created_at')->where('empreinte_fichier', hash('sha256', $contenu))->whereNull('annule_le')->first();
        if ($deja) {
            $quand = Horloge::afficher($deja->created_at, 'd/m/Y à H:i');
            $erreurGlobale = "Ce fichier a déjà été importé le {$quand} (lot n° {$deja->id}).";
        }

        $donnees = LecteurTableur::lireCsv($contenu);
        if ($donnees === []) {
            $erreurGlobale ??= 'Le fichier est vide ou illisible.';
        } elseif ($manquantes = array_diff(['identifiant', 'montant', 'description'], array_keys($donnees[0]))) {
            $erreurGlobale ??= 'Colonnes obligatoires manquantes : '.implode(', ', $manquantes).'. Partir du modèle téléchargeable.';
        }

        $vus = [];

        foreach ($donnees as $i => $valeurs) {
            $ligne = new LigneDeLot($i + 2, $valeurs);
            $ligne->centimes = Montant::lire($ligne->valeur('montant'));

            if ($ligne->centimes === null) {
                $ligne->erreurs[] = 'Montant illisible (exemple : 12,50).';
            }

            [$pg, $probleme] = $this->trouverPg($ligne->valeur('identifiant'));
            if ($probleme) {
                $ligne->erreurs[] = $probleme;
            } elseif ($pg) {
                $ligne->pg = $pg;
                if (isset($vus[$pg->id])) {
                    $ligne->erreurs[] = "Doublon dans le fichier : même PG que la ligne {$vus[$pg->id]}.";
                }
                $vus[$pg->id] ??= $ligne->numero;

                [$erreurs, $avertissements] = $this->controler($role->entite, $pg, $ligne->centimes ?? 0, $ligne->valeur('description'), $ligne->valeur('motif'));
                // Un montant illisible est déjà signalé : pas de deuxième erreur sur « supérieur à 0 ».
                $ligne->erreurs = [...$ligne->erreurs, ...($ligne->centimes === null ? array_slice($erreurs, 1) : $erreurs)];
                $ligne->avertissements = $avertissements;
            }

            $lignes[] = $ligne;
        }

        $compte = fn (string $statut) => count(array_filter($lignes, fn (LigneDeLot $l) => $l->statut() === $statut));

        return [
            'lignes' => $lignes,
            'erreur_globale' => $erreurGlobale,
            'totaux' => [
                'lignes' => count($lignes),
                'ok' => $compte('ok'),
                'avertissements' => $compte('avertissement'),
                'erreurs' => $compte('erreur'),
                'centimes' => array_sum(array_map(fn (LigneDeLot $l) => $l->centimes ?? 0, $lignes)),
            ],
        ];
    }

    /**
     * Importe tout le fichier, ou rien.
     *
     * @throws OperationRefusee s'il reste une erreur dans l'aperçu
     */
    public function importer(Pg $auteur, Role $role, Pians $service, string $contenu, string $nomFichier): LotBuquage
    {
        $this->exigerDroit($auteur, $role);

        $apercu = $this->apercu($role, $service, $contenu);
        if ($apercu['erreur_globale'] || $apercu['totaux']['erreurs'] > 0) {
            throw new BuquageServiceRefuse('Le fichier contient des erreurs : rien n’a été importé. Corrige-le et recommence.');
        }

        $lot = LotBuquage::create([
            'role_id' => $role->id,
            'pians_id' => $service->id,
            'entite' => $role->entite,
            'auteur_pg_id' => $auteur->id,
            'nom_fichier' => $nomFichier,
            'empreinte_fichier' => hash('sha256', $contenu),
            'contenu_fichier' => $contenu,
            'nombre_lignes' => count($apercu['lignes']),
            'total_centimes' => $apercu['totaux']['centimes'],
        ]);

        try {
            // Le compte 2 est dans une autre base : si une ligne échoue, tout le
            // lot s'annule dans la base de l'entité, puis on retire la fiche du lot.
            DB::connection($role->entite->connexion())->transaction(function () use ($apercu, $auteur, $role, $service, $lot) {
                foreach ($apercu['lignes'] as $ligne) {
                    $this->buquer($auteur, $role, $service, $ligne->pg, $ligne->centimes, $ligne->valeur('description'), $ligne->valeur('motif'), null, $lot->id);
                }
            });
        } catch (Throwable $e) {
            $lot->delete();
            throw $e;
        }

        app(Contestations::class)->prevenirLesZidents($service, $lot->nombre_lignes, $lot->total_centimes, "import {$nomFichier}");
        Historique::noter('harpags.lot_importe', $lot, ['service' => $service->nom, 'lignes' => $lot->nombre_lignes, 'total_centimes' => $lot->total_centimes], $auteur->id);

        return $lot;
    }

    /**
     * « Machin 92-123 » (buque et fam's) ou le numéro du compte.
     *
     * @return array{0: ?Pg, 1: ?string} le PG, ou le problème
     */
    public function trouverPg(string $identifiant): array
    {
        $identifiant = trim(preg_replace('/\s+/', ' ', $identifiant));
        if ($identifiant === '') {
            return [null, 'Identifiant du PG manquant.'];
        }

        if (ctype_digit($identifiant)) {
            $pg = Pg::find((int) $identifiant);

            return $pg ? [$pg, null] : [null, "PG introuvable (numéro $identifiant)."];
        }

        $trouves = Pg::query()
            ->whereNull('anonymise_le')
            ->where(fn (Builder $q) => $q->whereRaw("LOWER(CONCAT(COALESCE(buque, ''), ' ', COALESCE(fams, ''))) = ?", [mb_strtolower($identifiant)]))
            ->limit(2)
            ->get();

        return match ($trouves->count()) {
            0 => [null, "PG introuvable : « $identifiant »."],
            1 => [$trouves->first(), null],
            default => [null, "Plusieurs PG correspondent à « $identifiant » : utiliser le numéro du compte."],
        };
    }

    // --- Ce qui s'affiche -----------------------------------------------------------

    /**
     * Les derniers buquages faits seuls par la série, encore actifs.
     *
     * @return Collection<int, Mouvement>
     */
    public function derniersBuquages(Role $role, int $nombre = 15): Collection
    {
        if ($role->entite === null) {
            return collect();
        }

        // Pas de with() : pour le compte 2 le journal est dans une autre base que `pg` et `pians`.
        $mouvements = Mouvement::de($role->entite)
            ->where('type', TypeMouvement::BuquageService->value)
            ->whereNull('lot_id')
            ->whereIn('operateur_pg_id', MembreRole::where('role_id', $role->id)->pluck('pg_id'))
            ->whereNotExists(fn ($q) => $q->from('mouvements as a')->whereColumn('a.annule_mouvement_id', 'mouvements.id'))
            ->orderByDesc('id')
            ->limit($nombre)
            ->get();

        $pgs = Pg::whereIn('id', $mouvements->pluck('pg_id'))->get()->keyBy('id');
        $services = Pians::whereIn('id', $mouvements->pluck('pians_id')->filter())->get()->keyBy('id');

        return $mouvements->each(function (Mouvement $m) use ($pgs, $services) {
            $m->setRelation('pg', $pgs->get($m->pg_id));
            $m->setRelation('pians', $services->get($m->pians_id));
        });
    }

    /** @return Collection<int, LotBuquage> */
    public function derniersLots(Role $role, int $nombre = 10): Collection
    {
        // Sans `contenu_fichier` : le fichier d'origine (jusqu'à 2 Mo) ne sert pas à la liste.
        return LotBuquage::with('service', 'auteur')
            ->select('id', 'role_id', 'pians_id', 'entite', 'auteur_pg_id', 'nom_fichier', 'nombre_lignes', 'total_centimes', 'annule_le', 'created_at')
            ->where('role_id', $role->id)->orderByDesc('id')->limit($nombre)->get();
    }

    // --- Garde-fous ------------------------------------------------------------------

    private function exigerDroit(Pg $auteur, Role $role): void
    {
        if ($role->entite === null) {
            throw new BuquageServiceRefuse('Ce rôle n’est lié à aucune entité (compte 1 ou 2).');
        }
        if (! $this->peutBuquer($auteur, $role)) {
            throw new BuquageServiceRefuse('Tu n’as pas le droit de buquer au nom d’un service avec ce rôle.');
        }
    }

    private function exigerService(Role $role, Pians $service): void
    {
        if ($role->entite === null || $service->entite !== $role->entite) {
            throw new BuquageServiceRefuse('Ce service n’est pas de la même entité que ta série : impossible de débiter l’autre compte.');
        }
        if (! $service->actif || ! $this->servicesAutorises($role)->contains('id', $service->id)) {
            throw new BuquageServiceRefuse("Ta série n'a pas le droit de buquer pour « {$service->nom} ».");
        }
    }

    private function exigerAdmin(Pg $pg): void
    {
        if (! $pg->estAdminIresam()) {
            throw new BuquageServiceRefuse('Seul un admin iresam règle les services autorisés.');
        }
    }
}
