/** Le buquage libre du trésorier : débit ou crédit, montant et description libres, motif obligatoire. */
import { donnerLaPermission } from '../preparer.mjs';

export default {
    cle: 'faire-un-buquage-libre',
    titre: 'Faire un buquage libre',
    resume: 'Débiter ou créditer un PG d’un montant libre, avec un motif. Pour ce qui ne passe ni par une caisse ni par un service.',
    famille: 'tresorerie',
    droits: ['buquage_libre'],
    ordre: 110,
    pour: 'les trésoriers',
    chemin: 'mode service › Buquage libre',
    compte: 'tresorier.asso@example.test',
    role: 'Trésorier',
    etapes: [
        {
            titre: 'Ouvre le buquage libre',
            texte: 'En mode service, dans tes outils, touche **Buquage libre**.',
            faire: async (page, { site, calme }) => {
                // Aucun rôle de démo n'a ce droit : l'admin le donne d'abord au trésorier.
                await donnerLaPermission(page, site, 'Trésorier Asso', 'buquage_libre');
                await page.goto(site + '/service');
                await calme(page);
            },
            montrer: '[data-test=ouvrir-buquage-libre]',
            hauteur: 430,
        },
        {
            titre: 'Cherche le PG',
            texte: 'Tape sa buque, sa fam’s ou son nom, puis touche sa ligne.',
            aller: '/service/buquage-libre',
            faire: async (page) => {
                await page.locator('[data-test=recherche]').pressSequentially('cas', { delay: 60 });
                await page.locator('[data-test=buquer] button[wire\\:key^=cible-]').first().waitFor();
            },
            montrer: '[data-test=buquer] button[wire\\:key^=cible-]',
            hauteur: 430,
        },
        {
            titre: 'Débiter ou créditer',
            texte: 'Choisis **Débiter** (lui prendre) ou **Créditer** (lui rendre). Tape le **montant** et la **description** que le PG verra.',
            faire: async (page) => {
                await page.locator('[data-test=buquer] button[wire\\:key^=cible-]').first().click();
                await page.locator('[data-test=cible]').waitFor();
                await page.locator('[data-test=montant]').fill('12,50');
                await page.locator('[data-test=description]').fill('Pull taille M');
                await page.locator('[data-test=montant]').evaluate((e) => e.scrollIntoView({ block: 'center' }));
            },
            montrer: ['[data-test=sens]', '[data-test=montant]', '[data-test=description]'],
            hauteur: 430,
        },
        {
            titre: 'Écris le motif',
            texte: 'Le **motif** est obligatoire : il reste dans les exports compta. Puis touche **Valider**.',
            faire: async (page) => {
                await page.locator('[data-test=motif]').fill('Commande groupée du gala');
                await page.locator('[data-test=motif]').evaluate((e) => e.scrollIntoView({ block: 'center' }));
            },
            montrer: ['[data-test=motif]', '[data-test=valider]'],
            hauteur: 430,
        },
        {
            titre: 'C’est fait',
            texte: 'Le message vert confirme. Le PG voit la ligne dans ses buquages.',
            faire: async (page, { toucher }) => {
                await toucher(page, '[data-test=valider]');
                await page.locator('[data-test=message]').waitFor();
            },
            montrer: '[data-test=message]',
            hauteur: 430,
        },
        {
            titre: 'Une erreur ? Annule',
            texte: 'Plus bas, touche **Annuler** sur la ligne. Dis pourquoi (1), puis touche **Annuler le buquage** (2).',
            faire: async (page, { toucher }) => {
                await toucher(page, '[data-test=derniers] [data-test=annuler]');
                await page.locator('[data-test=motif-annulation]').fill('Erreur de personne');
            },
            montrer: ['[data-test=motif-annulation]', '[data-test=confirmer-annulation]'],
            hauteur: 430,
        },
    ],
    details: [
        {
            titre: 'Pas le bon PG',
            texte: 'Touche **Changer** à côté de son nom pour en choisir un autre, avant de valider.',
        },
        {
            titre: 'Pour la compta',
            texte: 'Les buquages libres sortent dans **Exports compta** : choisis **Buquages libres** dans **Quoi**.',
        },
    ],
    aRetenir: [
        'Le buquage est noté **à ton nom** avec son motif. Rien ne s’efface : une annulation ajoute une ligne inverse.',
        '200,00 € au plus par buquage libre (réglage du site).',
        'Jamais sur **ton propre compte** : demande à un autre trésorier.',
    ],
    siCaCoince: [
        'Tu ne vois pas **Buquage libre** : ce droit ne se délègue pas. Seul un admin peut le donner à ton rôle.',
        'Message rouge au moment de valider : il manque le motif ou la description, ou le montant dépasse le maximum.',
    ],
};
