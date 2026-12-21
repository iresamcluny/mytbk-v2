/**
 * Entoure à la main un élément que le repère du script ne peut pas atteindre :
 * un menu déroulant s'affiche au-dessus de tout, repère compris.
 */
const entourer = (element) => {
    element.style.outline = '3px solid #c2327f';
    element.style.outlineOffset = '2px';
    element.style.borderRadius = '10px';
    element.style.boxShadow = '0 0 0 6px rgba(194, 50, 127, 0.22)';
};

const ASSO = '[data-test=mode-absence] .rounded-lg:first-child';

/** Le mode absence : bloquer soi-même les débits d'un compte, puis les débloquer. */
export default {
    cle: 'bloquer-mon-compte',
    titre: 'Bloquer mon compte quand je pars',
    resume: 'Stage, vacances : plus personne ne peut te buquer. Tu débloques toi-même au retour.',
    famille: 'pg',
    ordre: 50,
    pour: 'tous les PG',
    chemin: 'tes initiales › Mon compte › Mode absence',
    compte: 'tresorier.asso@example.test',
    etapes: [
        {
            titre: 'Ouvre Mon compte',
            texte: 'Touche tes **initiales** en haut à droite, puis **Mon compte**.',
            aller: '/accueil',
            faire: async (page, { trouver }) => {
                await page.locator('header [data-flux-profile]').click();
                await (await trouver(page, '[data-flux-menu] a[href$="/settings/compte"]')).evaluate(entourer);
            },
            hauteur: 410,
        },
        {
            titre: 'Bloque les débits',
            texte: 'Descends à **Mode absence**. Sur le compte à bloquer, touche **Bloquer les débits**.',
            astuce: 'Chaque compte (Asso, MP) se bloque à part.',
            aller: '/settings/compte',
            montrer: ASSO + ' button',
            hauteur: 410,
        },
        {
            titre: 'Confirme',
            texte: 'Ton téléphone demande **Bloquer tous les débits de ton compte Asso ?** Touche **OK**.',
            sansImage: true,
            faire: async (page) => {
                page.once('dialog', (dialogue) => dialogue.accept());
                await page.locator(ASSO + ' button').click();
                await page.locator(ASSO).getByText('Débits bloqués').waitFor();
            },
        },
        {
            titre: 'C’est bloqué',
            texte: 'Le compte affiche **Débits bloqués** (1). À ton retour, reviens ici et touche **Débloquer** (2).',
            montrer: [ASSO + ' p + p', ASSO + ' button'],
            hauteur: 410,
        },
        {
            titre: 'C’est reparti',
            texte: 'Le compte affiche de nouveau **Débits possibles**.',
            faire: async (page) => {
                // Sans recharger la page, le bouton « Débloquer » redemande la confirmation du blocage : on l'accepte.
                page.once('dialog', (dialogue) => dialogue.accept());
                await page.locator(ASSO + ' button').click();
                await page.locator(ASSO).getByText('Débits possibles').waitFor();
            },
            montrer: ASSO,
            hauteur: 410,
        },
    ],
    aRetenir: [
        'Compte bloqué : aucune conso, aucun achat au micromarché, aucun envoi à un PG depuis ce compte.',
        'Ton solde ne bouge pas, et le compte reste actif.',
        'Rien à voir avec le bouton rouge **Bloquer mon compte**, tout en bas : lui bloque tout, et seul l’I-Resam débloque.',
    ],
    siCaCoince: [
        'Au bar, la caisse dit que ton compte est en mode absence : débloque-le ici, c’est immédiat.',
        'Pas de bloc **Mode absence** : tu n’as pas encore de compte ouvert. Vois les harpag’s.',
    ],
};
