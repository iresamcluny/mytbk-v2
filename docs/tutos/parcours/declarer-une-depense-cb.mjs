/** Tu as payé avec la carte bleue de l'asso : déclarer la dépense et joindre le ticket, depuis le téléphone. */
import { ilYA, TICKET } from '../preparer.mjs';

const FICHIER = 'input[type=file][wire\\:model=fichier]';

export default {
    cle: 'declarer-une-depense-cb',
    titre: 'Déclarer une dépense à la carte bleue',
    resume: 'Tu viens de payer avec la carte de l’asso : déclare l’achat et prends le ticket en photo.',
    famille: 'tresorerie',
    droits: ['declarer_depense_cb', 'gerer_carte_bleue'],
    ordre: 80,
    pour: 'les harpag’s de l’asso, et tout PG à qui le trésorier a prêté la carte',
    chemin: 'mode service › Carte bleue de l’asso',
    ilFaut: 'le ticket ou la facture',
    compte: 'harpags.ha@example.test',
    role: 'Harpag',
    etapes: [
        {
            titre: 'Ouvre la carte bleue',
            texte: 'En mode service, dans tes outils, touche **Carte bleue de l’asso**.',
            aller: '/service',
            montrer: '[data-test=ouvrir-carte-bleue]',
            hauteur: 430,
        },
        {
            titre: 'Montant et date',
            texte: 'Descends à **Déclarer une dépense**. Tape le **montant payé** (1), au centime près, et la **date** de l’achat (2).',
            aller: '/service/carte-bleue',
            faire: async (page) => {
                await page.locator('[data-test=montant]').fill('54,20');
                await page.locator('[data-test=date]').fill(await ilYA(page, 1));
                await page.locator('[data-test=montant]').evaluate((e) => e.scrollIntoView({ block: 'center' }));
            },
            montrer: ['[data-test=montant]', '[data-test=date]'],
            hauteur: 430,
        },
        {
            titre: 'Chez qui, pour quoi',
            texte: 'Écris le **commerçant** (1) et **pour quoi** c’était (2).',
            astuce: 'Un **budget** existe pour ce projet ? Choisis-le juste au-dessus.',
            faire: async (page) => {
                await page.locator('[data-test=commercant]').fill('Épicerie du Cèdre');
                await page.locator('[data-test=motif]').fill('Courses du gala');
                await page.locator('[data-test=motif]').evaluate((e) => e.scrollIntoView({ block: 'center' }));
            },
            montrer: ['[data-test=commercant]', '[data-test=motif]'],
            hauteur: 430,
        },
        {
            titre: 'Joins le ticket',
            texte: 'Touche **La pièce** : le téléphone ouvre l’appareil photo. Prends le ticket en entier.',
            astuce: 'Plus de ticket ? Coche **Je n’ai plus la pièce** et dis pourquoi.',
            faire: async (page, { calme }) => {
                await page.locator(FICHIER).setInputFiles(TICKET);
                await calme(page, 1200);
                await page.locator(FICHIER).evaluate((e) => e.closest('ui-field').scrollIntoView({ block: 'center' }));
            },
            montrer: `ui-field:has(${FICHIER})`,
            hauteur: 430,
        },
        {
            titre: 'Déclare',
            texte: 'Touche **Déclarer la dépense**.',
            montrer: '[data-test=declarer]',
            hauteur: 430,
        },
        {
            titre: 'C’est déclaré',
            texte: 'Ta dépense est en bas de la page. Une erreur ? Touche **Retirer** et recommence.',
            faire: async (page, { toucher, calme }) => {
                await toucher(page, '[data-test=declarer]');
                await page.locator('[data-test=message]').waitFor();
                // La liste part du 1er du mois : une semaine plus tôt, pour que l'exemple marche aussi le 1er.
                await page.locator('input[wire\\:model\\.live=debut]').fill(await ilYA(page, 7));
                await page.locator('[data-test=depense]').first().waitFor();
                await calme(page);
            },
            montrer: '[data-test=depense]',
            hauteur: 430,
        },
    ],
    aRetenir: [
        'Une dépense = **un ticket**. Déclare tout de suite, avant de perdre le papier.',
        'Le trésorier vérifie la pièce. S’il la marque **À refaire**, tu lis son motif ici et tu touches **Remplacer la pièce**.',
        'On t’a prêté la carte ? Quand tu la rends, touche **Elle est rendue**.',
    ],
    siCaCoince: [
        'La page est refusée : il faut un rôle de l’asso en mode service, ou que le trésorier t’ait prêté la carte.',
        '**Retirer** a disparu : la dépense est déjà au relevé bancaire, ou sa pièce est vérifiée. Vois avec le trésorier.',
    ],
};
