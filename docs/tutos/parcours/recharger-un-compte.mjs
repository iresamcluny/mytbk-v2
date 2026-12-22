/** Recharger un compte « à l'ancienne » : tu as encaissé l'argent, tu crédites le PG. */
import { donnerLaPermission } from '../preparer.mjs';

export default {
    cle: 'recharger-un-compte',
    titre: 'Recharger un compte',
    resume: 'Créditer un PG qui t’a payé en liquide, par chèque, par virement ou par CB.',
    famille: 'tresorerie',
    droits: ['recharger_a_l_ancienne', 'appro_liquide_mp'],
    ordre: 10,
    pour: 'les harpag’s et les trésoriers qui encaissent l’argent',
    chemin: 'mode service › Recharger un compte',
    ilFaut: 'l’argent encaissé, et le n° du chèque ou le libellé du virement',
    compte: 'harpags.ha@example.test',
    role: 'Harpag',
    etapes: [
        {
            titre: 'Ouvre le rechargement',
            texte: 'En mode service, dans tes outils, touche **Recharger un compte**.',
            faire: async (page, { site, calme }) => {
                // Aucun rôle de démo n'a ce droit : l'admin le donne d'abord aux harpag's.
                await donnerLaPermission(page, site, 'Harpag\'s HA', 'recharger_a_l_ancienne');
                await page.goto(site + '/service');
                await calme(page);
            },
            montrer: '[data-test=ouvrir-recharger]',
            hauteur: 430,
        },
        {
            titre: 'Cherche le PG',
            texte: 'Tape sa buque, sa fam’s ou son nom, puis touche sa ligne.',
            aller: '/service/recharger',
            faire: async (page) => {
                await page.locator('[data-test=recherche]').pressSequentially('bis', { delay: 60 });
                await page.locator('[data-test=recharger] button[wire\\:key^=cible-]').first().waitFor();
            },
            montrer: '[data-test=recharger] button[wire\\:key^=cible-]',
            hauteur: 430,
        },
        {
            titre: 'Choisis le moyen',
            texte: 'Son **solde** s’affiche. Coche comment il t’a payé, ici **Chèque**.',
            faire: async (page, { calme }) => {
                await page.locator('[data-test=recharger] button[wire\\:key^=cible-]').first().click();
                await page.locator('[data-test=cible]').waitFor();
                await page.locator('[data-test=moyen]').getByText('Chèque', { exact: true }).click();
                await calme(page);
                await page.locator('[data-test=reference]').waitFor();
            },
            montrer: ['[data-test=cible]', '[data-test=moyen]'],
            hauteur: 430,
        },
        {
            titre: 'Montant et référence',
            texte: 'Tape le **montant**, puis le **n° du chèque et la banque**. Touche **Recharger**.',
            astuce: 'Chèque et virement : la référence est obligatoire.',
            faire: async (page) => {
                await page.locator('[data-test=montant]').fill('20,00');
                await page.locator('[data-test=reference]').fill('n° 0012345, Banque du Cèdre');
                await page.locator('[data-test=reference]').evaluate((e) => e.scrollIntoView({ block: 'center' }));
            },
            montrer: ['[data-test=montant]', '[data-test=reference]', '[data-test=valider]'],
            hauteur: 430,
        },
        {
            titre: 'C’est crédité',
            texte: 'Le message vert confirme. Le PG voit tout de suite son nouveau solde.',
            faire: async (page, { toucher }) => {
                await toucher(page, '[data-test=valider]');
                await page.locator('[data-test=message]').waitFor();
            },
            montrer: '[data-test=message]',
            hauteur: 430,
        },
        {
            titre: 'Une erreur ? Annule',
            texte: 'Plus bas, dans **Derniers rechargements**, touche **Annuler**. Le PG est débité du même montant.',
            montrer: '[data-test=derniers] [data-test=annuler]',
            hauteur: 430,
        },
    ],
    details: [
        {
            titre: 'Pas le bon PG',
            texte: 'Touche **Changer** à côté de son nom pour en choisir un autre, avant de recharger.',
        },
        {
            titre: 'Pour la compta',
            texte: 'Les rechargements sortent dans **Exports compta** : choisis **Rechargements** dans **Quoi**, avec un bilan par moyen de paiement.',
        },
    ],
    aRetenir: [
        'Le rechargement est noté **à ton nom**, avec sa référence : il sort tel quel dans les exports compta.',
        'Le compte **MP** ne se recharge qu’en **liquide**.',
        'Un PG bloqué pour negat’ss est débloqué tout de suite s’il n’est plus en négatif.',
    ],
    siCaCoince: [
        'Tu ne vois pas **Recharger un compte** : ton rôle n’a pas ce droit. Demande à l’admin ou au chef² du rôle.',
        'Message rouge sur le montant : il doit rester entre le minimum et le maximum écrits sous le champ.',
        'L’annulation est refusée : le PG a déjà dépensé l’argent. Vois avec les harpag’s.',
    ],
};
