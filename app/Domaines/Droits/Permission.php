<?php

namespace App\Domaines\Droits;

/**
 * Toutes les permissions du site. C'est le code qui les vérifie
 * ($pg->aLaPermission(Permission::Buquer, $bar)) ; l'admin ne fait que les
 * attribuer aux niveaux des rôles.
 *
 * Ajouter une permission : un cas ici, son libellé, et dire si un chef²
 * peut la déléguer. Voir docs/guides/ajouter-une-permission.md.
 */
enum Permission: string
{
    // --- Réservées aux admins iresam : jamais déléguées par un chef² ---
    case AdminIresam = 'admin_iresam';
    case GererComptes = 'gerer_comptes';
    case GererRoles = 'gerer_roles';
    case GererBars = 'gerer_bars';
    case ReglagesAvances = 'reglages_avances';
    case Tresorerie = 'tresorerie';
    case BuquageLibre = 'buquage_libre';
    case PurgeCompte2 = 'purge_compte_2';
    case TousLesBars = 'tous_les_bars';

    // --- Délégables par un chef² (s'il les a lui-même) ---
    case Buquer = 'buquer';
    case AnnulerHorsDelai = 'annuler_hors_delai';
    case ApproLiquideMp = 'appro_liquide_mp';
    case RechargerALAncienne = 'recharger_a_l_ancienne';
    case GererProduits = 'gerer_produits';
    case GererStock = 'gerer_stock';
    case VoirStats = 'voir_stats';
    case GererServeurs = 'gerer_serveurs';
    case Cuisine = 'cuisine';
    case PrendreCommande = 'prendre_commande';
    case ValiderListesHarpags = 'valider_listes_harpags';
    case BuquerPourUnService = 'buquer_pour_un_service';
    case VoirNegatss = 'voir_negatss';
    case VerifierJustificatifs = 'verifier_justificatifs';
    case ExporterCompta = 'exporter_compta';
    case SuivreLesBars = 'suivre_les_bars';
    case DeclarerDepenseCb = 'declarer_depense_cb';
    case GererCarteBleue = 'gerer_carte_bleue';
    case ContesterPourLeService = 'contester_pour_le_service';
    case SoumettreListeBuquage = 'soumettre_liste_buquage';
    case ImposerSansAlcool = 'imposer_sans_alcool';
    case VoirTuysse = 'voir_tuysse';
    case VoirQveur = 'voir_qveur';
    case GererAmphis = 'gerer_amphis';
    case CreerSondage = 'creer_sondage';
    case PublierSondage = 'publier_sondage';
    case PublierAnnonce = 'publier_annonce';
    case AcheterALaBoutique = 'acheter_boutique';
    case GererBoutique = 'gerer_boutique';
    case ModererZagrisoscope = 'moderer_zagrisoscope';
    case RecevoirPropositions = 'recevoir_propositions';

    public function libelle(): string
    {
        return match ($this) {
            self::AdminIresam => 'Admin iresam (tous les droits)',
            self::GererComptes => 'Gérer les comptes PG',
            self::GererRoles => 'Gérer les rôles des autres',
            self::GererBars => 'Gérer les bars et caisses',
            self::ReglagesAvances => 'Réglages avancés',
            self::Tresorerie => 'Trésorerie (annulations, contestations, envois entre PG)',
            self::BuquageLibre => 'Buquage libre : débiter ou créditer un montant libre sur le compte de l’entité, avec un motif (trésorier)',
            self::PurgeCompte2 => 'Purge du compte 2',
            self::TousLesBars => 'Choisir n’importe quel bar en mode service (rôle sans bar : ses permissions valent dans le bar choisi)',
            self::Buquer => 'Buquer',
            self::AnnulerHorsDelai => 'Annuler hors délai',
            self::ApproLiquideMp => 'Appro liquide MP',
            self::RechargerALAncienne => 'Recharger un compte à l’ancienne (liquide, chèque, virement, CB harpag’s)',
            self::GererProduits => 'Modifier la liste des consos et les groupes',
            self::GererStock => 'Gérer le stock',
            self::VoirStats => 'Voir les stats',
            self::GererServeurs => 'Gérer les serveurs',
            self::Cuisine => 'Écran cuisine',
            self::PrendreCommande => 'Prendre les commandes du service (tickets, comptoir)',
            self::ValiderListesHarpags => 'Valider les listes harpag\'s',
            self::BuquerPourUnService => 'Buquer au nom d\'un service',
            self::SoumettreListeBuquage => 'Soumettre une liste de buquage aux harpag\'s',
            self::ExporterCompta => 'Exporter les mouvements et les bilans harpag\'s de l\'entité',
            self::SuivreLesBars => 'Voir et exporter les stocks, les encours et les ventes de tous les bars de l\'entité',
            self::DeclarerDepenseCb => 'Déclarer une dépense à la carte bleue de l\'asso (avec sa pièce) et voir celles de l\'entité',
            self::GererCarteBleue => 'Gérer la carte bleue de l\'asso : prêt, relevé bancaire, rapprochement, budgets, vérification des pièces, exports',
            self::ContesterPourLeService => 'Voir et contester les buquages que les harpag\'s font pour son service',
            self::VerifierJustificatifs => 'Vérifier les justificatifs des entrées de stock',
            self::VoirNegatss => 'Voir et exporter les negat\'ss de l\'entité',
            self::ImposerSansAlcool => 'Mettre un PG en « sans alcool » (il ne peut pas l\'enlever)',
            self::VoirTuysse => 'Voir la page Tuysse (lien, règles, récolte)',
            self::VoirQveur => 'Voir la page Ressources (Qveur, Films, Cloud, biaude en 3D, polices Trad\'s)',
            self::GererAmphis => 'Gérer les amphis du rôle : plages, réservations, PDF, projection',
            self::CreerSondage => 'Créer des sondages et les proposer à la publication',
            self::PublierSondage => 'Publier ou refuser les sondages proposés, les clôturer, les annuler, dispenser de voter',
            self::PublierAnnonce => 'Publier des annonces (sur l’accueil, ou importantes à la connexion), avec des images',
            self::AcheterALaBoutique => 'Acheter à l’e-boutique du C-vis (voir le catalogue, commander, suivre ses commandes)',
            self::GererBoutique => 'Gérer l’e-boutique du pian’s du rôle : catalogue, stock, commandes, date et lieu de livraison',
            self::ModererZagrisoscope => 'Retirer du Zagrisoscope une biaude qui n’y a pas sa place',
            self::RecevoirPropositions => 'Recevoir les propositions d’amélioration adressées à ce rôle, y répondre',
        };
    }

    /** Titre de la section où l'écran des rôles range cette permission (une même liste, des sections lisibles). */
    public function section(): string
    {
        return match ($this) {
            self::AdminIresam, self::GererComptes, self::GererRoles, self::GererBars, self::ReglagesAvances => 'Administration',
            self::Tresorerie, self::BuquageLibre, self::PurgeCompte2, self::ApproLiquideMp, self::RechargerALAncienne, self::AnnulerHorsDelai => 'Argent',
            self::TousLesBars, self::Buquer, self::GererServeurs, self::Cuisine, self::PrendreCommande, self::GererBoutique => 'Caisse et service',
            self::GererProduits, self::GererStock, self::VoirStats => 'Consos et stock',
            self::ValiderListesHarpags, self::BuquerPourUnService, self::SoumettreListeBuquage, self::VoirNegatss,
            self::VerifierJustificatifs, self::ExporterCompta, self::SuivreLesBars, self::DeclarerDepenseCb, self::GererCarteBleue,
            self::ContesterPourLeService => 'Harpag’s et compta',
            self::ImposerSansAlcool => 'Prévention',
            self::VoirTuysse, self::VoirQveur, self::GererAmphis, self::CreerSondage, self::PublierSondage, self::PublierAnnonce, self::AcheterALaBoutique, self::ModererZagrisoscope, self::RecevoirPropositions => 'Vie de l’école',
        };
    }

    /** Les sections, dans l'ordre où l'écran les montre. */
    public static function sections(): array
    {
        return ['Caisse et service', 'Consos et stock', 'Argent', 'Harpag’s et compta', 'Vie de l’école', 'Prévention', 'Administration'];
    }

    /**
     * Des permissions rangées par section (dans l'ordre de sections(), sans les sections vides).
     *
     * @param  iterable<Permission>  $permissions
     * @return array<string, list<Permission>>
     */
    public static function parSections(iterable $permissions): array
    {
        $rangees = array_fill_keys(self::sections(), []);
        foreach ($permissions as $permission) {
            $rangees[$permission->section()][] = $permission;
        }

        return array_filter($rangees);
    }

    /**
     * Cette permission a-t-elle un outil en mode service ? Un rôle n'a un
     * mode service que si l'une des siennes en a un. Les autres servent en
     * mode PG (menu, Administration, Prévention) ou n'ont pas d'écran.
     * Nouvelle permission sans outil de service : l'ajouter à cette liste.
     */
    public function ouvreLeModeService(): bool
    {
        return ! in_array($this, [
            self::GererComptes,
            self::GererRoles,
            self::GererBars,
            self::ReglagesAvances,
            self::PurgeCompte2,
            self::GererServeurs,
            self::ImposerSansAlcool,
            self::VoirTuysse,
            self::VoirQveur,
            self::CreerSondage,
            self::PublierSondage,
            self::PublierAnnonce,
            self::AcheterALaBoutique,
            self::ModererZagrisoscope,
            self::RecevoirPropositions,
        ], true);
    }

    /**
     * Un chef² peut-il donner cette permission ? (§ 2.1 bis, garde-fous
     * validés le 02/12/2026 : trésorerie, purge, réglages avancés et gestion
     * des rôles des autres restent aux admins iresam.)
     */
    public function delegable(): bool
    {
        return ! in_array($this, [
            self::AdminIresam,
            self::GererComptes,
            self::GererRoles,
            self::GererBars,
            self::ReglagesAvances,
            self::Tresorerie,
            self::BuquageLibre,
            self::PurgeCompte2,
            self::TousLesBars,
        ], true);
    }

    /** @param  list<string>  $codes */
    public static function depuisCodes(array $codes): array
    {
        return array_values(array_filter(array_map(fn (string $c) => self::tryFrom($c), $codes)));
    }
}
