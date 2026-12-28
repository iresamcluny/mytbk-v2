/** Tenir l'écran cuisine du service burger : faire avancer les tickets, ruptures, annulation, écran de la salle. */

/** L'écran se rafraîchit toutes les 5 secondes et referme les panneaux : on garde celui-ci ouvert pour la capture. */
const garderOuvert = (page, bloc) => page.evaluate((selecteur) => {
    const ouvrir = () => {
        const panneau = document.querySelector(selecteur + ' details');
        if (panneau && !panneau.open) panneau.open = true;
    };
    ouvrir();
    new MutationObserver(ouvrir).observe(document.querySelector('[data-test=cuisine]'), { subtree: true, attributes: true, childList: true });
}, bloc);

export default {
    cle: 'tenir-la-cuisine',
    titre: 'Tenir la cuisine',
    resume: 'Faire avancer les tickets du service burger, de « À faire » à « Retirée ».',
    famille: 'bar',
    droits: ['cuisine'],
    ordre: 210,
    pour: 'ceux qui sont en cuisine au service burger',
    chemin: 'mode service › Cuisine',
    ilFaut: 'un PC ou une tablette posé en cuisine',
    compte: 'burgers@example.test',
    role: 'Burgers',
    ecran: 'pc',
    etapes: [
        {
            titre: 'Lis l’écran',
            texte: '**À produire** (1) fait le total de ce qu’il reste à cuire. Dessous, un ticket avance de gauche à droite : **À faire** (2), **En préparation** (3), **Prête** (4), **Retirée** (5).',
            astuce: 'L’écran se met à jour tout seul. Le chrono passe à l’orange puis au rouge quand un ticket attend trop.',
            aller: '/service/commandes/cuisine',
            faire: async (page) => {
                await page.evaluate(() => document.querySelector('[data-test=recap]').closest('main, body').scrollIntoView());
                await page.evaluate(() => window.scrollTo(0, 90));
            },
            montrer: ['[data-test=recap] > :first-child', '[data-test=colonne-a_faire] > :first-child', '[data-test=colonne-en_preparation] > :first-child', '[data-test=colonne-prete] > :first-child', '[data-test=colonne-retiree] > :first-child'],
            hauteur: 330,
        },
        {
            titre: 'Lance un ticket',
            texte: 'Tu commences le plus vieux ticket ? Touche **Lancer**.',
            montrer: '[data-ticket="B-001"] [data-test=avancer]',
            cadrer: '[data-ticket="B-001"]',
            taille: '',
        },
        {
            titre: 'Dis qu’elle est prête',
            texte: 'Le ticket passe dans la colonne suivante. Burger fini : touche **Prête** (1). Le client est prévenu. Une erreur ? **Revenir** (2).',
            faire: async (page) => {
                await page.locator('[data-ticket="B-001"] [data-test=avancer]').click();
                await page.locator('[data-test=colonne-en_preparation] [data-ticket="B-001"]').waitFor();
            },
            montrer: ['[data-ticket="B-001"] [data-test=avancer]', '[data-ticket="B-001"] [data-test=reculer]'],
            cadrer: '[data-ticket="B-001"]',
            taille: '',
        },
        {
            titre: 'Annule un ticket',
            texte: 'Touche **Annuler** sur le ticket. Déjà en préparation ? Écris un **motif**, fais taper son **PIN** à un responsable, puis **Annuler le ticket**. Le client est remboursé.',
            faire: async (page) => {
                await page.locator('[data-ticket="B-004"] [data-test=annuler]').click();
                await page.locator('[data-test=formulaire-annulation]').waitFor();
                await page.locator('[data-test=motif]').fill('Burger tombé');
            },
            montrer: '[data-test=confirmer-annulation]',
            cadrer: '[data-test=formulaire-annulation]',
            taille: '',
        },
        {
            titre: 'Signale une rupture',
            texte: 'Tout en bas, ouvre **Ruptures de stock** et touche ce qu’il n’y a plus. Le comptoir ne peut plus le vendre. Touche de nouveau quand il y en a.',
            faire: async (page) => {
                await page.locator('[data-test=garder], [data-test=formulaire-annulation] button:has-text("Garder")').first().click();
                await page.locator('[data-test=formulaire-annulation]').waitFor({ state: 'detached' });
                await garderOuvert(page, '[data-test=ruptures]');
                await page.locator('[data-test=rupture-produit]', { hasText: 'Double' }).click();
                await page.locator('[data-test=rupture-produit][aria-pressed=true]').waitFor();
            },
            montrer: '[data-test=rupture-produit][aria-pressed=true]',
            cadrer: '[data-test=ruptures]',
        },
        {
            titre: 'Allume l’écran de la salle',
            texte: 'Ouvre **Écran des numéros prêts**, touche **Créer l’adresse de l’écran**, puis **Ouvrir** sur l’écran de la salle. Il n’affiche que les numéros prêts.',
            faire: async (page) => {
                await garderOuvert(page, '[data-test=ecran-public-reglage]');
                await page.locator('[data-test=activer-ecran]').click();
                await page.locator('[data-test=adresse-ecran]').waitFor();
            },
            montrer: '[data-test=ecran-public-reglage] a[target=_blank]',
            cadrer: '[data-test=ecran-public-reglage]',
            taille: 'demi',
        },
        {
            titre: 'Regarde l’écran de la salle',
            texte: 'Voilà ce que voient les clients : seulement les numéros des commandes prêtes.',
            faire: async (page, { site }) => {
                const adresse = await page.locator('[data-test=adresse-ecran]').inputValue();
                await page.goto(adresse.replace(/^https?:\/\/[^/]+/, site));
            },
            hauteur: 380,
            taille: 'demi',
        },
    ],
    details: [
        {
            titre: 'Couper l’écran de la salle',
            texte: 'Dans **Écran des numéros prêts**, **Couper l’écran** l’éteint. Pour le rallumer : **Créer l’adresse de l’écran**.',
        },
        {
            titre: 'Rouvrir le service',
            texte: 'Fermé trop tôt ? **Rouvrir le service** : le comptoir peut de nouveau prendre des commandes.',
        },
        {
            titre: 'Passer au comptoir',
            texte: 'En haut de l’écran, **Prendre une commande** ouvre la prise de commande sans repasser par le menu.',
        },
    ],
    aRetenir: [
        'Un appui sur le gros bouton = une étape de plus : **Lancer**, **Prête**, **Retirée**.',
        'Avant la préparation, **Annuler** suffit. Un ticket déjà **retiré** ne s’annule plus ici : vois le trésorier.',
        'Fin du service : **Fermer le service**. Le comptoir ne prend plus de commande, les tickets en cours se terminent.',
        'En partant : **Clôturer le service**. Les tickets oubliés passent dans **Retirée**, sans remboursement.',
    ],
    siCaCoince: [
        'Le panneau **Ruptures de stock** se referme tout seul quand l’écran se met à jour : rouvre-le.',
        'PIN refusé pour annuler : il faut le PIN serveur d’un responsable du service, pas celui d’un simple cuisinier.',
        'L’adresse de l’écran de la salle a circulé : **Changer l’adresse** coupe l’ancienne.',
    ],
};
