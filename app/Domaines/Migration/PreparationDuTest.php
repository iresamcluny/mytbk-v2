<?php

namespace App\Domaines\Migration;

use App\Domaines\Annuaire\EtatCompte;
use App\Domaines\Annuaire\Pg;
use App\Domaines\Argent\Canal;
use App\Domaines\Argent\Entite;
use App\Domaines\Argent\Journal;
use App\Domaines\Argent\NouvelleEcriture;
use App\Domaines\Argent\TypeMouvement;
use App\Domaines\Droits\GestionRoles;
use App\Domaines\Droits\Permission as P;
use App\Domaines\Droits\Role;
use App\Domaines\Pians\Pians;
use Illuminate\Support\Facades\Artisan;
use RuntimeException;

/**
 * Prépare le SITE DE TEST après la reprise des vraies données : l'ancienne base
 * ne donne ni mot de passe, ni rôle de bar, ni caisse. On crée donc quelques
 * comptes de démo (adresses @example.test, mot de passe commun) pour que les
 * testeurs essaient tout le site. Jamais en prod. On peut le relancer : il ne
 * crée que ce qui manque. Guide : docs/guides/charger-les-vraies-donnees-sur-le-test.md.
 */
class PreparationDuTest
{
    /** Mot de passe commun des comptes de démo (le site de test est fermé au public). */
    public const MOT_DE_PASSE = 'password';

    public function __construct(private Journal $journal, private GestionRoles $roles) {}

    /**
     * @return list<array{0: string, 1: string}> (adresse, ce que le compte permet)
     */
    public function preparer(): array
    {
        if (app()->isProduction()) {
            throw new RuntimeException('Les comptes de démo ne se créent jamais en prod.');
        }

        $comptes = [];

        Artisan::call('mytbk:creer-admin-iresam', ['email' => 'admin@example.test']);
        $admin = $this->compte('admin@example.test', 'Admin', [Entite::Asso, Entite::Mp]);
        $comptes[] = ['admin@example.test', 'admin iresam (tous les outils)'];

        $simple = $this->compte('pg@example.test', 'Démo', [Entite::Asso]);
        if (! $this->journal->solde(Entite::Asso, $simple->id)) {
            $this->journal->enregistrer(new NouvelleEcriture(Entite::Asso, $simple->id, TypeMouvement::RechargeCb, 2000, Canal::Prestataire));
        }
        $comptes[] = ['pg@example.test', 'PG simple, 20 € sur le compte Asso'];

        $permsBar = [P::Buquer, P::AnnulerHorsDelai, P::GererProduits, P::GererStock, P::VoirStats, P::GererServeurs, P::Cuisine];
        foreach (Pians::where('libre_service', false)->orderBy('nom')->get() as $bar) {
            if (Role::where('pians_id', $bar->id)->exists()) {
                continue;
            }
            if (! $bar->a_une_caisse) {
                $bar->update(['a_une_caisse' => true]);
            }
            if (! $bar->caisses()->exists()) {
                $bar->caisses()->create(['nom' => "Caisse {$bar->nom} 1"]);
            }
            $adresse = $bar->slug.'@example.test';
            $chef = $this->compte($adresse, "Chef {$bar->nom}", [$bar->entite]);
            $this->roles->creerRole($admin, $bar->nom, $permsBar, $chef, $bar);
            $comptes[] = [$adresse, "chef² du bar « {$bar->nom} » (caisse, consos, stock)"];
        }

        foreach ([
            ['harpags@example.test', "Harpag's", [P::ValiderListesHarpags, P::BuquerPourUnService, P::VoirNegatss, P::VerifierJustificatifs, P::ExporterCompta, P::DeclarerDepenseCb, P::GererCarteBleue], "côté harpag's (listes, exports compta, carte bleue)"],
            ['tresorier@example.test', 'Trésorier Asso', [P::Tresorerie, P::RechargerALAncienne], 'trésorier Asso (envois, rechargement à l’ancienne)'],
        ] as [$adresse, $nom, $perms, $explication]) {
            if (Role::where('nom', $nom)->exists()) {
                continue;
            }
            $chef = $this->compte($adresse, $nom, [Entite::Asso]);
            $this->roles->creerRole($admin, $nom, $perms, $chef, entite: Entite::Asso);
            $comptes[] = [$adresse, $explication];
        }

        return $comptes;
    }

    /** Un compte de démo (créé s'il manque), avec le mot de passe commun. */
    private function compte(string $email, string $buque, array $entites): Pg
    {
        $pg = Pg::firstOrCreate(['email' => $email], [
            'prenom' => 'Démo', 'nom' => $buque, 'buque' => $buque, 'fams' => '0', 'etat' => EtatCompte::Actif, 'avec_alcool' => true,
        ]);
        $pg->update(['password' => self::MOT_DE_PASSE]);
        foreach ($entites as $entite) {
            $this->journal->ouvrirCompte($entite, $pg->id);
        }

        return $pg;
    }
}
