/**
 * Avant de montrer l'écran de l'admin, il faut des demandes : deux PG de démo
 * la font eux-mêmes, par le site (Mon compte › Mes données), dans une fenêtre à part.
 * `depart@example.test` (soldes à zéro, aucun rôle) est un compte des fausses données.
 */
const demanderLEffacement = async (page, site, email) => {
    const contexte = await page.context().browser().newContext({ viewport: { width: 1180, height: 900 }, locale: 'fr-FR', timezoneId: 'Europe/Paris' });
    const autre = await contexte.newPage();
    autre.setDefaultTimeout(15000);
    const repos = async () => {
        await autre.waitForLoadState('networkidle').catch(() => {});
        await autre.waitForTimeout(400);
    };
    try {
        await autre.goto(site + '/login');
        await autre.fill('input[name=email], input[type=email]', email);
        await autre.fill('input[type=password]', 'password');
        await Promise.all([autre.waitForNavigation(), autre.click('button[type=submit]')]);
        await repos();
        if (autre.url().includes('/login')) throw new Error(`Préparation : le compte de démo ${email} n’existe pas dans les fausses données.`);
        if (autre.url().includes('/charte/accepter')) {
            await autre.locator('[data-test=accepter-charte]').click();
            await autre.waitForURL((adresse) => !adresse.pathname.includes('/charte/'));
            await repos();
        }
        for (let i = 0; i < 5 && autre.url().includes('/annonces/a-lire'); i++) {
            await autre.locator('[data-test=jai-lu]').first().click();
            await repos();
        }
        await autre.goto(site + '/settings/donnees');
        await repos();
        autre.once('dialog', (fenetre) => fenetre.accept());
        await autre.locator('[data-test=effacement] button:has-text("Demander l’effacement")').click();
        await autre.locator('[data-test=effacement] button:has-text("Retirer ma demande")').waitFor();
    } finally {
        await contexte.close();
    }
};

const POSSIBLE = '[data-flux-card]:has-text("Pépito")';
const BLOQUEE = '[data-flux-card]:has-text("Pas encore possible")';

/** Traiter les demandes d'effacement (RGPD) : anonymiser le compte, ou répondre pourquoi ce n'est pas possible. */
export default {
    cle: 'traiter-une-demande-d-effacement',
    titre: 'Traiter une demande d’effacement',
    resume: 'Un PG demande l’effacement de ses données : anonymiser son compte, ou lui répondre pourquoi c’est impossible.',
    famille: 'gestion',
    droits: ['gerer_comptes'],
    ordre: 180,
    pour: 'les admins du site',
    chemin: 'menu › Administration › Demandes d’effacement',
    compte: 'admin@example.test',
    etapes: [
        {
            titre: 'Ouvre les demandes',
            texte: 'Ouvre le menu. Tout en bas, touche **Administration**, puis **Demandes d’effacement**.',
            aller: '/accueil',
            faire: async (page, { ouvrirLeMenu, site }) => {
                await demanderLEffacement(page, site, 'depart@example.test');
                await demanderLEffacement(page, site, 'bureau@example.test');
                await ouvrirLeMenu(page);
                await page.locator('[data-test=menu-administration]').click();
                await page.waitForTimeout(400);
            },
            montrer: '[data-flux-sidebar] a:has-text("Demandes d’effacement")',
            hauteur: 430,
        },
        {
            titre: 'Anonymise le compte',
            texte: 'Une carte par demande. Rien ne bloque ? Touche **Anonymiser**, puis valide.',
            astuce: 'Irréversible : vérifie le nom avant.',
            aller: '/admin/demandes-effacement',
            montrer: `${POSSIBLE} button:has-text("Anonymiser")`,
            hauteur: 430,
        },
        {
            titre: 'C’est effacé',
            texte: 'La demande quitte la liste. Le compte n’a plus de nom, de buque ni de mail, et il est fermé.',
            faire: async (page, { toucher, calme, site }) => {
                const fiche = await page.locator(`${POSSIBLE} a`).first().getAttribute('href');
                page.once('dialog', (fenetre) => fenetre.accept());
                await toucher(page, `${POSSIBLE} button:has-text("Anonymiser")`);
                await page.locator(POSSIBLE).waitFor({ state: 'detached' });
                await page.goto(fiche.startsWith('http') ? fiche : site + fiche);
                await calme(page);
            },
            montrer: ':text("Anonymisé le")',
            hauteur: 430,
        },
        {
            titre: 'Lis ce qui bloque',
            texte: '**Pas encore possible** : la carte dit pourquoi (un solde pas à zéro, un rôle à quitter).',
            aller: '/admin/demandes-effacement',
            montrer: `${BLOQUEE} [data-flux-text]`,
            hauteur: 430,
        },
        {
            titre: 'Réponds au PG',
            texte: 'Écris la raison dans **Réponse au PG**, puis touche **Répondre sans effacer**.',
            astuce: 'Le PG lit ta réponse dans Mon compte › Mes données.',
            faire: async (page) => {
                await page.locator(`${BLOQUEE} input`).fill('Quitte d’abord ton rôle au Bureau.');
            },
            montrer: [`${BLOQUEE} [data-flux-field]:has(input)`, `${BLOQUEE} button:has-text("Répondre sans effacer")`],
            hauteur: 430,
        },
        {
            titre: 'Tout est traité',
            texte: 'La liste est vide. Le PG pourra refaire sa demande quand plus rien ne bloque.',
            faire: async (page, { toucher, calme }) => {
                await toucher(page, `${BLOQUEE} button:has-text("Répondre sans effacer")`);
                await page.locator('text=Aucune demande en attente.').waitFor();
                await calme(page);
            },
            montrer: ':text("Aucune demande en attente.")',
            hauteur: 430,
        },
    ],
    aRetenir: [],
    siCaCoince: [],
};
