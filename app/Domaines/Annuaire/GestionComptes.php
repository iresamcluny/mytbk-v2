<?php

namespace App\Domaines\Annuaire;

use App\Domaines\Argent\Entite;
use App\Domaines\Argent\Journal;
use App\Domaines\Historique\Historique;
use App\Domaines\Notifications\Avis;
use App\Domaines\Notifications\TypeNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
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
        // Réactiver un compte temporaire déjà expiré lève son expiration : sinon la
        // nuit suivante le désactiverait de nouveau (desactiverComptesExpires).
        $expirationLevee = $etat === EtatCompte::Actif && $pg->expire_le !== null && $pg->expire_le->lt(today());
        $pg->update(['etat' => $etat, 'motif_etat' => $motif] + ($expirationLevee ? ['expire_le' => null] : []));

        Historique::noter('compte.etat', $pg, ['avant' => $avant->value, 'apres' => $etat->value, 'motif' => $motif] + ($expirationLevee ? ['expiration_levee' => true] : []), $auteurPgId);
    }

    /**
     * Pose ou lève le ZK (blocage) d'UN compte, Asso ou MP. L'autre compte ne
     * change pas. Aucun argent ne bouge.
     *
     * @return bool false si le compte était déjà comme demandé
     */
    public function changerZk(Pg $pg, Entite $entite, bool $zk, ?string $motif, ?int $auteurPgId): bool
    {
        if ($pg->estZk($entite) === $zk) {
            return false;
        }

        $pg->update([$entite->colonneZk() => $zk, $entite->colonneMotifZk() => $zk ? $motif : null]);

        Historique::noter($zk ? 'compte.zk' : 'compte.dzk', $pg, ['entite' => $entite->libelle(), 'motif' => $motif], $auteurPgId);
        $this->prevenirDuZk($pg, $entite, $motif, $auteurPgId);

        return true;
    }

    /**
     * Un ZK posé ou levé par quelqu'un d'autre (trésorier, admin) est annoncé au
     * PG. Le blocage automatique (sans auteur) envoie ses propres messages.
     */
    private function prevenirDuZk(Pg $pg, Entite $entite, ?string $motif, ?int $auteurPgId): void
    {
        if ($auteurPgId === null || $auteurPgId === $pg->id) {
            return;
        }

        $compte = 'compte '.$entite->libelle();
        $pg->notify($pg->estZk($entite)
            ? new Avis(TypeNotification::Compte, "Ton $compte est bloqué (ZK)", "Ton $compte vient d’être bloqué".($motif ? ' : '.$motif : '').'. Tu peux encore recharger.', route('accueil'))
            : new Avis(TypeNotification::Compte, "Ton $compte est débloqué", "Ton $compte n’est plus ZK.", route('accueil')));
    }

    /**
     * Pourquoi cette personne ne peut pas changer le ZK de ce PG, ou null. Sur
     * son propre compte, on peut seulement se bloquer ; le compte d'un admin
     * iresam n'est changé que par un admin iresam.
     */
    public function refusDeChangerLeZk(Pg $cible, bool $zk, ?int $auteurPgId): ?string
    {
        return $zk && $auteurPgId === $cible->id ? null : $this->refusDeChangerLEtat($cible, $auteurPgId);
    }

    /**
     * Pourquoi cette personne ne peut pas changer l'état de ce PG, ou null :
     * jamais le sien, et celui d'un admin iresam n'est changé que par un admin iresam.
     */
    public function refusDeChangerLEtat(Pg $cible, ?int $auteurPgId): ?string
    {
        if ($auteurPgId === $cible->id) {
            return 'Tu ne peux pas changer toi-même l’état de ton compte : demande à un autre admin.';
        }

        if ($cible->estAdminIresam() && ! Pg::find($auteurPgId)?->estAdminIresam()) {
            return 'Seul un admin iresam change l’état du compte d’un admin iresam.';
        }

        return null;
    }

    /**
     * Un admin saisit ou corrige l'adresse mail d'un compte : c'est la sortie
     * d'un PG repris sans mail, ou qui n'a plus accès à sa boîte et a oublié
     * son mot de passe (décision du 08/12/2026). L'ancienne adresse, s'il y
     * en a une, est prévenue. L'historique ne garde pas les adresses.
     *
     * @throws InvalidArgumentException adresse refusée (message à montrer)
     */
    public function changerEmail(Pg $pg, string $email, ?int $auteurPgId): void
    {
        if ($refus = $this->refusDeChangerLAcces($pg, $auteurPgId)) {
            throw new InvalidArgumentException($refus);
        }

        $email = mb_strtolower(trim($email));
        if (! filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 255) {
            throw new InvalidArgumentException('Cette adresse mail n’est pas valide.');
        }

        $ancien = $pg->email;
        if ($email === mb_strtolower((string) $ancien)) {
            throw new InvalidArgumentException('C’est déjà l’adresse de ce compte.');
        }
        if (Pg::query()->whereRaw('LOWER(email) = ?', [$email])->where('id', '!=', $pg->id)->exists()) {
            throw new InvalidArgumentException('Un autre compte a déjà cette adresse.');
        }

        DB::transaction(function () use ($pg, $email, $ancien, $auteurPgId) {
            $pg->forceFill(['email' => $email])->save();
            // Une demande de changement en cours et les liens envoyés à l'ancienne adresse ne doivent plus servir.
            ChangementEmail::query()->where('pg_id', $pg->id)->delete();
            if ($ancien) {
                DB::table('password_reset_tokens')->where('email', $ancien)->delete();
            }
            Historique::noter('compte.email_change', $pg, ['avait_une_adresse' => (bool) $ancien], $auteurPgId);
        });

        if ($ancien) {
            Notification::route('mail', $ancien)->notify(new AlerteEmailNotification(AlerteEmailNotification::FAIT, $pg->prenom, $email));
        }
    }

    /**
     * Renvoie au PG le lien pour choisir son mot de passe (celui du mail de
     * bienvenue). Le lien ne part qu'à l'adresse du compte : l'admin ne le voit pas.
     *
     * @throws InvalidArgumentException envoi refusé (message à montrer)
     */
    public function renvoyerLAcces(Pg $pg, ?int $auteurPgId): void
    {
        if ($refus = $this->refusDeChangerLAcces($pg, $auteurPgId)) {
            throw new InvalidArgumentException($refus);
        }
        if (! $pg->email) {
            throw new InvalidArgumentException('Ce compte n’a pas d’adresse mail : saisis-la d’abord.');
        }
        if ($pg->etat !== EtatCompte::Actif) {
            throw new InvalidArgumentException('Ce compte n’est pas actif : réactive-le d’abord.');
        }

        $pg->notify(new BienvenueNotification(renvoi: true));
        Historique::noter('compte.acces_renvoye', $pg, [], $auteurPgId);
    }

    /**
     * Pourquoi cette personne ne peut pas toucher au mail ni au lien d'accès
     * de ce PG, ou null : pas d'un compte anonymisé, pas du sien (Mon compte
     * le fait, avec le mot de passe). Celui de quelqu'un qui a un rôle
     * (trésorier, chef de bar, admin…) : par un admin iresam seulement, sinon
     * il suffirait d'y mettre sa propre adresse pour entrer avec ses droits.
     */
    public function refusDeChangerLAcces(Pg $cible, ?int $auteurPgId): ?string
    {
        if ($cible->anonymise_le) {
            return 'Ce compte est anonymisé.';
        }
        if ($auteurPgId === $cible->id) {
            return 'Pour ton propre compte, passe par Mon compte.';
        }
        if ($cible->appartenances()->exists() && ! Pg::find($auteurPgId)?->estAdminIresam()) {
            return 'Ce PG a un rôle : seul un admin iresam change l’accès à son compte.';
        }

        return null;
    }

    /**
     * Droit à l'alcool, réglé par un admin iresam (avec motif). Un admin ne
     * se remet pas lui-même « avec alcool » : un autre admin le fait.
     */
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

    /** Le PG bloque lui-même un de ses comptes (perte, pour se limiter). */
    public function seBloquer(Pg $pg, Entite $entite): void
    {
        $this->changerZk($pg, $entite, true, 'Bloqué par le PG lui-même', $pg->id);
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
                if ($pg->etat !== $etat && $this->refusDeChangerLEtat($pg, $auteurPgId) === null) {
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
     * Comptes temporaires dont la date de fin est passée : désactivés automatiquement.
     * Lancé chaque nuit (routes/console.php). La date de fin est le dernier jour d'utilisation :
     * « expire le 15 » ferme le compte le 16 au petit matin, après la soirée du 15.
     *
     * @return list<int> les PG désactivés
     */
    public function desactiverComptesExpires(): array
    {
        $ids = [];

        Pg::query()
            ->whereNotNull('expire_le')
            ->whereDate('expire_le', '<', today())
            ->where('etat', EtatCompte::Actif->value)
            // Par numéro : chaque PG désactivé sort de la recherche, un simple each en sauterait au-delà de 1 000.
            ->eachById(function (Pg $pg) use (&$ids) {
                $this->changerEtat($pg, EtatCompte::Desactive, 'Compte temporaire expiré', null);
                $ids[] = $pg->id;
            });

        return $ids;
    }
}
