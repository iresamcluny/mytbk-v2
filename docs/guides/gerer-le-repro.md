# Gérer le Repro (photocopies)

**Qui** : un rôle avec la permission « Modifier la liste des consos et les groupes » (le zident du zapointe), en mode service.

**Quel bar** : le Repro est éteint sur tous les pian's, sauf le zapointe. Un admin iresam l'allume ou l'éteint dans `admin/pians` (« Vend du Repro » / « Ne plus vendre de Repro »). L'éteindre masque le menu, la page des prix et les lignes en caisse, sans rien effacer.

1. Menu « Prix du Repro » (ou Outils du rôle > Prix du Repro).
2. Saisis le prix **d'une feuille** pour chaque format (A5, A4, A3), en N&B ou couleur, en recto ou recto-verso. Une feuille recto-verso compte pour une feuille. Les options (plastification, enveloppe, trombi) sont à la pièce.
3. Laisse vide les lignes que tu ne vends pas : elles disparaissent de la caisse.
4. Enregistrer. Chaque changement est noté dans l'historique.

**En caisse** : l'onglet « Repro » apparaît dès qu'une ligne a un prix. Choisir le format, la couleur, recto/verso, la quantité (ou 10 / 50 / 100), puis « Ajouter » : le total s'affiche sur le bouton et la ligne rejoint le panier. Les options s'ajoutent d'un appui. Les lignes sont aussi dans le groupe de tuiles « Repro détail » (Consos et tuiles) pour les raccourcis et les favoris.

Technique : `App\Domaines\Repro\Repro`, décision dans `docs/decisions.md`.
