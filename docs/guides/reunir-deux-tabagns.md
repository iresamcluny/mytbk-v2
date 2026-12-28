# Réunir deux tabagn's

Pour un campus présent sous deux noms (KIN et Ai). Seul le tabagn's affiché
change : soldes, rôles et connexions ne bougent pas.

1. Voir ce qui changerait, sans rien enregistrer :
   `php artisan mytbk:reunir-tabagns KIN Ai`
2. S'il y a des conflits (même fam's et même prom's des deux côtés), regarder
   si c'est une seule personne avec deux comptes. La commande refuse de réunir
   tant qu'on n'ajoute pas `--malgre-les-conflits`. Elle ne fusionne jamais
   deux comptes.
3. Enregistrer : `php artisan mytbk:reunir-tabagns KIN Ai --confirmer`
4. Revenir en arrière :
   `php artisan mytbk:reunir-tabagns KIN Ai --separer --confirmer`

Pour qu'un import ne recrée pas l'ancien nom, il est aussi dans
`config/mytbk.php` (`tabagns_reunis`) : reprise de l'ancien Buqueur, import
CSV et création d'un compte le remplacent. Après un retour en arrière
définitif, retirer cette ligne.
