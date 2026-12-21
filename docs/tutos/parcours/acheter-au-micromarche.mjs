/** Acheter au micromarché en libre-service : scanner ou choisir, vérifier le panier, payer. */
export default {
    cle: 'acheter-au-micromarche',
    titre: 'Acheter au micromarché',
    resume: 'Te servir tout seul : tu scannes, tu payes avec ton compte, c’est tout.',
    famille: 'pg',
    ordre: 60,
    pour: 'tous les PG',
    chemin: 'menu › Micromarché',
    ilFaut: 'ton téléphone, devant le rayon',
    compte: 'tresorier.asso@example.test',
    etapes: [
        {
            titre: 'Ouvre le micromarché',
            texte: 'Ouvre le menu et touche **Micromarché**.',
            aller: '/accueil',
            faire: async (page, { ouvrirLeMenu }) => {
                await ouvrirLeMenu(page);
            },
            montrer: '[data-test=menu-micromarche]',
            hauteur: 410,
        },
        {
            titre: 'Scanne l’article',
            texte: 'Touche **Caméra** et vise le code-barres. L’article tombe dans ton panier.',
            astuce: 'La caméra reste ouverte : scanne les articles à la suite.',
            aller: '/micromarche',
            montrer: '[data-test=scan] button:has-text("Caméra")',
            hauteur: 410,
        },
        {
            titre: 'Ou choisis-le',
            texte: 'Pas de code-barres (fruit, fait maison) ? Touche l’article dans **Choisir dans la liste**.',
            faire: async (page) => {
                await page.locator('[data-test=tuile]', { hasText: 'Chips nature' }).click();
                await page.locator('[data-test=ligne]').first().waitFor();
            },
            montrer: '[data-test=tuile]:has-text("Pomme"):not(:has-text("Compote"))',
            hauteur: 410,
        },
        {
            titre: 'Vérifie ton panier',
            texte: '**+** et **−** changent la quantité. La croix retire la ligne.',
            faire: async (page) => {
                await page.locator('[data-test=tuile]:has-text("Pomme"):not(:has-text("Compote"))').click();
                await page.locator('[data-test=ligne]').nth(1).waitFor();
                await page.locator('[data-test=ligne]').nth(1).getByLabel('Un de plus').click();
                await page.locator('[data-test=total]', { hasText: '2,20' }).waitFor();
            },
            montrer: '[data-test=ligne]:has-text("Pomme") .flex.items-center.gap-1',
            hauteur: 410,
        },
        {
            titre: 'Achète',
            texte: 'Touche **Acheter**. Le montant part de ton compte Asso.',
            astuce: 'Le total est sur le bouton. Juste au-dessus : ton solde après l’achat.',
            montrer: '[data-test=acheter]',
            hauteur: 410,
        },
        {
            titre: 'C’est payé',
            texte: '**Achat enregistré** : tu peux te servir. Une erreur ? Touche **Annuler** tout de suite.',
            faire: async (page) => {
                await page.locator('[data-test=acheter]').click();
                await page.locator('[data-test=ticket]').waitFor();
            },
            montrer: '[data-test=annuler-achat]',
            hauteur: 410,
        },
    ],
    details: [
        {
            titre: 'Chercher un article',
            texte: 'Trop d’articles ? Tape le début du nom dans **Chercher un article**, au-dessus de la liste.',
            aller: '/micromarche',
            faire: async (page) => {
                if (await page.locator('[data-test=nouvel-achat]').isVisible()) await page.locator('[data-test=nouvel-achat]').click();
                await page.locator('[data-test=liste] input[type=search]').pressSequentially('pom', { delay: 60 });
                await page.waitForTimeout(800);
            },
            montrer: '[data-test=liste] input[type=search]',
            cadrer: '[data-test=liste]',
        },
        {
            titre: 'Vider le panier',
            texte: '**Vider**, à côté d’**Acheter**, retire tout le panier d’un coup.',
            faire: async (page) => {
                await page.locator('[data-test=liste] [data-test=tuile]').first().click();
                await page.locator('[data-test=vider]').waitFor();
            },
            montrer: '[data-test=vider]',
            cadrer: '[data-test=vider] >> xpath=..',
        },
        {
            titre: 'Nouvel achat',
            texte: 'Après un achat, **Nouvel achat** te remet un panier vide.',
        },
    ],
    aRetenir: [
        'Tu as 10 secondes pour annuler d’un appui. Après, conteste l’achat dans **Mes buquages**.',
        'Un achat : 20,00 € au plus. Une journée : 40,00 € au plus.',
        'Le scan ne marche pas ? Tape le code sous **Scanner un article**, puis touche **Chercher**.',
    ],
    siCaCoince: [
        '**Article inconnu** : choisis-le dans la liste, ou préviens le gestionnaire.',
        'Une tuile marquée **Refusé** : cet article n’est pas pour ton compte (alcool si tu es en « sans alcool »).',
        'Le site parle d’un sondage : vote d’abord, l’achat se débloque aussitôt.',
    ],
};
