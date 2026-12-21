/** Côté PG : suivre sa commande au service burger, de « En attente » à « Prête ». */

// Le compte de démo est aussi chef du service burger : pour montrer un vrai ticket, il passe
// derrière le comptoir (mode service), puis revient en mode PG pour le suivre comme un client.
const enService = async (page, site, calme) => {
    await page.goto(site + '/accueil');
    await page.evaluate(() => [...document.querySelectorAll('form')].find((f) => f.querySelector('input[name=membre_role_id]') && f.textContent.trim().toLowerCase().startsWith('burgers')).submit());
    await page.waitForLoadState('load');
    await calme(page);
};
const enPg = async (page, site, calme) => {
    await page.goto(site + '/service');
    await page.evaluate(() => document.querySelector('form[action$="/mode/pg"]').submit());
    await page.waitForLoadState('load');
    await calme(page);
};
/** Le compte de démo vote aux sondages obligatoires : sans ça, il ne peut pas consommer. */
const voterPartout = async (page, site, calme) => {
    await page.goto(site + '/sondages');
    const adresses = await page.evaluate(() => [...document.querySelectorAll('a[href*="/sondages/"]')].map((a) => a.href).filter((a) => /\/sondages\/\d+$/.test(a)));
    for (const adresse of adresses) {
        await page.goto(adresse);
        await calme(page);
        if (!(await page.locator('[data-test=voter]').count())) continue;
        await page.locator('[data-test=choix]').first().click();
        await page.locator('[data-test=voter]').click();
        await calme(page, 800);
    }
};
/** La cuisine fait avancer d'une étape le dernier ticket pris. */
const avancer = async (page, site, calme, colonne) => {
    await page.goto(site + '/service/commandes/cuisine');
    await page.locator(`[data-test=colonne-${colonne}] [data-test=ticket]`).last().locator('[data-test=avancer]').click();
    await calme(page, 800);
};

export default {
    cle: 'suivre-ma-commande',
    titre: 'Suivre ma commande',
    resume: 'Voir où en est ton burger, depuis ton téléphone, jusqu’à « Prête ».',
    famille: 'pg',
    ordre: 65,
    pour: 'tous les PG',
    chemin: 'Accueil › Mes commandes',
    ilFaut: 'avoir commandé au comptoir du service burger',
    compte: 'burgers@example.test',
    etapes: [
        {
            titre: 'Ouvre ton accueil',
            texte: 'Tu as commandé au comptoir ? Le bloc **Mes commandes** apparaît sur ton accueil, avec ton numéro de ticket.',
            astuce: '**En attente** : la cuisine n’a pas encore commencé.',
            faire: async (page, { site, calme, toucher }) => {
                await voterPartout(page, site, calme);
                await enService(page, site, calme);
                await page.goto(site + '/service/commandes');
                await page.locator('[data-test=recherche-client]').pressSequentially('Bacon', { delay: 60 });
                await page.locator('[data-test=resultat-client]', { hasText: 'Bacon' }).first().click();
                await page.locator('[data-test=changer-client]').waitFor();
                await page.locator('[data-test=tuile-produit]', { hasText: 'Frites' }).click();
                await page.waitForTimeout(700);
                await page.locator('[data-test=tuile-produit]', { hasText: 'Cheese' }).click();
                await page.waitForTimeout(700);
                await toucher(page, '[data-test=barre-panier] button:last-child');
                await page.locator('[data-test=message-succes]').waitFor({ state: 'attached' });
                await enPg(page, site, calme);
                await page.goto(site + '/accueil');
            },
            montrer: '[data-test=mes-commandes]',
            hauteur: 430,
        },
        {
            titre: 'Suis la préparation',
            texte: 'Le bloc se met à jour tout seul. **En préparation** : ton burger est sur le feu.',
            faire: async (page, { site, calme }) => {
                await enService(page, site, calme);
                await avancer(page, site, calme, 'a_faire');
                await enPg(page, site, calme);
                await page.goto(site + '/accueil');
            },
            montrer: '[data-test=mes-commandes] [data-test=etape]',
            hauteur: 430,
        },
        {
            titre: 'Va la chercher',
            texte: '**Prête : à retirer au comptoir** s’affiche en vert. Va au comptoir et donne ton numéro.',
            astuce: 'Tu reçois aussi une notification **Commande prête**.',
            faire: async (page, { site, calme }) => {
                await enService(page, site, calme);
                await avancer(page, site, calme, 'en_preparation');
                await enPg(page, site, calme);
                await page.goto(site + '/accueil');
            },
            montrer: '[data-test=mes-commandes] [data-test=etape]',
            hauteur: 430,
        },
        {
            titre: 'Retrouve tes commandes',
            texte: 'Touche **Tout voir** dans le bloc : la page **Mes commandes** garde toutes tes commandes, avec leur prix.',
            faire: async (page, { toucher }) => {
                await toucher(page, '[data-test=lien-mes-commandes]');
                await page.locator('[data-test=historique-commandes]').waitFor();
            },
            montrer: '[data-test=historique-commandes] [data-test=ticket-client]',
            hauteur: 300,
        },
    ],
    aRetenir: [
        'Tu ne commandes pas toi-même sur MyTBK : c’est le comptoir qui saisit ta commande.',
        'Commande annulée ? Tu es remboursé tout de suite, c’est écrit sur le ticket.',
        'S’il y a un écran dans la salle, ton numéro s’y affiche aussi quand c’est prêt.',
    ],
    siCaCoince: [
        'Pas de bloc **Mes commandes** : tu n’as rien commandé récemment, ou tu as caché ce bloc dans **Mon accueil**.',
        'Le montant buqué te semble faux : va voir le comptoir, ou conteste le buquage depuis **Mes buquages**.',
    ],
};
