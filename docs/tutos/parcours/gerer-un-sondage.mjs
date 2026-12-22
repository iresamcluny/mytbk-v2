/** Ceux qui publient : valider (ou refuser) un sondage proposé, dispenser un PG, clôturer, exporter les résultats. */
export default {
    cle: 'gerer-un-sondage',
    titre: 'Gérer un sondage',
    resume: 'Publier ou refuser un sondage proposé, dispenser un PG, clôturer plus tôt et sortir les résultats.',
    famille: 'gestion',
    droits: ['publier_sondage'],
    ordre: 30,
    pour: 'le bureau, ou ceux qui ont le droit de publier des sondages',
    chemin: 'menu › Sondages › Gérer les sondages',
    compte: 'bureau@example.test',
    etapes: [
        {
            titre: 'Ouvre ceux à valider',
            texte: 'Dans **Gérer les sondages**, la liste **À valider** montre les sondages proposés. Touche-en un.',
            aller: '/sondages/gestion',
            montrer: '[data-test=sondage-a-valider]:has-text("nouveau logo")',
            hauteur: 430,
        },
        {
            titre: 'Publie ou refuse',
            texte: 'Relis la question et les réglages. Tout va bien : **Publier** (1). Sinon, écris la **Raison du refus** (2) et touche **Refuser** (3).',
            faire: async (page) => {
                await page.locator('[data-test=sondage-a-valider]:has-text("nouveau logo")').click();
                await page.locator('[data-test=validation]').waitFor();
                await page.locator('[data-test=validation]').evaluate((e) => e.scrollIntoView({ block: 'center' }));
            },
            montrer: ['[data-test=publier]', '[data-test=raison-refus]', '[data-test=refuser]'],
            hauteur: 430,
        },
        {
            titre: 'C’est publié',
            texte: 'Les PG visés le voient tout de suite. Ici, tu suis la **Participation** : votants sur PG visés.',
            faire: async (page) => {
                await page.locator('[data-test=publier]').click();
                await page.locator('[data-test=message]').waitFor();
            },
            montrer: '[data-test=participation]',
            hauteur: 430,
        },
        {
            titre: 'Dispense un PG',
            texte: 'Sondage obligatoire : sous **Pas encore voté**, cherche le PG en stage (1), écris le motif (2), touche **Dispenser** (3). Il ne sera pas bloqué.',
            faire: async (page, { calme }) => {
                await page.goto(page.url().replace(/\/sondages\/.*/, '/sondages/gestion'));
                await calme(page);
                await page.locator('[data-test=en-cours] a:has-text("gala")').click();
                await page.locator('[data-test=dispenses]').waitFor();
                await calme(page);
                await page.locator('[data-test=dispenses] input[placeholder="Chercher un PG"]').pressSequentially('Castor', { delay: 40 });
                await calme(page, 600);
                await page.locator('[data-test=non-votant] input').first().fill('Stage à l’étranger');
                await page.locator('[data-test=non-votant] input').first().blur();
                await page.locator('[data-test=non-votant]').first().evaluate((e) => e.scrollIntoView({ block: 'center' }));
            },
            montrer: ['[data-test=dispenses] input[placeholder="Chercher un PG"]', '[data-test=non-votant] input', '[data-test=dispenser]'],
            hauteur: 430,
        },
        {
            titre: 'Clôture plus tôt',
            texte: 'Le résultat est clair avant la date ? Écris la **Raison de la clôture anticipée** (1), puis **Clôturer maintenant** (2). Les résultats sont figés.',
            faire: async (page, { calme }) => {
                await page.locator('[data-test=dispenser]').first().click();
                await page.locator('[data-test=dispense]').first().waitFor();
                await calme(page);
                await page.locator('[data-test=raison-cloture]').fill('Majorité nette, la salle est à réserver.');
                await page.locator('[data-test=raison-cloture]').blur();
                await page.locator('[data-test=raison-cloture]').evaluate((e) => e.scrollIntoView({ block: 'center' }));
            },
            montrer: ['[data-test=raison-cloture]', '[data-test=cloturer]'],
            hauteur: 430,
        },
        {
            titre: 'Sors les résultats',
            texte: 'Une fois clos : **Voir les résultats** (1) à l’écran, ou **Résultats en CSV** (2) pour les garder.',
            faire: async (page) => {
                page.once('dialog', (d) => d.accept());
                await page.locator('[data-test=cloturer]').click();
                await page.locator('[data-test=export]').waitFor();
                await page.locator('[data-test=participation]').evaluate((e) => e.scrollIntoView({ block: 'center' }));
            },
            montrer: ['[data-test=voir-resultats]', '[data-test=export]'],
            hauteur: 430,
        },
    ],
    details: [
        {
            titre: 'Les dispensés',
            texte: 'Ils sont listés en haut de **Dispenses**. **Retirer** : le PG redevient concerné.',
            montrer: '[data-test=retirer-dispense]',
            cadrer: '[data-test=dispense]',
            faire: async (page) => {
                await page.locator('[data-test=dispense]').first().evaluate((e) => e.scrollIntoView({ block: 'center' }));
            },
        },
        {
            titre: 'Annuler un sondage',
            texte: '**Annuler le sondage**, avec sa raison, le retire des PG et lève le blocage. Les votes restent dans l’historique.',
        },
        {
            titre: 'Qui a voté quoi',
            texte: 'Pour un vote public, **Qui a voté quoi en CSV** donne le détail. Jamais pour un vote anonyme.',
        },
    ],
    aRetenir: [
        'Publier un sondage **obligatoire** demande de cocher que tu acceptes qu’il bloque la conso : ton accord est noté.',
        'Une fois publié, le contenu ne change plus. Une erreur ? Annule-le, et fais-en un nouveau.',
        'Le créateur voit la raison du refus : écris-la pour qu’il puisse corriger.',
    ],
    siCaCoince: [
        'Pas de liste **À valider** : ton rôle peut créer des sondages, pas les publier.',
        '« La date de clôture est passée » : refuse-le, le créateur choisira une autre date.',
        'Pas de section **Dispenses** : le sondage n’est pas obligatoire, personne ne sera bloqué.',
    ],
};
