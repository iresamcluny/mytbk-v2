/** Les harpag's vérifient le ticket joint à chaque entrée de stock des bars : vérifié, ou à refaire. */
import { enTantQue, ilYA, recevoirDuStock } from '../preparer.mjs';

/** Repère la pièce sans écart (« bonne ») et celle avec un écart (« ecart ») : Livewire efface ces marques à chaque réponse. */
const reperer = (page) => page.evaluate(() => {
    for (const piece of document.querySelectorAll('[data-test=piece]')) {
        piece.dataset.tuto = piece.querySelector('[data-test=ecart]') ? 'ecart' : 'bonne';
    }
});

export default {
    cle: 'verifier-les-justificatifs',
    titre: 'Vérifier les justificatifs',
    resume: 'Chaque achat de stock d’un bar arrive avec son ticket : contrôle que le total colle.',
    famille: 'tresorerie',
    droits: ['verifier_justificatifs'],
    ordre: 70,
    pour: 'les harpag’s',
    chemin: 'mode service › Justificatifs',
    compte: 'harpags.ha@example.test',
    role: 'Harpag',
    etapes: [
        {
            titre: 'Ouvre les justificatifs',
            texte: 'En mode service, dans tes outils, touche **Justificatifs**.',
            faire: async (page, { site, calme }) => {
                // Avant : le zident du bb rentre deux livraisons avec leur ticket (une juste, une avec un écart).
                await enTantQue(page, site, 'zident.bb@example.test', 'bb', async (zident) => {
                    await recevoirDuStock(zident, site, 'Brasserie des Tilleuls', '48,00', '51,30');
                    await recevoirDuStock(zident, site, 'Épicerie du Cèdre', '54,20', '54,20');
                });
                await page.goto(site + '/service');
                await calme(page);
            },
            montrer: '[data-test=ouvrir-justificatifs]',
            hauteur: 430,
        },
        {
            titre: 'Compare les totaux',
            texte: 'Pour chaque pièce : ce que le bar dit avoir **payé** et le **TTC de la pièce**. Touche **Voir la pièce** pour l’ouvrir.',
            aller: '/service/harpags/justificatifs',
            faire: async (page, { calme }) => {
                // La période part du 1er du mois : on la fait commencer une semaine plus tôt, pour que l'exemple marche aussi le 1er.
                await page.locator('input[wire\\:model\\.live=debut]').fill(await ilYA(page, 7));
                await page.locator('[data-test=piece]').first().waitFor();
                await calme(page);
                await reperer(page);
            },
            montrer: '[data-tuto=bonne] > div:nth-child(2)',
            hauteur: 430,
        },
        {
            titre: 'Ça colle ? Vérifié',
            texte: 'Les deux totaux sont les mêmes et la pièce est lisible : touche **Vérifié**.',
            faire: reperer,
            montrer: '[data-tuto=bonne] [data-test=verifier]',
            hauteur: 430,
        },
        {
            titre: 'Un écart ? À refaire',
            texte: 'L’**écart** est écrit en orange. Écris un **motif** (1), le bar le lira, puis touche **À refaire** (2).',
            faire: async (page, { toucher, calme }) => {
                await toucher(page, '[data-tuto=bonne] [data-test=verifier]');
                await calme(page, 700);
                await reperer(page);
                await page.locator('[data-tuto=ecart] input').fill('Total différent du ticket');
            },
            montrer: ['[data-tuto=ecart] input', '[data-tuto=ecart] [data-test=a-refaire]'],
            hauteur: 430,
        },
        {
            titre: 'Retrouve tes décisions',
            texte: 'Une pièce traitée quitte la liste. Pour la revoir : en haut, **Statut** sur **Tous**. **Annuler cette décision** rattrape une erreur.',
            faire: async (page, { toucher, calme }) => {
                await toucher(page, '[data-tuto=ecart] [data-test=a-refaire]');
                await calme(page, 700);
                await page.locator('select[wire\\:model\\.live=statut]').evaluate((liste) => {
                    liste.value = '';
                    liste.dispatchEvent(new Event('change', { bubbles: true }));
                });
                await calme(page, 700);
            },
            montrer: '[data-test=annuler-decision]',
            hauteur: 430,
        },
        {
            titre: 'Donne tout à la compta',
            texte: '**Liste (CSV)** : le tableau des pièces. **Pièces de la période (ZIP)** : tous les tickets, rangés par bar.',
            faire: async (page) => {
                await page.evaluate(() => window.scrollTo(0, 0));
            },
            montrer: ['[data-test=exporter-csv]', '[data-test=telecharger-archive]'],
            hauteur: 430,
        },
    ],
    aRetenir: [
        '**À refaire** : le bar voit ton motif sur son écran Réception et envoie une autre pièce.',
        '**Ticket perdu** : le bar a écrit pourquoi. À toi de juger.',
        'Les pièces sont gardées 10 ans.',
    ],
    siCaCoince: [
        '« Aucune pièce avec ces filtres » : élargis les dates **Du / Au**, ou mets **Statut** sur **Tous**.',
        'Rien ne se passe sur **À refaire** : le motif est obligatoire.',
    ],
};
