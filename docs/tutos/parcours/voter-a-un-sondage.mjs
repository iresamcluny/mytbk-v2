/**
 * Voter à un sondage, lire les résultats, et se débloquer après un vote obligatoire oublié.
 * Le compte de démo choisi n'a pas voté au sondage obligatoire déjà clos : il est bloqué
 * (c'est ce que montrent les étapes 5 et 6).
 */
export default {
    cle: 'voter-a-un-sondage',
    titre: 'Voter à un sondage',
    resume: 'Donner ton avis en deux touches, et ne jamais te retrouver bloqué au bar.',
    famille: 'pg',
    ordre: 80,
    pour: 'tous les PG',
    chemin: 'menu › Sondages',
    compte: 'burgers.cuisine@example.test',
    etapes: [
        {
            titre: 'Ouvre Sondages',
            texte: 'Ouvre le menu et touche **Sondages**. Le chiffre dit combien t’attendent.',
            aller: '/accueil',
            faire: async (page, { ouvrirLeMenu }) => {
                await ouvrirLeMenu(page);
            },
            montrer: '[data-test=menu-sondages]',
            hauteur: 410,
        },
        {
            titre: 'Choisis un sondage',
            texte: 'Sous **À voter**, touche le sondage.',
            astuce: 'L’étiquette **Obligatoire** : celui-là, ne l’oublie pas.',
            aller: '/sondages',
            montrer: '[data-test=sondage-a-voter]:has-text("soirées")',
            hauteur: 410,
        },
        {
            titre: 'Vote',
            texte: 'Coche ta ou tes réponses (1), puis touche **Voter** (2).',
            astuce: 'En haut : **Vote public** (on voit ton choix) ou **Vote anonyme**.',
            faire: async (page) => {
                await page.locator('[data-test=sondage-a-voter]:has-text("soirées")').click();
                await page.locator('[data-test=vote]').waitFor();
                await page.locator('[data-test=vote]').getByText('Karaoké').click();
                await page.locator('[data-test=vote]').getByText('Blind test').click();
            },
            montrer: ['[data-test=vote] [data-flux-checkbox-group], [data-test=vote] ui-checkbox-group', '[data-test=voter]'],
            hauteur: 410,
        },
        {
            titre: 'Lis les résultats',
            texte: 'Ton vote est pris. Les **Résultats** s’affichent, tout de suite ou à la clôture selon le sondage.',
            faire: async (page) => {
                await page.locator('[data-test=voter]').click();
                await page.locator('[data-test=resultats]').waitFor();
            },
            montrer: '[data-test=resultats]',
            hauteur: 410,
        },
        {
            titre: 'Vote oublié = bloqué',
            texte: 'Un sondage **Obligatoire** est clos sans ton vote ? Plus de conso. Il t’attend en bas de la page, sous **Terminés**.',
            aller: '/sondages',
            montrer: '[data-test=bloque]',
            hauteur: 410,
        },
        {
            titre: 'Débloque-toi',
            texte: 'Choisis une réponse (1) et touche **Voter** (2) : tu es débloqué tout de suite.',
            faire: async (page) => {
                await page.locator('[data-test=termines] a:has-text("pas voté")').first().click();
                await page.locator('[data-test=vote-tardif]').waitFor();
                await page.locator('[data-test=vote]').getByText('Samedi').click();
            },
            montrer: ['[data-test=vote] [data-flux-radio-group], [data-test=vote] ui-radio-group', '[data-test=voter]'],
            hauteur: 410,
        },
    ],
    details: [
        {
            titre: 'Revoir un vote',
            texte: '**En cours, tu as voté** garde les sondages où tu as répondu : touche-en un pour suivre les résultats.',
            aller: '/sondages',
            cadrer: '[data-test=en-cours]',
        },
        {
            titre: 'Le rappel de l’accueil',
            texte: 'Un cadre en haut de l’accueil liste les sondages à voter : touche un titre pour voter tout de suite.',
        },
    ],
    aRetenir: [
        'Tant qu’un sondage obligatoire est ouvert, tu consommes normalement. Le blocage tombe à la clôture, pour ceux qui n’ont pas voté.',
        'Bloqué : ni caisse, ni commande de burger, ni micromarché. Un vote, et c’est reparti.',
        'Un vote anonyme ne se change pas. Un vote public se change seulement si le bouton **Changer mon vote** est là.',
    ],
    siCaCoince: [
        'Au bar, le serveur te dit **Sondage à voter** : ouvre **Sondages** sur ton téléphone, vote, puis redemande ta conso.',
        'En stage ou en mobilité : demande à ceux qui publient les sondages de te dispenser.',
    ],
};
