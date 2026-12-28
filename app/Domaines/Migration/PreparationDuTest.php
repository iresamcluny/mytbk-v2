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
use App\Domaines\Droits\MembreRole;
use App\Domaines\Droits\Permission as P;
use App\Domaines\Droits\Role;
use App\Domaines\Historique\Historique;
use App\Domaines\Pians\Pians;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Str;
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

    /** Rôles d'entité : adresse de démo, nom, entité, droits, et les personnes à y mettre. */
    private const ENTITES = [
        ['harpags@example.test', 'Harpag\'s Asso', Entite::Asso, 'harpags', [P::ValiderListesHarpags, P::BuquerPourUnService, P::VoirNegatss, P::VerifierJustificatifs, P::ExporterCompta, P::SuivreLesBars, P::DeclarerDepenseCb, P::GererCarteBleue, P::RechargerALAncienne]],
        ['tresorier@example.test', 'Trésorier Asso', Entite::Asso, 'harpags', [P::Tresorerie, P::BuquageLibre, P::RechargerALAncienne]],
        ['harpags.mp@example.test', 'Harpag\'s MP', Entite::Mp, 'harpags_mp', [P::ValiderListesHarpags, P::BuquerPourUnService, P::VoirNegatss, P::VerifierJustificatifs, P::ExporterCompta, P::SuivreLesBars, P::DeclarerDepenseCb, P::GererCarteBleue, P::RechargerALAncienne, P::ApproLiquideMp]],
        ['tresorier.mp@example.test', 'Trésorier MP', Entite::Mp, 'harpags_mp', [P::Tresorerie, P::BuquageLibre, P::PurgeCompte2]],
    ];

    /** @var list<string> ce qui n'a pas pu être fait (personne introuvable…) */
    private array $avertissements = [];

    public function __construct(private Journal $journal, private GestionRoles $roles, private RolesDeDepart $rolesDeDepart) {}

    /**
     * @param  list<string>  $harpags  « buque fam's » des harpag'ss et trésoriers Asso
     * @param  list<string>  $harpagsMp  les mêmes côté MP
     * @return list<array{0: string, 1: string}> (adresse, ce que le compte permet)
     */
    public function preparer(array $harpags = [], array $harpagsMp = []): array
    {
        $this->interdireEnProd();
        $this->avertissements = [];

        $comptes = [];

        Artisan::call('mytbk:creer-admin-iresam', ['email' => 'admin@example.test']);
        $admin = $this->compte('admin@example.test', 'Admin', [Entite::Asso, Entite::Mp]);
        $comptes[] = ['admin@example.test', 'admin iresam (tous les outils)'];

        $simple = $this->compte('pg@example.test', 'Démo', [Entite::Asso]);
        if (! $this->journal->solde(Entite::Asso, $simple->id)) {
            $this->journal->enregistrer(new NouvelleEcriture(Entite::Asso, $simple->id, TypeMouvement::RechargeCb, 2000, Canal::Prestataire));
        }
        $comptes[] = ['pg@example.test', 'PG simple, 20 € sur le compte Asso'];

        // Le Foy's passe avant le Foy's Burger, qui copie ses membres.
        $bars = Pians::whereNotIn('slug', RolesDeDepart::SANS_ROLE)->where('libre_service', false)->where('actif', true)->orderBy('nom')->get()
            ->sortBy(fn (Pians $p) => $p->slug === 'foysburger' ? 1 : 0);
        foreach ($bars as $bar) {
            if (! $bar->a_une_caisse) {
                $bar->update(['a_une_caisse' => true]);
            }
            if (! $bar->caisses()->exists()) {
                $bar->caisses()->create(['nom' => "Caisse {$bar->nom} 1"]);
            }
            $adresse = $bar->slug.'@example.test';
            $chef = $this->compte($adresse, "Chef {$bar->nom}", [$bar->entite]);
            $this->rolesDeDepart->bar($admin, $bar, $chef);
            $comptes[] = [$adresse, "chef² du bar « {$bar->nom} » (caisse, consos, stock)"];
        }

        Pians::where('slug', 'micromarche')->update(['libre_service' => true]);
        $this->rolesDeDepart->boquettes($admin);
        $this->ajouterLeChefIresam();

        $personnes = ['harpags' => $this->trouver($harpags), 'harpags_mp' => $this->trouver($harpagsMp)];
        foreach (self::ENTITES as [$adresse, $nom, $entite, $liste, $permissions]) {
            $demo = $this->compte($adresse, $nom, [$entite]);
            $role = Role::where('nom', $nom)->first()
                ?? $this->roles->creerRole($admin, $nom, $permissions, $demo, entite: $entite);
            $this->rolesDeDepart->ajouterChef($admin, $role, $demo);
            foreach ($personnes[$liste] as $pg) {
                $this->rolesDeDepart->ajouterChef($admin, $role, $pg);
            }
            $comptes[] = [$adresse, "{$nom}"];
        }

        return $comptes;
    }

    /** @return list<string> */
    public function avertissements(): array
    {
        return $this->avertissements;
    }

    /**
     * Fin de l'essai : les comptes de démo quittent leurs rôles et sont
     * archivés. L'admin de démo reste, sinon plus personne ne pourrait
     * administrer le site. Leurs mouvements d'argent restent dans le journal.
     */
    public function retirer(): int
    {
        $this->interdireEnProd();

        $demos = Pg::whereNull('ancien_id')->where('email', 'like', '%@example.test')
            ->where('email', '!=', 'admin@example.test')->get();
        foreach ($demos as $pg) {
            foreach (MembreRole::where('pg_id', $pg->id)->get() as $membre) {
                $membre->delete();
            }
            $pg->forceFill(['etat' => EtatCompte::Archive, 'password' => Str::random(40)])->save();
            Historique::noter('compte.demo_retire', $pg);
        }

        return $demos->count();
    }

    private function interdireEnProd(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('Les comptes de démo ne se créent jamais en prod.');
        }
    }

    /** Le ou la chef² de la boquette I-RESAM de l'annuaire devient admin du site. */
    private function ajouterLeChefIresam(): void
    {
        $boquette = Role::where('nom', 'I-Resam')->where('slug', '!=', 'iresam')->first();
        $iresam = Role::where('slug', 'iresam')->first();
        if (! $boquette || ! $iresam) {
            return;
        }

        $admin = Pg::where('email', 'admin@example.test')->firstOrFail();
        $chefs = $boquette->membres()->with(['niveau', 'pg'])->get()
            ->filter(fn (MembreRole $m) => str_contains(mb_strtolower($m->niveau->nom), 'chef'));
        foreach ($chefs as $membre) {
            $this->rolesDeDepart->ajouterChef($admin, $iresam, $membre->pg);
        }
    }

    /**
     * « Buque 136 » ou « Buque » seule, parmi les PG repris (sans tenir compte
     * des majuscules, espaces et apostrophes). Une réponse unique, sinon rien.
     *
     * @param  list<string>  $demandes
     * @return list<Pg>
     */
    private function trouver(array $demandes): array
    {
        $net = fn (string $texte) => preg_replace('/[\s\'’`\-]+/u', '', mb_strtolower($texte));
        $repris = $demandes === [] ? collect() : Pg::whereNotNull('ancien_id')->get();

        $trouves = [];
        foreach ($demandes as $demande) {
            preg_match('/^(.*?)(?:\s+([0-9][0-9\-]*))?$/u', trim($demande), $morceaux);
            $fams = $morceaux[2] ?? '';
            $candidats = $repris->filter(fn (Pg $pg) => $net((string) $pg->buque) === $net($morceaux[1])
                && ($fams === '' || $pg->fams === $fams))->values();

            if ($candidats->count() === 1) {
                $trouves[] = $candidats->first();
            } else {
                $liste = $candidats->map(fn (Pg $pg) => trim("{$pg->buque} {$pg->fams} {$pg->promo}"))->implode(', ');
                $this->avertissements[] = "« {$demande} » : ".($candidats->isEmpty() ? 'aucun PG trouvé.' : "plusieurs PG ($liste), précise la fam's.");
            }
        }

        return $trouves;
    }

    /** Un compte de démo (créé s'il manque), avec le mot de passe commun. */
    private function compte(string $email, string $buque, array $entites): Pg
    {
        $pg = Pg::firstOrCreate(['email' => $email], [
            'prenom' => 'Démo', 'nom' => $buque, 'buque' => $buque, 'fams' => '0', 'etat' => EtatCompte::Actif, 'avec_alcool' => true,
        ]);
        $pg->forceFill(['etat' => EtatCompte::Actif, 'zk_asso' => false, 'motif_zk_asso' => null, 'zk_mp' => false, 'motif_zk_mp' => null])->fill(['password' => self::MOT_DE_PASSE])->save();
        foreach ($entites as $entite) {
            $this->journal->ouvrirCompte($entite, $pg->id);
        }

        return $pg;
    }
}
