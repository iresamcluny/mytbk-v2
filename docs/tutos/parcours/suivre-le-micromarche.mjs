/** Suivre le micromarché : ventes, écarts d'inventaire (ce qui n'a pas été scanné) et alerte. */

const PREMIER = '[data-test=releve]:first-child';

export default {
    cle: 'suivre-le-micromarche',
    titre: 'Suivre le micromarché',
    resume: 'Voir ce que rapporte le micromarché et ce qui disparaît sans être scanné.',
    famille: 'bar',
    droits: ['gerer_stock'],
    ordre: 190,
    pour: 'ceux qui gèrent le micromarché',
    chemin: 'mode service › Suivi du micromarché',
    compte: 'micromarche@example.test',
    role: 'micromarch',
    etapes: [
        {
            titre: 'Ouvre le suivi',
            texte: 'En mode service, dans tes outils, touche **Suivi du micromarché**.',
            aller: '/service',
            montrer: '[data-test=ouvrir-suivi-micromarche]',
            hauteur: 430,
        },
        {
            titre: 'Lis les ventes',
            texte: 'Ce qui a été payé en libre-service : **Aujourd’hui**, sur **7 derniers jours** et sur **30 derniers jours**, avec le nombre d’achats et de PG.',
            aller: '/service/micromarche',
            montrer: '[data-test=ventes]',
            hauteur: 430,
        },
        {
            titre: 'Lis l’alerte',
            texte: 'Le cadre jaune s’affiche quand il manque trop d’articles au dernier inventaire : ils sont sortis sans être scannés.',
            montrer: '[data-test=alerte-ecart]',
            hauteur: 430,
        },
        {
            titre: 'Compare les inventaires',
            texte: 'Une ligne par inventaire. Fais glisser le tableau : **Manquants** (1) et **Taux** (2) disent ce qui a disparu.',
            astuce: 'Taux = manquants sur (vendus + manquants).',
            faire: async (page) => {
                await page.locator(PREMIER).evaluate((ligne) => {
                    const boite = ligne.closest('.overflow-x-auto');
                    boite.scrollLeft = boite.scrollWidth;
                });
            },
            montrer: [`${PREMIER} [data-test=manquants]`, `${PREMIER} [data-test=taux]`],
            hauteur: 430,
        },
        {
            titre: 'Vois ce qui manque',
            texte: 'Touche la date d’un inventaire : la liste des articles en moins (**−**) ou en trop (**+**) s’ouvre.',
            faire: async (page) => {
                await page.locator(PREMIER).evaluate((ligne) => {
                    ligne.closest('.overflow-x-auto').scrollLeft = 0;
                });
                await page.locator(`${PREMIER} summary`).click();
            },
            montrer: `${PREMIER} details`,
            hauteur: 430,
        },
        {
            titre: 'Fais l’inventaire',
            texte: 'Pour un nouveau point, touche **Faire l’inventaire** et compte l’étagère (tuto « Faire un inventaire »).',
            faire: async (page) => {
                await page.evaluate(() => window.scrollTo(0, 0));
            },
            montrer: 'a[href$="/service/stock/inventaire"]:visible',
            hauteur: 430,
        },
    ],
    details: [
        {
            titre: 'Les raccourcis du haut',
            texte: '**Réception** pour rentrer une livraison, **Stock** pour voir ce qu’il faut racheter, **Codes à imprimer** pour les articles sans code-barres.',
        },
        {
            titre: 'La bulle « i »',
            texte: 'À côté du titre, elle rappelle quoi faire quand le taux monte.',
        },
    ],
    aRetenir: [
        'Le premier inventaire sert de point de départ : les écarts se lisent à partir du deuxième.',
        'Plus tu comptes souvent, plus tu sais quand les articles disparaissent.',
        'Si le taux monte : inventaires plus fréquents, rappel affiché sur place, présence aux heures de pointe.',
    ],
    siCaCoince: [
        'Pas de **Suivi du micromarché** dans tes outils : ton niveau n’a pas le droit de gérer le stock. Vois le chef² du rôle.',
        'Phrase grise « Le micromarché est fermé aux achats » : un admin l’a fermé dans les réglages avancés.',
    ],
};
