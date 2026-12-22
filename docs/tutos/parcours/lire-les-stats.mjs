/** Lire les stats d'un bar : ce qui se vend, heure par heure, et l'export CSV. */

export default {
    cle: 'lire-les-stats',
    titre: 'Lire les stats du bar',
    resume: 'Voir ce qui se vend, combien, à quelle heure, et l’exporter en CSV.',
    famille: 'bar',
    droits: ['voir_stats'],
    ordre: 180,
    pour: 'le zident et ceux qui gèrent un bar',
    chemin: 'mode service › Stats',
    compte: 'zident.bb@example.test',
    role: 'bb',
    etapes: [
        {
            titre: 'Ouvre les stats',
            texte: 'En mode service, dans tes outils, touche **Stats**.',
            aller: '/service',
            montrer: '[data-test=ouvrir-stats]',
            hauteur: 430,
        },
        {
            titre: 'Choisis la période',
            texte: 'Par défaut : les 30 derniers jours. Change **Du** (1) et **Au (inclus)** (2) pour une soirée ou un mois.',
            aller: '/service/stats',
            montrer: ['input[wire\\:model\\.live=debut]', 'input[wire\\:model\\.live=fin]'],
            hauteur: 430,
        },
        {
            titre: 'Lis les totaux',
            texte: 'Sur la période : le nombre de **Buquages**, l’argent **Vendu** et les litres **Servi**.',
            montrer: ['[data-test=stat-buquages] >> xpath=..', '[data-test=stat-montant] >> xpath=..', '[data-test=stat-litres] >> xpath=..'],
            cadrer: '[data-test=stat-buquages] >> xpath=../..',
        },
        {
            titre: 'Lis le classement',
            texte: 'Une ligne par conso, la plus vendue en haut : **Quantité**, **Litres** et **Montant**.',
            astuce: '**Classer par** › **Litres** met les pressions en tête.',
            montrer: 'tbody tr:first-child',
            hauteur: 430,
        },
        {
            titre: 'Repère le pic',
            texte: 'Sous **Ce qu’on boit, heure par heure**, la phrase donne l’heure de pointe et la conso qui domine. Plus une case est foncée, plus on a servi.',
            astuce: 'Sur téléphone, fais glisser la grille de côté pour voir les autres heures.',
            faire: async (page) => {
                await page.locator('[data-test=pic-heure]').evaluate((e) => e.scrollIntoView({ block: 'start' }));
            },
            montrer: '[data-test=pic-heure]',
            cadrer: '[data-test=grille-heures]',
        },
        {
            titre: 'Exporte en CSV',
            texte: 'En haut, **Exporter en CSV** télécharge le classement de la période, à ouvrir dans un tableur.',
            faire: async (page) => {
                await page.evaluate(() => window.scrollTo(0, 0));
            },
            montrer: '[data-test=exporter-stats]',
            hauteur: 430,
        },
    ],
    details: [
        {
            titre: 'Consos par heure',
            texte: 'Tout en bas, les barres montrent à quelle heure on vend : pratique pour prévoir l’équipe.',
            faire: async (page) => {
                await page.locator('[data-test=barre-heure]').first().evaluate((e) => e.scrollIntoView({ block: 'center' }));
            },
            cadrer: '[data-test=barre-heure] >> xpath=../..',
        },
        {
            titre: 'Les fûts',
            texte: 'Dans un bar à pressions (le foy’s), un bloc **Fûts** donne les litres servis par fût et l’**écart** avec les fûts déclarés vides.',
        },
    ],
    aRetenir: [
        'Les heures sont celles de l’école. Une soirée qui passe minuit compte sur deux jours : prends les deux dates.',
        'Les buquages annulés ne comptent pas.',
    ],
    siCaCoince: [
        'Pas de **Stats** dans tes outils : ton niveau n’a pas le droit de voir les stats. Vois ton zident.',
        'Message orange « Choisis une période » : le premier jour doit être avant le dernier.',
    ],
};
