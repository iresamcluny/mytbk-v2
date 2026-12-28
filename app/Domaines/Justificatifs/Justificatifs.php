<?php

namespace App\Domaines\Justificatifs;

use App\Domaines\Amphis\Horloge;
use App\Domaines\Annuaire\Pg;
use App\Domaines\Argent\Entite;
use App\Domaines\CarteBleue\DepenseCb;
use App\Domaines\Droits\MembreRole;
use App\Domaines\Droits\Permission;
use App\Domaines\Droits\Role;
use App\Domaines\Harpags\EcritureCsv;
use App\Domaines\Historique\Historique;
use App\Domaines\Pians\Pians;
use App\Domaines\Reglages\Reglages;
use App\Domaines\Stock\BonReception;
use App\Domaines\Stock\MouvementStock;
use App\Domaines\Stock\Stock;
use App\Domaines\Stock\StockRefuse;
use App\Domaines\Stock\TypeMouvementStock;
use Carbon\CarbonInterface;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;
use ZipArchive;

/**
 * Les justificatifs des entrées de stock (ticket de caisse, facture, bon de
 * commande) : joints par le bar, vérifiés par les harpag's de son entité,
 * pour rapprocher chaque achat de la compta.
 *
 * - Une entrée qui coûte de l'argent (un prix d'achat sur une ligne) EXIGE un
 *   justificatif avec son montant TTC ; une correction ou un don (aucun prix)
 *   le laisse facultatif.
 * - Exception : « ticket perdu », avec un motif. Le harpag's le voit à part.
 * - Le fichier (photo ou PDF) est gardé hors du dossier public ; il n'est
 *   servi qu'aux personnes qui y ont droit (peutVoir).
 * - Le harpag's marque la pièce « vérifiée », ou « à refaire » avec un motif ;
 *   chaque décision se défait.
 * - Conservation : 10 ans, comme les autres pièces comptables (jamais purgées).
 */
class Justificatifs
{
    /** Types acceptés (déterminés par le contenu du fichier, pas par son nom). */
    public const TYPES = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'application/pdf' => 'pdf',
    ];

    private const DISQUE = 'local';

    public function __construct(private Stock $stock) {}

    // --- Côté bar : joindre ------------------------------------------------------------

    /** Une entrée est un achat dès qu'une ligne a un prix payé. */
    public static function estRequis(array $lignes): bool
    {
        foreach ($lignes as $l) {
            if ((int) ($l['nombre'] ?? 0) > 0 && (int) ($l['prix_centimes'] ?? 0) > 0) {
                return true;
            }
        }

        return false;
    }

    /**
     * Enregistre la réception ET sa pièce, ou rien. Le justificatif est exigé
     * si l'entrée est un achat.
     *
     * @param  list<array{conditionnement_id: int, nombre: int, prix_centimes?: ?int, saisie?: string}>  $lignes
     *
     * @throws JustificatifRefuse
     * @throws StockRefuse
     */
    public function recevoir(Pians $bar, Pg $auteur, array $lignes, ?string $fournisseur, ?string $recuLe, ?UploadedFile $fichier, ?int $ttcCentimes, bool $ticketPerdu, ?string $motifPerdu): BonReception
    {
        $piece = $this->controler(self::estRequis($lignes), $fichier, $ttcCentimes, $ticketPerdu, $motifPerdu);

        $chemin = null;

        try {
            return DB::transaction(function () use ($bar, $auteur, $lignes, $fournisseur, $recuLe, $fichier, $ttcCentimes, $motifPerdu, $piece, &$chemin) {
                $bon = $this->stock->recevoir($bar, $auteur, $lignes, $fournisseur, $recuLe);

                if ($piece) {
                    $chemin = $this->creer($bar, $bar->entite, $auteur, $bon, null, $fichier, $ttcCentimes, $motifPerdu);
                }

                return $bon;
            });
        } catch (Throwable $e) {
            if ($chemin) {
                Storage::disk(self::DISQUE)->delete($chemin);
            }
            throw $e;
        }
    }

    /**
     * Joint (ou remplace) la pièce d'un bon déjà enregistré : après un « à
     * refaire », ou pour un bon sans pièce. Une pièce déjà vérifiée ne se
     * remplace pas : le harpag's annule d'abord sa vérification.
     *
     * @throws JustificatifRefuse
     */
    public function joindre(Pg $auteur, BonReception $bon, ?UploadedFile $fichier, ?int $ttcCentimes, bool $ticketPerdu, ?string $motifPerdu): Justificatif
    {
        $bar = Pians::findOrFail($bon->pians_id);
        if (! $auteur->aLaPermission(Permission::GererStock, $bar)) {
            throw new JustificatifRefuse('Tu n’as pas le droit de gérer le stock de ce bar.');
        }

        $existant = Justificatif::where('bon_reception_id', $bon->id)->first();
        if ($existant && $existant->statut === StatutJustificatif::Verifie) {
            throw new JustificatifRefuse('Cette pièce est déjà vérifiée : demande au harpag’s d’annuler sa vérification pour la remplacer.');
        }

        if (! $this->controler(true, $fichier, $ttcCentimes, $ticketPerdu, $motifPerdu)) {
            throw new JustificatifRefuse('Joins le ticket ou la facture (photo ou PDF), ou déclare-le perdu avec un motif.');
        }

        $ancienChemin = $existant?->fichier;
        $chemin = null;

        try {
            $justificatif = DB::transaction(function () use ($bar, $auteur, $bon, $fichier, $ttcCentimes, $motifPerdu, $existant, &$chemin) {
                $existant?->delete();
                $chemin = $this->creer($bar, $bar->entite, $auteur, $bon, null, $fichier, $ttcCentimes, $motifPerdu);

                return Justificatif::where('bon_reception_id', $bon->id)->firstOrFail();
            });
        } catch (Throwable $e) {
            if ($chemin) {
                Storage::disk(self::DISQUE)->delete($chemin);
            }
            throw $e;
        }

        if ($ancienChemin) {
            Storage::disk(self::DISQUE)->delete($ancienChemin);
        }

        return $justificatif;
    }

    /**
     * Joint (ou remplace) la pièce d'une dépense de la carte bleue. La pièce
     * est TOUJOURS exigée (fichier avec son TTC, ou ticket perdu avec motif).
     * Une pièce déjà vérifiée ne se remplace pas.
     *
     * @throws JustificatifRefuse
     */
    public function joindreADepense(Pg $auteur, DepenseCb $depense, ?UploadedFile $fichier, ?int $ttcCentimes, bool $ticketPerdu, ?string $motifPerdu): Justificatif
    {
        $existant = Justificatif::where('depense_cb_id', $depense->id)->first();
        if ($existant && $existant->statut === StatutJustificatif::Verifie) {
            throw new JustificatifRefuse('Cette pièce est déjà vérifiée : demande au trésorier d’annuler sa vérification pour la remplacer.');
        }

        $this->controler(true, $fichier, $ttcCentimes, $ticketPerdu, $motifPerdu);

        $ancienChemin = $existant?->fichier;
        $chemin = null;

        try {
            $justificatif = DB::transaction(function () use ($auteur, $depense, $fichier, $ttcCentimes, $motifPerdu, $existant, &$chemin) {
                $existant?->delete();
                $chemin = $this->creer(null, Entite::Asso, $auteur, null, $depense, $fichier, $ttcCentimes, $motifPerdu);

                return Justificatif::where('depense_cb_id', $depense->id)->firstOrFail();
            });
        } catch (Throwable $e) {
            if ($chemin) {
                Storage::disk(self::DISQUE)->delete($chemin);
            }
            throw $e;
        }

        if ($ancienChemin) {
            Storage::disk(self::DISQUE)->delete($ancienChemin);
        }

        return $justificatif;
    }

    /**
     * Les règles sur la pièce, sans rien enregistrer.
     *
     * @return bool vrai s'il y a une pièce (fichier ou ticket perdu) à enregistrer
     *
     * @throws JustificatifRefuse
     */
    private function controler(bool $requis, ?UploadedFile $fichier, ?int $ttcCentimes, bool $ticketPerdu, ?string $motifPerdu): bool
    {
        if ($fichier) {
            if (! $fichier->isValid()) {
                throw new JustificatifRefuse('Le fichier n’a pas pu être envoyé : réessaie.');
            }
            $maximum = (int) Reglages::valeur('justificatifs.taille_max_mo');
            if ($fichier->getSize() > $maximum * 1024 * 1024) {
                throw new JustificatifRefuse("Le fichier est trop gros ($maximum Mo au plus).");
            }
            if (! isset(self::TYPES[$fichier->getMimeType()])) {
                throw new JustificatifRefuse('Joins une photo (JPEG, PNG, WebP) ou un PDF.');
            }
            if ($ttcCentimes === null || $ttcCentimes <= 0) {
                throw new JustificatifRefuse('Saisis le montant TTC écrit sur la pièce (exemple : 54,20).');
            }

            return true;
        }

        if ($ticketPerdu) {
            $motif = trim((string) $motifPerdu);
            if (mb_strlen($motif) < 3 || mb_strlen($motif) > 200) {
                throw new JustificatifRefuse('Ticket perdu : explique en quelques mots pourquoi (200 caractères au plus).');
            }

            return true;
        }

        if ($requis) {
            throw new JustificatifRefuse('Cette entrée coûte de l’argent : joins le ticket ou la facture (photo ou PDF), ou déclare-le perdu avec un motif.');
        }

        return false;
    }

    /** Écrit la ligne et le fichier. Renvoie le chemin du fichier écrit (pour le défaire si la suite échoue). */
    private function creer(?Pians $bar, Entite $entite, Pg $auteur, ?BonReception $bon, ?DepenseCb $depense, ?UploadedFile $fichier, ?int $ttcCentimes, ?string $motifPerdu): ?string
    {
        $chemin = null;
        $donnees = [
            'pians_id' => $bar?->id,
            'entite' => $entite,
            'bon_reception_id' => $bon?->id,
            'depense_cb_id' => $depense?->id,
            'auteur_pg_id' => $auteur->id,
            'statut' => StatutJustificatif::AVerifier,
        ];

        if ($fichier) {
            $extension = self::TYPES[$fichier->getMimeType()];
            $chemin = $fichier->storeAs('justificatifs/'.now()->format('Y'), Str::uuid().'.'.$extension, self::DISQUE);
            $donnees += [
                'montant_ttc_centimes' => $ttcCentimes,
                'fichier' => $chemin,
                'nom_fichier' => mb_substr($fichier->getClientOriginalName(), 0, 150),
                'mime' => $fichier->getMimeType(),
                'taille' => $fichier->getSize(),
                'empreinte' => hash_file('sha256', $fichier->getRealPath()),
            ];
        } else {
            $donnees += ['ticket_perdu' => true, 'motif_perdu' => trim((string) $motifPerdu)];
        }

        $justificatif = Justificatif::create($donnees);
        Historique::noter($fichier ? 'justificatif.joint' : 'justificatif.ticket_perdu', $justificatif, ['bon' => $bon?->id, 'depense' => $depense?->id, 'bar' => $bar?->nom], $auteur->id);

        return $chemin;
    }

    // --- Côté harpag's : vérifier ----------------------------------------------------------

    /** Le rôle de série par lequel ce PG vérifie les pièces de cette entité, s'il en a un. */
    public function roleDeVerification(Pg $pg, Entite $entite, Permission $permission = Permission::VerifierJustificatifs): ?Role
    {
        return MembreRole::with('role', 'niveau')->where('pg_id', $pg->id)->get()
            ->first(fn (MembreRole $m) => $m->role->entite === $entite
                && in_array($permission->value, $m->niveau->permissions, true))
            ?->role;
    }

    public function verifier(Pg $harpags, Justificatif $justificatif): void
    {
        $this->exigerVerificateur($harpags, $justificatif);

        $this->decider($justificatif, StatutJustificatif::AVerifier, function (Justificatif $j) use ($harpags) {
            $j->update(['statut' => StatutJustificatif::Verifie, 'motif_rejet' => null, 'verifie_par_pg_id' => $harpags->id, 'verifie_le' => now()]);
            Historique::noter('justificatif.verifie', $j, [], $harpags->id);
        });
    }

    public function demanderUneAutre(Pg $harpags, Justificatif $justificatif, string $motif): void
    {
        $this->exigerVerificateur($harpags, $justificatif);
        $motif = trim($motif);
        if ($motif === '' || mb_strlen($motif) > 200) {
            throw new JustificatifRefuse('Un motif est obligatoire (200 caractères au plus) : le bar le verra.');
        }

        $this->decider($justificatif, StatutJustificatif::AVerifier, function (Justificatif $j) use ($harpags, $motif) {
            $j->update(['statut' => StatutJustificatif::ARefaire, 'motif_rejet' => $motif, 'verifie_par_pg_id' => $harpags->id, 'verifie_le' => now()]);
            Historique::noter('justificatif.a_refaire', $j, [], $harpags->id);
        });
    }

    /** Retour en arrière : la pièce redevient « à vérifier ». */
    public function annulerLaDecision(Pg $harpags, Justificatif $justificatif): void
    {
        $this->exigerVerificateur($harpags, $justificatif);

        if ($justificatif->statut === StatutJustificatif::AVerifier) {
            throw new JustificatifRefuse('Cette pièce est déjà à vérifier.');
        }

        $justificatif->update(['statut' => StatutJustificatif::AVerifier, 'motif_rejet' => null, 'verifie_par_pg_id' => null, 'verifie_le' => null]);
        Historique::noter('justificatif.decision_annulee', $justificatif, [], $harpags->id);
    }

    // --- Lire ---------------------------------------------------------------------------------

    public function peutVoir(Pg $pg, Justificatif $justificatif): bool
    {
        if ($pg->estAdminIresam() || $justificatif->auteur_pg_id === $pg->id) {
            return true;
        }
        if ($this->roleDeVerification($pg, $justificatif->entite)) {
            return true;
        }
        if ($justificatif->depense_cb_id !== null) {
            return (bool) ($this->roleDeVerification($pg, Entite::Asso, Permission::GererCarteBleue)
                ?? $this->roleDeVerification($pg, Entite::Asso, Permission::DeclarerDepenseCb));
        }

        return $justificatif->bar !== null && $pg->aLaPermission(Permission::GererStock, $justificatif->bar);
    }

    /** Le fichier, pour le contrôleur (null si c'est un ticket perdu). */
    public function chemin(Justificatif $justificatif): ?string
    {
        if (! $justificatif->fichier || ! Storage::disk(self::DISQUE)->exists($justificatif->fichier)) {
            return null;
        }

        return Storage::disk(self::DISQUE)->path($justificatif->fichier);
    }

    /** Ce que le bar a payé selon le bon : la somme des prix d'achat de ses lignes de réception pas annulées. */
    public function totalAchat(BonReception $bon): int
    {
        return (int) MouvementStock::where('bon_id', $bon->id)->where('type', TypeMouvementStock::Reception->value)->nonAnnules()->sum('valeur_achat_centimes');
    }

    /**
     * Le même total pour plusieurs bons, en une seule requête. Un bon sans
     * ligne de réception (ou annulé) n'a pas de clé : lire `(int) ($totaux[$id] ?? 0)`.
     *
     * @param  Collection<int, int>  $bonIds
     * @return Collection<int, int> bon → centimes
     */
    public function totauxAchat(Collection $bonIds): Collection
    {
        return MouvementStock::whereIn('bon_id', $bonIds->unique()->values())
            ->where('type', TypeMouvementStock::Reception->value)
            ->nonAnnules()
            ->selectRaw('bon_id, SUM(valeur_achat_centimes) AS total')
            ->groupBy('bon_id')
            ->pluck('total', 'bon_id')
            ->map(fn ($total) => (int) $total);
    }

    /**
     * Les pièces des entrées de stock de l'entité.
     *
     * @return Collection<int, Justificatif>
     */
    public function liste(Entite $entite, ?StatutJustificatif $statut = null, ?int $piansId = null, ?CarbonInterface $debut = null, ?CarbonInterface $fin = null): Collection
    {
        return Justificatif::query()
            ->with(['bar', 'auteur', 'verifiePar', 'bon' => fn ($q) => $q->avecSesLignes()])
            ->where('entite', $entite->value)
            ->whereNotNull('bon_reception_id')
            ->when($statut, fn ($q) => $q->where('statut', $statut->value))
            ->when($piansId, fn ($q) => $q->where('pians_id', $piansId))
            ->when($debut || $fin, fn ($q) => $q->whereHas('bon', fn ($b) => $b
                ->when($debut, fn ($b) => $b->where('recu_le', '>=', $debut->toDateString()))
                ->when($fin, fn ($b) => $b->where('recu_le', '<=', $fin->toDateString()))))
            ->orderByDesc('id')
            ->get();
    }

    /** Un compte par statut, pour l'entité (le tableau de bord du harpag's). */
    public function compte(Entite $entite): array
    {
        $parStatut = Justificatif::where('entite', $entite->value)->whereNotNull('bon_reception_id')->selectRaw('statut, COUNT(*) AS n')->groupBy('statut')->pluck('n', 'statut');

        return array_map(fn (StatutJustificatif $s) => (int) ($parStatut[$s->value] ?? 0), array_column(StatutJustificatif::cases(), null, 'value'));
    }

    // --- Exports --------------------------------------------------------------------------------

    public function csv(Entite $entite, ?CarbonInterface $debut = null, ?CarbonInterface $fin = null, ?int $piansId = null): string
    {
        $csv = EcritureCsv::entete(['Bar', 'Bon n°', 'Reçu le', 'Fournisseur', 'Payé selon le bon (€)', 'TTC de la pièce (€)', 'Écart (€)', 'Statut', 'Ticket perdu', 'Motif', 'Vérifié par', 'Vérifié le', 'Fichier']);

        $pieces = $this->liste($entite, null, $piansId, $debut, $fin);
        $totaux = $this->totauxAchat($pieces->pluck('bon_reception_id'));

        foreach ($pieces as $j) {
            $paye = (int) ($totaux[$j->bon_reception_id] ?? 0);
            $ecart = $j->montant_ttc_centimes !== null ? $paye - $j->montant_ttc_centimes : null;
            $csv .= EcritureCsv::ligne([
                $j->bar?->nom,
                $j->bon_reception_id,
                $j->bon->recu_le->format('d/m/Y'),
                $j->bon->fournisseur,
                EcritureCsv::euros($paye),
                $j->montant_ttc_centimes !== null ? EcritureCsv::euros($j->montant_ttc_centimes) : '',
                $ecart !== null ? EcritureCsv::euros($ecart) : '',
                $j->statut->libelle().($j->bon->estAnnule() ? ' (réception annulée par le bar)' : ''),
                $j->ticket_perdu ? 'oui' : 'non',
                $j->ticket_perdu ? $j->motif_perdu : $j->motif_rejet,
                $j->verifiePar?->nomAffiche(),
                $j->verifie_le ? Horloge::afficher($j->verifie_le, 'd/m/Y H:i') : null,
                $this->nomDansLArchive($j),
            ]);
        }

        return $csv;
    }

    /** @return Collection<int, Justificatif> les pièces de la période qui sont un fichier (pas un ticket perdu) */
    public function piecesAvecFichier(Entite $entite, CarbonInterface $debut, CarbonInterface $fin, ?int $piansId = null): Collection
    {
        return $this->liste($entite, null, $piansId, $debut, $fin)->filter(fn (Justificatif $j) => $this->chemin($j) !== null);
    }

    /**
     * Les pièces de la période rassemblées dans une archive ZIP (un dossier par
     * bar), avec le CSV. Renvoie le chemin d'un fichier temporaire à supprimer
     * après l'envoi, ou null s'il n'y a aucune pièce.
     */
    public function archive(Entite $entite, CarbonInterface $debut, CarbonInterface $fin, ?int $piansId = null): ?string
    {
        $pieces = $this->piecesAvecFichier($entite, $debut, $fin, $piansId);
        if ($pieces->isEmpty()) {
            return null;
        }

        $temporaire = tempnam(sys_get_temp_dir(), 'justificatifs');
        $zip = new ZipArchive;
        $zip->open($temporaire, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('justificatifs.csv', $this->csv($entite, $debut, $fin, $piansId));

        foreach ($pieces as $j) {
            $zip->addFile($this->chemin($j), $this->nomDansLArchive($j));
            // Une photo ou un PDF est déjà compressé.
            $zip->setCompressionName($this->nomDansLArchive($j), ZipArchive::CM_STORE);
        }
        $zip->close();

        return $temporaire;
    }

    /** « bb/2026-12-11-bon-12.jpg » : le dossier est le bar, le nom dit la date et le bon. */
    public function nomDansLArchive(Justificatif $j): string
    {
        if (! $j->fichier) {
            return '';
        }

        return Str::slug($j->bar?->nom ?? 'sans-bar').'/'.$j->bon->recu_le->format('Y-m-d').'-bon-'.$j->bon_reception_id.'.'.pathinfo($j->fichier, PATHINFO_EXTENSION);
    }

    // --- Garde-fous ---------------------------------------------------------------------------------

    private function exigerVerificateur(Pg $harpags, Justificatif $justificatif): void
    {
        // Une pièce de la carte bleue est vérifiée par ceux qui gèrent la carte, pas par les harpag's des bars.
        $permission = $justificatif->depense_cb_id !== null ? Permission::GererCarteBleue : Permission::VerifierJustificatifs;
        if (! $this->roleDeVerification($harpags, $justificatif->entite, $permission)) {
            throw new JustificatifRefuse("Tu n'as pas le droit de vérifier les pièces du compte {$justificatif->entite->libelle()}.");
        }
    }

    /** Passe la pièce d'un état à un autre, une seule fois (la ligne est verrouillée). */
    private function decider(Justificatif $justificatif, StatutJustificatif $attendu, callable $action): void
    {
        DB::transaction(function () use ($justificatif, $attendu, $action) {
            $verrouille = Justificatif::whereKey($justificatif->id)->lockForUpdate()->firstOrFail();
            if ($verrouille->statut !== $attendu) {
                throw new JustificatifRefuse("Cette pièce a déjà été traitée ({$verrouille->statut->libelle()}).");
            }
            $action($verrouille);
        });
        $justificatif->refresh();
    }
}
