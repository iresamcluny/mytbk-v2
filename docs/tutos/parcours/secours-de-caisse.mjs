/** Que faire quand le réseau ou le PC de la caisse lâche, et comment rattraper les ventes. */
export default {
    cle: 'secours-de-caisse',
    titre: 'Secours de la caisse',
    resume: 'Continuer à servir quand le réseau ou le PC lâche, puis rattraper les ventes.',
    famille: 'bar',
    droits: ['buquer'],
    ordre: 180,
    pour: 'les serveurs et les zidents d’un bar',
    chemin: 'mode service › Outils › Secours de la caisse',
    compte: 'zident.bb@example.test',
    role: 'bb',
    etapes: [
        {
            titre: 'Ouvre Secours',
            texte: 'Dans les **Outils** du rôle, touche **Secours de la caisse**.',
            astuce: 'Fais-le **avant** la soirée\u00a0: la fiche s’imprime tant que tout marche.',
            aller: '/service',
            montrer: 'a[href$="/service/secours"] >> visible=true',
            hauteur: 430,
        },
        {
            titre: 'Imprime la fiche',
            texte: 'Touche **Fiche et feuille à imprimer** et garde-la près de la caisse.',
            aller: '/service/secours',
            montrer: '[data-test=fiche]',
            hauteur: 430,
        },
        {
            titre: 'Vérifie les consos',
            texte: 'La fiche reprend les consos du bar et leurs prix du jour. Réimprime-la quand la carte change.',
            faire: async (page, { toucher, calme }) => {
                await toucher(page, '[data-test=fiche]');
                await page.locator('[data-test=consos-du-bar]').waitFor();
                await calme(page);
            },
            montrer: '[data-test=consos-du-bar]',
            hauteur: 430,
        },
        {
            titre: 'Le lendemain, recopie',
            texte: 'PC mort\u00a0? Recopie la feuille papier dans le **Modèle CSV**.',
            astuce: 'Réseau coupé seulement\u00a0: la caisse garde les ventes et les envoie seule, il n’y a rien à recopier.',
            aller: '/service/secours',
            montrer: '[data-test=modele]',
            hauteur: 430,
        },
        {
            titre: 'Importe',
            texte: 'Choisis ton fichier, relis l’aperçu, puis touche **Importer et buquer**.',
            astuce: 'Il faut être zident du bar ou trésorier.',
            montrer: '[data-test=import]',
            hauteur: 430,
        },
    ],
    aRetenir: [
        'Réseau coupé\u00a0: ne ferme pas la caisse et ne recharge pas la page.',
        'Sur le papier, note l’heure de chaque vente. Après minuit, écris la date du lendemain.',
    ],
    siCaCoince: ['Une vente est **à traiter**\u00a0: ouvre Secours, puis **Buquer** ou **Classer** avec la raison.'],
};
