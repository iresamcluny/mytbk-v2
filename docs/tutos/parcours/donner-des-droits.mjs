/**
 * Une fenêtre (« Modifier le niveau ») passe devant tout le reste de la page : le repère du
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

const COMMANDES = 'Prendre les commandes du service (tickets, comptoir)';

/** Donner une permission à un niveau d'un rôle, et ajouter un membre au rôle. */
export default {
    cle: 'donner-des-droits',
    titre: 'Donner des droits',
    resume: 'Donner une permission à un niveau d’un rôle, et ajouter un membre au rôle.',
    famille: 'gestion',
    droits: ['chef'],
    ordre: 140,
    pour: 'les admins du site, et le chef² pour son rôle',
    chemin: 'menu › Administration › Rôles › le rôle',
    compte: 'admin@example.test',
    etapes: [
        {
            titre: 'Ouvre le rôle',
            texte: 'Dans **Rôles**, touche le nom du rôle.',
            astuce: 'Chef² : passe en mode service et touche **Gérer le rôle**.',
            aller: '/admin/roles',
            montrer: 'table a:text-is("bb")',
            hauteur: 430,
        },
        {
            titre: 'Autorise la permission',
            texte: 'Admin seulement. Tout en bas, ouvre la section, coche la permission et touche **Enregistrer**.',
            faire: async (page, { toucher, calme }) => {
                await toucher(page, 'table a:text-is("bb")');
                await page.waitForURL(/\/roles\/\d+/);
                await calme(page, 600);
                const formulaire = page.locator('form[wire\\:submit=enregistrerPermissionsAutorisees]');
                await formulaire.getByText('Caisse et service').click();
                await formulaire.getByText(COMMANDES, { exact: true }).click();
                await calme(page);
                // La case en haut de l'écran : le bouton Enregistrer, plus bas, entre dans la même capture.
                await formulaire.getByText(COMMANDES, { exact: true }).evaluate((e) => window.scrollBy(0, e.getBoundingClientRect().top - 96));
            },
            montrer: [`form[wire\\:submit=enregistrerPermissionsAutorisees] [data-flux-field]:has(:text-is("${COMMANDES}"))`, 'form[wire\\:submit=enregistrerPermissionsAutorisees] button[type=submit]'],
            hauteur: 525,
        },
        {
            titre: 'Ouvre le niveau',
            texte: 'Remonte à **Niveaux**. Touche **Modifier** sur le niveau qui doit recevoir la permission.',
            faire: async (page, { toucher, calme }) => {
                await toucher(page, 'form[wire\\:submit=enregistrerPermissionsAutorisees] button[type=submit]');
                await calme(page, 900);
            },
            montrer: 'li:has-text("motiv\'ss") button:has-text("Modifier")',
            hauteur: 430,
        },
        {
            titre: 'Coche et enregistre',
            texte: 'Coche la permission, puis touche **Enregistrer**. Tous les membres du niveau l’ont tout de suite.',
            faire: async (page, { toucher, calme }) => {
                await toucher(page, 'li:has-text("motiv\'ss") button:has-text("Modifier")');
                await repereDevantLaFenetre(page);
                const fenetre = page.locator('dialog[open]');
                await fenetre.getByText('Consos et stock').click();
                await fenetre.getByText('Argent').click();
                await fenetre.getByText(COMMANDES, { exact: true }).click();
                await calme(page);
            },
            montrer: [`dialog[open] [data-flux-field]:has(:text-is("${COMMANDES}"))`, 'dialog[open] button[type=submit]'],
            hauteur: 500,
        },
        {
            titre: 'Ajoute un membre',
            texte: 'Dans **Ajouter un PG**, tape son nom et touche sa ligne. Choisis son **Niveau**, puis touche **Ajouter**.',
            faire: async (page, { toucher, calme }) => {
                await toucher(page, 'dialog[open] button[type=submit]');
                await calme(page, 900);
                await page.locator('input[wire\\:model\\.live\\.debounce\\.300ms=recherche]').pressSequentially('cas', { delay: 60 });
                await page.locator('button[wire\\:click^=choisirPg]').first().waitFor();
                await page.locator('button[wire\\:click^=choisirPg]').first().click();
                await calme(page);
                await page.locator('select[name=niveauPourNouveau]').selectOption({ label: 'motiv\'ss' });
            },
            montrer: ['[data-flux-field]:has(input[wire\\:model\\.live\\.debounce\\.300ms=recherche])', '[data-liste]:has(select[name=niveauPourNouveau])', 'form[wire\\:submit=ajouterMembre] button[type=submit]'],
            hauteur: 430,
        },
        {
            titre: 'Reprends la main',
            texte: 'Un chef² pose problème ? Admin\u00a0: touche **Retirer la gestion déléguée au chef²**. Seuls les admins gèrent alors ce rôle.',
            faire: async (page, { toucher, calme }) => {
                await toucher(page, 'form[wire\\:submit=ajouterMembre] button[type=submit]');
                await calme(page, 900);
                // Le nouveau membre doit être dans la liste : sinon le tuto décrirait un geste qui ne marche pas.
                await page.locator('table tbody tr:has-text("Castor")').first().waitFor();
            },
            montrer: 'button:has-text("Retirer la gestion déléguée au chef²")',
            hauteur: 430,
        },
    ],
    aRetenir: [
        'Deux étages : le **rôle** autorise une permission (son maximum), puis un **niveau** la donne à ses membres.',
        'Un chef² ne donne que les permissions qu’il a lui-même. Celles avec un cadenas : seul un admin les donne.',
        'Changer quelqu’un de niveau : la liste à côté de son nom, dans **Membres**. L’enlever : **Retirer**.',
    ],
    siCaCoince: [
        'La permission n’est pas dans **Modifier le niveau** : elle n’est pas autorisée pour ce rôle. Demande à un admin (étape 2).',
        '« … est déjà dans ce rôle. » : ne l’ajoute pas une deuxième fois, change son niveau dans **Membres**.',
        'Toute une promo à ajouter : juste en dessous, **Ajouter plusieurs PG, ou une promo entière**.',
    ],
};
