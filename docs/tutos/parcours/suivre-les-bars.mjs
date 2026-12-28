/** Les harpag's suivent tous les bars de leur compte : encours (valeur du stock), ventes, stocks, exports. */
const DATE = (champ) => `input[wire\\:model\\.live=${champ}]`;

export default {
    cle: 'suivre-les-bars',
    titre: 'Suivre tous les bars',
    resume: 'Voir et exporter les ventes, les stocks et l’encours (la valeur du stock) de tous les bars du compte.',
    famille: 'tresorerie',
    droits: ['suivre_les_bars'],
    ordre: 55,
    pour: 'les harpag’s',
    chemin: 'mode service › Suivi des bars',
    compte: 'harpags.ha@example.test',
    role: 'Harpag',
    ecran: 'pc',
    etapes: [
        {
            titre: 'Ouvre le suivi',
            texte: 'En mode service, clique sur **Suivi des bars**.',
            aller: '/service',
            montrer: '[data-test=ouvrir-suivi-bars]',
            hauteur: 330,
            taille: 'demi',
        },
        {
            titre: 'Lis l’encours',
            texte: 'L’**encours**, c’est le montant du stock de tous les bars **aujourd’hui**. À côté : l’argent des PG, les negat’ss et ce qui reste à régler.',
            aller: '/service/harpags/bars',
            faire: async (page, { calme }) => {
                await page.setViewportSize({ width: 860, height: 760 });
                await calme(page);
            },
            montrer: '[data-test=situation]',
            cadrer: '[data-test=situation]',
            taille: 'demi',
        },
        {
            titre: 'Choisis la période',
            texte: 'Les 30 derniers jours sont déjà mis. Change **Du** (1) et **Au (inclus)** (2) : les ventes suivent.',
            montrer: [DATE('debut'), DATE('fin')],
            hauteur: 330,
            taille: 'demi',
        },
        {
            titre: 'Compare les bars',
            texte: 'Une ligne par bar : ventes, encours, et **À suivre**. Clique sur un nom pour voir ses ventes en détail.',
            montrer: '[data-test=par-bar] tbody tr:first-child',
            cadrer: '[data-test=par-bar]',
            taille: 'demi',
        },
        {
            titre: 'Regarde les stocks',
            texte: 'Onglet **Stocks** (1) : chaque article et sa valeur. Clique sur un bar pour l’ouvrir, ou choisis-le dans **Bar** (2).',
            faire: async (page, { toucher, calme }) => {
                await toucher(page, '[data-test=onglet-stocks]');
                await calme(page);
            },
            montrer: ['[data-test=onglet-stocks]', '[data-liste]:has([data-test=choix-bar]) [data-liste-bouton]'],
            hauteur: 480,
            taille: 'demi',
        },
        {
            titre: 'Exporte',
            texte: 'Chaque tableau a son bouton **(CSV)** : il s’ouvre dans Excel ou LibreOffice.',
            montrer: '[data-test=exporter-stocks]',
            hauteur: 380,
            taille: 'demi',
        },
    ],
    details: [
        {
            titre: 'Le micromarché',
            texte: 'L’onglet **Micromarché** montre ses ventes et ce qui manque à chaque inventaire.',
        },
        {
            titre: 'Les ventes d’un bar',
            texte: 'Dans **Ventes**, avec un bar choisi, tu vois les mêmes stats que lui : consos, fûts, heures.',
        },
    ],
    aRetenir: [
        'Tu regardes sans rien modifier : chaque bar garde la main sur son stock.',
        'Tu ne vois que les bars du compte de ton rôle (Asso ou MP).',
        'Les ventes sont celles de la **période**. Le stock et l’encours sont ceux d’**aujourd’hui**.',
    ],
    siCaCoince: [
        'Pas de **Suivi des bars** dans tes outils : ton rôle n’a pas ce droit. Demande au chef² des harpag’s.',
        'Un bar a un stock à 0 € : il ne suit pas son stock, ou ses réceptions n’ont pas de prix (c’est le cas de l’e-boutique).',
        'Tu cherches les buquages faits pour un service, ou les rechargements : ils sont dans **Exports compta**.',
    ],
};
