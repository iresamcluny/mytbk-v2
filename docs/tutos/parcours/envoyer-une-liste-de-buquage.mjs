/** Côté bar : préparer une liste de buquage (cotisation, pulls…) et l'envoyer aux harpag's, qui la buquent. */
import { donnerLaPermission } from '../preparer.mjs';

const LISTE = '[data-test=nouvelle-liste]';

export default {
    cle: 'envoyer-une-liste-de-buquage',
    titre: 'Envoyer une liste de buquage',
    resume: 'Ton bar veut faire payer une cotisation ou des pulls : prépare la liste, les harpag’s la buquent.',
    famille: 'tresorerie',
    droits: ['soumettre_liste_buquage'],
    ordre: 40,
    pour: 'le zident d’un bar ou d’un service',
    chemin: 'mode service › Liste de buquage',
    compte: 'zident.bb@example.test',
    role: 'bb',
    etapes: [
        {
            titre: 'Ouvre la liste',
            texte: 'En mode service, dans tes outils, touche **Liste de buquage**.',
            faire: async (page, { site, calme }) => {
                // Aucun rôle de démo n'a ce droit : l'admin le donne d'abord au bb.
                await donnerLaPermission(page, site, 'bb', 'soumettre_liste_buquage');
                await page.goto(site + '/service');
                await calme(page);
            },
            montrer: '[data-test=ouvrir-liste-nouvelle]',
            hauteur: 430,
        },
        {
            titre: 'Décris la liste',
            texte: 'Écris la **description** que les PG verront (1) et le **montant par unité** (2).',
            aller: '/service/listes/nouvelle',
            faire: async (page) => {
                await page.locator(`${LISTE} input[placeholder="Cotisation gala"]`).fill('Cotisation gala');
                await page.locator(`${LISTE} input[placeholder="15,00"]`).fill('15,00');
            },
            montrer: [`${LISTE} input[placeholder="Cotisation gala"]`, `${LISTE} input[placeholder="15,00"]`],
            hauteur: 430,
        },
        {
            titre: 'Ajoute les PG',
            texte: 'Cherche un PG et touche sa ligne : il entre dans la liste. Recommence pour chacun.',
            astuce: 'Toute une prom’s d’un coup : tape-la dans **Ou toute une prom’s**, puis **Ajouter**.',
            faire: async (page) => {
                await page.locator(`${LISTE} input[placeholder^=Buque]`).pressSequentially('bis', { delay: 60 });
                await page.locator(`${LISTE} button[wire\\:key^=res-]`).first().waitFor();
            },
            montrer: `${LISTE} button[wire\\:key^=res-]`,
            hauteur: 430,
        },
        {
            titre: 'Règle les quantités',
            texte: 'Chaque PG a sa **quantité** : 2 s’il prend deux places, 0 pour ne pas le buquer. Le **total** se met à jour.',
            faire: async (page, { calme }) => {
                for (let i = 0; i < 3; i++) {
                    await page.locator(`${LISTE} input[placeholder^=Buque]`).fill('');
                    await page.locator(`${LISTE} input[placeholder^=Buque]`).pressSequentially('bis', { delay: 40 });
                    await page.locator(`${LISTE} button[wire\\:key^=res-]`).nth(i).waitFor();
                    await page.locator(`${LISTE} button[wire\\:key^=res-]`).nth(i).click();
                    await calme(page);
                }
                await page.locator(`${LISTE} input[placeholder^=Buque]`).fill('');
                await calme(page);
                await page.locator(`${LISTE} [wire\\:key^=ligne-] input[type=number]`).nth(1).fill('2');
                await calme(page, 700);
            },
            montrer: [`${LISTE} [wire\\:key^=ligne-]:nth-child(2) input[type=number]`, `p:has(> strong[data-test=total])`],
            hauteur: 430,
        },
        {
            titre: 'Envoie aux harpag’s',
            texte: 'Tout est bon ? Touche **Envoyer aux harpag’s**. Rien n’est encore buqué.',
            montrer: '[data-test=soumettre]',
            hauteur: 430,
        },
        {
            titre: 'Suis la décision',
            texte: 'En bas, **Les listes de bb** : en attente, validée ou refusée (avec le motif). **Retirer** tant qu’elle n’est pas traitée.',
            faire: async (page, { toucher }) => {
                await toucher(page, '[data-test=soumettre]');
                await page.locator('[data-test=message]').waitFor();
            },
            montrer: '[data-test=mes-listes] [wire\\:key^=liste-]',
            hauteur: 430,
        },
    ],
    details: [
        {
            titre: 'Tous à 1, tous à 0',
            texte: 'Au-dessus des PG, **Tous à 1** et **Tous à 0** changent toutes les quantités d’un coup. Pratique pour repartir de zéro.',
        },
        {
            titre: 'Retirer un PG',
            texte: 'La croix au bout de sa ligne l’enlève de la liste.',
        },
        {
            titre: 'Un seul tabagn’s',
            texte: 'Avec **Ou toute une prom’s**, remplis aussi **Tabagn’s** pour n’ajouter que les PG de ce tabagn’s.',
        },
    ],
    aRetenir: [
        'Envoyer ne buque **personne** : ce sont les harpag’s qui valident, et les PG sont débités à ce moment-là.',
        'Les harpag’s peuvent corriger les quantités avant de valider.',
        'La recette compte pour ton bar.',
    ],
    siCaCoince: [
        'Tu ne vois pas **Liste de buquage** : ton rôle n’a pas ce droit. Demande au chef² du rôle ou à un admin.',
        'Liste refusée : lis le motif sous la liste, corrige et renvoie-en une nouvelle.',
    ],
};
