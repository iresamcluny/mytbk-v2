/**
 * Entoure à la main un élément que le repère du script ne peut pas atteindre :
 * un menu déroulant s'affiche au-dessus de tout, repère compris.
 */
const entourer = (element) => {
    element.style.outline = '3px solid #c2327f';
    element.style.outlineOffset = '2px';
    element.style.borderRadius = '10px';
    element.style.boxShadow = '0 0 0 6px rgba(194, 50, 127, 0.22)';
};

/** Les premiers pas d'un PG : se connecter, lire l'accueil, trouver le menu et Mon compte. */
export default {
    cle: 'premiers-pas',
    titre: 'Faire ses premiers pas',
    resume: 'Te connecter, lire tes soldes et trouver le menu et **Mon compte**.',
    famille: 'pg',
    ordre: 10,
    pour: 'tous les PG',
    chemin: 'Accueil',
    ilFaut: 'ton mail et ton mot de passe',
    etapes: [
        {
            titre: 'Connecte-toi',
            texte: 'Tape ton mail et ton mot de passe, puis touche **Se connecter**.',
            astuce: 'La première fois, le site te fait lire et accepter la charte.',
            aller: '/login',
            faire: async (page) => {
                await page.fill('input[type=email]', 'tresorier.asso@example.test');
                await page.fill('input[type=password]', 'password');
            },
            montrer: 'button[type=submit]',
            hauteur: 410,
        },
        {
            titre: 'Lis tes soldes',
            texte: 'L’accueil montre ce qu’il te reste : compte **Asso** (1) et compte **MP** (2).',
            astuce: 'Asso : les bars de l’asso. MP : le bar MP.',
            faire: async (page, { calme }) => {
                await Promise.all([page.waitForNavigation(), page.click('button[type=submit]')]);
                await calme(page);
                if (page.url().includes('/charte/accepter')) {
                    await page.locator('[data-test=accepter-charte]').click();
                    await page.waitForURL((adresse) => !adresse.pathname.includes('/charte/'));
                    await calme(page);
                }
                for (let i = 0; i < 5 && page.url().includes('/annonces/a-lire'); i++) {
                    await page.locator('[data-test=jai-lu]').first().click();
                    await calme(page);
                }
            },
            montrer: ['[data-test=compte-1]', '[data-test=compte-2]'],
            hauteur: 410,
        },
        {
            titre: 'Relis tes mouvements',
            texte: 'Sous les soldes : tes **Derniers mouvements**. En rouge ce qui sort, en vert ce qui rentre.',
            astuce: 'La liste déroulante trie par bar.',
            montrer: '[data-test=bloc-mouvements]',
            hauteur: 410,
        },
        {
            titre: 'Ouvre le menu',
            texte: 'Touche les **deux traits** en haut à gauche : toutes les pages du site sont là.',
            faire: async (page) => {
                await page.evaluate(() => window.scrollTo(0, 0));
            },
            montrer: 'header button',
            hauteur: 410,
        },
        {
            titre: 'Choisis une page',
            texte: 'Touche une ligne pour y aller. Tout en bas, **Tutos** range les tutos comme celui-ci.',
            faire: async (page, { ouvrirLeMenu }) => {
                await ouvrirLeMenu(page);
            },
            hauteur: 410,
        },
        {
            titre: 'Trouve Mon compte',
            texte: 'Ferme le menu. Touche tes **initiales** en haut à droite, puis **Mon compte**.',
            astuce: 'C’est aussi là que tu te déconnectes.',
            aller: '/accueil',
            faire: async (page, { trouver }) => {
                await page.locator('header [data-flux-profile]').click();
                await (await trouver(page, '[data-flux-menu] a[href$="/settings/compte"]')).evaluate(entourer);
            },
            hauteur: 410,
        },
    ],
    details: [
        {
            titre: 'Plus de mouvements',
            texte: 'Sous tes mouvements, **Afficher plus** en montre d’autres, plus anciens.',
            aller: '/accueil',
            montrer: '[data-test=afficher-plus]',
            cadrer: '[data-test=afficher-plus] >> xpath=..',
        },
        {
            titre: 'Ce que tu as bu',
            texte: 'Sous chaque solde : ce que tu as consommé depuis la refonte, en euros et en litres.',
            montrer: '[data-test=consomme-1]',
            cadrer: '[data-test=compte-1]',
        },
        {
            titre: 'Un sondage à voter',
            texte: 'Un cadre en haut de l’accueil te rappelle les sondages à voter. Touche le titre pour voter.',
            cadrer: '[data-test=rappel-a-voter]',
        },
        {
            titre: 'Ton accueil à toi',
            texte: 'Tout en bas, **Personnaliser mon accueil** met tes pages préférées en haut (tuto « Personnaliser mon accueil »).',
        },
    ],
    aRetenir: [
        'Un solde en rouge = tu es en negat’ss : recharge vite.',
        'Les deux comptes ne se mélangent jamais : un bar ne débite que le sien.',
        'Sur chaque page, la flèche **‹** en haut te ramène à la page d’avant.',
        'Le petit **i** à côté d’un titre explique la page et donne son tuto.',
    ],
    siCaCoince: [
        'Mot de passe oublié : touche **Mot de passe oublié ?** sur la page de connexion, un lien arrive par mail.',
        'Pas de compte, ou compte bloqué : vois l’I-Resam.',
    ],
};
