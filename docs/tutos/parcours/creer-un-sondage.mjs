/** Écrire un sondage (question, choix, anonyme ou public, clôture, obligatoire) et le proposer à ceux qui publient. */
export default {
    cle: 'creer-un-sondage',
    titre: 'Créer un sondage',
    resume: 'Écrire une question et ses choix, régler le vote, puis la proposer à la publication.',
    famille: 'gestion',
    droits: ['creer_sondage', 'publier_sondage'],
    ordre: 20,
    pour: 'les rôles qui ont le droit de créer des sondages (com’s, bureau…)',
    chemin: 'menu › Sondages › Gérer les sondages',
    compte: 'com@example.test',
    etapes: [
        {
            titre: 'Ouvre la gestion',
            texte: 'Dans **Sondages**, touche **Gérer les sondages**, puis **Nouveau sondage**.',
            aller: '/sondages/gestion',
            montrer: '[data-test=nouveau]',
            hauteur: 430,
        },
        {
            titre: 'Pose la question',
            texte: 'Une **Question** courte (1). Une **Description** (2) si elle a besoin d’explications.',
            aller: '/sondages/nouveau',
            faire: async (page) => {
                await page.locator('[data-test=titre]').fill('Quel thème pour la soirée de janvier ?');
                await page.locator('textarea[wire\\:model=description]').fill('La soirée du 20 janvier au foy’s. Le thème qui gagne sera annoncé le lendemain.');
            },
            montrer: ['[data-test=titre]', 'textarea[wire\\:model=description]'],
            hauteur: 430,
        },
        {
            titre: 'Écris les choix',
            texte: 'Un choix par case (1). Il en faut plus ? Touche **Ajouter un choix** (2).',
            astuce: 'Allume **Plusieurs réponses possibles** si on peut cocher plusieurs choix.',
            faire: async (page, { calme }) => {
                const choix = page.locator('[data-test=choix]');
                await choix.nth(0).fill('Années 80');
                await choix.nth(1).fill('Pyjama');
                await page.locator('[data-test=ajouter-choix]').click();
                await calme(page);
                await page.locator('[data-test=choix]').nth(2).fill('Super-héros');
                await page.locator('[data-test=choix]').nth(2).blur();
            },
            montrer: ['section:has([data-test=choix]) div.flex-col:has([data-test=choix])', '[data-test=ajouter-choix]'],
            hauteur: 430,
        },
        {
            titre: 'Règle le vote',
            texte: '**Vote anonyme** (1) ou public. La date de **Clôture** (2). **Vote obligatoire** (3) : sans vote, plus de conso juste avant la clôture.',
            faire: async (page) => {
                // Dans deux semaines, à 20 h : toujours dans le futur, quel que soit le jour où l’on refait le tuto.
                const dans15Jours = await page.evaluate(() => {
                    const j = new Date(Date.now() + 14 * 86400000);
                    return `${j.getFullYear()}-${String(j.getMonth() + 1).padStart(2, '0')}-${String(j.getDate()).padStart(2, '0')}T20:00`;
                });
                await page.locator('[data-test=cloture]').fill(dans15Jours);
                await page.locator('[data-test=cloture]').blur();
                await page.locator('[data-test=anonyme]').evaluate((e) => e.scrollIntoView({ block: 'start' }));
            },
            montrer: ['[data-test=anonyme]', '[data-test=cloture]', '[data-test=obligatoire]'],
            hauteur: 440,
        },
        {
            titre: 'Choisis qui, et propose',
            texte: '**Tout le monde**, ou **Seulement…** des promos, des groupes, des rôles (1). Puis touche **Proposer à la publication** (2).',
            faire: async (page) => {
                await page.locator('[data-test=cloture]').blur();
                await page.locator('[data-test=public]').evaluate((e) => e.scrollIntoView({ block: 'center' }));
            },
            montrer: ['[data-test=public]', '[data-test=proposer]'],
            hauteur: 430,
        },
        {
            titre: 'C’est proposé',
            texte: 'Ceux qui publient le relisent. Il attend dans **Mes brouillons et propositions**. Tu changes d’avis ? **Reprendre** le remet en brouillon.',
            faire: async (page) => {
                await page.locator('[data-test=proposer]').click();
                await page.waitForURL(/sondages\/gestion/);
                await page.locator('[data-test=brouillon]:has-text("soirée de janvier")').waitFor();
            },
            montrer: '[data-test=brouillon]:has-text("soirée de janvier")',
            hauteur: 430,
        },
    ],
    details: [
        {
            titre: 'Garder un brouillon',
            texte: '**Enregistrer le brouillon** garde le sondage sans le proposer. Tu le retrouves dans **Mes brouillons et propositions**.',
        },
        {
            titre: 'Refusé ?',
            texte: 'Le motif du refus s’affiche en haut du sondage. Corrige-le, puis propose-le à nouveau.',
            aller: '/sondages/gestion',
            faire: async (page) => {
                await page.locator('[data-test=brouillon]:has-text("Qui est le plus beau") a').click();
                await page.locator('[data-test=refuse]').waitFor();
            },
            montrer: '[data-test=refuse]',
            cadrer: '[data-test=refuse]',
        },
        {
            titre: 'Résultats en direct',
            texte: 'Allume **Résultats visibles en direct** pour que chaque PG voie les résultats juste après son vote. Sinon, ils s’affichent à la clôture.',
        },
    ],
    aRetenir: [
        'Une fois publié, un sondage ne change plus : relis bien avant de proposer.',
        'Vote public (anonyme éteint) : on voit qui a voté quoi, et les PG en sont prévenus avant de voter.',
        'Un sondage obligatoire doit être accepté par celui qui le publie.',
    ],
    siCaCoince: [
        'Pas de lien **Gérer les sondages** : ton rôle n’a pas le droit de créer un sondage. Demande au bureau.',
        'Message rouge en haut : une question vide, moins de deux choix, ou une clôture déjà passée. Corrige et recommence.',
    ],
};
