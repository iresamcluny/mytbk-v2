<?php

namespace App\Domaines\Argent;

use App\Domaines\Annuaire\BlocageNegatss;
use App\Domaines\Annuaire\Pg;
use App\Domaines\Argent\Exceptions\OperationRefusee;
use App\Domaines\Droits\Permission;
use App\Domaines\Historique\Historique;
use App\Domaines\Notifications\Avis;
use App\Domaines\Notifications\TypeNotification;
use App\Domaines\Reglages\Reglages;
use Illuminate\Support\Collection;

/**
 * Rechargement d'un compte « à l'ancienne » (§ 3.2) : une personne qui a la
 * permission « Recharger à l'ancienne » (ou « Appro liquide MP » pour le
 * liquide du compte 2) crédite un PG après avoir encaissé du liquide, un
 * chèque, un virement ou une CB. Tout passe par le Journal, au nom de celui
 * qui l'a fait, avec la référence (n° de chèque, date du virement…) en motif.
 * On l'annule par contre-écriture (Journal::annuler), jamais autrement.
 *
 * Écran : Livewire\Rechargement\RechargerUnCompte (mode service).
 * Un compte bloqué automatiquement pour negat'ss est débloqué dès que le
 * rechargement le remet à zéro ou plus (BlocageNegatss::leverPour).
 */
class Rechargements
{
    /** Longueur maximale d'une référence (n° de chèque, libellé de virement…). */
    public const REFERENCE_MAX = 100;

    public function __construct(private Journal $journal, private BlocageNegatss $blocage) {}

    /**
     * Les moyens qu'un auteur peut utiliser sur un compte.
     *
     * @return list<MoyenDeRechargement>
     */
    public function moyensPermis(Pg $auteur, Entite $entite): array
    {
        return array_values(array_filter(MoyenDeRechargement::cases(), fn (MoyenDeRechargement $m) => $this->peut($auteur, $entite, $m)));
    }

    public function peut(Pg $auteur, Entite $entite, MoyenDeRechargement $moyen): bool
    {
        if (! in_array($entite, $moyen->entites(), true)) {
            return false;
        }

        return $auteur->aLaPermission(Permission::RechargerALAncienne, null, $entite)
            || ($entite === Entite::Mp && $moyen === MoyenDeRechargement::Liquide && $auteur->aLaPermission(Permission::ApproLiquideMp, null, $entite));
    }

    /**
     * @throws OperationRefusee
     */
    public function crediter(Pg $auteur, Pg $client, Entite $entite, MoyenDeRechargement $moyen, int $centimes, ?string $reference = null, ?string $uuid = null): Mouvement
    {
        if (! in_array($entite, $moyen->entites(), true)) {
            throw new OperationRefusee($entite === Entite::Mp
                ? 'Le compte MP ne se recharge qu’en liquide.'
                : 'Ce moyen ne peut pas recharger ce compte.');
        }
        if (! $this->peut($auteur, $entite, $moyen)) {
            throw new OperationRefusee('Tu n’as pas le droit de faire ce rechargement.');
        }
        if (! $this->journal->aUnCompte($entite, $client->id)) {
            throw new OperationRefusee('Ce PG n’a pas de compte ici.');
        }

        $min = (int) Reglages::valeur('rechargement.montant_min_centimes');
        $max = (int) Reglages::valeur('rechargement.montant_max_centimes');
        if ($centimes < $min || $centimes > $max) {
            throw new OperationRefusee('Le montant doit être entre '.Montant::formater($min).' et '.Montant::formater($max).'.');
        }

        $reference = $reference !== null && trim($reference) !== '' ? trim($reference) : null;
        if ($reference === null && $moyen->referenceObligatoire()) {
            throw new OperationRefusee('Indique la référence du '.mb_strtolower($moyen->libelle()).' : la compta en a besoin pour le rapprocher.');
        }
        if ($reference !== null && mb_strlen($reference) > self::REFERENCE_MAX) {
            throw new OperationRefusee('La référence est trop longue ('.self::REFERENCE_MAX.' caractères au plus).');
        }
        $motif = $moyen->libelle().($reference ? ' : '.$reference : '');

        $mouvement = $this->journal->enregistrer(new NouvelleEcriture(
            entite: $entite,
            pgId: $client->id,
            type: $moyen->type(),
            montantCentimes: $centimes,
            canal: $moyen->canal(),
            operateurPgId: $auteur->id,
            motif: $motif,
            uuid: $uuid,
        ));

        Historique::noter('rechargement.ancienne', $client, ['entite' => $entite->libelle(), 'moyen' => $moyen->value, 'centimes' => $centimes, 'reference' => $reference], $auteur->id);

        $client->notify(new Avis(TypeNotification::Recharge, 'Compte rechargé', 'Ton compte '.$entite->libelle().' a été rechargé de '.Montant::formater($centimes).' ('.mb_strtolower($moyen->libelle()).').', route('accueil')));

        // Plus en négatif : le blocage automatique de 3 h tombe tout de suite.
        $this->blocage->leverPour($client);

        return $mouvement;
    }

    /**
     * Annule un rechargement à l'ancienne (chèque refusé, erreur de saisie…)
     * par contre-écriture. Il faut avoir le droit de faire ce rechargement.
     * Le PG est débité : le découvert autorisé s'applique, comme pour tout débit.
     *
     * @throws OperationRefusee
     */
    public function annuler(Pg $auteur, Mouvement $mouvement, ?string $motif = null): Mouvement
    {
        $moyen = MoyenDeRechargement::depuisMouvement($mouvement);
        if ($moyen === null) {
            throw new OperationRefusee('Ce mouvement n’est pas un rechargement à l’ancienne.');
        }
        if (! $this->peut($auteur, $mouvement->entite, $moyen)) {
            throw new OperationRefusee('Tu n’as pas le droit d’annuler ce rechargement.');
        }

        $motif = $motif !== null && trim($motif) !== '' ? mb_substr(trim($motif), 0, self::REFERENCE_MAX) : null;
        $annulation = $this->journal->annuler($mouvement, $mouvement->canal, $auteur->id, 'Annulation d’un rechargement ('.$moyen->libelle().')'.($motif ? ' : '.$motif : ''));

        Historique::noter('rechargement.annule', Pg::find($mouvement->pg_id), ['entite' => $mouvement->entite->libelle(), 'mouvement' => $mouvement->id, 'centimes' => $mouvement->montant_centimes, 'motif' => $motif], $auteur->id);

        return $annulation;
    }

    /**
     * Les derniers rechargements à l'ancienne d'un compte, pas encore annulés,
     * avec leur PG et leur auteur (lus à part : le compte 2 a sa propre base).
     *
     * @param  list<MoyenDeRechargement>  $moyens
     * @return Collection<int, array{mouvement: Mouvement, moyen: MoyenDeRechargement, pg: ?Pg, auteur: ?Pg}>
     */
    public function derniers(Entite $entite, array $moyens, int $nombre = 15): Collection
    {
        if ($moyens === []) {
            return collect();
        }

        $mouvements = Mouvement::de($entite)
            ->where(function ($q) use ($moyens) {
                foreach ($moyens as $moyen) {
                    $q->orWhere(fn ($q) => $q->where('type', $moyen->type()->value)->where('canal', $moyen->canal()->value));
                }
            })
            ->whereNotExists(fn ($q) => $q->from('mouvements as a')->whereColumn('a.annule_mouvement_id', 'mouvements.id'))
            ->orderByDesc('id')
            ->limit($nombre)
            ->get();

        $pgs = Pg::whereIn('id', $mouvements->pluck('pg_id')->merge($mouvements->pluck('operateur_pg_id'))->filter()->unique())->get()->keyBy('id');

        return $mouvements->map(fn (Mouvement $m) => [
            'mouvement' => $m,
            'moyen' => MoyenDeRechargement::depuisMouvement($m),
            'pg' => $pgs[$m->pg_id] ?? null,
            'auteur' => $m->operateur_pg_id ? ($pgs[$m->operateur_pg_id] ?? null) : null,
        ]);
    }
}
