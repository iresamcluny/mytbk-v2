/** Créer son PIN serveur (demandé à chaque buquage sur le PC du bar), le noter, le changer. */

/**
 * Préparation de l'étape « Tape-le sur le PC du bar » : ce navigateur devient la
 * caisse du bar. Un admin (dans une autre fenêtre) génère le code, on le tape
 * dans « caisse/enregistrer ».
 */
async function enregistrerLePc(page, site, bar) {
    const contexte = await page.context().browser().newContext({ viewport: { width: 1180, height: 900 }, locale: 'fr-FR' });
    const admin = await contexte.newPage();
    await admin.goto(site + '/login');
    await admin.fill('input[type=email]', 'admin@example.test');
    await admin.fill('input[type=password]', 'password');
    await Promise.all([admin.waitForNavigation(), admin.click('button[type=submit]')]);
    await admin.waitForLoadState('networkidle');
    if (admin.url().includes('/charte/accepter')) {
        await admin.locator('[data-test=accepter-charte]').click();
        await admin.waitForURL((adresse) => !adresse.pathname.includes('/charte/'));
    }
    await admin.goto(site + '/admin/pians');
    const carte = admin.locator('[data-flux-card]').filter({ has: admin.getByText(bar, { exact: true }) }).first();
    await carte.getByRole('button', { name: /Enregistrer un PC|Changer de PC/ }).first().click();
    const code = (await carte.locator('span.font-mono').first().textContent()).trim();
    await contexte.close();

    await page.goto(site + '/caisse/enregistrer');
    await page.locator('input').first().fill(code);
    await Promise.all([page.waitForURL((adresse) => adresse.pathname === '/caisse'), page.locator('button[type=submit]').click()]);
}

export default {
    cle: 'creer-mon-pin-serveur',
    titre: 'Créer mon PIN serveur',
    resume: 'Le petit code secret que le PC du bar te demande à chaque buquage.',
    famille: 'bar',
    droits: ['buquer'],
    ordre: 5,
    pour: 'les serveurs d’un bar',
    chemin: 'tes initiales, en haut à droite › Mon PIN serveur',
    compte: 'zident.bb@example.test',
    etapes: [
        {
            titre: 'Ouvre ton menu',
            texte: 'Touche tes initiales, en haut à droite, puis **Mon PIN serveur**.',
            aller: '/accueil',
            faire: async (page, { toucher }) => {
                await page.locator('header [data-flux-profile]').click();
                await page.waitForTimeout(400);
            },
            montrer: 'header [data-flux-menu] a[href$="/mon-pin"]',
            hauteur: 330,
        },
        {
            titre: 'Génère ton PIN',
            texte: 'Touche **Générer mon PIN**, puis confirme. C’est le site qui le choisit, pas toi.',
            aller: '/mon-pin',
            montrer: 'button[wire\\:click=generer]',
            hauteur: 330,
        },
        {
            titre: 'Note-le tout de suite',
            texte: 'Ton PIN s’affiche **une seule fois**. Retiens-le avant de quitter la page.',
            astuce: 'Ne le donne à personne : il signe tes buquages.',
            faire: async (page) => {
                page.once('dialog', (fenetre) => fenetre.accept());
                await page.locator('button[wire\\:click=generer]').click();
                await page.locator('[data-test=pin]').waitFor();
                page.pinDuTuto = (await page.locator('[data-test=pin]').textContent()).trim();
            },
            montrer: '[data-test=pin]',
            hauteur: 400,
        },
        {
            titre: 'Tape-le sur le PC du bar',
            texte: 'Sur le PC du bar, après **Buquer**, la caisse demande ton **PIN serveur**. Tape-le : c’est buqué à ton nom.',
            astuce: 'Sur ton téléphone, en mode service, pas de PIN.',
            faire: async (page, { toucher, site, calme }) => {
                await enregistrerLePc(page, site, 'bb');
                await calme(page);
                await page.locator('[data-test=recherche-client]').pressSequentially('mar', { delay: 60 });
                await page.locator('[data-test=resultats-client] button').first().waitFor();
                await page.evaluate(() => {
                    const solde = (ligne) => parseFloat(ligne.querySelector('[data-test=resultat-solde]').textContent.replace('−', '-').replace(',', '.').replace(/[^0-9.-]/g, ''));
                    const lignes = [...document.querySelectorAll('[data-test=resultats-client] button')];
                    lignes.sort((a, b) => solde(b) - solde(a))[0].dataset.tuto = 'client';
                });
                await page.locator('[data-tuto=client]').click();
                await page.locator('[data-test=tuile]').nth(0).click();
                await toucher(page, '[data-test=barre-panier] button:last-child');
                await page.locator('[data-test=pin] .grid').waitFor();
            },
            montrer: '[data-test=pin] > div',
            hauteur: 430,
        },
        {
            titre: 'Change-le si besoin',
            texte: 'Oublié, ou quelqu’un l’a vu ? Reviens ici et touche **Générer un nouveau PIN**. L’ancien ne marche plus.',
            aller: '/mon-pin',
            montrer: 'button[wire\\:click=generer]',
            hauteur: 400,
        },
    ],
    aRetenir: [
        'Le PIN sert sur le **PC du bar** : buquer, annuler un buquage, déclarer un fût vide.',
        'Tu peux le changer **une fois par 24 heures**, pas plus.',
        'Trois PIN faux de suite : la caisse se bloque 30 secondes, puis de plus en plus longtemps.',
    ],
    siCaCoince: [
        'La page dit « Tu auras un PIN quand un de tes rôles te donnera le droit de buquer » : demande au zident de ton bar de t’ajouter à son équipe.',
        '« Tu as déjà changé ton PIN récemment » : attends la date indiquée.',
        '« Ton PIN n’a plus la bonne longueur » : le nombre de chiffres a changé. Génère-en un nouveau.',
    ],
};
