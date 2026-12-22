const CLE = 'modules.amphis';
const REGLAGE = `[data-test="reglage-${CLE}"]`;

/** Écrit 0 ou 1 dans le réglage du module et attend le bouton Enregistrer. */
const ecrire = async (page, valeur, calme) => {
    await page.locator('[data-test=repli-modules-du-site]').click();
    await page.locator(`${REGLAGE} input`).fill(valeur);
    await page.locator(`[data-test="enregistrer-${CLE}"]`).waitFor();
    await calme(page);
};

const confirmer = async (page, toucher, calme) => {
    await toucher(page, '[data-test=confirmer-reglage]');
    await page.locator('[data-test=reglage-enregistre]').waitFor();
    await calme(page, 600);
};

/** Éteindre puis rallumer un module du site (ici les amphis), et voir le menu changer. */
export default {
    cle: 'allumer-un-module',
    titre: 'Allumer ou éteindre un module',
    resume: 'Éteindre ou rallumer une partie du site : amphis, sondages, commandes, micromarché, envois.',
    famille: 'gestion',
    droits: ['reglages_avances'],
    ordre: 170,
    pour: 'les admins du site',
    chemin: 'menu › Administration › Réglages du site › Modules du site',
    compte: 'admin@example.test',
    etapes: [
        {
            titre: 'Ouvre les modules',
            texte: 'Dans **Réglages du site**, touche **Modules du site**.',
            aller: '/admin/reglages',
            montrer: '[data-test=repli-modules-du-site]',
            hauteur: 430,
        },
        {
            titre: 'Écris 0 pour éteindre',
            texte: 'Chaque module a sa ligne. **1** = allumé, **0** = éteint. Écris **0**, puis touche **Enregistrer**.',
            faire: async (page, { calme }) => {
                await ecrire(page, '0', calme);
            },
            montrer: [`${REGLAGE} input`, `[data-test="enregistrer-${CLE}"]`],
            hauteur: 430,
        },
        {
            titre: 'Confirme',
            texte: 'Le site redemande ton accord. Touche **Confirmer**.',
            faire: async (page, { toucher, calme }) => {
                await toucher(page, `[data-test="enregistrer-${CLE}"]`);
                await page.locator('[data-test=confirmer-reglage]').waitFor();
                await calme(page, 700);
            },
            montrer: '[data-test=confirmer-reglage]',
            hauteur: 430,
        },
        {
            titre: 'Le module a disparu',
            texte: 'Pour tout le monde : plus d’**Amphis** dans le menu, et ses pages sont introuvables.',
            astuce: 'Rien n’est supprimé : les réservations sont gardées.',
            faire: async (page, { toucher, calme, ouvrirLeMenu, site }) => {
                await confirmer(page, toucher, calme);
                await page.goto(site + '/accueil');
                await calme(page);
                await ouvrirLeMenu(page);
                await page.evaluate(() => {
                    const titre = [...document.querySelectorAll('[data-flux-sidebar] .menu-titre')].find((e) => e.textContent.includes('Vie de l’école'));
                    titre.parentElement.dataset.tuto = 'vie';
                });
            },
            montrer: '[data-tuto=vie]',
            hauteur: 430,
        },
        {
            titre: 'Écris 1 pour rallumer',
            texte: 'Même geste : écris **1**, touche **Enregistrer**, puis **Confirmer**.',
            aller: '/admin/reglages',
            faire: async (page, { calme }) => {
                await ecrire(page, '1', calme);
            },
            montrer: [`${REGLAGE} input`, `[data-test="enregistrer-${CLE}"]`],
            hauteur: 430,
        },
        {
            titre: 'Il est revenu',
            texte: '**Amphis** est de nouveau dans le menu, avec tout ce qu’il contenait.',
            faire: async (page, { toucher, calme, ouvrirLeMenu, site }) => {
                await toucher(page, `[data-test="enregistrer-${CLE}"]`);
                await page.locator('[data-test=confirmer-reglage]').waitFor();
                await confirmer(page, toucher, calme);
                await page.goto(site + '/accueil');
                await calme(page);
                await ouvrirLeMenu(page);
            },
            montrer: '[data-flux-sidebar] [data-test=menu-amphis]',
            hauteur: 430,
        },
    ],
    aRetenir: [
        'Cinq modules : sondages, amphis, commandes (service burger), micromarché et envois entre PG.',
        'Éteindre ne supprime rien : tu rallumes et tout revient.',
        'Sondages éteints : un vote obligatoire ne bloque plus la conso de personne.',
    ],
    siCaCoince: [
        'Un message rouge : écris seulement **0** ou **1**.',
        'Module allumé, mais absent du menu de quelqu’un : **Commandes** demande un bar qui prend des commandes et la bonne permission, **Micromarché** un bar en libre-service.',
    ],
};
