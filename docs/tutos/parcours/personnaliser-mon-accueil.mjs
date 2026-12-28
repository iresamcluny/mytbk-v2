/** Mon accueil : choisir ses raccourcis, leur ordre, leur affichage, et cacher des blocs de l'accueil. */
export default {
    cle: 'personnaliser-mon-accueil',
    titre: 'Personnaliser mon accueil',
    resume: 'Mettre en haut de l’accueil les boutons que tu utilises, et cacher le reste.',
    famille: 'pg',
    ordre: 100,
    pour: 'tous les PG',
    chemin: 'Accueil › Personnaliser mon accueil',
    compte: 'tresorier.asso@example.test',
    etapes: [
        {
            titre: 'Ouvre la page',
            texte: 'Tout en bas de l’accueil, touche **Personnaliser mon accueil**.',
            astuce: 'Ou : tes initiales › **Mon compte** › **Mon accueil**.',
            aller: '/accueil',
            montrer: '[data-test=lien-personnaliser]',
            hauteur: 430,
        },
        {
            titre: 'Ajoute des raccourcis',
            texte: 'Sous **Ajouter**, touche les pages que tu ouvres souvent. Elles montent dans **Mes raccourcis**.',
            aller: '/settings/accueil',
            faire: async (page) => {
                await page.locator('[data-test=ajouter-mes-buquages]').click();
                await page.locator('[data-test=raccourci-choisi]').first().waitFor();
            },
            montrer: '[data-test=ajouter-micromarche]',
            hauteur: 430,
        },
        {
            titre: 'Range-les',
            texte: 'Les flèches **↑** et **↓** changent l’ordre. La croix retire un raccourci.',
            faire: async (page) => {
                await page.locator('[data-test=ajouter-micromarche]').click();
                await page.locator('[data-test=raccourci-choisi]').nth(1).waitFor();
                await page.locator('[data-test=ajouter-sondages]').click();
                await page.locator('[data-test=raccourci-choisi]').nth(2).waitFor();
            },
            montrer: '[data-test=raccourci-choisi]:nth-child(2) button[aria-label^="Monter"]',
            hauteur: 430,
        },
        {
            titre: 'Choisis l’affichage',
            texte: 'Sous **Comment les afficher** : des boutons, une liste, ou une bande qui défile.',
            faire: async (page) => {
                await page.locator('[data-test=raccourci-choisi]:nth-child(2) button[aria-label^="Monter"]').click();
                await page.waitForTimeout(300);
            },
            montrer: '[data-test=disposition]',
            hauteur: 430,
        },
        {
            titre: 'Cache et enregistre',
            texte: 'Sous **Ce que je vois**, coche ce que tu ne veux plus voir (1). Touche **Enregistrer** (2).',
            faire: async (page) => {
                await page.locator('[data-test=cacher-exances]').click();
            },
            montrer: ['[data-test=cacher-exances]', '[data-test=enregistrer]'],
            hauteur: 430,
        },
        {
            titre: 'C’est prêt',
            texte: 'Tes raccourcis sont en haut de l’accueil, dans ton ordre.',
            faire: async (page, { calme }) => {
                await page.locator('[data-test=enregistrer]').click();
                await calme(page, 600);
                await page.goto(page.url().replace(/\/settings\/accueil.*$/, '/accueil'));
                await calme(page);
            },
            montrer: '[data-test=raccourcis]',
            hauteur: 430,
        },
    ],
    details: [
        {
            titre: 'Revenir en arrière',
            texte: '**Tout remettre comme avant** enlève tes raccourcis et réaffiche tout. Touche ensuite **Enregistrer**.',
            aller: '/settings/accueil',
            montrer: '[data-test=tout-remettre]',
            cadrer: '[data-test=tout-remettre] >> xpath=..',
        },
    ],
    aRetenir: [
        'Ça ne change que **ton** accueil : les autres PG ne voient rien.',
        'Les alertes (compte bloqué, negat’ss, annonces, sondages à voter) restent toujours affichées.',
    ],
    siCaCoince: [
        'Un raccourci n’est pas proposé (Micromarché, Recharger…) : le service est fermé pour l’instant, il revient quand il rouvre.',
        'Tes choix ont disparu : tu as quitté la page sans toucher **Enregistrer**.',
    ],
};
