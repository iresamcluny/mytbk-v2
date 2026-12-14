# Recharger un compte à l'ancienne

Pour la personne qui encaisse l'argent elle-même : liquide, chèque, virement,
ou CB passée au TPE des harpag's. Le rechargement en ligne (HelloAsso) crédite
seul et n'est pas concerné.

## Mise en place (admin iresam ou chef² du rôle)

1. Donner la permission **« Recharger un compte à l'ancienne »** au niveau voulu
   d'un rôle (trésorier, série harpag's…). Le compte rechargé est celui du rôle :
   une série HA recharge le compte Asso, une série HMP le compte MP ; un rôle
   lié à rien (I-Resam) choisit le compte.
2. Pour un rôle MP qui ne fait que le liquide, **« Appro liquide MP »** suffit.

## Recharger

1. Passe en **mode service** avec ce rôle, puis **Outils → Recharger un compte**
   (aussi dans le menu, groupe « Suivi »).
2. Cherche le PG (buque, fam's, nom) : son solde s'affiche.
3. Choisis le moyen. **Chèque** : n° du chèque et banque, obligatoire.
   **Virement** : date et libellé, obligatoire. **CB harpag's** : n° du ticket
   du TPE, facultatif. Le compte MP ne se recharge qu'en **liquide**.
4. Saisis le montant (bornes dans Réglages → Rechargement des comptes) et
   valide. Un double clic ne crédite qu'une fois.

Le mouvement est à ton nom, la référence en motif : il sort tel quel dans les
exports compta. Si le PG était bloqué automatiquement pour negat'ss et n'est
plus négatif, il est débloqué tout de suite.

## Se tromper

« Annuler » dans « Derniers rechargements » débite le PG du même montant
(contre-écriture, rien n'est effacé). Le découvert autorisé s'applique : si le
PG a déjà dépensé l'argent, l'annulation peut être refusée ; voir alors avec
les harpag's (buquage pour un service, ou ajustement en trésorerie).
