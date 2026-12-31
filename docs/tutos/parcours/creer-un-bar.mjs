const BAR = '[data-flux-card]:has-text("La Cave")';

/** Créer un bar ou un service, lui donner un poste de caisse, et lui faire prendre des commandes. */
export default {
    cle: 'creer-un-bar',
    titre: 'Créer un bar ou un service',
    resume: 'Créer un bar, lui donner un poste de caisse et, si besoin, les commandes par tickets.',
    famille: 'gestion',
    droits: ['admin_iresam', 'gerer_bars'],
    ordre: 150,
    pour: 'les admins du site',
    chemin: 'menu › Administration › Bars et caisses',
    compte: 'admin@example.test',
    etapes: [
        {
            titre: 'Ouvre Bars et caisses',
            texte: 'Ouvre le menu. Tout en bas, touche **Administration**, puis **Bars et caisses**.',
            aller: '/accueil',
            faire: async (page, { ouvrirLeMenu }) => {
                await ouvrirLeMenu(page);
                await page.locator('[data-test=menu-administration]').click();
                await page.waitForTimeout(400);
            },
            montrer: '[data-flux-sidebar] a:has-text("Bars et caisses")',
            hauteur: 430,
        },
        {
            titre: 'Crée le bar',
            texte: 'Écris son nom et choisis son **Entité** (Asso ou MP). Coche **Local avec une caisse** s’il aura un PC. Touche **Créer**.',
            aller: '/admin/pians',
            faire: async (page) => {
                await page.locator('input[wire\\:model=nom]').fill('La Cave');
                await page.getByText('Local avec une caisse').click();
            },
            montrer: ['[data-flux-field]:has(input[wire\\:model=nom])', '[data-liste]:has(select[name=entite])', '[data-flux-field]:has-text("Local avec une caisse")', 'button:has-text("Créer")'],
            hauteur: 430,
        },
        {
            titre: 'Ajoute un poste',
            texte: 'Le bar est dans la liste. Touche **Ajouter un poste** : un poste = un PC de caisse.',
            faire: async (page, { toucher, calme }) => {
                await toucher(page, 'button:has-text("Créer")');
                await page.locator(BAR).waitFor();
                await calme(page);
            },
            montrer: `${BAR} button:has-text("Ajouter un poste")`,
            hauteur: 430,
        },
        {
            titre: 'Le poste est prêt',
            texte: 'Il attend son PC. **Enregistrer un PC** donne le code à taper sur le PC du bar.',
            astuce: 'La suite : tuto «\u00a0Enregistrer le PC du bar\u00a0».',
            faire: async (page, { toucher, calme }) => {
                await toucher(page, `${BAR} button:has-text("Ajouter un poste")`);
                await page.locator(`${BAR} button:has-text("Enregistrer un PC")`).waitFor();
                await calme(page);
            },
            montrer: `${BAR} button:has-text("Enregistrer un PC")`,
            hauteur: 430,
        },
        {
            titre: 'Active les commandes',
            texte: 'Seulement pour un service à tickets (burgers…) : touche **Prend des commandes (tickets)**.',
            montrer: `${BAR} [data-test=activer-commandes]`,
            hauteur: 430,
        },
        {
            titre: 'C’est activé',
            texte: 'L’étiquette montre le premier numéro de ticket. Les tickets de ce bar commenceront par cette lettre.',
            faire: async (page, { toucher, calme }) => {
                await toucher(page, `${BAR} [data-test=activer-commandes]`);
                await page.locator(`${BAR} [data-test=service-de-commandes]`).waitFor();
                await calme(page);
            },
            montrer: `${BAR} [data-test=service-de-commandes]`,
            hauteur: 430,
        },
    ],
    aRetenir: [
        'Un bar ne sert qu’avec son rôle : crée ensuite le rôle du bar (tuto «\u00a0Créer un rôle\u00a0») en choisissant ce bar dans **Bar ou service**.',
        '**Entité** : un bar ne débite que le compte de son entité (Asso ou MP). Choisis bien, cette page ne permet pas de la changer.',
        'Avec les commandes activées, les membres du rôle qui en ont la permission voient **Commandes** et **Cuisine** dans leur menu.',
    ],
    siCaCoince: [
        '**Créer** ne fait rien : un bar porte déjà ce nom.',
        'Pas de bouton **Ajouter un poste** : touche d’abord **Ce local a une caisse**.',
    ],
};
