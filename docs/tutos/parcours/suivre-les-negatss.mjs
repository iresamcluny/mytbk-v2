/** Les comptes en négatif d'une entité : les lire, les filtrer, les exporter. */
export default {
    cle: 'suivre-les-negatss',
    titre: 'Suivre les negat’ss',
    resume: 'Voir qui est en négatif, pour combien, et sortir la liste pour les relances.',
    famille: 'tresorerie',
    droits: ['voir_negatss'],
    ordre: 20,
    pour: 'les harpag’s',
    chemin: 'mode service › Negat’ss',
    compte: 'harpags.ha@example.test',
    role: 'Harpag',
    etapes: [
        {
            titre: 'Ouvre les negat’ss',
            texte: 'En mode service, dans tes outils, touche **Negat’ss**.',
            aller: '/service',
            montrer: '[data-test=ouvrir-negatss]',
            hauteur: 430,
        },
        {
            titre: 'Lis le total',
            texte: 'En haut : combien de comptes sont en négatif, et pour combien **au total**.',
            aller: '/service/harpags/negatss',
            montrer: 'p:has([data-test=total])',
            hauteur: 430,
        },
        {
            titre: 'Trouve quelqu’un',
            texte: 'Tape une buque ou une fam’s (1). Ou filtre par **prom’s** (2) et par **tabagn’s** (3).',
            montrer: ['input[placeholder^=Buque]', '[data-liste]:has(select[wire\\:model\\.live=promo]) .liste-bouton', '[data-liste]:has(select[wire\\:model\\.live=tbk]) .liste-bouton'],
            hauteur: 430,
        },
        {
            titre: 'Change le tri',
            texte: 'Touche **Tri** pour ranger la liste autrement. Au départ : le plus gros négatif en premier.',
            faire: async (page) => {
                await page.locator('[data-liste]:has(select[wire\\:model\\.live=tri]) .liste-bouton').click();
                await page.waitForTimeout(300);
            },
            montrer: '[data-liste]:has(select[wire\\:model\\.live=tri])',
            hauteur: 430,
        },
        {
            titre: 'Lis une ligne',
            texte: 'Chaque PG a sa prom’s, son **état** (actif, bloqué…) et son **solde**.',
            faire: async (page) => {
                await page.keyboard.press('Escape');
                await page.waitForTimeout(200);
            },
            montrer: '[data-test=negatss] tr:first-child',
            hauteur: 430,
        },
        {
            titre: 'Exporte la liste',
            texte: 'Touche **Exporter en CSV** : le fichier s’ouvre dans un tableur, avec les filtres choisis.',
            faire: async (page) => {
                await page.evaluate(() => { document.activeElement?.blur(); window.scrollTo(0, 0); });
            },
            montrer: '[data-test=exporter]',
            hauteur: 430,
        },
    ],
    aRetenir: [
        'Cette page ne fait que **montrer** : rien ne se modifie ici.',
        'Un compte encore en négatif à l’heure de coupure (3 h du matin par défaut) est **bloqué** tout seul. Il se débloque dès qu’il n’est plus négatif.',
        'Pour remettre un compte à flot : le PG recharge en ligne, ou tu le recharges (tuto **Recharger un compte**).',
    ],
    siCaCoince: [
        'La page est refusée : passe en mode service avec ton rôle de harpag’s (pas un rôle de bar).',
        'Tu ne vois que les comptes de **ton** entité (Asso ou MP) : c’est normal.',
    ],
};
