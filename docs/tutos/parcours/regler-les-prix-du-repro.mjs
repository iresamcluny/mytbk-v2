/** Régler la grille de prix du Repro (photocopies du zapointe). */

/**
 * Préparation : les fausses données n'ont pas de compte à adresse fixe pour le zapointe.
 * Un admin (dans une autre fenêtre) ajoute donc le compte de démo au rôle « zapointe »,
 * au niveau chef², puis ce compte passe en mode service dans ce rôle.
 */
async function passerAuZapointe(page, site) {
    const contexte = await page.context().browser().newContext({ viewport: { width: 1180, height: 900 }, locale: 'fr-FR' });
    const admin = await contexte.newPage();
    await admin.goto(site + '/login');
    await admin.fill('input[type=email]', 'admin@example.test');
    await admin.fill('input[type=password]', 'password');
    await Promise.all([admin.waitForNavigation(), admin.click('button[type=submit]')]);
    await admin.waitForLoadState('networkidle');
    if (admin.url().includes('/charte/accepter')) {
        await admin.locator('[data-test=accepter-charte]').click();
        await admin.waitForURL((adresse) => !adresse.pathname.includes('/charte/'));
    }
    await admin.goto(site + '/admin/roles');
    await admin.locator('a.underline', { hasText: /^zapointe$/ }).click();
    await admin.waitForURL(/\/roles\/\d+/);
    await admin.waitForLoadState('networkidle');
    await admin.getByLabel('Ajouter un PG').pressSequentially('Zizou', { delay: 40 });
    await admin.locator('button.underline', { hasText: 'Zizou' }).first().click();
    await admin.waitForLoadState('networkidle');
    // La liste déroulante du site garde un vrai <select> caché : on le règle directement.
    await admin.evaluate(() => {
        const liste = document.querySelector('select[wire\\:model=niveauPourNouveau]');
        liste.value = [...liste.options].find((o) => o.textContent.trim().startsWith('chef'))?.value ?? liste.options[1].value;
        liste.dispatchEvent(new Event('input', { bubbles: true }));
        liste.dispatchEvent(new Event('change', { bubbles: true }));
    });
    await admin.getByRole('button', { name: 'Ajouter', exact: true }).click();
    await admin.locator('table', { hasText: 'Zizou' }).waitFor();
    await contexte.close();

    await page.goto(site + '/accueil');
    await page.evaluate(() => [...document.querySelectorAll('form')].filter((f) => f.querySelector('input[name=membre_role_id]')).find((f) => f.textContent.trim().toLowerCase().startsWith('zapointe')).submit());
    await page.waitForLoadState('load');
}

const prix = (cle) => `[data-test=prix-${cle}]`;

export default {
    cle: 'regler-les-prix-du-repro',
    titre: 'Régler les prix du Repro',
    resume: 'Fixer le prix d’une photocopie selon le format, la couleur et le recto-verso.',
    famille: 'bar',
    droits: ['gerer_produits'],
    ordre: 80,
    pour: 'le zident du zapointe',
    chemin: 'mode service › Prix du Repro',
    compte: 'zident.bb@example.test',
    etapes: [
        {
            titre: 'Ouvre Prix du Repro',
            texte: 'En mode service, dans tes outils, touche **Prix du Repro**.',
            faire: async (page, { site, calme }) => {
                await passerAuZapointe(page, site);
                await page.goto(site + '/service');
                await calme(page);
            },
            montrer: '[data-test=ouvrir-repro]',
            hauteur: 430,
        },
        {
            titre: 'Écris le prix d’une feuille',
            texte: 'Pour chaque format (**A5**, **A4**, **A3**), une case par choix : **N&B** ou **Couleur**, **recto** ou **recto-verso**. Écris le prix en euros : **0,10**.',
            astuce: 'Une feuille recto-verso compte pour une seule feuille.',
            faire: async (page, { toucher }) => {
                await toucher(page, '[data-test=ouvrir-repro]');
                await page.locator(prix('a4-nb-recto')).waitFor();
                for (const [cle, valeur] of [['a4-nb-recto', '0,10'], ['a4-nb-rectoverso', '0,15'], ['a4-couleur-recto', '0,30'], ['a4-couleur-rectoverso', '0,50']]) {
                    await page.locator(prix(cle)).fill(valeur);
                }
            },
            montrer: prix('a4-nb-recto'),
            hauteur: 430,
        },
        {
            titre: 'Laisse vide ce que tu ne vends pas',
            texte: 'Une case vide = une ligne qui n’existe pas en caisse. Ici, pas de **A5** : ses cases restent vides.',
            faire: async (page) => {
                for (const [cle, valeur] of [['a3-nb-recto', '0,20'], ['a3-nb-rectoverso', '0,30'], ['a3-couleur-recto', '0,60'], ['a3-couleur-rectoverso', '1,00']]) {
                    await page.locator(prix(cle)).fill(valeur);
                }
            },
            montrer: prix('a5-nb-recto'),
            hauteur: 430,
        },
        {
            titre: 'Ajoute les options',
            texte: 'En bas, les **Options** se vendent à la pièce : **Plastification**, **Enveloppe**, **Trombi**.',
            faire: async (page) => {
                await page.locator(prix('option-plastification')).fill('0,50');
                await page.locator(prix('option-enveloppe')).fill('0,20');
            },
            montrer: prix('option-plastification'),
            hauteur: 430,
        },
        {
            titre: 'Enregistre',
            texte: 'Touche **Enregistrer**. La coche verte confirme : les prix sont en caisse tout de suite.',
            faire: async (page, { toucher }) => {
                await toucher(page, '[data-test=enregistrer-grille]');
                await page.locator('[data-test=message]').waitFor();
            },
            montrer: '[data-test=enregistrer-grille]',
            hauteur: 430,
        },
        {
            titre: 'Vérifie en caisse',
            texte: 'Dans la caisse, l’onglet **Repro** est apparu. Il affiche tes prix.',
            aller: '/service/caisse',
            faire: async (page, { toucher }) => {
                await toucher(page, '[data-test=onglet-repro]');
                await page.locator('[data-test=repro-ajouter]').waitFor();
            },
            montrer: '[data-test=onglet-repro]',
            hauteur: 430,
        },
    ],
    aRetenir: [
        'Le prix est celui d’**une feuille**. La caisse multiplie par le nombre de feuilles.',
        'Chaque changement de prix est noté dans l’historique.',
        'Les lignes du Repro sont aussi des tuiles (groupe **Repro détail** dans **Consos et tuiles**) : tu peux leur donner une touche ou les mettre en favori.',
    ],
    siCaCoince: [
        '« Prix illisible. Exemple : 0,10 » : écris le prix avec une virgule, sans lettre.',
        'Pas de **Prix du Repro** dans tes outils : il faut le droit de modifier les consos du bar. Vois ton zident.',
        'Pas d’onglet **Repro** en caisse : aucune ligne n’a de prix.',
    ],
};
