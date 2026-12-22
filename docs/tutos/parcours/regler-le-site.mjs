const CLE = 'argent.decouvert_asso_centimes';
const REGLAGE = `[data-test="reglage-${CLE}"]`;

/** Changer un réglage du site, confirmer un réglage sensible, et revenir en arrière. */
export default {
    cle: 'regler-le-site',
    titre: 'Changer un réglage du site',
    resume: 'Trouver un réglage, le changer, le confirmer s’il est sensible, et revenir en arrière.',
    famille: 'gestion',
    droits: ['reglages_avances'],
    ordre: 160,
    pour: 'les admins du site',
    chemin: 'menu › Administration › Réglages du site',
    compte: 'admin@example.test',
    etapes: [
        {
            titre: 'Ouvre les réglages',
            texte: 'Ouvre le menu. Tout en bas, touche **Administration**, puis **Réglages du site**.',
            aller: '/accueil',
            faire: async (page, { ouvrirLeMenu }) => {
                await ouvrirLeMenu(page);
                await page.locator('[data-test=menu-administration]').click();
                await page.waitForTimeout(400);
            },
            montrer: '[data-flux-sidebar] a:has-text("Réglages du site")',
            hauteur: 430,
        },
        {
            titre: 'Cherche le réglage',
            texte: 'Tape un mot (découvert, PIN, alcoolémie…). Seuls les réglages qui en parlent restent affichés.',
            aller: '/admin/reglages',
            faire: async (page, { calme }) => {
                await page.locator('[data-test=recherche-reglages]').pressSequentially('découvert', { delay: 40 });
                await calme(page, 600);
            },
            montrer: '[data-test=recherche-reglages]',
            hauteur: 430,
        },
        {
            titre: 'Change la valeur',
            texte: 'Écris la nouvelle valeur (les montants en euros). Le bouton **Enregistrer** apparaît : touche-le.',
            astuce: 'Sous chaque réglage : sa valeur par défaut et ses limites.',
            faire: async (page, { calme }) => {
                const champ = page.locator(`${REGLAGE} input`);
                await champ.fill('30');
                await page.locator(`[data-test="enregistrer-${CLE}"]`).waitFor();
                await calme(page);
            },
            montrer: [`${REGLAGE} input`, `[data-test="enregistrer-${CLE}"]`],
            hauteur: 430,
        },
        {
            titre: 'Confirme',
            texte: 'Un réglage marqué **sensible** (argent, alcoolémie) redemande ton accord. Relis, puis touche **Confirmer**.',
            faire: async (page, { toucher, calme }) => {
                await toucher(page, `[data-test="enregistrer-${CLE}"]`);
                await page.locator('[data-test=confirmer-reglage]').waitFor();
                await calme(page, 700);
            },
            montrer: '[data-test=confirmer-reglage]',
            hauteur: 430,
        },
        {
            titre: 'C’est enregistré',
            texte: 'Le changement s’applique tout de suite, pour tout le site. Une erreur ? Touche **Annuler**.',
            faire: async (page, { toucher, calme }) => {
                await toucher(page, '[data-test=confirmer-reglage]');
                await page.locator('[data-test=reglage-enregistre]').waitFor();
                await calme(page, 700);
            },
            montrer: '[data-test=reglage-enregistre]',
            hauteur: 430,
        },
        {
            titre: 'Reviens en arrière',
            texte: 'Plus tard : en bas de page, l’**Historique** garde les 30 derniers changements. **Rétablir** remet l’ancienne valeur.',
            faire: async (page, { calme }) => {
                await page.locator('[data-test=recherche-reglages]').fill('');
                await calme(page, 500);
            },
            montrer: '[data-test=historique-reglages] [data-test^=retablir-] >> nth=0',
            hauteur: 430,
        },
    ],
    aRetenir: [
        'Un réglage change le site pour tout le monde, tout de suite. Dans le doute, lis l’explication et l’exemple sous son nom.',
        '**Défaut** remet la valeur d’origine. **Rétablir** remet la valeur d’avant : c’est un nouveau changement, lui aussi annulable.',
        'L’historique dit qui a changé quoi, et quand.',
    ],
    siCaCoince: [
        'Pas de bouton **Enregistrer** : la valeur est la même qu’avant.',
        'Un message rouge sous le réglage : la valeur sort des limites écrites en petit (« entre … et … »).',
        'Réglage introuvable : efface la recherche et touche **Tout déplier**.',
    ],
};
