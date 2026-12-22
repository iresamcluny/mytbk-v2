/** Compter le stock : Stock › Inventaire, au scan ou à la main, puis lire les écarts. */
const SCAN = 'form:has([data-test=champ-scan]) button[type=submit]';

export default {
    cle: 'faire-un-inventaire',
    titre: 'Faire un inventaire',
    resume: 'Compter ce qu’il y a vraiment et voir ce qui manque.',
    famille: 'bar',
    droits: ['gerer_stock'],
    ordre: 150,
    pour: 'ceux qui gèrent le stock du bar',
    chemin: 'mode service › Stock › Inventaire',
    compte: 'zident.bb@example.test',
    role: 'bb',
    etapes: [
        {
            titre: 'Ouvre l’inventaire',
            texte: 'En mode service, ouvre **Stock**, puis touche l’onglet **Inventaire**.',
            aller: '/service/stock',
            montrer: 'a[data-flux-navbar-items][href$="/service/stock/inventaire"]',
            hauteur: 430,
        },
        {
            titre: 'Compte au scan',
            texte: 'Scanne chaque article, ou tape son code puis **Chercher**. Chaque scan ajoute au compte.',
            astuce: 'Un pack de 6 scanné compte 6. Le bouton **Caméra** fait pareil avec ton téléphone.',
            aller: '/service/stock/inventaire',
            faire: async (page, { toucher, calme }) => {
                for (let i = 0; i < 2; i++) {
                    await page.locator('[data-test=champ-scan]').fill('2000000000008');
                    await toucher(page, SCAN);
                    await calme(page);
                }
                await page.locator('[data-test=champ-scan]').fill('2000000000008');
            },
            montrer: ['[data-test=champ-scan]', SCAN],
            hauteur: 430,
        },
        {
            titre: 'Ou écris le nombre',
            texte: 'Sur chaque article, écris dans **Compté** ce que tu vois (1). L’**Écart** avec le stock attendu s’affiche (2).',
            astuce: 'Un article laissé vide n’est pas compté\u00a0: son stock ne bouge pas.',
            faire: async (page, { toucher, calme }) => {
                await toucher(page, SCAN);
                await calme(page);
                await page.locator('[data-test=compte-1]').fill('13');
                await page.locator('[data-test=compte-5]').fill('26');
                await page.evaluate(() => document.activeElement?.blur());
                await page.locator('tr:has([data-test=compte-5]) td[data-label="Écart"] span').first().waitFor();
                await calme(page, 600);
            },
            montrer: ['[data-test=compte-5]', 'tr:has([data-test=compte-5]) td[data-label="Écart"]'],
            hauteur: 430,
        },
        {
            titre: 'Valide',
            texte: 'Tout est compté\u00a0? En bas, touche **Valider l’inventaire** et confirme.',
            astuce: '**Recommencer** efface tous les comptages en cours.',
            montrer: '[data-test=valider-inventaire]',
            hauteur: 430,
        },
        {
            titre: 'Lis les écarts',
            texte: 'Le site liste ce qui manque (en rouge) ou ce qui est en trop, et ce que ça vaut.',
            astuce: 'Une erreur\u00a0? **Annuler cet inventaire** remet le stock comme avant.',
            faire: async (page, { toucher }) => {
                page.once('dialog', (fenetre) => fenetre.accept());
                await toucher(page, '[data-test=valider-inventaire]');
                await page.locator('[data-test=resultat-inventaire]').waitFor();
            },
            montrer: '[data-test=resultat-inventaire]',
            hauteur: 430,
        },
    ],
    aRetenir: [
        'Après la validation, le stock du site vaut ce que tu as compté.',
        'Un écart négatif = il en manque (casse, oubli de buquage, vol). Positif = il y en a plus que prévu.',
        'Compte bar fermé\u00a0: une vente pendant le comptage fausse l’écart.',
    ],
    siCaCoince: [
        'Message **Code inconnu**\u00a0: l’article n’existe pas encore. Crée-le dans l’onglet **Réception** ou **État**.',
        'Une bouteille cassée entre deux inventaires\u00a0: pas besoin de tout recompter. Onglet **État**, menu **…** de l’article, **Casse ou perte**.',
    ],
};
