<?php

namespace App\Domaines\Annuaire;

use App\Domaines\Argent\Entite;
use App\Domaines\Argent\Journal;
use App\Domaines\Historique\Historique;
use App\Domaines\Notifications\Avis;
use App\Domaines\Notifications\TypeNotification;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Changements sur les comptes PG (§ 2.5 et 2.6). Tout est noté dans
 * l'historique. Les droits (qui peut faire quoi) sont vérifiés par l'appelant.
 */
class GestionComptes
{
    /**
     * Crée un compte à la main (fiche PG), ouvre ses comptes dans les entités
     * choisies, et lui envoie le lien pour choisir son mot de passe.
     *
     * @param  array{prenom: string, nom: string, email: string, buque?: ?string, fams?: ?string, promo?: ?string, tbk?: ?string, expire_le?: ?string}  $donnees
     * @param  list<Entite>  $entites
     */
    public function creerCompte(array $donnees, array $entites, ?int $auteurPgId, bool $envoyerIdentifiants = true): Pg
    {
        $pg = Pg::create([
            ...$donnees,
            'email' => mb_strtolower($donnees['email']),
            'tbk' => ReunionTabagns::nomActuel($donnees['tbk'] ?? null),
            'etat' => EtatCompte::Actif,
        ]);

        foreach ($entites as $entite) {
            app(Journal::class)->ouvrirCompte($entite, $pg->id);
        }

        Historique::noter('compte.cree', $pg, ['entites' => array_map(fn (Entite $e) => $e->libelle(), $entites)], $auteurPgId);

        if ($envoyerIdentifiants) {
            $pg->notify(new BienvenueNotification);
        }

        return $pg;
    }

    public function changerEtat(Pg $pg, EtatCompte $etat, ?string $motif, ?int $auteurPgId): void
    {
        if ($pg->etat === $etat) {
            return;
        }

        $avant = $pg->etat;
        $pg->update(['etat' => $etat, 'motif_etat' => $motif]);

        Historique::noter('compte.etat', $pg, ['avant' => $avant->value, 'apres' => $etat->value, 'motif' => $motif], $auteurPgId);
        $this->prevenirDuZk($pg, $avant, $motif, $auteurPgId);
    }

    /**
     * Un ZK posé ou levé par quelqu'un d'autre (trésorier, admin) est annoncé au
     * PG. Le blocage automatique (sans auteur) envoie ses propres messages.
     */
    private function prevenirDuZk(Pg $pg, EtatCompte $avant, ?string $motif, ?int $auteurPgId): void
    {
        if ($auteurPgId === null || $auteurPgId === $pg->id) {
            return;
        }

        if ($pg->etat === EtatCompte::Bloque) {
            $pg->notify(new Avis(TypeNotification::Compte, 'Compte bloqué (ZK)', 'Ton compte vient d’être bloqué'.($motif ? ' : '.$motif : '').'. Tu peux encore recharger.', route('accueil')));
        } elseif ($pg->etat === EtatCompte::Actif && $avant === EtatCompte::Bloque) {
            $pg->notify(new Avis(TypeNotification::Compte, 'Compte débloqué', 'Ton compte n’est plus ZK.', route('accueil')));
        }
    }

    /**
     * Droit à l'alcool, réglé par un admin iresam (avec motif). Un admin ne
     * se remet pas lui-même « avec alcool » : un autre admin le fait.
     */
    /**
     * Pourquoi cette personne ne peut pas changer l'état de ce compte, ou
     * null. Sur son propre compte, on peut seulement se bloquer ; le compte
     * d'un admin iresam n'est changé que par un admin iresam.
     */
    public function refusDeChangerLEtat(Pg $cible, EtatCompte $etat, ?int $auteurPgId): ?string
    {
        if ($auteurPgId === $cible->id && $etat !== EtatCompte::Bloque) {
            return 'Tu ne peux pas changer toi-même l’état de ton compte : demande à un autre admin.';
        }

        if ($cible->estAdminIresam() && ! Pg::find($auteurPgId)?->estAdminIresam()) {
            return 'Seul un admin iresam change l’état du compte d’un admin iresam.';
        }

        return null;
    }

    public function definirDroitAlcool(Pg $pg, bool $avecAlcool, string $motif, ?int $auteurPgId): void
    {
        if (trim($motif) === '') {
            throw new InvalidArgumentException('Un motif est obligatoire.');
        }
        if ($avecAlcool && $auteurPgId === $pg->id) {
            throw new InvalidArgumentException('Tu ne peux pas lever toi-même ton « sans alcool » : demande à un autre admin.');
        }

        if ($avecAlcool) {
            app(SansAlcool::class)->effacer($pg);
        } else {
            // Réglé à la main : pas de date de fin, et seuls les admins le lèvent.
            $pg->update(['avec_alcool' => false, 'sans_alcool_jusqu_au' => null, 'personne_confiance_id' => null, 'sans_alcool_impose_par_id' => null]);
        }
        Historique::noter('compte.droit_alcool', $pg, ['avec_alcool' => $avecAlcool, 'motif' => $motif], $auteurPgId);
    }

    /**
     * Le PG corrige lui-même son prénom et son nom (droit de rectification,
     * § 2.7). La buque, la fam's et le mail passent par un admin : ce sont
     * eux qui l'identifient en caisse et à la connexion.
     *
     * L'historique note quels champs ont changé, pas leurs valeurs : une
     * ligne d'historique ne s'efface pas, elle ne doit donc pas garder un
     * ancien nom.
     */
    public function corrigerNomSoiMeme(Pg $pg, ?string $prenom, ?string $nom): void
    {
        $nouveau = [
            'prenom' => trim((string) $prenom) ?: null,
            'nom' => trim((string) $nom) ?: null,
        ];
        $champs = array_keys(array_filter($nouveau, fn ($v, $champ) => $v !== $pg->{$champ}, ARRAY_FILTER_USE_BOTH));

        if (! $champs) {
            return;
        }

        $pg->update($nouveau);
        Historique::noter('compte.identite_corrigee', $pg, ['champs' => $champs], $pg->id);
    }

    /** Le PG se bloque lui-même (perte, pour se limiter). */
    public function seBloquer(Pg $pg): void
    {
        $this->changerEtat($pg, EtatCompte::Bloque, 'Bloqué par le PG lui-même', $pg->id);
    }

    /**
     * Mode absence : le PG bloque lui-même les débits de son compte 1 (Asso)
     * ou de son compte 2 (MP), séparément, et les débloque lui-même quand il
     * veut. Rien à voir avec le ZK : le compte reste actif, seules les consos
     * et les envois sont refusés (voir Journal::changerModeAbsence).
     */
    public function changerModeAbsence(Pg $pg, Entite $entite, bool $actif): void
    {
        if (! app(Journal::class)->changerModeAbsence($entite, $pg->id, $actif)) {
            return;
        }

        Historique::noter('compte.mode_absence', $pg, ['entite' => $entite->libelle(), 'actif' => $actif], $pg->id);
    }

    public function changerEtatDuGroupe(Groupe $groupe, EtatCompte $etat, ?string $motif, ?int $auteurPgId): int
    {
        return DB::transaction(function () use ($groupe, $etat, $motif, $auteurPgId) {
            $n = 0;
            foreach ($groupe->membres()->get() as $pg) {
                if ($pg->etat !== $etat && $this->refusDeChangerLEtat($pg, $etat, $auteurPgId) === null) {
                    $this->changerEtat($pg, $etat, $motif, $auteurPgId);
                    $n++;
                }
            }
            Historique::noter('groupe.etat', $groupe, ['etat' => $etat->value, 'comptes' => $n, 'motif' => $motif], $auteurPgId);

            return $n;
        });
    }

    public function ajouterAuGroupe(Pg $pg, Groupe $groupe, ?int $auteurPgId): void
    {
        $groupe->membres()->syncWithoutDetaching([$pg->id]);
        Historique::noter('compte.groupe_ajoute', $pg, ['groupe' => $groupe->nom], $auteurPgId);
    }

    public function retirerDuGroupe(Pg $pg, Groupe $groupe, ?int $auteurPgId): void
    {
        $groupe->membres()->detach($pg->id);
        Historique::noter('compte.groupe_retire', $pg, ['groupe' => $groupe->nom], $auteurPgId);
    }

    /**
     * Comptes temporaires arrivés à expiration : désactivés automatiquement.
     * Lancé chaque nuit (routes/console.php).
     *
     * @return list<int> les PG désactivés
     */
    public function desactiverComptesExpires(): array
    {
        $ids = [];

        Pg::query()
            ->whereNotNull('expire_le')
            ->whereDate('expire_le', '<=', today())
            ->whereIn('etat', [EtatCompte::Actif->value, EtatCompte::Bloque->value])
            ->each(function (Pg $pg) use (&$ids) {
                $this->changerEtat($pg, EtatCompte::Desactive, 'Compte temporaire expiré', null);
                $ids[] = $pg->id;
            });

        return $ids;
    }
}
