/**
 * Une fenêtre (« Nouveau compte ») passe devant tout le reste de la page : le repère du
 * générateur, posé dans la page, resterait caché derrière. On le fait passer devant elle
 * (popover = même couche que la fenêtre), sans changer sa place ni son dessin.
 */
const repereDevantLaFenetre = (page) =>
    page.evaluate(() => {
        new MutationObserver(() => {
            if (!document.querySelector('dialog[open]')) return;
            document.querySelectorAll('body > .tuto-repere:not([popover]), body > .tuto-pastille:not([popover])').forEach((e) => {
                const pastille = e.classList.contains('tuto-pastille');
                Object.assign(e.style, { margin: '0', right: 'auto', bottom: 'auto', padding: '0', overflow: 'visible' }, pastille ? { border: '0' } : { background: 'transparent' });
                e.popover = 'manual';
                e.showPopover();
            });
        }).observe(document.body, { childList: true });
    });

/** Créer le compte d'un PG, puis le bloquer (ZK), le désactiver ou le réactiver depuis sa fiche. */
export default {
    cle: 'creer-un-compte-pg',
    titre: 'Créer et gérer le compte d’un PG',
    resume: 'Créer un compte, ouvrir la fiche d’un PG, le bloquer (ZK), le désactiver ou le réactiver.',
    famille: 'gestion',
    droits: ['gerer_comptes'],
    ordre: 100,
    pour: 'les admins du site',
    chemin: 'menu › Administration › Comptes PG',
    compte: 'admin@example.test',
    etapes: [
        {
            titre: 'Ouvre Comptes PG',
            texte: 'Ouvre le menu. Tout en bas, touche **Administration**, puis **Comptes PG**.',
            aller: '/accueil',
            faire: async (page, { ouvrirLeMenu }) => {
                await ouvrirLeMenu(page);
                await page.locator('[data-test=menu-administration]').click();
                await page.waitForTimeout(400);
            },
            montrer: '[data-flux-sidebar] a:has-text("Comptes PG")',
            hauteur: 430,
        },
        {
            titre: 'Touche Nouveau compte',
            texte: 'La liste de tous les PG s’affiche. Touche **Nouveau compte**.',
            aller: '/admin/pg',
            montrer: 'button:has-text("Nouveau compte")',
            hauteur: 430,
        },
        {
            titre: 'Remplis et crée',
            texte: '**Prénom**, **Nom** et **Mail** sont obligatoires. Touche **Créer**.',
            astuce: 'Le PG reçoit un mail pour choisir son mot de passe.',
            faire: async (page, { toucher }) => {
                await toucher(page, 'button:has-text("Nouveau compte")');
                await repereDevantLaFenetre(page);
                const fenetre = page.locator('dialog[open], [data-modal="nouveau-compte"]').first();
                await fenetre.getByLabel('Prénom').fill('Camille');
                await fenetre.getByLabel('Nom', { exact: true }).fill('Tutoriel');
                await fenetre.getByLabel('Buque').fill('Pinson');
                await fenetre.getByLabel('Fam\'s').fill('42');
                await fenetre.getByLabel('Promo').fill('226');
                await fenetre.getByLabel('Tabagn\'s').fill('Cl');
                await fenetre.getByLabel('Mail').fill('camille.tutoriel@example.test');
            },
            montrer: 'dialog[open] button[type=submit]',
            hauteur: 560,
        },
        {
            titre: 'Ouvre sa fiche',
            texte: 'Cherche le PG par sa buque, sa fam’s ou son nom, puis touche sa ligne soulignée.',
            faire: async (page, { toucher, calme }) => {
                await toucher(page, 'dialog[open] button[type=submit]');
                await calme(page, 800);
                await page.locator('input[placeholder^="Buque"]').pressSequentially('Tutoriel', { delay: 40 });
                await page.locator('a:has-text("Pinson")').first().waitFor();
            },
            montrer: 'a:has-text("Pinson")',
            hauteur: 430,
        },
        {
            titre: 'Change son état',
            texte: 'Dans **État du compte**, choisis **Désactivé**, écris le **Motif**, puis touche **Changer l’état**.',
            faire: async (page, { toucher, calme }) => {
                await toucher(page, 'a:has-text("Pinson")');
                await page.locator('text=État du compte').first().waitFor();
                await calme(page);
                await page.locator('select[name=nouvelEtat]').selectOption('desactive');
                await page.getByLabel('Motif').first().fill('Départ de l’école');
            },
            montrer: ['[data-liste]:has(select[name=nouvelEtat])', 'button:has-text("Changer l’état")'],
            hauteur: 430,
        },
        {
            titre: 'C’est noté',
            texte: 'L’étiquette à côté du nom change. Pour le réactiver : même geste, avec **Actif**.',
            faire: async (page, { toucher, calme }) => {
                await toucher(page, 'button:has-text("Changer l’état")');
                await calme(page, 800);
            },
            montrer: '[data-flux-badge]:has-text("Désactivé")',
            hauteur: 430,
        },
    ],
    aRetenir: [
        '**Désactivé** : le PG ne peut plus se connecter ni être buqué. Pour bloquer seulement son compte Asso ou MP, utilise **Blocage (ZK)**, juste à côté : il se connecte encore, pour recharger.',
        'Un compte ne se supprime jamais : on le désactive. Chaque changement est gardé dans l’**Historique**, en bas de la fiche.',
        'Sur la fiche, tu peux aussi **Ouvrir le compte MP**, ranger le PG dans un groupe ou le passer en sans alcool.',
    ],
    siCaCoince: [
        'Le compte ne se crée pas : ce mail est déjà pris par un autre PG. Cherche-le dans la liste.',
        '**Changer l’état** ne fait rien : le **Motif** est obligatoire.',
        'Beaucoup de comptes à créer d’un coup : utilise **Importer (CSV)** (tuto «\u00a0Importer des comptes\u00a0»).',
    ],
};
