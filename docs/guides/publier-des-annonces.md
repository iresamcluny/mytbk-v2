# Publier des annonces

Pour les admins et le bureau (permission « Publier des annonces », à donner au rôle par un admin : page du rôle, « Vie de l'école »).

## Écrire et publier

1. **Annonces** (menu) puis « Gérer les annonces », ou la tuile « Gérer les annonces » des outils d'admin. « Nouvelle annonce ».
2. Un titre (3 à 120 caractères), un texte (3000 au plus, Markdown simple : `**gras**`, `*italique*`, `- liste`, `[mot](https://adresse)`), des images (JPEG, PNG ou WebP, 6 au plus, réglable). Décris chaque image en quelques mots : c'est ce que lit un lecteur d'écran.
3. **Aperçu** montre l'annonce comme les PG la verront (à la connexion si elle est importante, puis à l'accueil).
4. « Enregistrer le brouillon » garde sans publier. « Publier » met en ligne, tout de suite ou à la date de début si tu en as mis une. Une date de fin la retire toute seule.

## Normale ou importante ?

- **Normale** : sur l'accueil et dans « Annonces ». Pour une info qu'on lit quand on passe.
- **Importante** : à la prochaine page de chaque PG, avec un bouton « J'ai lu » (une seule fois par PG), puis elle reste à l'accueil. Garde-la pour ce qui compte (fermeture, changement de règle) : trop d'annonces importantes, et on ne les lit plus. La caisse et le service des commandes ne sont jamais interrompus.

## Corriger, retirer, remettre

- **Corriger** une annonce en ligne : elle change tout de suite. Pour une faute, rien d'autre. Pour une vraie correction d'une annonce importante, coche « Réafficher à ceux qui l'ont déjà lue » (ou « Réafficher à tous » dans la liste).
- **Retirer** : l'annonce disparaît des écrans mais reste (« Finies et retirées »). « Remettre en ligne » la republie.
- **Supprimer** : seulement un brouillon ou une annonce retirée, avec ses images. C'est définitif.
- La liste montre « lue par N sur M » pour les annonces importantes, jamais les noms.

## Pour l'équipe technique

- Code : `app/Domaines/Annonces/` (`Annonces` = tout le cycle, `ImagesAnnonce` = contrôle et nettoyage des images), écrans `app/Livewire/Annonces/`, middleware `AnnoncesLues`, images servies par `AnnonceImageController`.
- Réglages (admin, « Annonces ») : `annonces.images_max`, `annonces.taille_max_mo`, `annonces.largeur_max_px`, `annonces.conservation_mois`.
- Démo : `AnnoncesSeeder`, compte `annonces@example.test` / `password` (il voit l'annonce importante à sa connexion ; les autres comptes de démo l'ont déjà lue, « Réafficher à tous » la leur remontre).
- Les images sont dans `storage/app/private/annonces/` (à sauvegarder avec la base).
