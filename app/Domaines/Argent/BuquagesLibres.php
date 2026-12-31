<?php

namespace App\Domaines\Argent;

use App\Domaines\Annuaire\BlocageNegatss;
use App\Domaines\Annuaire\EtatCompte;
use App\Domaines\Annuaire\Pg;
use App\Domaines\Argent\Exceptions\OperationRefusee;
use App\Domaines\Droits\Permission;
use App\Domaines\Historique\Historique;
use App\Domaines\Reglages\Reglages;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Buquage libre des trésoriers (§ 4.1, § 2.1 bis) : un montant et une
 * description libres, débités (ou crédités) sur le compte d'un PG, avec un
 * motif obligatoire. Pour ce qui ne rentre dans aucune case : un pull, une
 * casse, une erreur à rendre…
 *
 * Règles :
 * - permission « Buquage libre » (`Permission::BuquageLibre`), qu'un chef²
 *   ne peut pas déléguer : seul un admin la donne ;
 * - seulement sur le compte de l'entité du rôle (Asso ou MP) ;
 * - jamais sur son propre compte ;
 * - montant plafonné (réglage `argent.buquage_libre_max_centimes`) ;
 * - description ET motif obligatoires ; le PG voit les deux dans son historique ;
 * - le découvert et le mode absence s'appliquent comme pour une conso ;
 * - tout passe par le Journal (type `buquage_libre`, canal trésorerie), au
 *   nom de l'auteur, et est noté dans l'historique ;
 * - on annule par contre-écriture (Journal::annuler), avec un motif.
 *
 * Écran : Livewire\Argent\BuquageLibre (mode service). Exports : source
 * « Buquages libres » d'Harpags\ExportsCompta.
 */
class BuquagesLibres
{
    public const DESCRIPTION_MAX = 120;

    public const MOTIF_MAX = 120;

    public const DEBIT = 'debit';

    public const CREDIT = 'credit';

    public function __construct(private Journal $journal, private BlocageNegatss $blocage) {}

    public function peut(Pg $auteur, Entite $entite): bool
    {
        return $auteur->aLaPermission(Permission::BuquageLibre, null, $entite);
    }

    public static function maximum(): int
    {
        return (int) Reglages::valeur('argent.buquage_libre_max_centimes');
    }

    /**
     * Débite (ou crédite) un PG d'un montant libre.
     *
     * @param  string  $sens  self::DEBIT ou self::CREDIT
     * @param  int  $centimes  toujours positif : le sens dit s'il est débité ou crédité
     *
     * @throws OperationRefusee
     */
    public function buquer(Pg $auteur, Pg $cible, Entite $entite, string $sens, int $centimes, string $description, string $motif, ?string $uuid = null): Mouvement
    {
        if (! $this->peut($auteur, $entite)) {
            throw new OperationRefusee('Tu n’as pas le droit de faire un buquage libre sur le compte '.$entite->libelle().'.');
        }
        if ($auteur->id === $cible->id) {
            throw new OperationRefusee('Pas de buquage libre sur ton propre compte : demande à un autre trésorier.');
        }
        if (! in_array($sens, [self::DEBIT, self::CREDIT], true)) {
            throw new OperationRefusee('Choisis « Débiter » ou « Créditer ».');
        }
        if ($cible->anonymise_le) {
            throw new OperationRefusee('Ce compte est anonymisé.');
        }
        if (! $this->journal->aUnCompte($entite, $cible->id)) {
            throw new OperationRefusee('Ce PG n’a pas de compte '.$entite->libelle().'.');
        }

        $maximum = self::maximum();
        if ($centimes <= 0) {
            throw new OperationRefusee('Le montant doit être supérieur à 0 €.');
        }
        if ($centimes > $maximum) {
            throw new OperationRefusee('Le montant dépasse le maximum d’un buquage libre ('.Montant::formater($maximum).').');
        }

        $description = trim(preg_replace('/\s+/u', ' ', $description) ?? '');
        $motif = trim(preg_replace('/\s+/u', ' ', $motif) ?? '');
        if ($description === '') {
            throw new OperationRefusee('La description est obligatoire (ce que le PG verra).');
        }
        if (mb_strlen($description) > self::DESCRIPTION_MAX) {
            throw new OperationRefusee('La description est trop longue ('.self::DESCRIPTION_MAX.' caractères au plus).');
        }
        if ($motif === '') {
            throw new OperationRefusee('Le motif est obligatoire : pourquoi ce buquage libre ?');
        }
        if (mb_strlen($motif) > self::MOTIF_MAX) {
            throw new OperationRefusee('Le motif est trop long ('.self::MOTIF_MAX.' caractères au plus).');
        }

        $montant = $sens === self::DEBIT ? -$centimes : $centimes;

        $ecriture = new NouvelleEcriture(
            entite: $entite,
            pgId: $cible->id,
            type: TypeMouvement::BuquageLibre,
            montantCentimes: $montant,
            canal: Canal::Tresorerie,
            operateurPgId: $auteur->id,
            motif: self::libelle($description, $motif),
            uuid: $uuid,
        );

        $mouvement = $cible->etat === EtatCompte::Archive
            ? $this->solder($ecriture)
            : $this->journal->enregistrer($ecriture);

        // Un double clic renvoie le mouvement déjà fait : on ne le note qu'une fois.
        if ($mouvement->wasRecentlyCreated) {
            Historique::noter('argent.buquage_libre', $cible, [
                'entite' => $entite->libelle(),
                'mouvement' => $mouvement->id,
                'centimes' => $montant,
                'description' => $description,
                'motif' => $motif,
            ], $auteur->id);
        }

        if ($montant > 0) {
            // Plus en négatif : le blocage automatique de la soirée tombe tout de suite.
            $this->blocage->leverPour($cible);
        }

        return $mouvement;
    }

    /**
     * Sur un compte archivé, le buquage libre ne sert qu'à le ramener vers zéro
     * sans le réactiver : rendre ce qui reste, ou effacer ce qui est dû.
     * Le solde est verrouillé entre le contrôle et l'écriture : deux trésoriers
     * ne le soldent pas deux fois.
     *
     * @throws OperationRefusee
     */
    private function solder(NouvelleEcriture $e): Mouvement
    {
        return DB::connection($e->entite->connexion())->transaction(function () use ($e) {
            $solde = (int) Solde::de($e->entite)->whereKey($e->pgId)->lockForUpdate()->value('solde_centimes');

            // Un double clic : l'opération est déjà passée, le journal la rend.
            $dejaPassee = $e->uuid !== null && Mouvement::de($e->entite)->where('uuid', $e->uuid)->exists();
            $versZero = $e->montantCentimes < 0 ? -$e->montantCentimes <= $solde : $e->montantCentimes <= -$solde;

            if (! $dejaPassee && ! $versZero) {
                throw new OperationRefusee('Compte archivé (solde '.Montant::formater($solde).') : un buquage libre ne peut que le ramener vers zéro, sans le dépasser.');
            }

            return $this->journal->enregistrer($e);
        });
    }

    /** « Pull taille M (motif : commande du gala) », vu par le PG dans son historique. */
    public static function libelle(string $description, string $motif): string
    {
        return mb_substr("$description (motif : $motif)", 0, 255);
    }

    /**
     * Annule un buquage libre par contre-écriture. Il faut avoir la
     * permission sur ce compte ; le motif est obligatoire.
     *
     * @throws OperationRefusee
     */
    public function annuler(Pg $auteur, Mouvement $mouvement, string $motif): Mouvement
    {
        if ($mouvement->type !== TypeMouvement::BuquageLibre) {
            throw new OperationRefusee('Ce mouvement n’est pas un buquage libre.');
        }
        if (! $this->peut($auteur, $mouvement->entite)) {
            throw new OperationRefusee('Tu n’as pas le droit d’annuler ce buquage libre.');
        }
        $motif = trim(preg_replace('/\s+/u', ' ', $motif) ?? '');
        if ($motif === '') {
            throw new OperationRefusee('Dis pourquoi tu annules ce buquage libre.');
        }
        $motif = mb_substr($motif, 0, self::MOTIF_MAX);

        $annulation = $this->journal->annuler($mouvement, Canal::Tresorerie, $auteur->id, 'Annulation d’un buquage libre : '.$motif);

        $pg = Pg::find($mouvement->pg_id);
        Historique::noter('argent.buquage_libre_annule', $pg, [
            'entite' => $mouvement->entite->libelle(),
            'mouvement' => $mouvement->id,
            'centimes' => $mouvement->montant_centimes,
            'motif' => $motif,
        ], $auteur->id);

        if ($pg && $annulation->montant_centimes > 0) {
            $this->blocage->leverPour($pg);
        }

        return $annulation;
    }

    /**
     * Les derniers buquages libres d'un compte, pas encore annulés, avec leur
     * PG et leur auteur (lus à part : le compte 2 a sa propre base).
     *
     * @return Collection<int, array{mouvement: Mouvement, pg: ?Pg, auteur: ?Pg}>
     */
    public function derniers(Entite $entite, int $nombre = 15): Collection
    {
        $mouvements = Mouvement::de($entite)
            ->where('type', TypeMouvement::BuquageLibre->value)
            ->whereNotExists(fn ($q) => $q->from('mouvements as a')->whereColumn('a.annule_mouvement_id', 'mouvements.id'))
            ->orderByDesc('id')
            ->limit($nombre)
            ->get();

        $pgs = Pg::whereIn('id', $mouvements->pluck('pg_id')->merge($mouvements->pluck('operateur_pg_id'))->filter()->unique())->get()->keyBy('id');

        return $mouvements->map(fn (Mouvement $m) => [
            'mouvement' => $m,
            'pg' => $pgs[$m->pg_id] ?? null,
            'auteur' => $m->operateur_pg_id ? ($pgs[$m->operateur_pg_id] ?? null) : null,
        ]);
    }
}
