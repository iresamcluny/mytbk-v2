/** Créer un groupe (promo, événement), y ranger un PG, et agir sur tout le groupe d'un coup. */
export default {
    cle: 'gerer-les-groupes',
    titre: 'Gérer les groupes et les prom’s',
    resume: 'Créer un groupe, y ranger des PG, puis agir sur tout le groupe d’un coup.',
    famille: 'gestion',
    droits: ['gerer_comptes'],
    ordre: 120,
    pour: 'les admins du site',
    chemin: 'menu › Administration › Groupes',
    compte: 'admin@example.test',
    etapes: [
        {
            titre: 'Ouvre Groupes',
            texte: 'Ouvre le menu. Tout en bas, touche **Administration**, puis **Groupes**.',
            aller: '/accueil',
            faire: async (page, { ouvrirLeMenu }) => {
                await ouvrirLeMenu(page);
                await page.locator('[data-test=menu-administration]').click();
                await page.waitForTimeout(400);
            },
            montrer: '[data-flux-sidebar] a:has-text("Groupes")',
            hauteur: 430,
        },
        {
            titre: 'Crée un groupe',
            texte: 'Écris son nom, choisis son **Type** (Promotion, Événement ou Libre), puis touche **Créer**.',
            aller: '/admin/groupes',
            faire: async (page) => {
                await page.getByLabel('Nouveau groupe').fill('Gala 2027');
                await page.locator('select[name=type]').selectOption('evenement');
            },
            montrer: ['[data-flux-field]:has-text("Nouveau groupe")', '[data-liste]:has(select[name=type])', 'button:has-text("Créer")'],
            hauteur: 430,
        },
        {
            titre: 'Il est dans la liste',
            texte: 'Le groupe est vide pour l’instant. Touche son nom pour voir ses PG.',
            faire: async (page, { toucher, calme }) => {
                await toucher(page, 'button:has-text("Créer")');
                await page.locator('a:has-text("Gala 2027")').waitFor();
                await calme(page);
            },
            montrer: 'tr:has(a:has-text("Gala 2027"))',
            hauteur: 430,
        },
        {
            titre: 'Range un PG dedans',
            texte: 'Ouvre la fiche du PG (**Comptes PG**). Dans **Groupes**, choisis le groupe et touche **Ajouter**.',
            astuce: 'Toute une promo : remplis la colonne Groupe du fichier d’import.',
            aller: '/admin/pg',
            faire: async (page, { toucher, calme }) => {
                await toucher(page, 'table a.underline');
                await page.locator('select[name=groupeAAjouter]').waitFor({ state: 'attached' });
                await calme(page);
                await page.locator('select[name=groupeAAjouter]').selectOption({ label: 'Gala 2027' });
            },
            montrer: ['[data-liste]:has(select[name=groupeAAjouter])', 'button:has-text("Ajouter")'],
            hauteur: 430,
        },
        {
            titre: 'Agis sur tout le groupe',
            texte: 'Reviens dans **Groupes** et touche **Actions groupées** sur la ligne du groupe.',
            aller: '/admin/groupes',
            montrer: 'tr:has(a:has-text("Promo 223")) button:has-text("Actions groupées")',
            hauteur: 430,
        },
        {
            titre: 'Choisis l’action',
            texte: 'Écris le **Motif**, puis **Désactiver** ou **Réactiver tout le groupe**. Ou choisis un rôle et touche **Ajouter au rôle**.',
            faire: async (page, { toucher, calme }) => {
                await toucher(page, 'tr:has(a:has-text("Promo 223")) button:has-text("Actions groupées")');
                await page.locator('button:has-text("Désactiver tout le groupe")').waitFor();
                await calme(page);
                await page.getByLabel('Motif').fill('Fin de scolarité de la promo');
            },
            montrer: ['[data-flux-field]:has-text("Motif")', 'button:has-text("Désactiver tout le groupe")', 'button:has-text("Ajouter au rôle")'],
            hauteur: 520,
        },
    ],
    aRetenir: [
        'Un PG peut être dans plusieurs groupes. Pour l’en sortir : la croix à côté du nom du groupe, sur sa fiche.',
        '**Désactiver tout le groupe** sert en fin d’année, pour la promo qui part : ses PG ne peuvent plus se connecter. **Réactiver** fait l’inverse.',
        '**Ajouter au rôle** n’ajoute que les comptes actifs du groupe.',
    ],
    siCaCoince: [
        '**Créer** ne fait rien : ce nom de groupe existe déjà. Choisis-en un autre.',
        '**Désactiver** ou **Réactiver** ne fait rien : le **Motif** est obligatoire.',
    ],
};
