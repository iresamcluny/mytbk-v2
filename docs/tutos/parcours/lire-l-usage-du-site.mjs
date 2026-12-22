/** L'admin lit le compteur anonyme : quelles pages et quels boutons servent, lesquels personne n'ouvre. */

/** Quelques pages ouvertes par le menu, pour que les compteurs du site de démonstration ne soient pas vides. */
const PROMENADE = ['annonces', 'sondages', 'annuaire', 'annonces', 'amphis', 'annonces', 'sondages'];

export default {
    cle: 'lire-l-usage-du-site',
    titre: 'Lire l’usage du site',
    resume: 'Voir, sans savoir qui, les pages et les boutons qui servent le plus et ceux que personne n’ouvre.',
    famille: 'gestion',
    droits: ['reglages_avances'],
    ordre: 190,
    pour: 'les admins du site',
    chemin: 'menu › Administration › Usage du site',
    compte: 'admin@example.test',
    etapes: [
        {
            titre: 'Ouvre l’usage',
            texte: 'Ouvre le menu. Sous **Administration**, touche **Usage du site**.',
            faire: async (page, { ouvrirLeMenu, toucher, calme, site }) => {
                for (const route of PROMENADE) {
                    await page.goto(site + '/accueil');
                    await calme(page);
                    await ouvrirLeMenu(page);
                    await toucher(page, `[data-flux-sidebar] a[href$="/${route}"]`);
                    await page.waitForURL(new RegExp(`/${route}$`));
                    await calme(page);
                }
                await page.goto(site + '/accueil');
                await calme(page);
                await ouvrirLeMenu(page);
                // Le groupe Administration est replié : on le déplie, puis on fait défiler jusqu’au lien.
                if ((await page.locator('[data-test=menu-administration]').getAttribute('aria-expanded')) !== 'true') {
                    await toucher(page, '[data-test=menu-administration]');
                    await page.waitForTimeout(600);
                }
                await page.locator('[data-flux-sidebar] a[href$="/admin/usage"]').evaluate((e) => e.scrollIntoView({ block: 'center' }));
                await page.waitForTimeout(200);
            },
            montrer: '[data-flux-sidebar] a[href$="/admin/usage"]',
            hauteur: 430,
        },
        {
            titre: 'Choisis la période',
            texte: 'Dans **Période** : les 7, 30 ou 90 derniers jours, ou les 12 derniers mois.',
            aller: '/admin/usage',
            montrer: '[data-liste]:has([data-test=periode]) [data-liste-bouton]',
            hauteur: 430,
        },
        {
            titre: 'Les semaines',
            texte: '**Pages ouvertes par semaine** : une barre par semaine. Le site sert-il plus ou moins qu’avant ?',
            montrer: '[data-test=semaines]',
            hauteur: 430,
        },
        {
            titre: 'Les pages',
            texte: '**Les plus utilisés** en haut, **les moins utilisés** dessous. Une page à 0, personne ne l’ouvre : faut-il la montrer mieux, ou la retirer ?',
            astuce: 'Chaque page est nommée par son adresse (« annonces », « admin.usage »…).',
            faire: async (page) => {
                await page.locator('[data-test=usage-pages]').evaluate((e) => e.scrollIntoView({ block: 'start' }));
            },
            montrer: '[data-test=usage-pages] [data-flux-card]:first-child',
            hauteur: 560,
        },
        {
            titre: 'Les clics',
            texte: '**Clics** : les liens du menu (**menu:…**) et les raccourcis de l’accueil (**raccourci:…**) touchés.',
            faire: async (page) => {
                await page.locator('[data-test=usage-clics]').evaluate((e) => e.scrollIntoView({ block: 'start' }));
            },
            montrer: '[data-test=usage-clics] [data-flux-card]:first-child',
            hauteur: 430,
        },
    ],
    details: [
        {
            titre: 'Mon accueil',
            texte: '**Choix dans Mon accueil** : les raccourcis que les PG ajoutent et les blocs qu’ils cachent.',
        },
        {
            titre: 'Couper le compteur',
            texte: 'Dans **Réglages**, le réglage **usage.actif** à 0 arrête tout comptage. **usage.conservation_jours** dit combien de temps on garde les chiffres.',
        },
    ],
    aRetenir: [
        'C’est anonyme : on compte, on ne sait jamais qui. Ni nom, ni adresse IP.',
        'Les compteurs plus vieux que la durée de conservation (400 jours par défaut) sont effacés tout seuls.',
    ],
    siCaCoince: [
        'Pas de **Usage du site** dans le menu : il faut le droit aux réglages avancés (admin iresam).',
        '« Rien de compté sur cette période » : le compteur est coupé dans les réglages, ou la période est trop courte.',
    ],
};
