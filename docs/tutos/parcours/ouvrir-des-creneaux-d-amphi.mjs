/** Le gestionnaire d'amphi ouvre une plage réservable, puis suit les réservations : confirmer, déplacer, annuler. */
export default {
    cle: 'ouvrir-des-creneaux-d-amphi',
    titre: 'Ouvrir des créneaux d’amphi',
    resume: 'Ouvrir une plage où les PG réservent leur passage, puis confirmer, déplacer ou annuler les réservations.',
    famille: 'gestion',
    droits: ['gerer_amphis'],
    ordre: 40,
    pour: 'les gestionnaires d’amphi',
    chemin: 'mode service › Gérer les amphis',
    compte: 'amphis@example.test',
    role: 'Gestionnaires',
    ecran: 'pc',
    etapes: [
        {
            titre: 'Ouvre la gestion',
            texte: 'En mode service, dans tes outils, clique sur **Gérer les amphis**.',
            aller: '/service',
            faire: async (page, { calme }) => {
                // Une fenêtre plus étroite : la page se resserre et reste lisible dans une demi-colonne.
                await page.setViewportSize({ width: 760, height: 640 });
                await calme(page);
            },
            montrer: '[data-test=ouvrir-amphis]',
            hauteur: 330,
            taille: 'demi',
        },
        {
            titre: 'Choisis le jour et les heures',
            texte: 'Sous **Ouvrir une plage** : l’**Amphi** (1), le **Jour** (2), puis **De** et **À** (3), à l’heure de l’école.',
            aller: '/service/amphis',
            faire: async (page) => {
                const dansUneSemaine = await page.evaluate(() => {
                    const j = new Date(Date.now() + 7 * 86400000);
                    return `${j.getFullYear()}-${String(j.getMonth() + 1).padStart(2, '0')}-${String(j.getDate()).padStart(2, '0')}`;
                });
                await page.locator('[data-test=champ-jour]').fill(dansUneSemaine);
                await page.locator('[data-test=champ-heure-debut]').fill('18:00');
                await page.locator('[data-test=champ-heure-fin]').fill('20:00');
                await page.locator('[data-test=champ-heure-fin]').blur();
            },
            montrer: ['[data-liste]:has([data-test=champ-amphi]) [data-liste-bouton]', '[data-test=champ-jour]', '[data-test=champ-heure-debut]'],
            cadrer: '[data-test=ouvrir-plage]',
            taille: 'demi',
        },
        {
            titre: 'Ouvre la plage',
            texte: 'Donne un **Titre** si tu veux (« Répétitions du gala »), puis clique sur **Ouvrir la plage**. Les PG la voient tout de suite dans **Amphis**.',
            faire: async (page) => {
                await page.locator('[data-test=champ-titre-plage]').fill('Répétitions du gala');
                await page.locator('[data-test=champ-titre-plage]').blur();
            },
            montrer: ['[data-test=champ-titre-plage]', '[data-test=ouvrir]'],
            cadrer: '[data-test=ouvrir-plage]',
            taille: 'demi',
        },
        {
            titre: 'C’est ouvert',
            texte: 'La page de ta plage s’ouvre. Les réservations s’ajouteront sous **Ordre de passage**. **Toutes les plages** te ramène à la liste.',
            faire: async (page, { calme }) => {
                await page.locator('[data-test=ouvrir]').click();
                await page.locator('[data-test=reservations]').waitFor();
                await calme(page);
            },
            montrer: '[data-test=quand]',
            hauteur: 420,
            taille: 'demi',
        },
        {
            titre: 'Suis les réservations',
            texte: 'Dans **Plages à venir**, le badge **à confirmer** dit qu’on attend ta réponse. Clique sur la plage.',
            aller: '/service/amphis',
            montrer: '[data-test=ligne-plage]:has([data-test=en-attente])',
            cadrer: '[data-test=plages-a-venir]',
            taille: 'demi',
        },
        {
            titre: 'Confirme, déplace ou annule',
            texte: 'Chaque réservation dit qui passe et quand. **Confirmer** (1), **Déplacer** vers un créneau libre (2), ou **Annuler** avec une raison (3). La personne reçoit un mail.',
            faire: async (page, { calme }) => {
                await page.locator('[data-test=ligne-plage]:has([data-test=en-attente])').click();
                await page.locator('[data-test=reservations]').waitFor();
                await calme(page);
            },
            montrer: ['[data-test=reservation]:has([data-test=confirmer]) [data-test=confirmer]', '[data-test=reservation]:has([data-test=confirmer]) [data-test=deplacer]', '[data-test=reservation]:has([data-test=confirmer]) [data-test=annuler]'],
            cadrer: '[data-test=reservation]:has([data-test=confirmer])',
            taille: 'demi',
        },
    ],
    details: [
        {
            titre: 'Rétablir',
            texte: 'Une réservation annulée par erreur ? **Rétablir** la remet, tant que le créneau est libre.',
        },
        {
            titre: 'Le PDF à la place du PG',
            texte: 'Après la limite de dépôt, c’est toi qui ajoutes ou remplaces un PDF, sur la ligne de la réservation.',
        },
        {
            titre: 'Annuler toute la plage',
            texte: '**Annuler la plage**, avec une raison : toutes les réservations sont annulées. **Rouvrir la plage** défait tout.',
        },
    ],
    aRetenir: [
        'Hors des plages ouvertes, rien n’est réservable.',
        'Chaque confirmation, déplacement ou annulation envoie un mail à la personne.',
        'Les PDF sont effacés 7 jours après la plage : télécharge-les avant si tu en as besoin.',
    ],
    siCaCoince: [
        'Pas de **Gérer les amphis** dans tes outils : ton rôle n’a pas le droit de gérer les amphis. Demande à un admin.',
        '« Tu n’as pas encore d’amphi » : crée-le en bas de la page, sous **Nouvel amphi**.',
        'Message rouge à l’ouverture : la fin est avant le début, la plage est déjà passée ou trop courte. Corrige les heures.',
    ],
};
