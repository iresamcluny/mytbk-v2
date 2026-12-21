/** Apparence : clair ou sombre, taille du texte, thème, animations. Tout est gardé dans le navigateur. */
const ICI = '[data-test=taille-du-texte]';

export default {
    cle: 'regler-l-affichage',
    titre: 'Régler l’affichage',
    resume: 'Mode sombre, texte plus grand, thème de Noël, moins d’animations : le site à ton goût.',
    famille: 'pg',
    ordre: 110,
    pour: 'tous les PG',
    chemin: 'tes initiales › Mon compte › Apparence',
    compte: 'zident.bb@example.test',
    etapes: [
        {
            titre: 'Ouvre Apparence',
            texte: 'Dans **Mon compte** (tes initiales en haut à droite), touche **Apparence**.',
            aller: '/settings/compte',
            montrer: 'a[href$="/settings/appearance"]',
            hauteur: 430,
        },
        {
            titre: 'Clair ou sombre',
            texte: 'Touche **Clair**, **Sombre**, ou **Système** pour suivre ton téléphone.',
            astuce: 'Sombre : plus doux le soir, au bar.',
            aller: '/settings/appearance',
            faire: async (page) => {
                await page.locator('ui-radio[value=dark]').first().click();
                await page.waitForTimeout(300);
            },
            montrer: '[data-flux-radio-group-segmented]:has(ui-radio[value=dark])',
            hauteur: 430,
        },
        {
            titre: 'Grossis le texte',
            texte: 'Sous **Taille du texte**, touche **Grand** ou **Très grand**. Tout le site grossit.',
            faire: async (page) => {
                await page.locator('ui-radio[value=light]').first().click();
                await page.locator(`${ICI} ui-radio[value=grand]`).click();
                await page.waitForTimeout(300);
            },
            montrer: ICI,
            hauteur: 430,
        },
        {
            titre: 'Choisis un thème',
            texte: 'Sous **Thème**, touche **Noël** : sapin, baie et or, et un petit décor.',
            faire: async (page) => {
                await page.locator(`${ICI} ui-radio[value=normal]`).click();
                await page.locator('[data-test=theme] ui-radio[value=noel]').click();
                await page.waitForTimeout(400);
            },
            montrer: '[data-test=theme]',
            hauteur: 430,
        },
        {
            titre: 'Calme les animations',
            texte: 'Ça bouge trop ? Sous **Animations**, touche **Réduites**.',
            faire: async (page) => {
                await page.locator('[data-test=animations] ui-radio[value=reduit]').click();
                await page.waitForTimeout(300);
            },
            montrer: '[data-test=animations]',
            hauteur: 430,
        },
        {
            titre: 'C’est déjà fait',
            texte: 'Pas de bouton **Enregistrer** : tout change tout de suite, sur tout le site.',
            aller: '/accueil',
            hauteur: 430,
        },
    ],
    details: [
        {
            titre: 'Ma caisse',
            texte: 'Tu sers au bar ? En bas d’**Apparence**, **Ma caisse** affiche ou cache **« Comme d’habitude »** et **« En ce moment »** dans la caisse. Là, touche **Enregistrer**.',
            aller: '/settings/appearance',
            faire: async (page) => {
                await page.evaluate(() => {
                    localStorage.removeItem('mytbk.theme');
                    delete document.documentElement.dataset.theme;
                });
            },
            montrer: '[data-test=preferences-caisse]',
            cadrer: '[data-test=preferences-caisse]',
        },
    ],
    aRetenir: [
        'Ces réglages restent sur **ce téléphone** (ou ce PC) : refais-les sur chaque appareil.',
        'Le thème ne change rien à la caisse ni au mode service.',
    ],
    siCaCoince: [
        'Le texte grossi déborde sur une page : reviens à **Normal** et signale la page à l’I-Resam.',
        'Pas de bloc **Ma caisse** : il n’apparaît que si tu sers dans un bar.',
    ],
};
