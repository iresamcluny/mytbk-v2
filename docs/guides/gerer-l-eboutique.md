# Gérer l'e-boutique du C-vis

**Pour l'acheteur** : entrée « C-vis » du menu (sous Micromarché), pour tout PG connecté (réglage `boutique.ouverte_a_tous` = 1) ; à 0, seulement ceux dont un rôle donne la permission « Acheter à l'e-boutique ». Il touche les grandes tuiles, vérifie son panier, commande : il est débité tout de suite. Il suit sa commande (date estimée, lieu) et peut l'annuler tant que le C-vis ne l'a pas prise en charge.

**Pour le C-vis** (rôle du pian's avec « Gérer l'e-boutique ») : en mode service, entrée « E-boutique ».

- **Catalogue et stock** : nom, prix, image, stock, visible ou masqué. Un article à 0 de stock ou masqué est invisible des acheteurs. On ne supprime jamais un article (les commandes le citent) : on le masque.
- **Commandes** : à traiter d'abord. Indiquer la date estimée et le lieu prévient l'acheteur ; « Livrée » clôt ; « Annuler » rembourse (contre-écriture) et remet le stock, avec un motif.

**Mise en place (admin iresam)** : `admin/pians` → « Tient l'e-boutique » sur le C-vis ; donner les permissions aux rôles (voir `ajouter-une-permission.md`) ; réglages `modules.boutique`, `boutique.ouverte_a_tous` et `boutique.montant_max_centimes`.

Code : `app/Domaines/Boutique/`, écrans `app/Livewire/Boutique/`. L'argent ne passe que par `Journal`.
