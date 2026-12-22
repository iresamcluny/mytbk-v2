/** Le trésorier répond aux PG qui contestent un buquage : accepter (le buquage est annulé) ou refuser (avec une réponse). */
import { buquerPourUnService, enTantQue, repos } from '../preparer.mjs';

export default {
    cle: 'traiter-une-contestation',
    titre: 'Traiter une contestation',
    resume: 'Un PG conteste un buquage : tu acceptes (il est remboursé) ou tu refuses avec une réponse.',
    famille: 'tresorerie',
    droits: ['tresorerie', 'contester_pour_le_service'],
    ordre: 100,
    pour: 'les trésoriers',
    chemin: 'mode service › Contestations',
    compte: 'tresorier.asso@example.test',
    role: 'Trésorier',
    etapes: [
        {
            titre: 'Ouvre les contestations',
            texte: 'En mode service, dans tes outils, touche **Contestations**.',
            faire: async (page, { site, calme }) => {
                // Avant : les harpag's buquent deux fois le zident du bb, qui conteste les deux buquages.
                await enTantQue(page, site, 'harpags.ha@example.test', 'Harpag', async (harpags) => {
                    await buquerPourUnService(harpags, site, 'Zizou', '12,50', 'Pull taille M');
                    await buquerPourUnService(harpags, site, 'Zizou', '15,00', 'Cotisation gala');
                });
                await enTantQue(page, site, 'zident.bb@example.test', null, async (pg) => {
                    for (const [description, motif] of [['Pull', 'Je n’ai pas commandé de pull'], ['Cotisation', 'J’ai déjà payé en liquide']]) {
                        await pg.goto(site + '/contestations');
                        await repos(pg);
                        const ligne = pg.locator('[data-test=contestable]', { hasText: description }).first();
                        await ligne.locator('input').fill(motif);
                        await ligne.locator('[data-test=contester]').click();
                        await pg.locator('[data-test=message]').waitFor();
                        await repos(pg);
                    }
                });
                await page.goto(site + '/service');
                await calme(page);
            },
            montrer: '[data-test=ouvrir-contestations]',
            hauteur: 430,
        },
        {
            titre: 'Lis la demande',
            texte: 'Chaque ligne dit le montant, le PG, le buquage et, entre guillemets, **pourquoi** il conteste.',
            astuce: '« avant le… » : la date limite pour répondre.',
            aller: '/service/contestations',
            montrer: '[data-test=a-traiter]',
            hauteur: 430,
        },
        {
            titre: 'Il a raison ? Accepte',
            texte: 'Touche **Accepter** puis confirme. Le buquage est annulé et le PG est recrédité.',
            montrer: '[data-test=a-traiter] [data-test=accepter]',
            hauteur: 430,
        },
        {
            titre: 'C’est remboursé',
            texte: 'Le message vert confirme. La demande passe dans **Déjà traitées**.',
            faire: async (page, { toucher }) => {
                page.once('dialog', (boite) => boite.accept());
                await toucher(page, '[data-test=a-traiter] [data-test=accepter]');
                await page.locator('[data-test=message]').waitFor();
            },
            montrer: '[data-test=message]',
            hauteur: 430,
        },
        {
            titre: 'Il a tort ? Refuse',
            texte: 'Écris ta **réponse** (1) : le PG la lira. Puis touche **Refuser** (2).',
            faire: async (page) => {
                await page.locator('[data-test=a-traiter] input').first().fill('Tu as signé la liste du gala.');
            },
            montrer: ['[data-test=a-traiter] input', '[data-test=a-traiter] [data-test=refuser]'],
            hauteur: 430,
        },
        {
            titre: 'Un refus se rouvre',
            texte: 'Tu as refusé trop vite ? Dans **Déjà traitées**, touche **Rouvrir**.',
            faire: async (page, { toucher }) => {
                await toucher(page, '[data-test=a-traiter] [data-test=refuser]');
                await page.locator('[data-test=rouvrir]').waitFor();
            },
            montrer: '[data-test=rouvrir]',
            hauteur: 430,
        },
    ],
    aRetenir: [
        'Accepter **annule le buquage** par une ligne inverse : rien n’est effacé.',
        'Le PG est prévenu de ta décision et lit ta réponse dans MyTBK.',
        'Tu as 7 jours pour répondre (réglage du site). Après, la demande est marquée **En retard**.',
    ],
    siCaCoince: [
        'Rien ne se passe quand tu refuses : la réponse est obligatoire, écris-la d’abord.',
        'La page est refusée : elle est réservée aux trésoriers.',
    ],
};
