/**
 * Une fenêtre (« Nouveau rôle », « Nouveau niveau ») passe devant tout le reste de la page : le repère du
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

/** Créer un rôle, lui donner un premier chef², puis un niveau pour ses membres. */
export default {
    cle: 'creer-un-role',
    titre: 'Créer un rôle',
    resume: 'Créer le rôle d’un bar ou d’une équipe, nommer son chef² et créer ses niveaux.',
    famille: 'gestion',
    droits: ['admin_iresam', 'gerer_roles'],
    ordre: 130,
    pour: 'les admins du site',
    chemin: 'menu › Administration › Rôles',
    compte: 'admin@example.test',
    etapes: [
        {
            titre: 'Touche Nouveau rôle',
            texte: 'Dans le menu, ouvre **Administration**, puis **Rôles**. Touche **Nouveau rôle**.',
            aller: '/admin/roles',
            montrer: 'button:has-text("Nouveau rôle")',
            hauteur: 430,
        },
        {
            titre: 'Nomme le rôle',
            texte: 'Écris son **Nom**. Si c’est l’équipe d’un bar, choisis le **Bar ou service**.',
            astuce: 'Entité : seulement pour un rôle de trésorerie (Asso ou MP).',
            faire: async (page, { toucher }) => {
                await toucher(page, 'button:has-text("Nouveau rôle")');
                await repereDevantLaFenetre(page);
                const fenetre = page.locator('dialog[open]');
                await fenetre.locator('input[wire\\:model=nom]').fill('C-vis');
                await fenetre.locator('select[name=piansId]').selectOption({ label: 'C-vis' });
            },
            montrer: ['dialog[open] [data-flux-field]:has(input[wire\\:model=nom])', 'dialog[open] [data-liste]:has(select[name=piansId])'],
            hauteur: 430,
        },
        {
            titre: 'Coche ses permissions',
            texte: 'Coche tout ce que ce rôle aura le droit de faire, **au maximum**.',
            astuce: 'Le cadenas : une permission que seul un admin peut donner.',
            faire: async (page) => {
                const fenetre = page.locator('dialog[open]');
                for (const droit of ['Buquer', 'Gérer les serveurs', 'Modifier la liste des consos et les groupes', 'Gérer le stock', 'Voir les stats']) {
                    await fenetre.getByText(droit, { exact: true }).click();
                }
            },
            montrer: 'dialog[open] [data-flux-field]:has(:text-is("Buquer"))',
            hauteur: 430,
        },
        {
            titre: 'Nomme son chef²',
            texte: 'Dans **Premier chef²**, tape sa buque ou son nom et touche sa ligne. Puis touche **Créer le rôle**.',
            faire: async (page) => {
                const fenetre = page.locator('dialog[open]');
                await fenetre.locator('input[wire\\:model\\.live\\.debounce\\.300ms=rechercheChef]').pressSequentially('bis', { delay: 60 });
                await fenetre.locator('button[wire\\:click^=choisirChef]').first().waitFor();
            },
            montrer: ['dialog[open] button[wire\\:click^=choisirChef] >> nth=0', 'dialog[open] button[type=submit]'],
            hauteur: 430,
        },
        {
            titre: 'Le rôle est créé',
            texte: 'Tu arrives sur sa page. Le chef² est déjà membre, au niveau **chef²**.',
            faire: async (page, { toucher, calme }) => {
                await toucher(page, 'dialog[open] button[wire\\:click^=choisirChef]');
                await calme(page);
                await toucher(page, 'dialog[open] button[type=submit]');
                await page.waitForURL(/\/roles\/\d+/);
                await calme(page, 600);
            },
            montrer: 'table tbody tr',
            hauteur: 430,
        },
        {
            titre: 'Ajoute un niveau',
            texte: 'Un niveau = un groupe de membres avec les mêmes droits. Plus bas, touche **Nouveau niveau**.',
            montrer: 'button:has-text("Nouveau niveau")',
            hauteur: 430,
        },
        {
            titre: 'Règle le niveau',
            texte: 'Écris son **Nom**, coche ses permissions, puis touche **Enregistrer**.',
            astuce: 'Il reste à ajouter les membres : tuto «\u00a0Donner des droits\u00a0».',
            faire: async (page, { toucher, calme }) => {
                await toucher(page, 'button:has-text("Nouveau niveau")');
                await repereDevantLaFenetre(page);
                const fenetre = page.locator('dialog[open]');
                await fenetre.locator('input[wire\\:model=nomNiveau]').fill('serveur');
                await fenetre.getByText('Consos et stock').click();
                await fenetre.getByText('Buquer', { exact: true }).click();
                await calme(page);
            },
            montrer: ['dialog[open] [data-flux-field]:has(input[wire\\:model=nomNiveau])', 'dialog[open] [data-flux-field]:has(:text-is("Buquer"))', 'dialog[open] button[type=submit]'],
            hauteur: 610,
        },
    ],
    aRetenir: [
        'Les permissions cochées à la création sont le **maximum** du rôle. Chaque niveau en reçoit tout ou une partie.',
        'Le chef² gère ensuite son rôle tout seul : il crée ses niveaux et ajoute ses membres.',
        'Les membres retrouvent le rôle dans le menu, tout en haut, sous **Mode PG** : c’est le mode service.',
    ],
    siCaCoince: [
        '« Choisis le premier chef² du rôle. » : tu as tapé un nom sans toucher sa ligne dans la liste.',
        'Le bar n’est pas dans **Bar ou service** : crée-le d’abord (tuto «\u00a0Créer un bar\u00a0»).',
        'Une permission manque dans **Nouveau niveau** : elle n’est pas autorisée pour ce rôle. Coche-la tout en bas de la page du rôle.',
    ],
};
