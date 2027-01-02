<?php

namespace App\Domaines\Historique;

use App\Domaines\Amphis\Horloge;
use App\Domaines\Annuaire\Pg;
use App\Domaines\Argent\Entite;
use App\Domaines\Argent\Montant;
use App\Domaines\Argent\MoyenDeRechargement;
use App\Domaines\Droits\Permission;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Met l'historique en phrases, pour l'afficher à quelqu'un (fiche d'un PG,
 * écran d'un rôle) : « Membre ajouté » plutôt que « role.membre_ajoute », et
 * « PG : Zizou 71 Cl223 » plutôt que {"pg_id":10}.
 *
 * L'historique lui-même ne change pas : on garde les codes en base, seule la
 * lecture est traduite. Une action sans phrase s'affiche avec son code.
 */
class LectureHistorique
{
    /** Code de l'action → phrase. À compléter quand une action s'affiche sur un écran. */
    public const PHRASES = [
        'wifi.compte_associe' => 'Compte Wi-Fi associé',
        'wifi.compte_dissocie' => 'Compte Wi-Fi dissocié',
        'proposition.traitee' => 'Proposition d’amélioration traitée',
        'boutique.article_ajoute' => 'Article ajouté à l’e-boutique',
        'boutique.article_modifie' => 'Article de l’e-boutique modifié',
        'boutique.stock' => 'Stock d’un article de l’e-boutique changé',
        'boutique.image' => 'Image d’un article de l’e-boutique changée',
        'boutique.commande' => 'Commande passée à l’e-boutique',
        'boutique.planifiee' => 'Livraison d’une commande de l’e-boutique prévue',
        'boutique.livree' => 'Commande de l’e-boutique livrée',
        'boutique.annulee' => 'Commande de l’e-boutique annulée',
        'biaude.retiree_du_zagrisoscope' => 'Biaude retirée du Zagrisoscope',
        'pians.boutique' => 'E-boutique d’un pian’s activée ou retirée',
        'pians.supprime' => 'Bar ou service supprimé',
        'pians.restaure' => 'Bar ou service restauré',
        'caisse.supprimee' => 'Poste de caisse supprimé',
        'pians.repro' => 'Repro d’un pian’s activé ou retiré',
        'hors_ligne.buquee' => 'Vente hors ligne buquée après vérification',
        'hors_ligne.classee' => 'Vente hors ligne classée sans buquage',
        'hors_ligne.import' => 'Feuille de secours importée',
        'role.cree' => 'Rôle créé',
        'role.membre_ajoute' => 'Membre ajouté',
        'role.membres_ajoutes' => 'Membres ajoutés',
        'role.membre_niveau' => 'Niveau d’un membre changé',
        'role.membre_retire' => 'Membre retiré',
        'role.niveau_cree' => 'Niveau créé',
        'role.niveau_modifie' => 'Niveau modifié',
        'role.niveau_supprime' => 'Niveau supprimé',
        'role.niveau_expire' => 'Niveau expiré, membres retirés',
        'role.passation' => 'Passation de main',
        'role.permissions_autorisees' => 'Permissions du rôle changées',
        'role.portee' => 'Bar ou entité du rôle changés',
        'role.chef_recoit_permissions' => 'Nouvelles permissions données au chef²',
        'role.affiche_annuaire' => 'Rôle affiché dans l’annuaire',
        'role.masque_annuaire' => 'Rôle caché de l’annuaire',
        'role.migre_annuaire' => 'Repris de l’ancien annuaire',
        'role.admin_iresam_cree_en_console' => 'Admin créé depuis le serveur',
        'role.relie_au_pians' => 'Rôle relié à son bar ou service',
        'harpags.buquage_annule' => 'Buquage pour un service annulé',
        'harpags.export_bilan' => 'Bilan de compta exporté',
        'harpags.export_mouvements' => 'Mouvements de compta exportés',
        'harpags.export_suivi' => 'Suivi des bars exporté',
        'harpags.negatss_exportes' => 'Negat’ss exportés',
        'justificatifs.export_archive' => 'Archive des justificatifs exportée',
        'justificatifs.export_csv' => 'Liste des justificatifs exportée',
        'carte_bleue.export_archive' => 'Archive de la carte bleue exportée',
        'carte_bleue.export_depenses' => 'Dépenses de la carte bleue exportées',
        'carte_bleue.export_releve' => 'Relevé de la carte bleue exporté',
        'compte.cree' => 'Compte créé',
        'compte.demo_retire' => 'Compte de démo retiré',
        'test.copie_de_prod_nettoyee' => 'Copie de la prod nettoyée sur le site de test',
        'compte.migre' => 'Compte repris de l’ancien Buqueur',
        'argent.annulation_tresorier' => 'Ligne du compte annulée par le trésorier',
        'argent.soldes_exportes' => 'Soldes des comptes exportés',
        'argent.buquage_libre' => 'Buquage libre d’un trésorier',
        'argent.buquage_libre_annule' => 'Buquage libre annulé',
        'argent.envoi' => 'Argent reçu d’un autre PG',
        'argent.envoi_annule' => 'Envoi entre PG annulé',
        'argent.envoi_bloque' => 'Envois bloqués après trop d’essais de mot de passe',
        'argent.envoi_signale' => 'Envoi entre PG signalé au trésorier',
        'argent.envoi_signalement_classe' => 'Signalement d’un envoi classé',
        'compte.email_change' => 'Adresse mail changée par un admin',
        'compte.acces_renvoye' => 'Mail d’accès renvoyé',
        'compte.etat' => 'État du compte changé',
        'compte.zk' => 'Compte bloqué (ZK)',
        'compte.dzk' => 'Compte débloqué',
        'compte.bloque' => 'Compte bloqué',
        'compte.complete' => 'Compte complété',
        'compte.complete_annuaire' => 'Fiche d’annuaire complétée',
        'compte.identite_corrigee' => 'Identité corrigée',
        'compte.tabagns_change' => 'Tabagn’s changé',
        'compte.entite_ouverte' => 'Compte ouvert',
        'compte.groupe_ajoute' => 'Ajouté à un groupe',
        'compte.groupe_retire' => 'Retiré d’un groupe',
        'compte.mode_absence' => 'Mode absence',
        'compte.droit_alcool' => 'Droit à l’alcool changé',
        'compte.alcool_zocke' => 'Alcool zocké par un serveur',
        'compte.sans_alcool_impose' => '« Sans alcool » imposé',
        'compte.sans_alcool_volontaire' => '« Sans alcool » choisi',
        'compte.sans_alcool_leve' => '« Sans alcool » levé',
        'compte.sans_alcool_termine' => '« Sans alcool » terminé',
        'compte.profil_alcool_modifie' => 'Profil d’alcoolémie modifié',
        'compte.profil_alcool_efface' => 'Profil d’alcoolémie effacé',
        'annuaire.email_demande' => 'Changement d’adresse mail demandé',
        'annuaire.email_modifie' => 'Adresse mail changée',
        'annuaire.email_annule' => 'Changement d’adresse mail annulé',
        'buquage.annule' => 'Buquage annulé',
        'micromarche.achat_annule' => 'Achat au micromarché annulé',
        'negatif.prevenu' => 'Prévenu de son négatif par mail',
        'rechargement.ancienne' => 'Compte rechargé (liquide, chèque, virement…)',
        'rechargement.annule' => 'Rechargement annulé',
        'rechargement.en_ligne_commence' => 'Rechargement en ligne commencé',
        'rechargement.en_ligne_paye' => 'Rechargement en ligne payé',
        'rechargement.en_ligne_abandonne' => 'Rechargement en ligne abandonné',
        'rechargement.en_ligne_anomalie' => 'Rechargement en ligne à vérifier',
        'rechargement.passage_non_buque' => 'Conso payée par QR code, mais pas buquée',
        'charte.acceptee' => 'Charte acceptée',
        'pin.genere' => 'Nouveau PIN serveur',
        'rgpd.donnees_exportees' => 'Données exportées',
        'rgpd.effacement_demande' => 'Effacement demandé',
        'rgpd.effacement_retire' => 'Demande d’effacement retirée',
        'rgpd.effacement_refuse' => 'Effacement refusé',
        'rgpd.compte_anonymise' => 'Compte anonymisé',
    ];

    /** Nom d'un détail → libellé. Un détail absent d'ici s'affiche avec son nom, sans les tirets bas. */
    private const DETAILS = [
        'pg_id' => 'PG',
        'pg_ids' => 'PG',
        'successeur' => 'Successeur',
        'premier_chef' => 'Premier chef²',
        'personne_confiance_id' => 'Personne de confiance',
        'niveau' => 'Niveau',
        'nom' => 'Nom',
        'avant' => 'Avant',
        'apres' => 'Après',
        'permissions' => 'Permissions',
        'permissions_autorisees' => 'Permissions autorisées',
        'motif' => 'Motif',
        'groupe' => 'Groupe',
        'entite' => 'Compte',
        'entites' => 'Comptes',
        'champs' => 'Champs',
        'bar' => 'Bar',
        'jusqu_au' => 'Jusqu’au',
        'actif' => 'Activé',
        'avec_alcool' => 'Alcool permis',
        'reponse' => 'Réponse',
        'expiration_levee' => 'Compte temporaire devenu permanent',
        'centimes' => 'Montant',
        'montant_centimes' => 'Montant',
        'mouvement' => 'Ligne n°',
        'mouvement_id' => 'Ligne n°',
        'serveur_pg_id' => 'Serveur',
        'destinataire' => 'Destinataire',
        'reference' => 'Référence',
        'commande_helloasso' => 'Commande HelloAsso',
        'a_verifier' => 'À vérifier',
        'debut' => 'Du',
        'fin' => 'Au',
        'avait_une_adresse' => 'Avait déjà une adresse',
    ];

    /** Les détails qui désignent un ou plusieurs PG par leur numéro. */
    private const PG = ['pg_id', 'pg_ids', 'successeur', 'premier_chef', 'personne_confiance_id', 'serveur_pg_id', 'destinataire'];

    /** Un détail purement technique, inutile à la lecture. */
    private const CACHES = ['niveau_id', 'ancien_id', 'pians_id', 'apres_secondes', 'envoi', 'rechargement'];

    /** Au-delà, une liste se termine par « et N autres ». */
    private const LISTE_MAX = 6;

    public static function phrase(Historique $ligne): string
    {
        return self::PHRASES[$ligne->action] ?? $ligne->action;
    }

    /**
     * Les détails d'une ligne, en « Libellé : valeur ».
     *
     * @param  array<int, string>  $noms  noms des PG déjà chargés (voir nomsDesPg)
     * @return list<string>
     */
    public static function details(Historique $ligne, array $noms = []): array
    {
        $lus = [];

        foreach ($ligne->details ?? [] as $cle => $valeur) {
            if (in_array($cle, self::CACHES, true)) {
                continue;
            }

            $texte = self::valeur((string) $cle, $valeur, $noms);
            if ($texte !== '') {
                $lus[] = self::libelle((string) $cle).' : '.$texte;
            }
        }

        return $lus;
    }

    /**
     * Les noms des PG cités dans ces lignes, en une seule requête.
     *
     * @param  iterable<Historique>  $lignes
     * @return array<int, string>
     */
    public static function nomsDesPg(iterable $lignes): array
    {
        $ids = [];
        foreach ($lignes as $ligne) {
            foreach (self::PG as $cle) {
                foreach ((array) ($ligne->details[$cle] ?? []) as $id) {
                    if (is_int($id)) {
                        $ids[$id] = true;
                    }
                }
            }
        }

        if ($ids === []) {
            return [];
        }

        return Pg::query()->whereKey(array_keys($ids))->get()
            ->mapWithKeys(fn (Pg $pg) => [$pg->id => $pg->nomAffiche()])
            ->all();
    }

    private static function libelle(string $cle): string
    {
        return self::DETAILS[$cle] ?? Str::ucfirst(str_replace('_', ' ', $cle));
    }

    private static function valeur(string $cle, mixed $valeur, array $noms): string
    {
        if (in_array($cle, self::PG, true)) {
            return self::liste(array_map(fn ($id) => $noms[$id] ?? 'compte n° '.$id, (array) $valeur));
        }

        if (is_bool($valeur)) {
            return $valeur ? 'oui' : 'non';
        }

        if ($valeur === null || $valeur === '' || $valeur === []) {
            return '';
        }

        if (is_int($valeur) && str_ends_with($cle, 'centimes')) {
            return Montant::formater($valeur);
        }

        if (is_int($valeur) && $cle === 'entite') {
            return Entite::tryFrom($valeur)?->libelle() ?? (string) $valeur;
        }

        if ($cle === 'moyen') {
            return MoyenDeRechargement::tryFrom((string) $valeur)?->libelle() ?? (string) $valeur;
        }

        if (is_array($valeur)) {
            // Une liste simple (permissions, champs) ou un petit tableau « nom → valeur » (avant / après d'un niveau).
            if (array_is_list($valeur)) {
                return self::liste(array_map(fn ($v) => is_scalar($v) ? self::mot((string) $v) : json_encode($v, JSON_UNESCAPED_UNICODE), $valeur));
            }

            $morceaux = [];
            foreach ($valeur as $sousCle => $sousValeur) {
                $texte = self::valeur((string) $sousCle, $sousValeur, $noms);
                if ($texte !== '') {
                    $morceaux[] = Str::lcfirst(self::libelle((string) $sousCle)).' '.$texte;
                }
            }

            return implode(' ; ', $morceaux);
        }

        if ($cle === 'jusqu_au') {
            return Horloge::afficher(Carbon::parse((string) $valeur), 'd/m/Y H:i');
        }

        return self::mot((string) $valeur);
    }

    /** Le code d'une permission devient son nom court ; tout autre mot reste tel quel. */
    private static function mot(string $mot): string
    {
        $permission = Permission::tryFrom($mot);

        return $permission ? trim(Str::before(Str::before($permission->libelle(), ' ('), ' :')) : $mot;
    }

    /** @param  list<string>  $elements */
    private static function liste(array $elements): string
    {
        $reste = count($elements) - self::LISTE_MAX;

        if ($reste > 1) {
            return implode(', ', array_slice($elements, 0, self::LISTE_MAX)).' et '.$reste.' autres';
        }

        return implode(', ', $elements);
    }
}
