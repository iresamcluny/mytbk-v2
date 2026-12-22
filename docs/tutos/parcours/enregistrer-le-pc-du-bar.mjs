/** Enregistrer un PC comme caisse d'un bar : l'admin génère un code, on le tape sur le PC du bar. */

const BAR = '[data-flux-card]:has([data-flux-heading]:text-is("zapointe"))';
const POSTE = `${BAR} .rounded-lg.border:has-text("Caisse zapointe 1")`;

/** Reconnecte l'admin de démo dans cette page (après être passé « côté PC du bar »). */
async function reconnecterLAdmin(page, site) {
    await page.goto(site + '/login');
    await page.fill('input[type=email]', 'admin@example.test');
    await page.fill('input[type=password]', 'password');
    await Promise.all([page.waitForNavigation(), page.click('button[type=submit]')]);
}

let code = '';

export default {
    cle: 'enregistrer-le-pc-du-bar',
    titre: 'Enregistrer le PC du bar',
    resume: 'Faire d’un PC la caisse d’un bar, avec un code à usage unique.',
    famille: 'gestion',
    droits: ['admin_iresam'],
    ordre: 60,
    pour: 'les admins du site, avec quelqu’un devant le PC du bar',
    chemin: 'menu › Administration › Bars et caisses',
    ilFaut: 'le PC du bar allumé, avec un navigateur',
    compte: 'admin@example.test',
    ecran: 'pc',
    etapes: [
        {
            titre: 'Trouve le poste',
            texte: 'Dans **Bars et caisses**, trouve le bar et son poste (**Caisse zapointe 1**). Touche **Enregistrer un PC**.',
            astuce: 'Pas de poste ? **Ajouter un poste** sur la carte du bar.',
            aller: '/admin/pians',
            faire: async (page, { calme }) => {
                // Côté admin, une fenêtre plus étroite : la carte du bar reste lisible dans la feuille.
                await page.setViewportSize({ width: 620, height: 740 });
                await calme(page);
            },
            montrer: `${POSTE} button:has-text("Enregistrer un PC")`,
            cadrer: BAR,
            taille: 'demi',
        },
        {
            titre: 'Note le code',
            texte: 'Un code s’affiche, du type **ABCD-EFGH**. Il ne sert qu’une fois et reste valable 15 minutes.',
            faire: async (page, { toucher }) => {
                await toucher(page, `${POSTE} button:has-text("Enregistrer un PC")`);
                await page.locator(`${POSTE} span.font-mono`).waitFor();
                code = (await page.locator(`${POSTE} span.font-mono`).textContent()).trim();
            },
            montrer: `${POSTE} span.font-mono`,
            cadrer: BAR,
            taille: 'demi',
        },
        {
            titre: 'Sur le PC du bar',
            texte: 'Sur le PC du bar, ouvre l’adresse du site suivie de **/caisse/enregistrer**. Tape le **Code**.',
            astuce: 'Pas besoin de se connecter sur ce PC.',
            faire: async (page, { site, calme }) => {
                // On passe « côté PC du bar » : un navigateur où personne n'est connecté.
                await page.setViewportSize({ width: 1180, height: 740 });
                await page.context().clearCookies();
                await page.goto(site + '/caisse/enregistrer');
                await calme(page);
                await page.locator('input[wire\\:model=code]').fill(code);
            },
            montrer: 'input[wire\\:model=code]',
            cadrer: 'div.max-w-md',
            taille: 'demi',
        },
        {
            titre: 'Enregistre',
            texte: 'Touche **Enregistrer**. Ce navigateur devient la caisse du bar.',
            montrer: 'button[type=submit]',
            cadrer: 'div.max-w-md',
            taille: 'demi',
        },
        {
            titre: 'La caisse est prête',
            texte: 'La caisse plein écran s’ouvre. Les serveurs y buquent avec leur PIN (tuto « Servir sur le PC du bar »).',
            faire: async (page, { calme }) => {
                await Promise.all([page.waitForURL((adresse) => adresse.pathname === '/caisse'), page.locator('button[type=submit]').click()]);
                await calme(page);
            },
            montrer: '[data-test=recherche-client]',
            hauteur: 300,
        },
    ],
    details: [
        {
            titre: 'Changer ou retirer le PC',
            texte: 'Côté admin, le poste dit maintenant **PC enregistré le** et la date. PC remplacé : **Changer de PC**. PC perdu ou volé : **Retirer le PC**, il ne peut plus buquer.',
            taille: 'large',
            faire: async (page, { site, calme }) => {
                await page.setViewportSize({ width: 620, height: 740 });
                await reconnecterLAdmin(page, site);
                await page.goto(site + '/admin/pians');
                await calme(page);
            },
            montrer: `${POSTE} button:has-text("Retirer le PC")`,
            cadrer: POSTE,
        },
        {
            titre: 'En page d’accueil',
            texte: 'Mets l’adresse **/caisse** en page d’accueil du navigateur du PC, en plein écran (touche **F11**).',
        },
    ],
    aRetenir: [
        'C’est le **navigateur** qui est enregistré : vider ses cookies, ou changer de navigateur, oblige à recommencer.',
        'Un code ne marche qu’une fois. Expiré ? Touche à nouveau **Enregistrer un PC** pour en avoir un neuf.',
    ],
    siCaCoince: [
        '« Code faux ou expiré » : génère un nouveau code et tape-le tout de suite, tirets compris.',
        '« Trop d’essais » : attends le temps indiqué avant de retaper.',
        'Pas de **Bars et caisses** dans le menu : c’est réservé aux admins du site.',
    ],
};
