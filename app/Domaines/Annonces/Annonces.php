<?php

namespace App\Domaines\Annonces;

use App\Domaines\Annuaire\EtatCompte;
use App\Domaines\Annuaire\Pg;
use App\Domaines\Droits\Permission;
use App\Domaines\Historique\Historique;
use App\Domaines\Reglages\Reglages;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Les annonces du site : un texte et des images, publiés par ceux qui ont la
 * permission « Publier des annonces » (ou un admin iresam).
 *
 * - NORMALE : s'affiche sur l'accueil de chaque PG et dans la page « Annonces ».
 * - IMPORTANTE : s'affiche en plus à la connexion, comme la charte, jusqu'à ce
 *   que le PG clique « J'ai lu » (une fois par PG, middleware AnnoncesLues).
 *   La caisse et le service burger ne sont jamais interrompus.
 *
 * Cycle : brouillon → publiée (maintenant, ou à partir de debut_le) → finie
 * (fin_le) ou retirée. Chaque étape se défait : on retire une annonce publiée,
 * on remet une annonce retirée, on corrige une annonce en ligne. On ne
 * supprime que ce qui n'est pas en ligne.
 */
class Annonces
{
    public const TITRE_MAX = 120;

    public const TEXTE_MAX = 3000;

    public function __construct(private ImagesAnnonce $images) {}

    public function peutGerer(Pg $pg): bool
    {
        return $pg->estAdminIresam() || $pg->aLaPermission(Permission::PublierAnnonce);
    }

    // --- Côté PG : lire ---------------------------------------------------------------------

    /**
     * Les annonces visibles maintenant : les importantes d'abord, puis les plus récentes.
     *
     * @return Collection<int, Annonce>
     */
    public function enLigne(): Collection
    {
        return Annonce::query()->enLigne()->with('images')
            ->orderByDesc('importante')
            ->orderByRaw('COALESCE(debut_le, publiee_le) DESC')
            ->orderByDesc('id')
            ->get();
    }

    /**
     * Les annonces importantes que ce PG n'a pas encore lues, la plus ancienne d'abord
     * (on les lit dans l'ordre où elles ont été publiées).
     *
     * @return Collection<int, Annonce>
     */
    public function aLire(Pg $pg): Collection
    {
        return $this->requeteALire($pg)->with('images')->orderByRaw('COALESCE(debut_le, publiee_le) ASC')->orderBy('id')->get();
    }

    /** Une seule requête, appelée à chaque page (middleware) : y a-t-il quelque chose à lire ? */
    public function aDesAnnoncesALire(Pg $pg): bool
    {
        return $this->requeteALire($pg)->exists();
    }

    private function requeteALire(Pg $pg): Builder
    {
        return Annonce::query()->enLigne()->where('importante', true)
            ->whereNotIn('id', DB::table('lectures_annonce')->where('pg_id', $pg->id)->select('annonce_id'));
    }

    public function marquerLue(Annonce $annonce, Pg $pg): void
    {
        DB::table('lectures_annonce')->insertOrIgnore([
            'annonce_id' => $annonce->id,
            'pg_id' => $pg->id,
            'lue_le' => now(),
        ]);
    }

    /** Un PG peut-il voir cette image ? Une annonce en ligne : tout PG ; sinon seulement ceux qui gèrent. */
    public function peutVoir(Pg $pg, Annonce $annonce): bool
    {
        return $annonce->enLigne() || $this->peutGerer($pg);
    }

    // --- Côté gestion : écrire --------------------------------------------------------------

    /**
     * Crée ou corrige une annonce (brouillon, ou en ligne si on corrige une faute).
     *
     * @param  array{titre: string, texte: ?string, importante: bool, debut_le: ?Carbon, fin_le: ?Carbon, reafficher?: bool, alts?: array<int, ?string>}  $donnees
     * @param  list<array{fichier: UploadedFile, alt: ?string}>  $nouvellesImages
     * @param  list<int>  $imagesARetirer
     *
     * @throws AnnonceRefusee
     */
    public function enregistrer(Pg $auteur, ?Annonce $annonce, array $donnees, array $nouvellesImages = [], array $imagesARetirer = []): Annonce
    {
        $this->exigerLeDroit($auteur);
        $this->controler($donnees);

        $imagesActuelles = $annonce ? $annonce->images()->get() : collect();
        $aRetirer = $imagesActuelles->whereIn('id', $imagesARetirer);
        $maximum = (int) Reglages::valeur('annonces.images_max');
        if ($imagesActuelles->count() - $aRetirer->count() + count($nouvellesImages) > $maximum) {
            throw new AnnonceRefusee("Une annonce a $maximum images au plus.");
        }

        $ecrits = [];

        try {
            $annonce = DB::transaction(function () use ($auteur, $annonce, $donnees, $nouvellesImages, $imagesActuelles, $aRetirer, &$ecrits) {
                $champs = [
                    'titre' => trim($donnees['titre']),
                    'texte' => trim((string) ($donnees['texte'] ?? '')) ?: null,
                    'importante' => (bool) $donnees['importante'],
                    'debut_le' => $donnees['debut_le'] ?? null,
                    'fin_le' => $donnees['fin_le'] ?? null,
                ];

                $creation = ! $annonce;
                if ($creation) {
                    $annonce = Annonce::create($champs + ['auteur_pg_id' => $auteur->id, 'statut' => StatutAnnonce::Brouillon]);
                } else {
                    $annonce->update($champs);
                }

                // Description des images déjà là (lecteurs d'écran).
                foreach ($imagesActuelles as $image) {
                    if (array_key_exists($image->id, $donnees['alts'] ?? [])) {
                        $alt = trim((string) $donnees['alts'][$image->id]);
                        $image->update(['alt' => $alt === '' ? null : mb_substr($alt, 0, 150)]);
                    }
                }

                $ordre = (int) $imagesActuelles->max('ordre') + 1;
                foreach ($nouvellesImages as $nouvelle) {
                    $image = $this->images->enregistrer($annonce, $nouvelle['fichier'], $nouvelle['alt'] ?? null, $ordre++);
                    $ecrits[] = $image;
                }

                if (! empty($donnees['reafficher']) && $annonce->importante) {
                    DB::table('lectures_annonce')->where('annonce_id', $annonce->id)->delete();
                }

                Historique::noter($creation ? 'annonce.creee' : 'annonce.modifiee', $annonce, [
                    'titre' => $annonce->titre,
                    'importante' => $annonce->importante,
                    'images_ajoutees' => count($nouvellesImages),
                    'images_retirees' => $aRetirer->count(),
                    'reaffichee' => ! empty($donnees['reafficher']) && $annonce->importante,
                ], $auteur->id);

                return $annonce;
            });
        } catch (Throwable $e) {
            // La base est revenue en arrière : les fichiers écrits entre-temps ne servent plus.
            foreach ($ecrits as $image) {
                $this->images->supprimerLeFichier($image);
            }
            throw $e;
        }

        // Après la validation seulement : si l'enregistrement avait échoué, les images à retirer seraient restées.
        foreach ($aRetirer as $image) {
            $this->images->supprimer($image);
        }

        return $annonce->refresh();
    }

    /**
     * Met l'annonce en ligne : tout de suite, ou à partir de sa date de début.
     *
     * @throws AnnonceRefusee
     */
    public function publier(Annonce $annonce, Pg $auteur): void
    {
        $this->exigerLeDroit($auteur);

        if ($annonce->statut === StatutAnnonce::Publiee) {
            throw new AnnonceRefusee('Cette annonce est déjà publiée.');
        }
        if ($annonce->fin_le !== null && $annonce->fin_le->lte(now())) {
            throw new AnnonceRefusee('La date de fin est déjà passée : change-la avant de publier.');
        }

        $annonce->update(['statut' => StatutAnnonce::Publiee, 'publiee_le' => now()]);
        Historique::noter('annonce.publiee', $annonce, ['titre' => $annonce->titre, 'importante' => $annonce->importante], $auteur->id);
    }

    /**
     * Retire l'annonce de l'affichage (elle reste, on peut la remettre en ligne).
     *
     * @throws AnnonceRefusee
     */
    public function retirer(Annonce $annonce, Pg $auteur): void
    {
        $this->exigerLeDroit($auteur);

        if ($annonce->statut !== StatutAnnonce::Publiee) {
            throw new AnnonceRefusee('Cette annonce n’est pas publiée.');
        }

        $annonce->update(['statut' => StatutAnnonce::Retiree]);
        Historique::noter('annonce.retiree', $annonce, ['titre' => $annonce->titre], $auteur->id);
    }

    /**
     * Supprime une annonce qui n'est pas en ligne, avec ses images.
     *
     * @throws AnnonceRefusee
     */
    public function supprimer(Annonce $annonce, Pg $auteur): void
    {
        $this->exigerLeDroit($auteur);

        if ($annonce->statut === StatutAnnonce::Publiee) {
            throw new AnnonceRefusee('Retire l’annonce avant de la supprimer.');
        }

        $titre = $annonce->titre;
        foreach ($annonce->images()->get() as $image) {
            $this->images->supprimer($image);
        }
        $annonce->delete();

        Historique::noter('annonce.supprimee', null, ['titre' => $titre], $auteur->id);
    }

    /**
     * Les PG qui ont déjà lu l'annonce importante la verront de nouveau (une grosse correction).
     *
     * @throws AnnonceRefusee
     */
    public function reafficher(Annonce $annonce, Pg $auteur): void
    {
        $this->exigerLeDroit($auteur);

        if (! $annonce->importante) {
            throw new AnnonceRefusee('Seule une annonce importante s’affiche à la connexion.');
        }

        DB::table('lectures_annonce')->where('annonce_id', $annonce->id)->delete();
        Historique::noter('annonce.reaffichee', $annonce, ['titre' => $annonce->titre], $auteur->id);
    }

    /**
     * Monte (-1) ou descend (+1) une image dans l'annonce : la première est celle qu'on voit d'abord.
     *
     * @throws AnnonceRefusee
     */
    public function deplacerImage(Annonce $annonce, Pg $auteur, int $imageId, int $sens): void
    {
        $this->exigerLeDroit($auteur);

        $images = $annonce->images()->get()->values()->all();
        $position = array_search($imageId, array_map(fn (AnnonceImage $i) => $i->id, $images), true);
        if ($position === false) {
            return;
        }

        $voisine = $position + ($sens < 0 ? -1 : 1);
        if (! isset($images[$voisine])) {
            return;
        }

        [$images[$position], $images[$voisine]] = [$images[$voisine], $images[$position]];
        // On renumérote tout : les ordres de départ peuvent être égaux.
        foreach ($images as $rang => $image) {
            $image->update(['ordre' => $rang + 1]);
        }
    }

    // --- Chiffres pour ceux qui gèrent ---------------------------------------------------------

    /** @return array{lues: int, concernes: int} combien de PG ont lu une annonce importante, sur combien de comptes actifs */
    public function lectures(Annonce $annonce): array
    {
        return [
            'lues' => DB::table('lectures_annonce')->where('annonce_id', $annonce->id)->count(),
            'concernes' => Pg::query()->where('etat', EtatCompte::Actif->value)->count(),
        ];
    }

    // --- Données personnelles (RGPD) --------------------------------------------------------------

    /** Ce que le site sait de ce PG, pour son export. */
    public function pourMesDonnees(Pg $pg): array
    {
        $titres = Annonce::query()->pluck('titre', 'id');

        return [
            'explication' => 'Le site retient que tu as cliqué « J’ai lu » sur une annonce importante, pour ne pas te la remontrer.',
            'lues' => DB::table('lectures_annonce')->where('pg_id', $pg->id)->orderBy('lue_le')->get()->map(fn ($l) => [
                'annonce' => $titres[$l->annonce_id] ?? '?',
                'lue_le' => Carbon::parse($l->lue_le)->toIso8601String(),
            ])->all(),
            'annonces_ecrites' => Annonce::query()->where('auteur_pg_id', $pg->id)->orderBy('id')->get()->map(fn (Annonce $a) => [
                'titre' => $a->titre,
                'statut' => $a->etatAffiche(),
            ])->all(),
        ];
    }

    /** Anonymisation : plus de trace de ce qu'il a lu. (Ses annonces restent : un texte public, sans son nom.) */
    public function oublier(Pg $pg): void
    {
        DB::table('lectures_annonce')->where('pg_id', $pg->id)->delete();
    }

    /**
     * Purge de nuit : « qui a lu » d'une annonce terminée ou retirée depuis plus de
     * annonces.conservation_mois mois. L'annonce, elle, reste.
     */
    public function purgerLesAnciennes(): int
    {
        $limite = now()->subMonths((int) Reglages::valeur('annonces.conservation_mois'));

        $anciennes = Annonce::query()
            ->where(fn ($q) => $q->where('fin_le', '<', $limite)
                ->orWhere(fn ($q) => $q->where('statut', StatutAnnonce::Retiree->value)->where('updated_at', '<', $limite)))
            ->select('id');

        return DB::table('lectures_annonce')->whereIn('annonce_id', $anciennes)->delete();
    }

    // --- Garde-fous --------------------------------------------------------------------------------

    private function exigerLeDroit(Pg $pg): void
    {
        if (! $this->peutGerer($pg)) {
            throw new AnnonceRefusee('Tu n’as pas le droit de publier des annonces.');
        }
    }

    /** @throws AnnonceRefusee */
    private function controler(array $donnees): void
    {
        $titre = trim($donnees['titre']);
        if (mb_strlen($titre) < 3 || mb_strlen($titre) > self::TITRE_MAX) {
            throw new AnnonceRefusee('Le titre doit faire entre 3 et '.self::TITRE_MAX.' caractères.');
        }

        if (mb_strlen((string) ($donnees['texte'] ?? '')) > self::TEXTE_MAX) {
            throw new AnnonceRefusee('Le texte est trop long ('.self::TEXTE_MAX.' caractères au plus) : va à l’essentiel.');
        }

        $debut = $donnees['debut_le'] ?? null;
        $fin = $donnees['fin_le'] ?? null;
        if ($debut && $fin && $fin->lte($debut)) {
            throw new AnnonceRefusee('La date de fin doit être après la date de début.');
        }
    }
}
