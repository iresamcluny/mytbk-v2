# Données personnelles (RGPD)

Pour les nouvelles équipes : ce que le site garde sur les PG, pour combien
de temps, et ce qu'il faut faire quand tu ajoutes une donnée. Les textes
vus par les PG sont les pages **Confidentialité**, **Mentions légales** et
**Charte** (publiques, `resources/views/ecrans/rgpd/`).

> Ce document n'est pas un avis juridique. Le bureau reste responsable ;
> en cas de doute, écrire à la CNIL ou à l'école.

## Qui est responsable

- **Responsable du traitement** : l'association I-RESAM Cluny.
- **Contact** : adresse mail dans le réglage `rgpd.contact` (admin → Réglages).
- **Responsable RGPD de l'année** : nommé à la passation, saisi dans le réglage
  `rgpd.referent`. Il répond aux demandes sous **un mois**.
- **Hébergement** : serveur de l'association, dans ses locaux à Cluny
  (réglage `rgpd.hebergeur`).
- **Site de test** : il peut recevoir une copie des données de la prod, pour les essais, sur le même
  serveur (guide [copier-la-prod-sur-le-test.md](guides/copier-la-prod-sur-le-test.md)).

Tous ces noms sont des réglages : on les change sans toucher au code.

## Registre des traitements

| Donnée | Où | Pourquoi | Durée | Qui la voit |
|---|---|---|---|---|
| Prénom, nom, buque, fam's, prom's, tabagn's, mail, identifiant de l'ancien MyTBK | `pg` | Identifier le PG, lui écrire | Tant que le compte existe ; effacés à l'anonymisation | Le PG ; serveur (buque, fam's, nom) ; admins iresam |
| Mot de passe (empreinte), PIN (HMAC) | `pg` | Connexion, buquage | Effacés à l'anonymisation | Personne (jamais en clair) |
| Mouvements et détail des buquages, compte 1 | `mouvements`, `buquage_lignes` | Comptabilité | 10 ans, sans nom après anonymisation | Le PG ; trésorier Asso ; zident du bar (son bar) |
| Historique de l'ancien Buqueur (date, montant, bar, description, volume), repris à la bascule | `anciens_buquages` (base de chaque entité) | Montrer son historique et ses totaux consommés | Comme les mouvements (10 ans pour le compte 1, purge annuelle pour le compte 2) ; la description est effacée à l'anonymisation ; visible dans « Mes données » | Le PG ; trésorier de l'entité ; admins iresam |
| Mouvements et détail, compte 2 (MP) | base `mytbk_mp` | Tenir le solde MP | Jusqu'à la purge annuelle du compte 2 | Le PG ; trésorier MP |
| Téléphone (facultatif, saisi par le PG ou un admin), choix de le masquer | `pg.telephone`, `pg.telephone_masque` | Annuaire : joindre un membre d'un rôle ; Vcard d'une prom's à ajouter à ses contacts | Tant que le compte existe (une Vcard déjà téléchargée reste dans le téléphone de qui l'a prise) ; effacé à l'anonymisation ou quand le PG l'efface ; l'historique note « modifié » sans le numéro | Tous les PG connectés (annuaire et Vcards), sauf s'il est masqué par le PG ; admins iresam |
| Compte Wi-Fi associé (identifiant Wi-Fi, date) et noms donnés à ses appareils (l'adresse MAC n'est gardée que sous forme d'empreinte) | `wifi_comptes`, `wifi_appareils` | « Mon Wi-Fi » : montrer au PG l'état de son accès et ses appareils. Le mot de passe Wi-Fi n'est ni gardé ni journalisé ; les connexions lues sur le serveur RADIUS ne sont pas enregistrées (cache de 30 secondes) | Jusqu'à ce que le PG dissocie son compte, ou à l'anonymisation | Le PG seul ; admins iresam via la base et l'historique (identifiant) |
| Propositions d'amélioration (texte libre, réponse) | `propositions` | Écrire à iresam ou à un rôle | Tant que le compte existe ; textes effacés à l'anonymisation | L'auteur ; le rôle destinataire (avec buque, fam's, nom) ; admins iresam pour celles adressées à iresam |
| Notifications du PG (titre, texte, lien), son choix de les recevoir aussi par mail et les familles qu'il a coupées | table `notifications`, `pg.notifications_mail`, `pg.notifications_coupees` | Prévenir le PG (contestation, amphi, négatif…) | Lues : effacées après 30 jours (purge de nuit) ; tout est effacé à l'anonymisation | Le PG seul (bandeau d'accueil) |
| Appareils abonnés aux notifications poussées (adresse de notification du navigateur, clés de chiffrement) | table `push_subscriptions` | Envoyer les notifications sur le téléphone ou le PC du PG, s'il l'a demandé dans Mon compte | Jusqu'à ce que le PG les coupe, que l'appareil ne réponde plus (effacé au premier envoi raté) ou l'anonymisation | Le PG seul (Mon compte) ; envoyées chiffrées au service de notification de son navigateur (Google, Apple, Mozilla, Microsoft) |
| Changement d'adresse mail en attente (nouvelle adresse, empreinte du jeton) | `changements_email` | Confirmer que le PG possède la nouvelle adresse | 1 h (durée du lien), effacée à la confirmation, à l'annulation ou à l'anonymisation | Le PG (en clair : seule l'adresse) |
| Droit à l'alcool (durée, personne de confiance, imposé par un rôle), état, mode absence | `pg`, `soldes` | Appliquer les choix en caisse | Tant que le compte existe | Le PG ; admins ; caisse (refus sans raison) |
| Préférences d'affichage de la caisse (« Comme d'habitude », « En ce moment ») | `pg.caisse_comme_d_habitude`, `pg.caisse_en_ce_moment` | Montrer ou cacher ces aides quand le PG sert | Tant que le compte existe (remises par défaut à l'anonymisation : sans lien avec la personne) | Le PG ; admins iresam via la base |
| Accueil personnalisé (raccourcis choisis, blocs cachés) | `pg.accueil_raccourcis`, `pg.accueil_blocs_caches`, `pg.accueil_disposition` | Montrer au PG les raccourcis et blocs qu'il a choisis | Tant que le compte existe ; effacés à l'anonymisation | Le PG ; admins iresam via la base |
| Poids, sexe (facultatifs, saisis par le PG), date du dernier changement | `pg.poids_kg`, `pg.sexe`, `pg.profil_alcool_modifie_le` | Estimer l'alcoolémie en caisse (§ 2.7) ; sans eux : valeurs moyennes, sans pénalité | Jusqu'à ce que le PG les efface (quand il veut) ou à l'anonymisation | Le PG seul (jamais le serveur : il voit seulement « valeurs moyennes ») ; admins iresam via la base |
| Historique des actions | `historique` | Traçabilité, sécurité | Tant que le compte existe (sans nom ni mail dedans) | Admins iresam |
| Adresse IP des actions | `historique.ip` | Enquêter sur un abus | `rgpd.ip_conservation_mois` (12 mois par défaut) | Admins iresam |
| Fichier d'import de comptes | `imports_comptes.contenu_fichier` | Vérifier ou annuler un import | `rgpd.import_conservation_jours` (90 jours) | Admins iresam |
| Listes de buquage des bars (PG, quantités, qui a soumis et décidé) | `listes_buquage`, `lignes_liste_buquage` | Préparer et justifier un buquage groupé | Avec les mouvements correspondants (10 ans) ; une liste refusée ou retirée reste, sans le nom (seulement l'identifiant du compte) | Le bar qui soumet ; harpag's de l'entité ; admins iresam |
| Fichier d'import de buquages harpag's | `lots_buquage.contenu_fichier` | Vérifier ou annuler un lot | `rgpd.import_conservation_jours` (90 jours), puis vidé ; le lot et ses mouvements restent | Harpag's de la série ; admins iresam |
| Justificatifs des entrées de stock (photo ou PDF d'un ticket ou d'une facture, total TTC, motif « ticket perdu », qui l'a joint et vérifié) | `justificatifs`, disque privé | Pièce comptable | 10 ans, jamais purgée ; peut contenir des coordonnées de fournisseur ou les derniers chiffres d'une carte | Le bar qui l'a joint ; harpag's de l'entité ; admins iresam |
| Dépenses à la carte bleue de l'asso (qui, montant, commerçant, motif), prêts de la carte (qui l'a eue, quand) | `depenses_cb`, `prets_carte` | Comptabilité de l'asso, savoir qui a la carte | 10 ans ; le PG les voit dans « Mes données » ; sans nom après anonymisation | Harpag's de l'asso ; ceux qui gèrent la carte ; admins iresam |
| Lignes du relevé bancaire de la carte (date, libellé, montant) | `lignes_releve` | Rapprocher les débits des dépenses | 10 ans ; ne concerne que la carte de l'asso, pas des personnes | Ceux qui gèrent la carte ; admins iresam |
| Contestations d'un buquage (qui conteste, motif libre, réponse du trésorier) | `contestations` | Traiter la demande, garder la preuve de la décision | 10 ans, comme le buquage ; le motif libre est effacé à l'anonymisation ; visibles dans « Mes données » | Le demandeur ; trésorier de l'entité ; admins iresam |
| Commandes du service burger (qui a commandé quoi et quand, qui l'a prise, où elle en est, motif d'une annulation) | `commandes`, `commande_lignes` | Servir la commande, suivre l'attente, rembourser une annulation, bilan de service | 10 ans, comme le buquage qu'elles détaillent ; le motif libre d'une annulation est effacé à l'anonymisation ; visibles dans « Mes données » | Le client ; le comptoir et la cuisine du service (commandes du jour) ; admins iresam |
| Apparences enregistrées de « Ma Biaude » (nom choisi, buque et fam's mises sur la moutarde, polices, cadrages, **bande** choisie, c'est-à-dire la région d'origine si le PG l'indique, couleurs des manches et des zones, galons (drapeau compris), place des images et des patchs, et les images importées : zados, col, rallonge, fanals, poches, zones, manches, galons, patchs, nettoyées par le site) | `biaude_apparences`, `biaude_images` + fichiers hors du dossier public | Retrouver ses apparences sur tous ses appareils | Tant que le compte existe, 20 apparences au plus (réglage) ; effacées à l'anonymisation ; visibles dans « Mes données » (réglages et pièces, pas les fichiers) | Le PG seul ; admins iresam (base) |
| Biaudes montrées aux autres PG : liens de partage et Zagrisoscope (copie de la biaude, bande, date de l'accord, accord ou non pour s'en inspirer), « j'aime » (qui, quand) | `biaude_apparences` (genre `lien` ou `zagrisoscope`), `biaude_partages`, `biaude_jaime` + fichiers hors du dossier public | Montrer sa biaude, **seulement si le PG le demande** (accord coché) | Jusqu'au retrait par le PG (à tout moment) ou l'anonymisation ; `biaude.liens_max` liens au plus ; visibles dans « Mes données » | Les PG connectés qui voient Ressources (le lien : ceux qui l'ont) ; on voit le nombre de « j'aime », pas de qui |
| Commandes de l'e-boutique du C-vis (qui a commandé quoi et quand, montant, date estimée et lieu de livraison, motif d'une annulation) | `boutique_commandes`, `boutique_lignes` | Préparer et livrer la commande, rembourser une annulation | 10 ans, comme le buquage qu'elles détaillent ; le motif libre d'une annulation est effacé à l'anonymisation ; visibles dans « Mes données » | Le client ; le rôle du C-vis ; admins iresam |
| Rechargements en ligne par HelloAsso (montant, quand, statut, n° de commande HelloAsso, organisation qui encaisse, serveur et bar si le QR code vient d'une caisse) ; le payeur (nom, mail, carte) n'est saisi que chez HelloAsso, jamais chez nous | `rechargements_en_ligne` | Créditer le bon compte une seule fois, rapprocher avec les versements HelloAsso | 10 ans, comme le mouvement de crédit ; le lien de paiement est effacé à l'anonymisation ; visibles dans « Mes données » | Le PG ; harpag's et trésoriers via les exports ; admins iresam |
| Envois d'argent entre PG (qui envoie à qui, montant, motif libre, annulation par le trésorier et son motif) | `envois` (base de chaque entité) | Tracer l'envoi et ses deux mouvements, permettre l'annulation | Comme les mouvements (10 ans pour le compte 1, purge annuelle pour le compte 2) ; les motifs libres sont effacés à l'anonymisation ; visibles dans « Mes données » | L'expéditeur et le destinataire ; trésorier de l'entité ; admins iresam |
| Ventes faites sans le serveur (coupure ou feuille papier) : qui, quoi, quand, statut, note de classement | `ventes_hors_ligne` | Ne perdre aucune vente, la rattraper | Comme les buquages (10 ans) ; la note libre est effacée à l'anonymisation ; visibles dans « Mes données » | Zident du bar et trésorier ; admins iresam |
| Copie des comptes pour le mode hors ligne (buque, fam's, prom's, nom affiché, solde, « sans alcool » oui/non, refus éventuel) et ventes en attente d'envoi | stockage du navigateur du PC de caisse ou de l'appareil du serveur en mode service ; fichier CSV choisi sur le PC de caisse (clé USB) | Continuer de servir pendant une coupure | La copie est effacée après `caisse.hors_ligne_copie_heures` (24 h) sans mise à jour ; les ventes en attente dès qu'elles sont envoyées ; le fichier reste jusqu'à ce que le bar l'efface | Le serveur du bar ; qui a accès au PC ou à la clé USB |
| Réservations d'amphi (titre visible de tous les PG dans le calendrier, description, état, raison d'une annulation par le gestionnaire) | `reservations_amphi` | Organiser les présentations | Tant que le compte existe ; titre et description effacés à l'anonymisation ; visibles dans « Mes données » | Le titre : tous les PG ; le reste : le PG, le gestionnaire de l'amphi, admins iresam |
| PDF de présentation d'amphi (fichier, nom, taille, qui l'a déposé) | disque privé, `reservations_amphi.fichier_*` | Projeter la présentation | `amphis.pdf_conservation_jours` (7 jours) après la fin de la plage, effacé par la purge de nuit ; effacé aussitôt si le PG annule ou le retire, ou à l'anonymisation | Son auteur ; le gestionnaire de l'amphi ; admins iresam |
| Sondages : « X a voté » (sans lien avec le bulletin si le vote est anonyme), bulletins d'un vote public (qui a voté quoi, réponses écrites comprises), dispenses (motif libre), créateur | `sondage_participations`, `sondage_bulletins`, `sondage_dispenses`, `sondages` | Faire voter, bloquer la conso d'un PG qui n'a pas voté à un sondage obligatoire, justifier une dispense | `sondages.conservation_mois` (24 mois) après la clôture, puis « qui a voté », le lien PG-bulletin et les réponses écrites sont effacés, les totaux restent ; effacés à l'anonymisation ; un vote anonyme n'a aucun lien avec le PG, même en base | Le PG (ses votes dans « Mes données ») ; créateur et ceux qui publient (participation) ; tous les PG visés voient « qui a voté quoi » seulement si le vote est public |
| Annonces : « X a cliqué J'ai lu » sur une annonce importante, et l'auteur d'une annonce (le texte et les images sont publics, ils ne parlent pas d'une personne) | `lectures_annonce`, `annonces.auteur_pg_id` | Ne pas remontrer une annonce déjà lue ; savoir qui a publié | `annonces.conservation_mois` (12 mois) après la fin ou le retrait de l'annonce pour « qui a lu » ; effacé à l'anonymisation ; l'annonce reste | Le PG (« Mes données ») ; ceux qui gèrent voient seulement « lue par N sur M », jamais qui |
| Mesure d'usage : pages ouvertes, clics sur le menu et les raccourcis, choix de Mon accueil, **comptés sans aucune personne** (jour, type, clé, total) : donnée anonyme, pas personnelle | `usage_compteurs` | Savoir quoi mettre en avant ou en retrait | `usage.conservation_jours` (400 jours), effacé par la purge de nuit ; coupable avec `usage.actif` | Admins (écran « Usage du site ») |
| Acceptation de la charte | `acceptations_charte` | Preuve | Tant que le compte existe | Admins iresam |
| Demandes d'effacement | `demandes_effacement` | Suivi des droits | Tant que le compte existe | Admins iresam |

Pas de photo, pas de taux d'alcoolémie conservé (recalculé à la volée,
§ 2.7 de la conception). Le poids et le sexe sont **facultatifs** : le PG les
saisit lui-même dans « Mon compte », les efface quand il veut (l'effacement ne
remet pas à zéro le délai d'une semaine entre deux changements), et
l'historique ne note jamais leur valeur, seulement « modifié » ou « effacé ». Cookies : session et poste de caisse, rien d'autre. « Ma Biaude » garde les apparences enregistrées sur le compte du PG (voir le registre) ; les polices que le PG importe restent dans son navigateur. Les photos de « Depuis une photo » et l'image de la caméra (« Chez moi ») ne quittent pas l'appareil ; seuls les morceaux de tissu choisis vont sur la biaude. Le navigateur retient aussi que le démarrage guidé a été vu (`biaude-depart-…`).

**HelloAsso** (rechargement en ligne) : le PG paie sur le site de HelloAsso, qui est responsable des données qu'il y saisit (nom, mail, carte). MyTBK n'envoie à HelloAsso que le montant et une référence aléatoire, jamais le nom ni le mail du PG.

## Les droits du PG, où ils sont dans le site

| Droit | Où |
|---|---|
| Accès | Réglages → **Mes données** |
| Portabilité | « Télécharger (JSON) » : `ExportDonnees` |
| Rectification | Prénom et nom : « Corriger » (avec « Annuler »). Buque, fam's, mail : par un admin (fiche PG) |
| Effacement | « Demander l'effacement » (retirable) → admin → **Demandes d'effacement** |
| Opposition, limitation | Mail au contact, traité à la main |

## Effacer, c'est anonymiser

On ne supprime jamais un compte qui a de l'historique : l'argent doit rester
traçable (§ 2.5). `DonneesPersonnelles::anonymiser` efface l'identité, le mot
de passe, le PIN, les groupes, les sessions et les IP du PG ; le compte passe
« archivé » ; ses mouvements restent, rattachés à un numéro qui ne renvoie plus
à personne.

- **Jamais automatique** (choix d'Adrien, 11/12/2026) : un admin iresam la lance,
  depuis la demande du PG, depuis la fiche PG (il faut retaper le numéro du
  compte), ou pour un groupe entier à la passation.
- **Conditions** : les deux soldes à zéro, plus aucun rôle. Sinon la demande
  est refusée avec une raison que le PG lit dans « Mes données ».
- **Irréversible.**

## Purge automatique

`php artisan mytbk:purger-donnees` tourne chaque nuit (`routes/console.php`) :
efface les IP trop anciennes, vide les fichiers d'import trop anciens, supprime
les liens de mot de passe expirés, les PDF d'amphi (7 jours après la plage), et « qui a lu » des annonces importantes 12 mois après leur fin, et les compteurs d'usage de plus de 400 jours. À côté, `queue:prune-failed` efface les envois ratés de la file (mail, push) de plus de 30 jours. La purge ne touche jamais au journal comptable
ni à l'identité des PG. Chaque purge qui efface quelque chose est notée.

## La charte

Chaque PG l'accepte à sa première connexion, puis à chaque nouvelle version
(`Charte::VERSION`). Tant qu'il ne l'a pas fait, le **site** lui est fermé ;
la **caisse** du bar continue de le servir. Texte :
`resources/views/ecrans/rgpd/textes/charte.blade.php`. Pour le changer sur le
fond, change `VERSION` dans la même PR : tout le monde la ré-accepte.

## Quand tu ajoutes une donnée sur les PG

1. Ajoute-la à `ExportDonnees` (le PG doit la retrouver dans son export).
2. Efface-la dans `DonneesPersonnelles::anonymiser`. Le test
   `test_toutes_les_colonnes_de_pg_sont_traitees_par_l_anonymisation` échoue
   si tu oublies une colonne de `pg`.
3. Si elle a une durée de conservation : un réglage `rgpd.*` et une ligne dans
   `PurgeDonnees`.
4. Mets à jour le registre ci-dessus et la page Confidentialité.
5. Si elle change ce que voit la charte : nouvelle version de la charte.

## À la passation

- Nommer le responsable RGPD (réglage `rgpd.referent`).
- Désactiver la promo qui part, puis anonymiser ses comptes à solde nul
  (admin → groupe → anonymiser) ; les autres seront traités quand leur solde
  sera réglé.
- Traiter les demandes d'effacement en attente.
- Vérifier la page Confidentialité (adresse, contact, durées).
