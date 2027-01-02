<?php

use App\Domaines\Argent\Montant;
use App\Domaines\Caisse\Produit;
use App\Domaines\Pians\Pians;
use App\Domaines\Reglages\Reglages;
use App\Http\Controllers\AnnonceImageController;
use App\Http\Controllers\ApparenceBiaudeController;
use App\Http\Controllers\ArchiveCarteBleueController;
use App\Http\Controllers\ArchiveJustificatifsController;
use App\Http\Controllers\BiaudeFichierController;
use App\Http\Controllers\BoutiqueImageController;
use App\Http\Controllers\CaisseHorsLigneController;
use App\Http\Controllers\ConfirmationEmailController;
use App\Http\Controllers\ConsoImageController;
use App\Http\Controllers\ExportDonneesController;
use App\Http\Controllers\ExportSondageController;
use App\Http\Controllers\JustificatifController;
use App\Http\Controllers\ModeController;
use App\Http\Controllers\ModeleBuquagesController;
use App\Http\Controllers\ModeleImportController;
use App\Http\Controllers\ModeleReleveController;
use App\Http\Controllers\ModeleSecoursController;
use App\Http\Controllers\MouvementsComptaController;
use App\Http\Controllers\NotificationHelloAssoController;
use App\Http\Controllers\PagesLegalesController;
use App\Http\Controllers\PartageBiaudeController;
use App\Http\Controllers\PdfAmphiController;
use App\Http\Controllers\QveurController;
use App\Http\Controllers\RetourHelloAssoController;
use App\Http\Controllers\TutoController;
use App\Http\Controllers\UsageClicController;
use App\Http\Controllers\ZipAmphiController;
use App\Livewire;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Livewire\Volt\Volt;

/*
|--------------------------------------------------------------------------
| Pages du site
|--------------------------------------------------------------------------
| Une page = une route = un composant Livewire dans app/Livewire/<Domaine>.
| Les droits sont vérifiés ici (middleware « can ») ET dans le composant.
*/

Route::redirect('/', '/accueil')->name('home');

// --- Pages publiques et charte (§ 2.7) --------------------------------------

Route::get('confidentialite', [PagesLegalesController::class, 'confidentialite'])->name('confidentialite');
Route::get('mentions-legales', [PagesLegalesController::class, 'mentionsLegales'])->name('mentions-legales');
Route::get('charte', [PagesLegalesController::class, 'charte'])->name('charte');
// Seule page à laquelle un PG connecté accède sans avoir accepté la charte.
Route::get('charte/accepter', Livewire\Rgpd\AccepterCharte::class)->middleware('auth')->name('charte.accepter');
// Annonces importantes à lire à la connexion (comme la charte) : seule page de plus où l'on passe sans les avoir lues.
Route::get('annonces/a-lire', Livewire\Annonces\ALire::class)->middleware(['auth', 'charte'])->name('annonces.a-lire');

// Écran public des numéros prêts du service burger (§ 5) : sans connexion, adresse secrète, que des numéros.
Route::get('commandes/ecran/{jeton}', Livewire\Commandes\EcranPublic::class)->middleware(['module:commandes', 'throttle:60,1'])->name('commandes.ecran');

// Rechargement en ligne (HelloAsso), sans connexion : la notification de HelloAsso (pas de jeton CSRF,
// voir bootstrap/app.php ; son contenu n'est jamais cru, le paiement est relu chez HelloAsso) et le retour du payeur
// (adresse avec notre référence, impossible à deviner ; la page ne montre ni nom ni solde).
Route::post('helloasso/notification', NotificationHelloAssoController::class)->middleware('throttle:120,1')->name('helloasso.notification');
Route::get('recharger/retour/{rechargement}', RetourHelloAssoController::class)->middleware('throttle:retour-de-paiement')->name('recharger.retour');
// Carte refusée, erreur, ou retour en arrière chez HelloAsso : même page, elle dit que le paiement n'a pas abouti.
Route::get('recharger/retour/{rechargement}/echec', RetourHelloAssoController::class)->middleware('throttle:retour-de-paiement')->name('recharger.echec');

// --- Côté PG (mode PG) ---------------------------------------------------

Route::middleware(['auth', 'charte', 'annonces.lues'])->group(function () {
    Route::get('accueil', Livewire\Mytbk\Accueil::class)->name('accueil');
    Route::get('mon-pin', Livewire\Mytbk\MonPin::class)->name('mon-pin');
    Route::get('mes-commandes', Livewire\Commandes\HistoriqueDesCommandes::class)->middleware('module:commandes')->name('commandes.mes');
    Route::get('annuaire', Livewire\Annuaire\Annuaire::class)->name('annuaire');
    // Aide : les tutos en PDF (un par parcours), aussi proposés par la bulle « i » des pages.
    Route::get('aide', Livewire\Aide\ListeDesTutos::class)->name('aide');
    Route::get('aide/installer', Livewire\Aide\InstallerAppli::class)->name('aide.installer');
    Route::get('aide/tutos/{tuto}.pdf', TutoController::class)->where('tuto', '[a-z0-9-]+')->name('aide.tuto');
    Route::get('recharger', Livewire\Rechargement\RechargerEnLigne::class)->middleware('throttle:60,1')->name('recharger');
    // Envoyer de l'argent à un autre PG (§ 3.9) : confirmé par le mot de passe, droit vérifié dans le domaine
    Route::get('envoyer', Livewire\Argent\EnvoyerAUnPg::class)->middleware(['module:envois', 'throttle:60,1'])->name('envoyer');
    Route::get('micromarche', Livewire\Micromarche\Acheter::class)->middleware('module:micromarche')->name('micromarche');
    // E-boutique du C-vis : l'achat demande la permission « acheter à l'e-boutique » (vérifiée dans l'écran et dans le domaine)
    Route::get('boutique', Livewire\Boutique\Acheter::class)->middleware('module:boutique')->name('boutique');
    // « Mon Wi-Fi » : son compte Wi-Fi IRESAM, ses appareils, les chiffres du réseau (module éteint par défaut)
    Route::get('wifi', Livewire\Wifi\MonWifi::class)->middleware(['module:wifi', 'throttle:60,1'])->name('wifi');
    Route::get('tuysse', Livewire\Liens\Tuysse::class)->middleware('can:voir-tuysse')->name('tuysse');
    Route::get('qveur', Livewire\Liens\Qveur::class)->middleware('can:voir-qveur')->name('qveur');
    Route::get('qveur/polices/{nom}', [QveurController::class, 'police'])->middleware('can:voir-qveur')->name('qveur.police');
    Route::get('qveur/signature', Livewire\Signature\Generateur::class)->middleware('can:voir-qveur')->name('qveur.signature');
    Route::get('qveur/biaude', Livewire\Biaude\Configurateur::class)->middleware('can:voir-qveur')->name('qveur.biaude');
    Route::get('qveur/biaude/fichiers/{nom}', BiaudeFichierController::class)->middleware('can:voir-qveur')->name('qveur.biaude.fichier');
    // Apparences enregistrées sur le compte (JSON) : le propriétaire seul y touche
    Route::middleware('can:voir-qveur')->prefix('qveur/biaude/apparences')->group(function () {
        Route::get('/', [ApparenceBiaudeController::class, 'index'])->name('qveur.biaude.apparences');
        Route::post('/', [ApparenceBiaudeController::class, 'store'])->name('qveur.biaude.apparences.enregistrer');
        Route::get('{apparence}', [ApparenceBiaudeController::class, 'show'])->whereNumber('apparence')->name('qveur.biaude.apparences.voir');
        Route::get('{apparence}/images/{piece}', [ApparenceBiaudeController::class, 'image'])->whereNumber('apparence')->name('qveur.biaude.apparences.image');
        Route::delete('{apparence}', [ApparenceBiaudeController::class, 'destroy'])->whereNumber('apparence')->name('qveur.biaude.apparences.supprimer');
    });
    // Montrer sa biaude, aux PG connectés : par un lien (copie figée, adresse secrète) ou au Zagrisoscope
    Route::middleware('can:voir-qveur')->prefix('qveur/biaude')->group(function () {
        Route::get('liens', [PartageBiaudeController::class, 'liens'])->name('qveur.biaude.liens');
        Route::post('liens', [PartageBiaudeController::class, 'creerUnLien'])->name('qveur.biaude.liens.creer');
        Route::delete('liens/{apparence}', [PartageBiaudeController::class, 'supprimerLeLien'])->whereNumber('apparence')->name('qveur.biaude.liens.supprimer');
        Route::get('vue/{jeton}', Livewire\Biaude\Visionneuse::class)->name('qveur.biaude.vue');
        Route::get('partages/{jeton}', [PartageBiaudeController::class, 'show'])->name('qveur.biaude.partages.voir');
        Route::get('partages/{jeton}/images/{piece}', [PartageBiaudeController::class, 'image'])->name('qveur.biaude.partages.image');
    });
    Route::middleware(['can:voir-qveur', 'module:zagrisoscope'])->prefix('qveur/zagrisoscope')->group(function () {
        Route::get('/', Livewire\Biaude\Zagrisoscope::class)->name('qveur.zagrisoscope');
        Route::get('comparer/{un}/{deux}', Livewire\Biaude\Comparaison::class)->name('qveur.zagrisoscope.comparer');
        Route::post('/', [PartageBiaudeController::class, 'partager'])->name('qveur.zagrisoscope.partager');
        Route::delete('/', [PartageBiaudeController::class, 'retirer'])->name('qveur.zagrisoscope.retirer');
        Route::get('{partage}/inspiration', [PartageBiaudeController::class, 'inspiration'])->whereNumber('partage')->name('qveur.zagrisoscope.inspiration');
    });
    Route::get('qveur/vcard', [QveurController::class, 'vcard'])->name('qveur.vcard'); // tout PG connecté, comme l'annuaire

    Route::redirect('settings', 'settings/compte');
    Route::get('settings/compte', Livewire\Mytbk\MonCompte::class)->name('settings.compte');
    Route::get('settings/email/confirmer/{jeton}', ConfirmationEmailController::class)->middleware('signed')->name('settings.email.confirmer');
    Route::get('settings/donnees', Livewire\Rgpd\MesDonnees::class)->name('settings.donnees');
    Route::get('settings/donnees/export', ExportDonneesController::class)->name('settings.donnees.export');
    Volt::route('settings/password', 'settings.password')->name('settings.password');
    Volt::route('settings/appearance', 'settings.appearance')->name('settings.appearance');
    Route::get('settings/accueil', Livewire\Accueil\MonAccueil::class)->name('settings.accueil');

    // Mode PG / mode service (§ 2.2)
    Route::post('mode/service', [ModeController::class, 'service'])->name('mode.service');
    Route::post('mode/bar', [ModeController::class, 'bar'])->name('mode.bar');
    Route::post('mode/role', [ModeController::class, 'role'])->name('mode.role');
    Route::post('mode/pg', [ModeController::class, 'pg'])->name('mode.pg');
    Route::get('service', Livewire\Service\Tableau::class)->name('service.tableau');
    Route::get('service/caisse', Livewire\Service\Caisse::class)->name('service.caisse');
    // Secours de la caisse (fiche papier, import, ventes hors ligne refusées) : droits vérifiés dans l'écran
    Route::get('service/secours', Livewire\Caisse\Secours::class)->name('service.secours');
    Route::get('service/secours/fiche', function (Request $requete) {
        $bar = Pians::find($requete->integer('bar'));

        return view('ecrans.caisse.fiche-secours', [
            'plafond' => Montant::formater((int) Reglages::valeur('caisse.hors_ligne_plafond_centimes')),
            'bar' => $bar,
            // La liste du jour : la fiche suit les consos de la caisse.
            'consos' => $bar ? Produit::enVente($bar)->with('groupe')->get() : collect(),
        ]);
    })->name('service.secours.fiche');
    Route::get('service/secours/modele.csv', ModeleSecoursController::class)->name('service.secours.modele');
    // QR code HelloAsso affiché par la caisse (réglage rechargement.qr_caisse_actif) : droit vérifié dans l'écran
    Route::get('service/caisse/recharger-qr', Livewire\Rechargement\QrEnCaisse::class)->name('service.recharger-qr');
    // Conso payée par QR code par quelqu'un sans compte (même réglage) : droit vérifié dans l'écran
    Route::get('service/caisse/payer-qr', Livewire\Rechargement\PayerSansCompte::class)->name('service.payer-qr');

    // Service de commandes, le burger (§ 5) : droits vérifiés dans les écrans
    Route::get('service/commandes', Livewire\Commandes\PriseDeCommande::class)->middleware('module:commandes')->name('service.commandes.prise');
    Route::get('service/commandes/cuisine', Livewire\Commandes\Cuisine::class)->middleware('module:commandes')->name('service.commandes.cuisine');
    Route::get('service/commandes/options', Livewire\Commandes\OptionsDeLaCarte::class)->middleware('module:commandes')->name('service.commandes.options');
    Route::get('service/commandes/bilan', Livewire\Commandes\Bilan::class)->middleware('module:commandes')->name('service.commandes.bilan');

    // Gestion des consos et stock du bar du rôle (§ 5 bis) : droits vérifiés dans les écrans
    Route::get('service/consos', Livewire\Caisse\GestionConsos::class)->name('service.consos');
    Route::get('service/repro', Livewire\Repro\GrilleDePrix::class)->name('service.repro');
    Route::get('service/stats', Livewire\Stats\EcranStats::class)->name('service.stats');
    Route::get('service/stock', Livewire\Stock\EtatStock::class)->name('service.stock');
    Route::get('service/stock/reception', Livewire\Stock\Reception::class)->name('service.stock.reception');
    Route::get('service/stock/inventaire', Livewire\Stock\InventaireStock::class)->name('service.stock.inventaire');
    // Suivi et codes à imprimer du micromarché (rôle du pian's en libre-service) : droits vérifiés dans les écrans
    Route::get('service/micromarche', Livewire\Micromarche\Suivi::class)->middleware('module:micromarche')->name('service.micromarche');
    Route::get('service/micromarche/codes', Livewire\Micromarche\CodesImprimes::class)->middleware('module:micromarche')->name('service.micromarche.codes');

    // Gestion de l'e-boutique (rôle du pian's qui la tient) : droits vérifiés dans les écrans
    Route::get('service/boutique', Livewire\Boutique\Commandes::class)->middleware('module:boutique')->name('service.boutique');
    Route::get('service/boutique/catalogue', Livewire\Boutique\Catalogue::class)->middleware('module:boutique')->name('service.boutique.catalogue');

    // Panneau harpag's d'une série (§ 4) : droits vérifiés dans les écrans
    Route::get('service/harpags/negatss', Livewire\Harpags\Negatss::class)->name('service.negatss');
    // Recharger un compte à l'ancienne (liquide, chèque, virement, CB harpag's) : droit vérifié dans l'écran (rôle du mode service)
    Route::get('service/recharger', Livewire\Rechargement\RechargerUnCompte::class)->name('service.recharger');
    // Buquage libre des trésoriers (montant et description libres, motif) : droit vérifié dans l'écran (rôle du mode service)
    Route::get('service/buquage-libre', Livewire\Argent\BuquageLibre::class)->name('service.buquage-libre');
    // Envois entre PG du compte, pour le trésorier (annulation en contre-écriture) : droit vérifié dans l'écran
    Route::get('service/envois', Livewire\Argent\EnvoisDuCompte::class)->middleware('module:envois')->name('service.envois');
    // Comptes d'une entité, historique et annulation, zk (trésorier) : droit vérifié dans les écrans
    Route::get('service/comptes', Livewire\Argent\Comptes::class)->name('service.comptes');
    Route::get('service/comptes/historique', Livewire\Argent\HistoriqueDesComptes::class)->name('service.comptes.historique');
    Route::get('service/harpags/buquer', Livewire\Harpags\BuquerPourUnService::class)->name('service.buquer-service');
    Route::get('service/harpags/listes', Livewire\Harpags\ListesAValider::class)->name('service.listes-a-valider');
    Route::get('service/harpags/justificatifs/pieces.zip', ArchiveJustificatifsController::class)->name('service.justificatifs.archive');
    Route::get('service/harpags/justificatifs', Livewire\Justificatifs\Verification::class)->name('service.justificatifs');
    // Contestations (§ 3.12) : le PG, le trésorier de l'entité, le zident d'un service ; droits vérifiés dans les écrans
    Route::get('contestations', Livewire\Contestations\Mes::class)->name('contestations');
    Route::get('propositions', Livewire\Propositions\Ameliorations::class)->middleware('throttle:60,1')->name('propositions');
    Route::get('service/contestations', Livewire\Contestations\Traiter::class)->name('service.contestations');
    Route::get('service/buquages-du-service', Livewire\Contestations\BuquagesDuService::class)->name('service.buquages-du-service');

    // Carte bleue de l'asso (§ 4.2) : droits vérifiés dans les écrans
    Route::get('service/carte-bleue', Livewire\CarteBleue\Depenses::class)->name('service.carte-bleue');
    Route::get('service/carte-bleue/releve', Livewire\CarteBleue\Releve::class)->name('service.carte-bleue.releve');
    Route::get('service/carte-bleue/budgets', Livewire\CarteBleue\Budgets::class)->name('service.carte-bleue.budgets');
    Route::get('service/carte-bleue/pieces.zip', ArchiveCarteBleueController::class)->name('service.carte-bleue.archive');
    Route::get('service/carte-bleue/modele.csv', ModeleReleveController::class)->name('service.carte-bleue.modele');
    Route::get('justificatifs/{justificatif}', JustificatifController::class)->name('justificatifs.voir');
    // Tous les bars de l'entité : ventes, stocks, encours, micromarché (permission SuivreLesBars, vérifiée dans l'écran)
    Route::get('service/harpags/bars', Livewire\Harpags\SuiviDesBars::class)->name('service.suivi-bars');
    Route::get('service/harpags/exports/mouvements.csv', MouvementsComptaController::class)->name('service.exports-compta.mouvements');
    Route::get('service/harpags/exports', Livewire\Harpags\ExportsCompta::class)->name('service.exports-compta');
    Route::get('service/listes/nouvelle', Livewire\Harpags\SoumettreUneListe::class)->name('service.liste-nouvelle');
    Route::get('service/harpags/modele.csv', ModeleBuquagesController::class)->name('harpags.modele');

    // Réservation d'amphi (§ 5 quinquies) : tout PG réserve ; le gestionnaire (permission GererAmphis sur le rôle de l'amphi) gère, droits vérifiés dans les écrans
    Route::middleware('module:amphis')->group(function () {
        Route::get('amphis', Livewire\Amphis\Calendrier::class)->name('amphis');
        Route::get('amphis/mes-reservations', Livewire\Amphis\MesReservations::class)->name('amphis.mes-reservations');
        Route::get('amphis/reservations/{reservation}/pdf', PdfAmphiController::class)->name('amphis.pdf');
        Route::get('service/amphis', Livewire\Amphis\Gestion::class)->name('service.amphis');
        Route::get('service/amphis/plages/{plage}', Livewire\Amphis\GestionPlage::class)->name('service.amphis.plage');
        Route::get('service/amphis/plages/{plage}/projection', Livewire\Amphis\Projection::class)->name('service.amphis.projection');
        Route::get('service/amphis/plages/{plage}/pdf.zip', ZipAmphiController::class)->name('service.amphis.zip');
    });

    // Sondages (§ 5 quater) : voter pour tout PG visé ; gérer avec les droits créer / publier (vérifiés aussi dans les écrans)
    Route::middleware('module:sondages')->group(function () {
        Route::get('sondages', Livewire\Sondages\Liste::class)->name('sondages');
        Route::middleware('can:gerer-sondages')->group(function () {
            Route::get('sondages/gestion', Livewire\Sondages\Gestion::class)->name('sondages.gestion');
            Route::get('sondages/nouveau', Livewire\Sondages\Editer::class)->name('sondages.nouveau');
            Route::get('sondages/{sondage}/modifier', Livewire\Sondages\Editer::class)->name('sondages.modifier');
        });
        Route::get('sondages/{sondage}/gerer', Livewire\Sondages\Examiner::class)->name('sondages.gerer');
        Route::get('sondages/{sondage}/export.csv', ExportSondageController::class)->name('sondages.export');
        Route::get('sondages/{sondage}', Livewire\Sondages\Voir::class)->name('sondages.voir');
    });

    // Annonces : tout PG les lit ; ceux qui ont « Publier des annonces » (ou un admin) les écrivent (droit vérifié aussi dans les écrans)
    Route::get('annonces', Livewire\Annonces\Liste::class)->name('annonces');
    Route::middleware('can:gerer-annonces')->group(function () {
        Route::get('annonces/gestion', Livewire\Annonces\Gestion::class)->name('annonces.gestion');
        Route::get('annonces/nouvelle', Livewire\Annonces\Editer::class)->name('annonces.nouvelle');
        Route::get('annonces/{annonce}/modifier', Livewire\Annonces\Editer::class)->name('annonces.modifier');
    });
    Route::get('annonces/images/{image}', AnnonceImageController::class)->name('annonces.image');

    // Mettre quelqu'un en « sans alcool » (permission ImposerSansAlcool, vérifiée dans l'écran)
    Route::get('sans-alcool', Livewire\SansAlcool\Imposer::class)->middleware('can:imposer-sans-alcool')->name('sans-alcool');

    // Gestion d'un rôle : admin iresam, ou chef² du rôle (§ 2.1 bis)
    Route::get('roles/{role}', Livewire\Droits\GestionRole::class)->name('roles.gestion');
});

// --- Admin iresam ----------------------------------------------------------

Route::middleware(['auth', 'charte', 'annonces.lues', 'can:gerer-comptes'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('pg', Livewire\Annuaire\ListePg::class)->name('pg');
    Route::get('pg/{pg}', Livewire\Annuaire\FichePg::class)->name('pg.fiche');
    Route::get('groupes', Livewire\Annuaire\Groupes::class)->name('groupes');
    Route::get('import-comptes', Livewire\Annuaire\ImporterComptes::class)->name('import-comptes');
    Route::get('import-comptes/modele.csv', ModeleImportController::class)->name('import-comptes.modele');
    Route::get('demandes-effacement', Livewire\Rgpd\DemandesEffacement::class)->name('demandes-effacement');
});

Route::get('admin/roles', Livewire\Droits\ListeRoles::class)
    ->middleware(['auth', 'charte', 'annonces.lues', 'can:gerer-roles'])->name('admin.roles');

Route::get('admin/pians', Livewire\Pians\ListePians::class)
    ->middleware(['auth', 'charte', 'annonces.lues', 'can:gerer-bars'])->name('admin.pians');

Route::middleware(['auth', 'charte', 'annonces.lues', 'can:reglages-avances'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('reglages', Livewire\Reglages\ListeReglages::class)->name('reglages');
    Route::get('usage', Livewire\Usage\EcranUsage::class)->name('usage');
    Route::get('biaude', Livewire\Biaude\Fichiers::class)->name('biaude');
});

// Mesure d'usage anonyme : les clics (clés data-stat) arrivent ici, sans savoir qui.
Route::post('usage/clic', UsageClicController::class)->middleware(['auth', 'throttle:120,1'])->name('usage.clic');

// --- Caisse (PC du bar, mode kiosque, sans compte PG) ----------------------

Route::get('caisse/enregistrer', Livewire\Caisse\EnregistrerPc::class)->name('caisse.enregistrer');
Route::get('caisse', Livewire\Caisse\Ecran::class)->middleware('poste.caisse')->name('caisse.ecran');
// Mode hors ligne : copie des comptes et envoi des ventes gardées. PC de caisse (cookie) ou serveur connecté, vérifié dans le contrôleur.
Route::get('caisse/hors-ligne/donnees', [CaisseHorsLigneController::class, 'donnees'])->middleware('throttle:60,1')->name('caisse.hors-ligne.donnees');
Route::post('caisse/hors-ligne/envoyer', [CaisseHorsLigneController::class, 'envoyer'])->middleware('throttle:120,1')->name('caisse.hors-ligne.envoyer');
// Image d'une tuile (logo d'une bière) : pour un PG connecté ou un PC de caisse enregistré, vérifié dans le contrôleur.
Route::get('boutique/articles/{article}/image', BoutiqueImageController::class)->whereNumber('article')->middleware('auth')->name('boutique.image');
Route::get('consos/{produit}/image', ConsoImageController::class)->whereNumber('produit')->name('consos.image');

require __DIR__.'/auth.php';
