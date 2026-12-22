/** Le trésorier annule un envoi entre PG fait par erreur : le destinataire est débité, l'expéditeur recrédité. */
import { donnerLaPermission, enTantQue, repos } from '../preparer.mjs';

export default {
    cle: 'annuler-un-envoi-entre-pg',
    titre: 'Annuler un envoi entre PG',
    resume: 'Un PG a envoyé de l’argent au mauvais PG : tu défais l’envoi.',
    famille: 'tresorerie',
    droits: ['tresorerie'],
    ordre: 120,
    pour: 'les trésoriers',
    chemin: 'mode service › menu › Envois entre PG',
    ilFaut: 'l’accord du PG qui a reçu l’argent',
    compte: 'tresorier.asso@example.test',
    role: 'Trésorier',
    etapes: [
        {
            titre: 'Ouvre les envois',
            texte: 'En mode service, ouvre le menu et touche **Envois entre PG**.',
            faire: async (page, { site, calme, ouvrirLeMenu }) => {
                // Avant : le zident du bb reçoit 20 € (rechargement par les harpag's), puis en envoie 10 à un autre PG.
                await donnerLaPermission(page, site, 'Harpag\'s HA', 'recharger_a_l_ancienne');
                await enTantQue(page, site, 'harpags.ha@example.test', 'Harpag', async (harpags) => {
                    await harpags.goto(site + '/service/recharger');
                    await repos(harpags);
                    await harpags.locator('[data-test=recherche]').pressSequentially('Zizou', { delay: 40 });
                    await harpags.locator('[data-test=recharger] button[wire\\:key^=cible-]').first().click();
                    await harpags.locator('[data-test=cible]').waitFor();
                    await harpags.locator('[data-test=montant]').fill('20,00');
                    await harpags.locator('[data-test=valider]').click();
                    await harpags.locator('[data-test=message]').waitFor();
                });
                await enTantQue(page, site, 'zident.bb@example.test', null, async (pg) => {
                    await pg.goto(site + '/envoyer');
                    await repos(pg);
                    await pg.locator('[data-test=recherche]').pressSequentially('bis', { delay: 40 });
                    await pg.locator('[data-test=resultat]').first().click();
                    await pg.locator('[data-test=destinataire]').waitFor();
                    await pg.locator('[data-test=montant]').fill('10,00');
                    await pg.locator('[data-test=motif]').fill('La pizza d’hier');
                    await pg.locator('[data-test=continuer]').click();
                    await pg.locator('[data-test=mot-de-passe]').fill('password');
                    await pg.locator('[data-test=envoyer]').click();
                    await pg.locator('[data-test=message]').waitFor();
                });
                await page.goto(site + '/service');
                await calme(page);
                await ouvrirLeMenu(page);
            },
            montrer: '[data-test=menu-envois-tresorier]',
            hauteur: 430,
        },
        {
            titre: 'Trouve l’envoi',
            texte: 'Les derniers envois sont en haut. Tu lis **qui** a envoyé **à qui**, combien, quand, et le motif.',
            aller: '/service/envois',
            montrer: '[data-test=envoi]',
            hauteur: 430,
        },
        {
            titre: 'Dis pourquoi',
            texte: 'Écris **pourquoi** tu annules (1), puis touche **Annuler l’envoi** (2) et confirme.',
            faire: async (page) => {
                await page.locator('[data-test=envoi] [data-test=motif-annulation]').first().fill('Envoyé au mauvais PG');
            },
            montrer: ['[data-test=envoi] [data-test=motif-annulation]', '[data-test=envoi] [data-test=annuler]'],
            hauteur: 430,
        },
        {
            titre: 'C’est annulé',
            texte: 'Le message vert confirme (1). Celui qui avait reçu est débité, l’autre est recrédité. L’envoi reste affiché, **barré** (2).',
            faire: async (page, { toucher }) => {
                page.once('dialog', (boite) => boite.accept());
                await toucher(page, '[data-test=envoi] [data-test=annuler]');
                await page.locator('[data-test=message]').waitFor();
            },
            montrer: ['[data-test=message]', '[data-test=envoi]'],
            hauteur: 520,
        },
    ],
    aRetenir: [
        'Le PG qui a envoyé **ne peut pas annuler** lui-même : il passe par toi.',
        'Annule seulement si celui qui a reçu est d’accord : c’est son compte qui est débité.',
        'Pastille **À vérifier** : l’expéditeur venait de recharger le même montant. Ça peut être de l’argent volé qu’on fait passer à un autre compte : regarde de près.',
    ],
    siCaCoince: [
        '« Indique pourquoi tu annules cet envoi » : le motif est obligatoire.',
        'Tu ne vois que les envois de **ton** compte (Asso ou MP).',
    ],
};
