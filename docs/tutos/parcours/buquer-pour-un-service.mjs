/** Les harpag's buquent au nom d'un service (pulls, cotisation…) : un PG, ou une liste en CSV. */
export default {
    cle: 'buquer-pour-un-service',
    titre: 'Buquer pour un service',
    resume: 'Débiter un PG, ou toute une liste, au nom d’un service (pulls, cotisation, gala…).',
    famille: 'tresorerie',
    droits: ['buquer_pour_un_service'],
    ordre: 30,
    pour: 'les harpag’s',
    chemin: 'mode service › Buquer pour un service',
    ilFaut: 'pour une liste : un fichier CSV fait avec le modèle',
    compte: 'harpags.ha@example.test',
    role: 'Harpag',
    etapes: [
        {
            titre: 'Choisis le service',
            texte: 'Ouvre **Buquer pour un service**, puis choisis **pour quel service** tu buques.',
            faire: async (page, { site, calme }) => {
                // Les PG déjà en négatif sont évités, pour que l'exemple réussisse toujours.
                await page.goto(site + '/service/harpags/negatss');
                await calme(page);
                const negatifs = await page.evaluate(() => [...document.querySelectorAll('[data-test=negatss] tr td:first-child')].map((c) => c.textContent.trim()));
                await page.goto(site + '/service/harpags/buquer');
                await calme(page);
                await page.evaluate((liste) => { window.tutoNegatifs = liste; }, negatifs);
            },
            montrer: '[data-liste]:has([data-test=service]) .liste-bouton',
            hauteur: 430,
        },
        {
            titre: 'Cherche le PG',
            texte: 'Dans **Un PG**, tape sa buque, sa fam’s ou son nom, puis touche sa ligne.',
            faire: async (page) => {
                await page.locator('[data-test=un-buquage] input[placeholder^=Buque]').pressSequentially('bis', { delay: 60 });
                await page.locator('[data-test=un-buquage] button[wire\\:key^=cible-]').first().waitFor();
                await page.evaluate(() => {
                    const lignes = [...document.querySelectorAll('[data-test=un-buquage] button[wire\\:key^=cible-]')];
                    const bons = lignes.filter((l) => !window.tutoNegatifs.includes(l.textContent.trim()));
                    // Les trois suivants serviront au fichier de l'étape 5.
                    window.tutoPourLeFichier = bons.slice(1, 4).map((l) => l.textContent.trim().replace(/\s+\S+$/, ''));
                    bons[0].dataset.tuto = 'pg';
                });
            },
            montrer: '[data-tuto=pg]',
            hauteur: 430,
        },
        {
            titre: 'Montant, description',
            texte: 'Tape le **montant** et la **description** (le PG la verra), puis touche **Buquer**.',
            faire: async (page) => {
                const noms = await page.evaluate(() => window.tutoPourLeFichier);
                await page.locator('[data-tuto=pg]').click();
                await page.locator('[data-test=un-buquage] input[wire\\:model=montant]').fill('25,00');
                await page.locator('[data-test=un-buquage] input[wire\\:model=description]').fill('Pull taille M');
                await page.evaluate((liste) => { window.tutoPourLeFichier = liste; }, noms);
                await page.locator('[data-test=un-buquage] input[wire\\:model=description]').evaluate((e) => e.scrollIntoView({ block: 'center' }));
            },
            montrer: ['[data-test=un-buquage] input[wire\\:model=montant]', '[data-test=un-buquage] input[wire\\:model=description]', '[data-test=buquer]'],
            hauteur: 430,
        },
        {
            titre: 'C’est buqué',
            texte: 'Le message vert confirme. Le PG lit « Harpag’s (bb) : Pull taille M » dans ses buquages.',
            faire: async (page, { toucher }) => {
                const noms = await page.evaluate(() => window.tutoPourLeFichier);
                await toucher(page, '[data-test=buquer]');
                await page.locator('[data-test=message]').waitFor();
                await page.evaluate((liste) => { window.tutoPourLeFichier = liste; }, noms);
            },
            montrer: '[data-test=message]',
            hauteur: 430,
        },
        {
            titre: 'Toute une liste ?',
            texte: 'Dans **Une liste**, touche **Télécharger le modèle** (1). Remplis-le : une ligne par PG. Puis dépose ton fichier (2).',
            astuce: 'Identifiant = buque et fam’s, comme « Machin 92 ».',
            montrer: ['[data-test=import] a[href$="modele.csv"]', '[data-test=fichier]'],
            hauteur: 430,
        },
        {
            titre: 'Relis l’aperçu',
            texte: 'Chaque ligne est vérifiée (1). Aucune erreur ? Touche **Valider et buquer** (2).',
            astuce: 'Une seule erreur et rien n’est buqué : corrige le fichier, redépose-le.',
            faire: async (page, { calme }) => {
                // Le fichier est fabriqué avec des PG de la base de démo (leurs noms changent à chaque rechargement des fausses données).
                const noms = await page.evaluate(() => window.tutoPourLeFichier);
                const lignes = ['Identifiant;Montant;Description;Motif', ...noms.map((nom) => `${nom};5,00;Cotisation gala;`)];
                await page.locator('[data-test=fichier]').setInputFiles({ name: 'cotisation-gala.csv', mimeType: 'text/csv', buffer: Buffer.from('\uFEFF' + lignes.join('\r\n') + '\r\n', 'utf8') });
                await page.locator('[data-test=valider-import]').waitFor();
                await calme(page);
            },
            montrer: ['[data-test=totaux]', '[data-test=valider-import]'],
            hauteur: 520,
        },
        {
            titre: 'Une erreur ? Annule',
            texte: 'Tout en bas : **Annuler** pour un buquage (1), **Annuler le lot** pour tout un fichier (2). Les PG sont recrédités.',
            faire: async (page, { toucher }) => {
                page.once('dialog', (boite) => boite.accept());
                await toucher(page, '[data-test=valider-import]');
                await page.locator('[data-test=annuler-lot]').waitFor();
            },
            montrer: ['[data-test=annuler-buquage]', '[data-test=annuler-lot]'],
            hauteur: 430,
        },
    ],
    details: [
        {
            titre: 'Mauvais fichier ?',
            texte: 'Avant de valider, **Abandonner** à côté du nom du fichier efface l’aperçu : rien n’est buqué.',
        },
        {
            titre: 'Les services proposés',
            texte: 'Un admin iresam choisit, en bas de cette même page, les services pour lesquels ta série peut buquer.',
        },
    ],
    aRetenir: [
        'La recette compte pour le **service** choisi, pas pour les harpag’s.',
        'Un fichier, c’est **tout ou rien**. Orange = le PG passera en négatif, mais ça passe. Rouge = erreur, rien n’est buqué.',
        '200,00 € au plus par buquage (réglage du site). Le fichier se prépare plus facilement sur un PC.',
    ],
    siCaCoince: [
        '« Aucun service autorisé pour ta série » : un admin doit choisir les services pour lesquels ta série buque.',
        'Compte bloqué ou désactivé : tu peux le buquer, mais un **motif** est obligatoire (colonne Motif du fichier).',
        '« PG introuvable » dans l’aperçu : écris la buque et la fam’s exactement comme dans l’annuaire.',
    ],
};
