/** Imprimer les codes du micromarché : une affiche des codes MMK-n pour les articles sans code-barres. */

export default {
    cle: 'imprimer-les-codes-du-micromarche',
    titre: 'Imprimer les codes du micromarché',
    resume: 'Imprimer l’affiche des codes à scanner pour les articles sans code-barres (fruits, fait maison).',
    famille: 'bar',
    droits: ['gerer_produits'],
    ordre: 195,
    pour: 'ceux qui gèrent le micromarché',
    chemin: 'mode service › Suivi du micromarché › Codes à imprimer',
    ilFaut: 'une imprimante (depuis un PC ou ton téléphone)',
    compte: 'micromarche@example.test',
    role: 'micromarch',
    etapes: [
        {
            titre: 'Ouvre les codes',
            texte: 'Dans **Suivi du micromarché**, touche **Codes à imprimer**.',
            astuce: 'Aussi dans le menu, sous le suivi.',
            aller: '/service/micromarche',
            montrer: '[data-test=lien-codes]',
            hauteur: 430,
        },
        {
            titre: 'Vérifie la liste',
            texte: 'Une carte par article **sans code-barres** : son nom, son prix et son code, qui commence par **MMK-**.',
            astuce: 'Un article ajouté ou renommé dans le stock apparaît ici tout de suite.',
            faire: async (page, { toucher }) => {
                await toucher(page, '[data-test=lien-codes]');
                await page.locator('[data-test=code]').first().waitFor();
            },
            montrer: '[data-test=code]',
            hauteur: 430,
        },
        {
            titre: 'Ou tous les articles',
            texte: 'Coche **Tous les articles** pour une affiche complète, avec aussi ceux qui ont un code-barres.',
            faire: async (page, { calme }) => {
                await page.locator('[data-test=tout] input, [data-test=tout]').first().click();
                await calme(page, 600);
                await page.locator('[data-test=code]').nth(4).waitFor();
            },
            montrer: '[data-test=tout]',
            hauteur: 430,
        },
        {
            titre: 'Imprime',
            texte: 'Touche **Imprimer**. La feuille ne garde que les codes, trois par ligne. Affiche-la sur l’étagère.',
            faire: async (page, { calme }) => {
                await page.locator('[data-test=tout] input, [data-test=tout]').first().click();
                await calme(page, 600);
            },
            montrer: '[data-test=imprimer]',
            hauteur: 430,
        },
    ],
    details: [
        {
            titre: 'Ce qui sort de l’imprimante',
            texte: 'Le titre et les boutons disparaissent : il ne reste que les cartes.',
            taille: 'large',
            faire: async (page) => {
                await page.emulateMedia({ media: 'print' });
                await page.evaluate(() => window.scrollTo(0, 0));
            },
            cadrer: '[data-test=codes]',
        },
        {
            titre: 'Côté PG',
            texte: 'Dans **Micromarché**, le PG scanne le code de l’affiche comme un code-barres, ou tape **MMK-…** à la main.',
        },
    ],
    aRetenir: [
        'Le prix est écrit sur l’affiche : réimprime-la quand un prix change ou qu’un article arrive.',
        'Le code sert au scan, le PG paie le prix du site, même si l’affiche est ancienne.',
    ],
    siCaCoince: [
        '« Tous les articles ont un code-barres : rien à imprimer. » : coche **Tous les articles**, ou ajoute l’article sans code-barres dans le stock.',
        'Pas de **Codes à imprimer** : ton niveau n’a pas le droit de modifier les consos du bar. Vois le chef² du rôle.',
    ],
};
