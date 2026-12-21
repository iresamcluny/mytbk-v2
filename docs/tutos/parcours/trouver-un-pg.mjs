/** L'annuaire : chercher un PG, l'appeler, voir qui est dans un rôle. */
const champ = '[data-test=recherche-annuaire] input, input[data-test=recherche-annuaire]';

export default {
    cle: 'trouver-un-pg',
    titre: 'Trouver un PG',
    resume: 'Chercher quelqu’un dans l’annuaire, l’appeler, voir qui tient quel rôle.',
    famille: 'pg',
    ordre: 90,
    pour: 'tous les PG',
    chemin: 'menu › Annuaire',
    compte: 'tresorier.asso@example.test',
    etapes: [
        {
            titre: 'Ouvre l’annuaire',
            texte: 'Ouvre le menu et touche **Annuaire**.',
            aller: '/accueil',
            faire: async (page, { ouvrirLeMenu }) => {
                await ouvrirLeMenu(page);
            },
            montrer: '[data-flux-sidebar] a[href$="/annuaire"]',
            hauteur: 410,
        },
        {
            titre: 'Cherche',
            texte: 'Tape une buque, un nom, une fam’s ou une prom’s. La liste se met à jour toute seule.',
            astuce: 'Une fam’s exacte sort seule, dans toutes les prom’s.',
            aller: '/annuaire',
            faire: async (page, { calme }) => {
                await page.locator(champ).first().pressSequentially('93', { delay: 80 });
                await page.locator('[data-test=personne]').first().waitFor();
                await calme(page);
            },
            montrer: '[data-test=recherche-annuaire]',
            hauteur: 410,
        },
        {
            titre: 'Appelle',
            texte: 'Sur sa ligne : fam’s, prom’s, buque, nom et rôles. Touche le **téléphone** pour l’appeler.',
            astuce: 'Pas de bouton ? Il n’a pas donné son numéro, ou il le cache.',
            montrer: '[data-test=telephone]',
            hauteur: 410,
        },
        {
            titre: 'Ouvre un rôle',
            texte: 'Efface la recherche : tous les rôles sont là. Touche un rôle pour voir ses membres.',
            faire: async (page, { calme }) => {
                await page.locator(champ).first().fill('');
                await page.locator('[data-test=role]').first().waitFor();
                await calme(page);
                await page.evaluate(() => document.querySelectorAll('[data-test=role][data-ouvert] button').forEach((b) => b.click()));
                await calme(page);
            },
            montrer: '[data-test=role]:has-text("Fanfare")',
            hauteur: 410,
        },
        {
            titre: 'Lis les membres',
            texte: 'Les membres sont rangés par grade : le **chef²** en premier.',
            faire: async (page, { calme }) => {
                await page.locator('[data-test=role]:has-text("Fanfare") button').first().click();
                await page.locator('[data-test=role]:has-text("Fanfare") [data-test=membre]').first().waitFor();
                await calme(page);
            },
            montrer: '[data-test=role]:has-text("Fanfare") [data-test=groupe]',
            hauteur: 410,
        },
        {
            titre: 'Range par prom’s',
            texte: 'Touche **Prom’s** pour ranger les membres par promotion, **Grade** pour revenir.',
            faire: async (page, { calme }) => {
                await page.locator('[data-test=tri-annuaire]').getByText('Prom’s').click();
                await calme(page, 700);
            },
            montrer: '[data-test=tri-annuaire]',
            hauteur: 410,
        },
    ],
    aRetenir: [
        'Tu peux aussi taper le début d’un rôle : « fanf » trouve la Fanfare.',
        'Ton numéro est facultatif. Tu le donnes, le caches ou l’effaces dans **Mon compte › Téléphone**.',
    ],
    siCaCoince: [
        '**Rien ne correspond** : essaie le début d’un nom, une buque ou une fam’s.',
        'Trop de rôles ouverts : touche **Tout replier**.',
    ],
};
