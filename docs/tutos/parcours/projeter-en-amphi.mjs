/** Le jour J, sur le PC de l'amphi : récupérer tous les PDF et projeter les présentations dans l'ordre de passage. */

/**
 * Le navigateur des captures n'affiche pas les PDF : à la place du cadre vide,
 * on pose un cadre gris qui dit où le PDF s'affiche (seulement pour la capture).
 */
const marquerLePdf = (page) =>
    page.evaluate(() => {
        const cadre = document.querySelector('[data-test=pdf]');
        if (!cadre || document.getElementById('tuto-pdf')) return;
        const repere = document.createElement('div');
        repere.id = 'tuto-pdf';
        repere.style.cssText = 'flex:1;display:flex;align-items:center;justify-content:center;margin:12px;border:2px dashed #b9b9c4;border-radius:12px;background:#f1f1f4;color:#6a6a75;font:600 22px system-ui,sans-serif';
        repere.textContent = 'Ici, le PDF de la présentation';
        cadre.style.display = 'none';
        cadre.after(repere);
    });

export default {
    cle: 'projeter-en-amphi',
    titre: 'Projeter en amphi',
    resume: 'Le jour J : télécharger tous les PDF d’une plage et projeter les présentations dans l’ordre de passage.',
    famille: 'gestion',
    droits: ['gerer_amphis'],
    ordre: 50,
    pour: 'les gestionnaires d’amphi',
    chemin: 'mode service › Gérer les amphis › la plage',
    ilFaut: 'le PC branché au projecteur',
    compte: 'amphis@example.test',
    role: 'Gestionnaires',
    ecran: 'pc',
    etapes: [
        {
            titre: 'Ouvre la plage',
            texte: 'Sur le PC de l’amphi, dans **Gérer les amphis**, clique sur la plage du jour.',
            aller: '/service/amphis',
            faire: async (page, { calme }) => {
                // Une fenêtre plus étroite : la page se resserre et reste lisible dans une demi-colonne.
                await page.setViewportSize({ width: 760, height: 640 });
                await calme(page);
            },
            montrer: '[data-test=ligne-plage]:has-text("Soutenances")',
            cadrer: '[data-test=plages-a-venir]',
            taille: 'demi',
        },
        {
            titre: 'Garde une copie des PDF',
            texte: '**Tous les PDF (zip)** (1) : un seul fichier, les PDF numérotés dans l’ordre de passage. Puis clique sur **Projection** (2).',
            faire: async (page, { calme }) => {
                await page.locator('[data-test=ligne-plage]:has-text("Soutenances")').click();
                await page.locator('[data-test=reservations]').waitFor();
                await calme(page);
            },
            montrer: ['[data-test=telecharger-zip]', '[data-test=lien-projection]'],
            hauteur: 330,
            taille: 'demi',
        },
        {
            titre: 'Projette',
            texte: 'Mets la page en plein écran (touche **F11**). L’**ordre de passage** est à gauche (1), le PDF de la personne au centre (2).',
            faire: async (page, { calme }) => {
                await page.setViewportSize({ width: 1180, height: 640 });
                await page.locator('[data-test=lien-projection]').click();
                await page.locator('[data-test=ordre]').waitFor();
                await calme(page, 800);
                await marquerLePdf(page);
            },
            montrer: ['[data-test=ordre]', '#tuto-pdf'],
            taille: 'large',
        },
        {
            titre: 'Passe au suivant',
            texte: '**Suivant** (1) ou la flèche droite du clavier. Le compteur (2) dit où tu en es.',
            astuce: 'Les flèches ne marchent plus ? Clique à côté du PDF, puis réessaie.',
            faire: async (page, { calme }) => {
                // Plus étroit : l'en-tête reste lisible dans une demi-colonne.
                await page.setViewportSize({ width: 760, height: 640 });
                await page.locator('[data-test=suivant]').click();
                await calme(page);
                await marquerLePdf(page);
            },
            montrer: ['[data-test=suivant]', '[data-test=position]'],
            hauteur: 300,
            taille: 'demi',
        },
        {
            titre: 'Pas de PDF ?',
            texte: 'Le titre et la description s’affichent en grand à la place : la personne présente quand même.',
            faire: async (page, { calme }) => {
                await page.locator('[data-test=ordre] button:has-text("sans PDF")').first().click();
                await page.locator('[data-test=sans-pdf]').waitFor();
                await calme(page);
            },
            montrer: '[data-test=sans-pdf]',
            hauteur: 420,
            taille: 'demi',
        },
    ],
    details: [
        {
            titre: 'Le PDF ne s’affiche pas',
            texte: 'Clique sur **Ouvrir dans un onglet** : le PDF s’ouvre en grand dans le navigateur.',
            faire: async (page, { calme }) => {
                await page.locator('[data-test=ordre] button').first().click();
                await page.locator('[data-test=ouvrir-dans-un-onglet]').waitFor();
                await page.evaluate(() => window.scrollTo(0, 0));
                await calme(page);
                await marquerLePdf(page);
            },
            montrer: '[data-test=ouvrir-dans-un-onglet]',
            cadrer: '[data-test=presentation] > div:first-child',
            taille: 'large',
        },
        {
            titre: 'Sauter quelqu’un',
            texte: 'Clique directement sur une ligne de l’ordre de passage pour y aller.',
        },
        {
            titre: 'Fini',
            texte: '**Quitter** (en haut à gauche) te ramène à la page de la plage.',
        },
    ],
    aRetenir: [
        'Le PG peut envoyer son PDF jusqu’à 10 minutes avant le début de la plage. Après, c’est toi qui l’ajoutes depuis la plage.',
        'Les PDF sont effacés 7 jours après la plage : le zip est ta copie.',
    ],
    siCaCoince: [
        'Pas de bouton **Tous les PDF (zip)** : personne n’a encore envoyé de PDF.',
        '« Personne n’est encore inscrit sur cette plage » : aucune réservation active, rien à projeter.',
    ],
};
