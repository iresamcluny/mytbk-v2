# Brancher HelloAsso (rechargement en ligne)

Les PG rechargent leur compte **Asso** en ligne (jamais le compte MP : pas de
CB sur le compte 2). L'argent arrive sur le compte HelloAsso de l'organisation
réglée ; MyTBK crédite le PG une fois le paiement **relu chez HelloAsso**.

## 1. Côté HelloAsso (trésorier, une fois)

1. Se connecter à l'espace de l'association sur helloasso.com.
2. **Mon compte → Intégrations et API** : créer (ou copier) le **clientId** et
   le **clientSecret**. Le client doit avoir le droit **Checkout**.
3. Toujours dans Intégrations et API, **URL de notification** :
   `https://<adresse du site>/helloasso/notification`
   (si HelloAsso donne une **clé de signature**, la garder pour l'étape 2).
4. Noter le **nom court** de l'association : il est dans son adresse,
   `helloasso.com/associations/<nom-court>`.

Pour tester sans vrai paiement : créer un compte sur le **bac à sable**
(helloasso-sandbox.com) et faire les mêmes étapes là-bas.

## 2. Côté MyTBK (admin, Réglages → Caisse et argent)

Thème **HelloAsso (paiement en ligne)** :

| Réglage | Quoi |
|---|---|
| `helloasso.organisation` | **Où va l'argent** : le nom court de l'organisation |
| `helloasso.client_id` / `helloasso.client_secret` | Identifiants d'API de **cette** organisation (le secret est chiffré, jamais réaffiché) |
| `helloasso.bac_a_sable` | 1 = faux paiements (site de test), 0 = vrais |
| `helloasso.cle_signature` | Facultatif : la clé de signature des notifications |
| `helloasso.ip_autorisees` | Facultatif : `51.138.206.200` (production). Seulement si le serveur voit la vraie adresse des visiteurs |

Puis thème **Rechargement des comptes** : bornes `rechargement.en_ligne_*`, et
`rechargement.helloasso_actif` = **1** pour ouvrir. L'entrée « Recharger mon
compte » apparaît alors dans le menu des PG.

> **Deux paires de bornes, à ne pas confondre.** Le paiement en ligne
> (« Recharger mon compte » et QR code en caisse) suit
> `rechargement.en_ligne_min_centimes` / `en_ligne_max_centimes`. Les
> `rechargement.montant_min_centimes` / `montant_max_centimes` ne valent que
> pour le rechargement à l'ancienne (liquide, chèque, virement, CB harpag's).

## QR code à la caisse (solution temporaire)

Réglage `rechargement.qr_caisse_actif` = 1 (et le rechargement en ligne
ouvert). Dans la caisse en **mode service** d'un bar du compte Asso, un bouton
**« Recharger »** apparaît à côté de « Récents » :

1. le client est déjà choisi dans la caisse, ou on le cherche ;
2. on choisit le montant, puis **« Afficher le QR code »** ;
3. le client le scanne avec l'appareil photo de son téléphone et paie chez
   HelloAsso (pas besoin d'être connecté à MyTBK) ;
4. l'écran passe tout seul à **« Payé »** dès que HelloAsso confirme : le
   compte est crédité. « Annuler » si le client change d'avis (un paiement
   fait quand même est crédité).

## Changer d'organisation (où va l'argent)

Changer **ensemble** le nom court, l'identifiant et le secret (ce sont ceux de
la nouvelle organisation), et refaire l'URL de notification chez elle. De
préférence quand aucun paiement n'est en cours : un paiement commencé avec
l'ancienne organisation est relu chez elle tant que ses identifiants marchent,
sinon il reste « en attente » (voir avec les harpag's, qui peuvent créditer à
l'ancienne sur preuve du paiement).

## Ce qui protège l'argent

- Le montant est fixé par MyTBK, jamais par le navigateur ni par HelloAsso.
- **Rien n'est crédité sans relecture** du paiement chez HelloAsso, avec nos
  identifiants : notre référence, l'organisation, le montant, un paiement
  « autorisé ». Une notification ne fait que déclencher cette relecture.
- **Un paiement = un crédit** (verrou, uuid du mouvement, colonnes uniques).
- Une tâche relit toutes les 5 minutes les paiements en attente
  (`mytbk:verifier-paiements-helloasso`) : une notification perdue ne fait rien
  perdre. Après `rechargement.en_ligne_expiration_minutes`, un paiement non
  payé est « abandonné » (un paiement arrivé quand même est crédité).
- Tout est dans l'historique (`rechargement.en_ligne_*`), y compris les
  anomalies (paiement qui ne correspond pas) : à regarder si un PG dit avoir
  payé sans être crédité.

## Remboursement

Un remboursement se fait **chez HelloAsso** par le trésorier ; dans MyTBK, on
débite alors le PG du même montant (ajustement en trésorerie). MyTBK ne
rembourse jamais tout seul.
