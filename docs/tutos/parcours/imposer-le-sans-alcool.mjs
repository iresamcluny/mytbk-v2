/** Prévention : mettre un PG en « sans alcool » pour quelques jours, puis le lever. */
export default {
    cle: 'imposer-le-sans-alcool',
    titre: 'Mettre un PG en sans alcool',
    resume: 'Bloquer l’alcool d’un PG pour quelques jours, en prévention, et le lever quand il le faut.',
    famille: 'gestion',
    droits: ['imposer_sans_alcool'],
    ordre: 70,
    pour: 'les responsables prévention et les admins',
    chemin: 'menu › Prévention › Sans alcool',
    compte: 'admin@example.test',
    etapes: [
        {
            titre: 'Ouvre Sans alcool',
            texte: 'Ouvre le menu. Sous **Prévention**, touche **Sans alcool**.',
            aller: '/accueil',
            faire: async (page, { ouvrirLeMenu }) => {
                await ouvrirLeMenu(page);
            },
            montrer: '[data-flux-sidebar] a[href$="/sans-alcool"]',
            hauteur: 430,
        },
        {
            titre: 'Choisis le PG',
            texte: 'Dans **Qui ?**, tape sa buque, sa fam’s ou son nom, puis touche sa ligne.',
            aller: '/sans-alcool',
            faire: async (page, { calme }) => {
                await page.locator('[data-test=imposer] input[wire\\:model\\.live\\.debounce\\.300ms=recherche]').pressSequentially('Castor', { delay: 50 });
                await page.locator('[data-test=imposer] button[wire\\:click^=choisirCible]').first().waitFor();
                await calme(page);
            },
            montrer: '[data-test=imposer] button[wire\\:click^=choisirCible]',
            hauteur: 430,
        },
        {
            titre: 'Pour combien de temps',
            texte: 'Tape la **Durée, en jours** (1). Une **Personne de confiance** (2) pourra le lever plus tôt : c’est facultatif.',
            faire: async (page, { calme }) => {
                await page.locator('[data-test=imposer] button[wire\\:click^=choisirCible]').first().click();
                await calme(page);
                await page.locator('[data-test=imposer] input[wire\\:model=dureeJours]').fill('7');
                await page.locator('[data-test=imposer] input[wire\\:model=dureeJours]').blur();
            },
            montrer: ['[data-test=imposer] [data-flux-field]:has(input[wire\\:model=dureeJours])', '[data-test=choix-confiance]'],
            hauteur: 430,
        },
        {
            titre: 'Confirme',
            texte: 'Touche **Mettre en sans alcool**, puis **OK**. Le PG ne peut pas l’enlever lui-même.',
            montrer: '[data-test=imposer] button[wire\\:click=imposer]',
            hauteur: 430,
        },
        {
            titre: 'Lève-le si besoin',
            texte: 'Il apparaît sous **Déjà en sans alcool**, avec la date de fin. Plus besoin ? Touche **Lever**.',
            faire: async (page, { calme }) => {
                page.once('dialog', (d) => d.accept());
                await page.locator('[data-test=imposer] button[wire\\:click=imposer]').click();
                await page.locator('[data-test=imposes] button[wire\\:click^=lever]').first().waitFor();
                await calme(page);
            },
            montrer: '[data-test=imposes] button[wire\\:click^=lever]',
            hauteur: 430,
        },
    ],
    details: [
        {
            titre: 'Pour soi-même',
            texte: 'Un PG peut se mettre lui-même en sans alcool, dans **Mon compte**. Il choisit sa durée et sa personne de confiance.',
        },
        {
            titre: 'Au bar',
            texte: 'Le temps du sans alcool, la caisse refuse les consos avec alcool sur son compte.',
        },
    ],
    aRetenir: [
        'À la fin de la durée, le sans alcool se lève tout seul.',
        'Peuvent le lever : toi (et ceux qui ont ce droit), la personne de confiance, un admin iresam. Jamais le PG lui-même.',
        'Tout est noté dans l’historique.',
    ],
    siCaCoince: [
        'Pas de **Sans alcool** dans le menu : tu n’as pas ce droit. Demande à un admin.',
        '« Pour toi-même, passe par Mon compte » : tu ne peux pas te l’imposer depuis cette page.',
    ],
};
