<?php

namespace App\Domaines\Sondages;

use App\Domaines\Amphis\Horloge;
use App\Domaines\Annuaire\EtatCompte;
use App\Domaines\Annuaire\Pg;
use App\Domaines\Ciblage\Ciblage;
use App\Domaines\Ciblage\CibleRefusee;
use App\Domaines\Droits\Permission;
use App\Domaines\Historique\Historique;
use App\Domaines\Notifications\Avis;
use App\Domaines\Notifications\EnvoyerAvis;
use App\Domaines\Notifications\TypeNotification;
use App\Domaines\Reglages\Modules;
use App\Domaines\Reglages\Reglages;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Les sondages (§ 5 quater). Un PG avec le droit « créer » rédige et propose ;
 * un PG avec le droit « publier » valide (ou refuse avec une raison) ; les PG
 * visés votent. Un sondage peut être obligatoire : tant qu'un PG visé n'a pas
 * voté, une fois la clôture passée, il ne peut plus consommer (voir
 * bloquantPour, appelé par la caisse).
 *
 * Choix posés ici (voir docs/decisions.md) :
 * - une fois publié, le contenu ne change plus : seulement clôturer plus tôt
 *   ou annuler, avec une raison ;
 * - un vote anonyme ne se modifie pas (on ne saurait pas retrouver l'ancien
 *   bulletin sans le relier au PG, ce qui casserait l'anonymat) ;
 * - un vote après la clôture débloque le PG mais ne compte pas ;
 * - les comptes désactivés, archivés, temporaires ou anonymisés ne sont jamais visés.
 */
class Sondages
{
    // --- Droits ------------------------------------------------------------

    public function peutCreer(Pg $pg): bool
    {
        return $pg->estAdminIresam() || $pg->aLaPermission(Permission::CreerSondage);
    }

    public function peutPublier(Pg $pg): bool
    {
        return $pg->estAdminIresam() || $pg->aLaPermission(Permission::PublierSondage);
    }

    /** Peut-il voir la gestion des sondages (créer ou publier) ? */
    public function peutGererDesSondages(Pg $pg): bool
    {
        return $this->peutCreer($pg) || $this->peutPublier($pg);
    }

    /** Le créateur, ou quelqu'un qui publie : voit la participation, exporte, et gère le sondage. */
    public function estGestionnaire(Sondage $sondage, Pg $pg): bool
    {
        return $sondage->createur_pg_id === $pg->id || $this->peutPublier($pg);
    }

    // --- Qui est visé ------------------------------------------------------

    /** Un compte désactivé, archivé, temporaire ou anonymisé n'est jamais visé. */
    private function compteVisable(Pg $pg): bool
    {
        return $pg->etat === EtatCompte::Actif
            && $pg->expire_le === null
            && $pg->anonymise_le === null;
    }

    /** Ce PG est-il visé par ce sondage ? (Doit rester d'accord avec pgVises.) */
    public function estVise(Sondage $sondage, Pg $pg): bool
    {
        if (! $this->compteVisable($pg)) {
            return false;
        }

        return $sondage->tous_les_pg || app(Ciblage::class)->vise($pg, $sondage->cibles);
    }

    /** @return Builder<Pg> les PG visés (pour compter, exporter, dispenser) */
    public function pgVises(Sondage $sondage): Builder
    {
        return app(Ciblage::class)->pgVises($sondage->tous_les_pg, $sondage->cibles);
    }

    // --- Ce que voit un PG -------------------------------------------------

    /**
     * Les sondages publiés qui s'adressent à ce PG, les plus récents d'abord
     * (en cours et terminés ; un sondage annulé disparaît de son espace).
     *
     * @return Collection<int, Sondage>
     */
    public function pourLePg(Pg $pg): Collection
    {
        return Sondage::query()->publies()->with('cibles')->orderByDesc('publie_le')->get()
            ->filter(fn (Sondage $s) => $this->estVise($s, $pg))
            ->values();
    }

    /** @return Collection<int, Sondage> les sondages en cours auxquels il n'a pas encore voté */
    public function aVoter(Pg $pg): Collection
    {
        if (! Modules::actif(Modules::SONDAGES) || ! $this->compteVisable($pg)) {
            return new Collection;
        }

        // Affiché dans le menu, donc à chaque page : la base écarte les sondages clos et ceux où il a voté.
        $dejaVotes = ParticipationSondage::query()->where('pg_id', $pg->id)->select('sondage_id');

        return Sondage::query()->publies()->with('cibles')
            ->where('cloture_le', '>', now())
            ->whereNotIn('id', $dejaVotes)
            ->orderBy('cloture_le')->orderByDesc('publie_le')
            ->get()
            ->filter(fn (Sondage $s) => $this->estVise($s, $pg))
            ->values();
    }

    public function aVote(Sondage $sondage, Pg $pg): bool
    {
        return ParticipationSondage::query()->where('sondage_id', $sondage->id)->where('pg_id', $pg->id)->exists();
    }

    /**
     * Le PG peut-il ouvrir ce sondage ? Un visé voit un sondage publié, même
     * annulé depuis (sa notification y mène, et la page dit pourquoi) ; le
     * créateur et ceux qui publient voient aussi les leurs, publiés ou non
     * (la page de gestion les montre).
     */
    public function peutVoir(Sondage $sondage, Pg $pg): bool
    {
        if ($this->estGestionnaire($sondage, $pg)) {
            return true;
        }

        $aEtePublie = $sondage->estPublie() || ($sondage->statut === StatutSondage::Annule && $sondage->publie_le !== null);

        return $aEtePublie && $this->estVise($sondage, $pg);
    }

    /**
     * Les résultats sont visibles :
     * - une fois le sondage clos, pour les visés et ceux qui le gèrent ;
     * - avant la clôture, seulement si le sondage est « en direct », et pour
     *   un visé seulement après son vote (pour ne pas influencer son choix) ;
     * - un sondage annulé : ceux qui le gèrent seulement.
     */
    public function peutVoirResultats(Sondage $sondage, Pg $pg): bool
    {
        $gestionnaire = $this->estGestionnaire($sondage, $pg);

        if ($sondage->statut === StatutSondage::Annule) {
            return $gestionnaire;
        }
        if (! $sondage->estPublie()) {
            return false;
        }
        if ($sondage->estClos()) {
            return $gestionnaire || $this->estVise($sondage, $pg);
        }

        return $sondage->resultats_en_direct
            && ($gestionnaire || ($this->estVise($sondage, $pg) && $this->aVote($sondage, $pg)));
    }

    // --- Rédiger -----------------------------------------------------------

    /**
     * Enregistre un brouillon (ou le corrige après un refus). Seul le créateur le fait.
     *
     * @param  array{titre?: string, description?: ?string, choix?: list<string>, choix_multiple?: bool, format?: string, autre_possible?: bool, facultatif?: bool, anonyme?: bool, resultats_en_direct?: bool, vote_modifiable?: bool, obligatoire?: bool, tous_les_pg?: bool, cibles?: list<array{type: string, valeur: string|int}>, cloture_le?: ?Carbon}  $donnees
     *
     * @throws SondageRefuse
     */
    public function enregistrer(Pg $auteur, ?Sondage $sondage, array $donnees): Sondage
    {
        if (! $this->peutCreer($auteur)) {
            throw new SondageRefuse('Tu n’as pas le droit de créer des sondages.');
        }
        if ($sondage && ($sondage->createur_pg_id !== $auteur->id || ! $sondage->statut->modifiable())) {
            throw new SondageRefuse('Ce sondage ne peut plus être modifié : seul son créateur le corrige, et seulement avant la validation.');
        }

        $titre = trim((string) ($donnees['titre'] ?? ''));
        if ($titre === '') {
            throw new SondageRefuse('Donne une question à ce sondage.');
        }
        if (mb_strlen($titre) > 150) {
            throw new SondageRefuse('La question est trop longue (150 caractères au plus).');
        }
        $description = trim((string) ($donnees['description'] ?? ''));
        if (mb_strlen($description) > 1000) {
            throw new SondageRefuse('La description est trop longue (1000 caractères au plus).');
        }

        $format = FormatReponse::tryFrom((string) ($donnees['format'] ?? 'choix')) ?? FormatReponse::Choix;
        // Une réponse libre n'a pas de choix proposés.
        $libelles = $format->libre() ? [] : $this->libellesDeChoix($donnees['choix'] ?? []);
        $cibles = $this->ciblesValides($donnees['cibles'] ?? []);
        $anonyme = (bool) ($donnees['anonyme'] ?? false);

        return DB::transaction(function () use ($auteur, $sondage, $donnees, $titre, $description, $format, $libelles, $cibles, $anonyme) {
            $champs = [
                'titre' => $titre,
                'description' => $description === '' ? null : $description,
                'format' => $format,
                'choix_multiple' => ! $format->libre() && (bool) ($donnees['choix_multiple'] ?? false),
                'autre_possible' => ! $format->libre() && (bool) ($donnees['autre_possible'] ?? false),
                'facultatif' => (bool) ($donnees['facultatif'] ?? false),
                'anonyme' => $anonyme,
                'resultats_en_direct' => (bool) ($donnees['resultats_en_direct'] ?? false),
                // Un vote anonyme ne se change pas : retrouver l'ancien bulletin le relierait au PG.
                'vote_modifiable' => ! $anonyme && (bool) ($donnees['vote_modifiable'] ?? false),
                'obligatoire' => (bool) ($donnees['obligatoire'] ?? false),
                'tous_les_pg' => (bool) ($donnees['tous_les_pg'] ?? true),
                'cloture_le' => $donnees['cloture_le'] ?? null,
            ];

            if ($sondage) {
                $sondage->update($champs);
                $sondage->choix()->delete();
                $sondage->cibles()->delete();
            } else {
                $sondage = Sondage::create($champs + ['createur_pg_id' => $auteur->id, 'statut' => StatutSondage::Brouillon]);
            }

            foreach ($libelles as $position => $libelle) {
                $sondage->choix()->create(['libelle' => $libelle, 'position' => $position]);
            }
            if (! $sondage->tous_les_pg) {
                foreach ($cibles as $cible) {
                    $sondage->cibles()->create($cible);
                }
            }
            $sondage->unsetRelation('choix')->unsetRelation('cibles');

            return $sondage;
        });
    }

    /** @return list<string> */
    private function libellesDeChoix(array $brut): array
    {
        $libelles = [];
        foreach ($brut as $libelle) {
            $libelle = trim((string) $libelle);
            if ($libelle === '') {
                continue;
            }
            if (mb_strlen($libelle) > 150) {
                throw new SondageRefuse('Un choix est trop long (150 caractères au plus).');
            }
            if (in_array(mb_strtolower($libelle), array_map('mb_strtolower', $libelles), true)) {
                throw new SondageRefuse("Le choix « $libelle » est en double.");
            }
            $libelles[] = $libelle;
        }

        $maximum = (int) Reglages::valeur('sondages.choix_max');
        if (count($libelles) > $maximum) {
            throw new SondageRefuse("Pas plus de $maximum choix par sondage.");
        }

        return $libelles;
    }

    /**
     * @param  list<array{type: string, valeur: string|int}>  $brut
     * @return list<array{type: string, valeur: string}>
     */
    private function ciblesValides(array $brut): array
    {
        try {
            return app(Ciblage::class)->valides($brut);
        } catch (CibleRefusee $e) {
            throw new SondageRefuse($e->getMessage());
        }
    }

    /** Un brouillon qui part à la validation doit être complet. */
    private function verifierComplet(Sondage $sondage): void
    {
        // Avec « Autre », un seul choix proposé suffit.
        $minimum = $sondage->autre_possible ? 1 : 2;
        if (! $sondage->format->libre() && $sondage->choix()->count() < $minimum) {
            throw new SondageRefuse($minimum === 1 ? 'Il faut au moins un choix de réponse.' : 'Il faut au moins deux choix de réponse.');
        }
        if ($sondage->cloture_le === null || ! $sondage->cloture_le->isFuture()) {
            throw new SondageRefuse('Choisis une date de clôture dans le futur.');
        }
        if (! $sondage->tous_les_pg && $sondage->cibles()->count() === 0) {
            throw new SondageRefuse('Choisis au moins une promo, un groupe ou un rôle visé, ou « tout le monde ».');
        }
    }

    /** Le créateur envoie son brouillon à ceux qui publient. */
    public function proposer(Sondage $sondage, Pg $auteur): void
    {
        if ($sondage->createur_pg_id !== $auteur->id) {
            throw new SondageRefuse('Seul le créateur propose son sondage.');
        }
        if (! $sondage->statut->modifiable()) {
            throw new SondageRefuse('Ce sondage est déjà proposé ou publié.');
        }
        $this->verifierComplet($sondage);

        $sondage->update(['statut' => StatutSondage::Propose, 'propose_le' => now(), 'motif_decision' => null]);
        Historique::noter('sondage.propose', $sondage, ['titre' => $sondage->titre, 'obligatoire' => $sondage->obligatoire], $auteur->id);
    }

    /** Retour en arrière : le créateur reprend son sondage tant que personne ne l'a publié. */
    public function retirerLaProposition(Sondage $sondage, Pg $auteur): void
    {
        if ($sondage->createur_pg_id !== $auteur->id || $sondage->statut !== StatutSondage::Propose) {
            throw new SondageRefuse('Seul le créateur reprend un sondage qui attend sa validation.');
        }

        $sondage->update(['statut' => StatutSondage::Brouillon, 'propose_le' => null]);
        Historique::noter('sondage.proposition_retiree', $sondage, [], $auteur->id);
    }

    /** Supprime un brouillon ou un sondage refusé (jamais un sondage publié). */
    public function supprimer(Sondage $sondage, Pg $auteur): void
    {
        if ($sondage->createur_pg_id !== $auteur->id || ! $sondage->statut->modifiable()) {
            throw new SondageRefuse('Seul le créateur supprime un brouillon, et seulement avant la validation.');
        }

        Historique::noter('sondage.supprime', $sondage, ['titre' => $sondage->titre], $auteur->id);
        $sondage->delete();
    }

    // --- Valider -----------------------------------------------------------

    /**
     * Publie un sondage proposé. Un sondage obligatoire peut bloquer des
     * consommations : celui qui publie doit l'accepter explicitement (journalisé).
     */
    public function publier(Sondage $sondage, Pg $par, bool $obligationAcceptee = false): void
    {
        $this->verifierPublication($par);
        if ($sondage->statut !== StatutSondage::Propose) {
            throw new SondageRefuse('Ce sondage n’attend pas de validation.');
        }
        if ($sondage->cloture_le === null || ! $sondage->cloture_le->isFuture()) {
            throw new SondageRefuse('La date de clôture est passée : refuse le sondage en le demandant au créateur de la changer.');
        }
        if ($sondage->obligatoire && ! $obligationAcceptee) {
            throw new SondageRefuse('Ce sondage est obligatoire : il bloquera la conso de ceux qui n’ont pas voté peu avant la clôture. Coche que tu l’acceptes.');
        }

        $sondage->update([
            'statut' => StatutSondage::Publie,
            'publie_le' => now(),
            'decide_par_pg_id' => $par->id,
            'obligation_acceptee_par_pg_id' => $sondage->obligatoire ? $par->id : null,
        ]);
        Historique::noter('sondage.publie', $sondage, ['titre' => $sondage->titre, 'obligatoire' => $sondage->obligatoire, 'obligation_acceptee' => $sondage->obligatoire], $par->id);

        $this->prevenir($this->pgVises($sondage), new Avis(
            TypeNotification::Sondage,
            $sondage->obligatoire ? 'Nouveau sondage (vote obligatoire)' : 'Nouveau sondage',
            $sondage->titre.' : vote avant le '.Horloge::afficher($sondage->cloture_le, 'd/m à H:i').'.',
            route('sondages.voir', $sondage),
        ));
    }

    /** Refuse un sondage proposé, avec une raison que le créateur voit sur son brouillon. */
    public function refuser(Sondage $sondage, Pg $par, string $raison): void
    {
        $this->verifierPublication($par);
        if ($sondage->statut !== StatutSondage::Propose) {
            throw new SondageRefuse('Ce sondage n’attend pas de validation.');
        }

        $sondage->update(['statut' => StatutSondage::Refuse, 'motif_decision' => $this->raison($raison), 'decide_par_pg_id' => $par->id]);
        Historique::noter('sondage.refuse', $sondage, ['titre' => $sondage->titre, 'raison' => $sondage->motif_decision], $par->id);
    }

    /** Ferme le vote maintenant. Les votes faits restent ; un vote tardif ne comptera pas. */
    public function cloturerPlusTot(Sondage $sondage, Pg $par, string $raison): void
    {
        $this->verifierPublication($par);
        if (! $sondage->estOuvert()) {
            throw new SondageRefuse('Ce sondage n’est pas en cours.');
        }

        $sondage->update(['cloture_le' => now(), 'cloture_anticipee_le' => now(), 'motif_decision' => $this->raison($raison)]);
        Historique::noter('sondage.cloture_plus_tot', $sondage, ['titre' => $sondage->titre, 'raison' => $sondage->motif_decision], $par->id);
    }

    /** Annule un sondage publié. Les votes restent dans l'historique ; il ne bloque plus personne. */
    public function annuler(Sondage $sondage, Pg $par, string $raison): void
    {
        $this->verifierPublication($par);
        if (! $sondage->estPublie()) {
            throw new SondageRefuse('Seul un sondage publié s’annule.');
        }

        $sondage->update(['statut' => StatutSondage::Annule, 'motif_decision' => $this->raison($raison)]);
        Historique::noter('sondage.annule', $sondage, ['titre' => $sondage->titre, 'raison' => $sondage->motif_decision], $par->id);
    }

    private function verifierPublication(Pg $pg): void
    {
        if (! $this->peutPublier($pg)) {
            throw new SondageRefuse('Tu n’as pas le droit de publier des sondages.');
        }
    }

    private function raison(string $raison): string
    {
        $raison = trim($raison);
        if (mb_strlen($raison) < 3) {
            throw new SondageRefuse('Donne la raison en quelques mots.');
        }

        return mb_substr($raison, 0, 300);
    }

    // --- Voter -------------------------------------------------------------

    /**
     * Enregistre le vote d'un PG visé.
     *
     * - Dans les temps : le bulletin compte. Après la clôture : le PG est
     *   débloqué (participation) mais le bulletin ne compte pas.
     * - Vote public : le bulletin porte le PG, et il peut le changer jusqu'à
     *   la clôture si le sondage le permet.
     * - Vote anonyme : le bulletin n'a AUCUN lien avec le PG (voir la
     *   migration) ; on n'écrit rien dans l'historique qui permette de le relier.
     *
     * @param  list<int|string>  $choixIds
     * @param  ?string  $texte  la réponse libre, ou ce qu'on précise à « Autre »
     *
     * @throws SondageRefuse
     */
    public function voter(Sondage $sondage, Pg $pg, array $choixIds, ?string $texte = null): void
    {
        DB::transaction(function () use ($sondage, $pg, $choixIds, $texte) {
            // Verrou : deux envois simultanés ne doivent pas créer deux votes.
            $s = Sondage::query()->with('cibles')->lockForUpdate()->findOrFail($sondage->id);

            if (! $s->estPublie()) {
                throw new SondageRefuse('Ce sondage n’est pas ouvert au vote.');
            }
            if (! $this->estVise($s, $pg)) {
                throw new SondageRefuse('Ce sondage ne s’adresse pas à toi.');
            }

            [$ids, $texte] = $this->reponseValide($s, $choixIds, $texte);

            $horsDelai = ! $s->estOuvert();
            if ($horsDelai && ! $s->obligatoire) {
                throw new SondageRefuse('Ce sondage est terminé.');
            }
            $dejaVote = $this->aVote($s, $pg);

            if ($dejaVote) {
                if (! $s->vote_modifiable || $s->anonyme) {
                    throw new SondageRefuse('Ton vote est déjà enregistré'.($s->anonyme ? ' (un vote anonyme ne se change pas).' : '.'));
                }
                if ($horsDelai) {
                    throw new SondageRefuse('Le sondage est clos : ton vote ne peut plus changer.');
                }
            } else {
                ParticipationSondage::query()->create(['sondage_id' => $s->id, 'pg_id' => $pg->id, 'hors_delai' => $horsDelai]);
            }

            if ($s->anonyme) {
                if (! $horsDelai) {
                    $this->ecrireBulletins($s, $ids, $texte, null, false);
                }

                return;
            }

            BulletinSondage::query()->where('sondage_id', $s->id)->where('pg_id', $pg->id)->delete();
            $this->ecrireBulletins($s, $ids, $texte, $pg->id, $horsDelai);
        });

        // « Tu n'as pas encore voté », « Conso bloquée » : ce n'est plus vrai. Effacées, pas marquées
        // lues : l'heure de lecture donnerait celle d'un vote anonyme.
        $pg->notifications()->where('data->lien', 'like', '%'.route('sondages.voir', $sondage, false))->delete();
    }

    /**
     * Contrôle une réponse. Vide (aucun choix, aucun texte) : permis seulement
     * si la réponse est facultative.
     *
     * @return array{0: list<int>, 1: ?string}
     *
     * @throws SondageRefuse
     */
    private function reponseValide(Sondage $s, array $choixIds, ?string $texte): array
    {
        $ids = array_values(array_unique(array_map('intval', $choixIds)));
        $texte = trim((string) $texte);

        if ($s->format->libre()) {
            if ($ids !== []) {
                throw new SondageRefuse('Ce sondage attend une réponse écrite.');
            }
            $texte = $s->format->lire($texte);
        } else {
            if (array_diff($ids, $s->choix()->pluck('id')->all()) !== []) {
                throw new SondageRefuse('Cette réponse n’existe pas dans ce sondage.');
            }
            if ($texte !== '' && ! $s->autre_possible) {
                throw new SondageRefuse('Ce sondage n’accepte pas d’autre réponse que ses choix.');
            }
            $texte = FormatReponse::Texte->lire($texte);
            if (! $s->choix_multiple && count($ids) + ($texte === '' ? 0 : 1) > 1) {
                throw new SondageRefuse('Une seule réponse est possible.');
            }
        }

        if ($ids === [] && $texte === '' && ! $s->facultatif) {
            throw new SondageRefuse($s->format->libre() ? 'Écris ta réponse.' : 'Choisis une réponse.');
        }

        return [$ids, $texte === '' ? null : $texte];
    }

    /** @param  list<int>  $ids */
    private function ecrireBulletins(Sondage $sondage, array $ids, ?string $texte, ?int $pgId, bool $horsDelai): void
    {
        $lignes = array_map(fn (int $id) => ['choix_id' => $id, 'texte' => null], $ids);
        if ($texte !== null) {
            $lignes[] = ['choix_id' => null, 'texte' => $texte];
        }

        foreach ($lignes as $ligne) {
            BulletinSondage::query()->create($ligne + [
                // Tiré au hasard : l'ordre des lignes ne dit rien sur l'ordre des votes.
                'id' => bin2hex(random_bytes(16)),
                'sondage_id' => $sondage->id,
                'pg_id' => $pgId,
                'hors_delai' => $horsDelai,
            ]);
        }
    }

    /** @return list<int> les choix de ce PG, vote public seulement (un vote anonyme ne se retrouve pas) */
    public function sesChoix(Sondage $sondage, Pg $pg): array
    {
        if ($sondage->anonyme) {
            return [];
        }

        return BulletinSondage::query()->where('sondage_id', $sondage->id)->where('pg_id', $pg->id)->whereNotNull('choix_id')->pluck('choix_id')->map(fn ($id) => (int) $id)->all();
    }

    /** Sa réponse écrite (vote public seulement). */
    public function sonTexte(Sondage $sondage, Pg $pg): ?string
    {
        if ($sondage->anonyme) {
            return null;
        }

        return BulletinSondage::query()->where('sondage_id', $sondage->id)->where('pg_id', $pg->id)->whereNotNull('texte')->value('texte');
    }

    // --- Résultats ---------------------------------------------------------

    /**
     * Les résultats figés à la clôture : seuls les bulletins dans les temps comptent.
     *
     * « textes » : les réponses écrites, dans un ordre qui ne dit rien (identifiant
     * au hasard). Vote anonyme : elles ne se lisent qu'après la clôture, sinon
     * l'arrivée d'un texte désignerait celui qui vient de voter.
     *
     * @return array{choix: list<array{id: int, libelle: string, votes: int, pourcentage: int}>, autres: int, textes: list<array{texte: string, nom: ?string}>, textes_caches: bool, moyenne: ?float, votants: int, vises: int, hors_delai: int}
     */
    public function resultats(Sondage $sondage): array
    {
        $votes = BulletinSondage::query()->where('sondage_id', $sondage->id)->where('hors_delai', false)->whereNotNull('choix_id')
            ->selectRaw('choix_id, count(*) as total')->groupBy('choix_id')->pluck('total', 'choix_id');
        $totaux = $this->totaux($sondage);
        $votants = $totaux['votants'];

        $bulletinsEcrits = BulletinSondage::query()->with('pg')->where('sondage_id', $sondage->id)->where('hors_delai', false)->whereNotNull('texte')->orderBy('id')->get();
        $caches = $sondage->anonyme && $sondage->estOuvert();
        $textes = $caches ? [] : $bulletinsEcrits->map(fn (BulletinSondage $b) => [
            'texte' => $sondage->format->afficher((string) $b->texte),
            'nom' => $sondage->anonyme ? null : $b->pg?->nomAffiche(),
        ])->all();

        return [
            'autres' => $sondage->format->libre() ? 0 : $bulletinsEcrits->count(),
            'textes' => $textes,
            'textes_caches' => $caches && ($sondage->format->libre() || $sondage->autre_possible),
            'moyenne' => ! $caches && $sondage->format === FormatReponse::Nombre && $bulletinsEcrits->isNotEmpty()
                ? (float) $bulletinsEcrits->avg(fn (BulletinSondage $b) => (float) $b->texte)
                : null,
            'choix' => $sondage->choix()->get()->map(fn (ChoixSondage $c) => [
                'id' => $c->id,
                'libelle' => $c->libelle,
                'votes' => (int) ($votes[$c->id] ?? 0),
                'pourcentage' => $votants > 0 ? (int) round(100 * (int) ($votes[$c->id] ?? 0) / $votants) : 0,
            ])->all(),
            'votants' => $votants,
            'vises' => $totaux['vises'],
            'hors_delai' => $totaux['hors_delai'],
        ];
    }

    /**
     * Combien ont voté, sur combien de PG visés. Celui qui a voté puis dont le
     * compte est archivé ou anonymisé, ou qui a quitté le rôle visé, compte
     * toujours : sinon il y aurait plus de votants que de visés.
     *
     * @return array{votants: int, vises: int, hors_delai: int}
     */
    private function totaux(Sondage $sondage): array
    {
        if ($sondage->totaux_purges) {
            return $sondage->totaux_purges;
        }

        $participations = ParticipationSondage::query()->where('sondage_id', $sondage->id);
        $plusVises = (clone $participations)->whereNotIn('pg_id', $this->pgVises($sondage)->select('id'))->count();

        return [
            'votants' => (clone $participations)->where('hors_delai', false)->count() + $sondage->votants_oublies,
            'vises' => $this->pgVises($sondage)->count() + $plusVises + $sondage->votants_oublies,
            'hors_delai' => (clone $participations)->where('hors_delai', true)->count(),
        ];
    }

    /**
     * Vote public : qui a voté quoi (dans les temps), par choix.
     *
     * @return array<int, list<string>> id du choix => noms
     */
    public function votesNominatifs(Sondage $sondage): array
    {
        if ($sondage->anonyme) {
            return [];
        }

        $parChoix = [];
        $bulletins = BulletinSondage::query()->with('pg')->where('sondage_id', $sondage->id)->where('hors_delai', false)->whereNotNull('pg_id')->whereNotNull('choix_id')->get();
        foreach ($bulletins as $bulletin) {
            $parChoix[$bulletin->choix_id][] = $bulletin->pg?->nomAffiche() ?? '—';
        }
        foreach ($parChoix as &$noms) {
            sort($noms);
        }

        return $parChoix;
    }

    // --- Obligation de voter et dispenses -----------------------------------

    /**
     * Le sondage obligatoire qui empêche ce PG de consommer, s'il y en a un :
     * obligatoire, publié, clôturé ou près de l'être (voir limiteDeBlocage),
     * dont le PG est visé, sans vote ni dispense.
     * Un sondage annulé ne bloque plus, ni un sondage dont les données ont été
     * purgées, ni un sondage publié avant l'arrivée du PG sur le site.
     * La caisse appelle ceci avant chaque buquage.
     */
    /**
     * Un sondage obligatoire bloque dès que sa clôture est avant cet instant :
     * maintenant plus le délai « sondages.blocage_avant_cloture_minutes ».
     */
    private function limiteDeBlocage(): Carbon
    {
        return now()->addMinutes((int) Reglages::valeur('sondages.blocage_avant_cloture_minutes'));
    }

    public function bloquantPour(Pg $pg): ?Sondage
    {
        // Module éteint (réglage modules.sondages) : plus aucun blocage.
        if (! Modules::actif(Modules::SONDAGES) || ! $this->compteVisable($pg)) {
            return null;
        }

        $dejaVotes = ParticipationSondage::query()->where('pg_id', $pg->id)->select('sondage_id');
        $dispenses = DispenseSondage::query()->where('pg_id', $pg->id)->select('sondage_id');

        return Sondage::query()->publies()->with('cibles')
            ->where('obligatoire', true)
            ->where('cloture_le', '<=', $this->limiteDeBlocage())
            ->whereNull('donnees_purgees_le')
            ->when($pg->created_at, fn (Builder $q) => $q->where('publie_le', '>=', $pg->created_at))
            ->whereNotIn('id', $dejaVotes)
            ->whereNotIn('id', $dispenses)
            ->orderBy('cloture_le')
            ->get()
            ->first(fn (Sondage $s) => $this->estVise($s, $pg));
    }

    /**
     * Parmi ces PG, ceux que `bloquantPour` bloquerait, sans une requête par
     * personne quand aucun sondage obligatoire n'est clos (copie des comptes de
     * la caisse hors ligne).
     *
     * @param  Collection<int, Pg>  $pgs
     * @return array<int, true>
     */
    public function pgBloques(Collection $pgs): array
    {
        if (! Modules::actif(Modules::SONDAGES)) {
            return [];
        }

        $sondages = Sondage::query()->publies()->with('cibles')
            ->where('obligatoire', true)
            ->where('cloture_le', '<=', $this->limiteDeBlocage())
            ->whereNull('donnees_purgees_le')
            ->get();

        $bloques = [];
        foreach ($sondages as $s) {
            $reponses = ParticipationSondage::query()->where('sondage_id', $s->id)->pluck('pg_id')
                ->merge(DispenseSondage::query()->where('sondage_id', $s->id)->pluck('pg_id'))
                ->flip();

            foreach ($pgs as $pg) {
                if (! isset($bloques[$pg->id]) && ! $reponses->has($pg->id)
                    && (! $pg->created_at || $s->publie_le >= $pg->created_at)
                    && $this->estVise($s, $pg)) {
                    $bloques[$pg->id] = true;
                }
            }
        }

        return $bloques;
    }

    /** Le message que la caisse montre au serveur pour qu'il dise pourquoi. */
    public function messageDeBlocage(Sondage $sondage): string
    {
        return 'Sondage à voter : « '.$sondage->titre.' ». Le PG vote dans MyTBK (Sondages) et il est débloqué tout de suite.';
    }

    /** Le message du libre-service (micromarché, burger) : c'est le PG lui-même qui le lit. */
    public function messagePourLePg(Sondage $sondage): string
    {
        return 'Tu dois voter au sondage « '.$sondage->titre.' » avant de consommer : ouvre Sondages dans le menu. Tu es débloqué dès que tu as voté.';
    }

    /** Dispense un PG visé de voter (stage, mobilité…). Réservé à ceux qui publient. */
    public function dispenser(Sondage $sondage, Pg $pg, Pg $par, ?string $motif = null): DispenseSondage
    {
        $this->verifierPublication($par);
        if (! $sondage->estPublie() || ! $sondage->obligatoire) {
            throw new SondageRefuse('On ne dispense que d’un sondage obligatoire et publié.');
        }
        if (! $this->estVise($sondage, $pg)) {
            throw new SondageRefuse('Ce PG n’est pas visé par ce sondage.');
        }

        $motif = trim((string) $motif);
        $dispense = DispenseSondage::query()->updateOrCreate(
            ['sondage_id' => $sondage->id, 'pg_id' => $pg->id],
            ['accordee_par_pg_id' => $par->id, 'motif' => $motif === '' ? null : mb_substr($motif, 0, 200)],
        );
        // Pas de nom ni de motif dans l'historique : il ne s'efface pas à l'anonymisation.
        Historique::noter('sondage.dispense', $sondage, ['pg_id' => $pg->id], $par->id);

        return $dispense;
    }

    /** Retour en arrière : le PG redevient concerné par l'obligation. */
    public function retirerLaDispense(Sondage $sondage, Pg $pg, Pg $par): void
    {
        $this->verifierPublication($par);

        if (DispenseSondage::query()->where('sondage_id', $sondage->id)->where('pg_id', $pg->id)->delete() > 0) {
            Historique::noter('sondage.dispense_retiree', $sondage, ['pg_id' => $pg->id], $par->id);
        }
    }

    // --- Suivi pour ceux qui gèrent ------------------------------------------

    /**
     * Le taux de participation (visible en continu par le créateur et ceux qui publient).
     *
     * @return array{vises: int, votants: int, hors_delai: int, dispenses: int, pourcentage: int}
     */
    public function participation(Sondage $sondage): array
    {
        $totaux = $this->totaux($sondage);

        return $totaux + [
            'dispenses' => DispenseSondage::query()->where('sondage_id', $sondage->id)->count(),
            'pourcentage' => $totaux['vises'] > 0 ? (int) round(100 * $totaux['votants'] / $totaux['vises']) : 0,
        ];
    }

    // --- Rappels (commande mytbk:rappeler-sondages) ---------------------------

    /**
     * Prévient les non-votants : 24 h avant la clôture (« plus que 24 h »),
     * puis, pour un sondage obligatoire tout juste clos, que leur conso est
     * bloquée tant qu'ils n'ont pas voté. Chaque message part une seule fois.
     *
     * @return array{rappels: int, blocages: int} le nombre de sondages traités
     */
    public function envoyerLesRappels(): array
    {
        $rappels = 0;
        $blocages = 0;

        Sondage::query()->where('statut', StatutSondage::Publie->value)->whereNull('rappel_envoye_le')
            ->where('cloture_le', '>', now())->where('cloture_le', '<=', now()->addDay())
            ->each(function (Sondage $sondage) use (&$rappels) {
                $sondage->update(['rappel_envoye_le' => now()]);
                $rappel = fn (string $suite) => new Avis(
                    TypeNotification::Sondage,
                    'Sondage : plus que 24 h',
                    $sondage->titre.' : tu n’as pas encore voté, clôture le '.Horloge::afficher($sondage->cloture_le, 'd/m à H:i').'.'.$suite,
                    route('sondages.voir', $sondage),
                );
                if ($sondage->obligatoire) {
                    $this->prevenir($this->blocables($this->requeteNonVotants($sondage), $sondage), $rappel(' Sans vote, ta conso sera bloquée.'));
                    $this->prevenir($this->requeteNonVotants($sondage)->where('created_at', '>', $sondage->publie_le), $rappel(''));
                } else {
                    $this->prevenir($this->requeteNonVotants($sondage), $rappel(''));
                }
                $rappels++;
            });

        // Seulement les sondages clos depuis moins d'un jour : pas de vieux messages à la mise en ligne.
        Sondage::query()->where('statut', StatutSondage::Publie->value)->where('obligatoire', true)
            ->whereNull('blocage_annonce_le')->whereNull('donnees_purgees_le')
            ->where('cloture_le', '<=', $this->limiteDeBlocage())->where('cloture_le', '>', now()->subDay())
            ->each(function (Sondage $sondage) use (&$blocages) {
                $sondage->update(['blocage_annonce_le' => now()]);
                $this->prevenir($this->blocables($this->requeteNonVotants($sondage), $sondage), new Avis(
                    TypeNotification::Sondage,
                    'Conso bloquée : vote manquant',
                    'Le sondage « '.$sondage->titre.' » est obligatoire et tu n’as pas voté : tu ne peux plus consommer tant que tu n’as pas voté.',
                    route('sondages.voir', $sondage),
                ));
                $blocages++;
            });

        return ['rappels' => $rappels, 'blocages' => $blocages];
    }

    /**
     * Comme bloquantPour : un PG arrivé après la publication n'est pas bloqué.
     *
     * @param  Builder<Pg>  $pgs
     * @return Builder<Pg>
     */
    private function blocables(Builder $pgs, Sondage $sondage): Builder
    {
        return $pgs->where(fn (Builder $q) => $q->whereNull('created_at')->orWhere('created_at', '<=', $sondage->publie_le));
    }

    /** @param  Builder<Pg>  $pgs */
    private function prevenir(Builder $pgs, Avis $avis): void
    {
        EnvoyerAvis::aTous($pgs, $avis);
    }

    /** @return Builder<Pg> */
    private function requeteNonVotants(Sondage $sondage): Builder
    {
        return $this->pgVises($sondage)
            ->whereNotIn('id', ParticipationSondage::query()->where('sondage_id', $sondage->id)->select('pg_id'))
            ->whereNotIn('id', DispenseSondage::query()->where('sondage_id', $sondage->id)->select('pg_id'));
    }

    /**
     * Les PG visés qui n'ont ni voté ni reçu de dispense : à relancer, ou à dispenser.
     *
     * @return Collection<int, Pg>
     */
    public function nonVotants(Sondage $sondage, ?string $recherche = null, int $limite = 50): Collection
    {
        return $this->requeteNonVotants($sondage)
            ->recherche($recherche)
            ->orderBy('promo')->orderBy('buque')
            ->limit($limite)
            ->get();
    }

    // --- RGPD ---------------------------------------------------------------

    /**
     * Efface « qui a voté » (et, pour un vote public, le lien entre le PG et
     * son bulletin) des sondages clos depuis plus de `sondages.conservation_mois`.
     * Les totaux restent, le sondage ne bloque plus personne. Appelé chaque
     * nuit par PurgeDonnees.
     */
    public function purgerLesAnciens(): int
    {
        $limite = now()->subMonths((int) Reglages::valeur('sondages.conservation_mois'));
        $anciens = Sondage::query()
            ->whereIn('statut', [StatutSondage::Publie->value, StatutSondage::Annule->value])
            ->whereNull('donnees_purgees_le')
            ->where('cloture_le', '<', $limite)
            ->get();

        foreach ($anciens as $sondage) {
            DB::transaction(function () use ($sondage) {
                $resultats = $this->resultats($sondage);
                $totaux = ['votants' => $resultats['votants'], 'vises' => $resultats['vises'], 'hors_delai' => $resultats['hors_delai']];

                ParticipationSondage::query()->where('sondage_id', $sondage->id)->delete();
                DispenseSondage::query()->where('sondage_id', $sondage->id)->delete();
                // Une réponse écrite peut contenir des données personnelles : elle ne reste pas.
                BulletinSondage::query()->where('sondage_id', $sondage->id)->whereNull('choix_id')->delete();
                BulletinSondage::query()->where('sondage_id', $sondage->id)->update(['pg_id' => null]);
                $sondage->update(['donnees_purgees_le' => now(), 'totaux_purges' => $totaux]);
            });
        }

        return $anciens->count();
    }

    /**
     * Compte anonymisé : ses participations, dispenses et liens avec ses
     * bulletins publics disparaissent. Les totaux des résultats ne changent
     * pas : le bulletin reste, sans nom.
     */
    public function oublier(Pg $pg): void
    {
        $votes = ParticipationSondage::query()->where('pg_id', $pg->id)->where('hors_delai', false)->pluck('sondage_id');
        Sondage::query()->whereIn('id', $votes)->increment('votants_oublies');
        ParticipationSondage::query()->where('pg_id', $pg->id)->delete();
        DispenseSondage::query()->where('pg_id', $pg->id)->delete();
        BulletinSondage::query()->where('pg_id', $pg->id)->whereNull('choix_id')->delete();
        BulletinSondage::query()->where('pg_id', $pg->id)->update(['pg_id' => null]);
    }

    /**
     * Pour « Mes données » : ce que le site garde sur ce PG dans les sondages.
     * Un vote anonyme n'a aucun lien avec lui : seule sa participation est connue.
     *
     * @return array<string, mixed>
     */
    public function pourMesDonnees(Pg $pg): array
    {
        $titres = Sondage::query()->pluck('titre', 'id');
        $anonymes = Sondage::query()->where('anonyme', true)->pluck('id')->all();
        $choix = ChoixSondage::query()->pluck('libelle', 'id');

        return [
            'explication' => 'Pour un vote anonyme, le site sait que tu as voté mais pas ce que tu as voté : aucun lien n’existe.',
            'participations' => ParticipationSondage::query()->where('pg_id', $pg->id)->get()->map(fn (ParticipationSondage $p) => [
                'sondage' => $titres[$p->sondage_id] ?? '?',
                'vote_anonyme' => in_array($p->sondage_id, $anonymes, true),
                'apres_la_cloture' => $p->hors_delai,
            ])->all(),
            'votes_publics' => BulletinSondage::query()->where('pg_id', $pg->id)->get()->map(fn (BulletinSondage $b) => [
                'sondage' => $titres[$b->sondage_id] ?? '?',
                'ton_choix' => $b->choix_id === null ? $b->texte : ($choix[$b->choix_id] ?? '?'),
                'apres_la_cloture' => $b->hors_delai,
            ])->all(),
            'dispenses' => DispenseSondage::query()->where('pg_id', $pg->id)->get()->map(fn (DispenseSondage $d) => [
                'sondage' => $titres[$d->sondage_id] ?? '?',
                'motif' => $d->motif,
            ])->all(),
            'sondages_crees' => Sondage::query()->where('createur_pg_id', $pg->id)->orderBy('id')->get()->map(fn (Sondage $s) => [
                'titre' => $s->titre,
                'statut' => $s->statut->libelle(),
            ])->all(),
        ];
    }
}
