/** Réserver un créneau d'amphi, puis déposer son PDF dans « Mes réservations ». */
const PDF = new URL('../fichiers/mon-projet.pdf', import.meta.url).pathname;

export default {
    cle: 'reserver-un-amphi',
    titre: 'Réserver un amphi',
    resume: 'Prendre un créneau pour ta présentation et déposer ton PDF.',
    famille: 'pg',
    ordre: 70,
    pour: 'tous les PG',
    chemin: 'menu › Amphis',
    ilFaut: 'ton PDF (tu peux le déposer plus tard)',
    compte: 'tresorier.asso@example.test',
    etapes: [
        {
            titre: 'Ouvre Amphis',
            texte: 'Ouvre le menu et touche **Amphis**.',
            aller: '/accueil',
            faire: async (page, { ouvrirLeMenu }) => {
                await ouvrirLeMenu(page);
            },
            montrer: '[data-test=menu-amphis]',
            hauteur: 410,
        },
        {
            titre: 'Choisis un créneau',
            texte: 'Chaque jour montre ses créneaux. Sur une ligne **Libre**, touche **Réserver**.',
            astuce: 'Rien cette semaine ? Passe à la suivante avec la flèche **›**.',
            aller: '/amphis',
            faire: async (page, { calme }) => {
                // Les plages de démo sont « demain » : un dimanche, elles sont dans la semaine suivante.
                if (await page.locator('[data-test=reserver-ici]').count() === 0) {
                    await page.locator('[data-test=semaine-suivante]').click();
                    await calme(page);
                }
            },
            montrer: '[data-test=reserver-ici]',
            hauteur: 410,
        },
        {
            titre: 'Remplis et réserve',
            texte: 'Règle le **Début** et la **Durée**, écris un **Titre** (1), puis touche **Réserver** (2).',
            astuce: 'Tout le monde voit le titre, jamais ton nom.',
            faire: async (page) => {
                await page.locator('[data-test=reserver-ici]').first().click();
                await page.locator('[data-test=formulaire-reservation]').waitFor();
                await page.locator('[data-test=formulaire-reservation] input[type=text], [data-test=formulaire-reservation] input:not([type])').first().fill('Mon projet de drone');
                // Le formulaire entier sous l'en-tête collé en haut de l'écran.
                await page.locator('[data-test=formulaire-reservation]').evaluate((formulaire) => {
                    formulaire.scrollIntoView({ block: 'start' });
                    window.scrollBy(0, -80);
                });
            },
            montrer: ['[data-test=champ-titre]', '[data-test=reserver]'],
            cadrer: '[data-test=formulaire-reservation]',
        },
        {
            titre: 'C’est réservé',
            texte: 'Tu arrives dans **Mes réservations**. Ton créneau est **En attente** : le gestionnaire doit le confirmer.',
            faire: async (page) => {
                await page.locator('[data-test=reserver]').click();
                await page.waitForURL((adresse) => adresse.pathname.includes('mes-reservations'));
                await page.locator('[data-test=reservation]').first().waitFor();
            },
            montrer: '[data-test=statut]',
            hauteur: 410,
        },
        {
            titre: 'Dépose ton PDF',
            texte: 'Sous **Ton PDF**, choisis ton fichier (1), puis touche **Envoyer** (2).',
            faire: async (page, { calme }) => {
                await page.locator('[data-test=reservation] input[type=file]').first().setInputFiles(PDF);
                await calme(page, 800);
            },
            montrer: ['[data-test=pdf] div:has(> [data-flux-input-file], > * [data-test=champ-pdf]):not(:has([data-test=deposer]))', '[data-test=deposer]'],
            hauteur: 410,
        },
        {
            titre: 'C’est déposé',
            texte: 'Le nom du fichier s’affiche. Tu peux encore le **Remplacer** ou le **Retirer**.',
            faire: async (page) => {
                await page.locator('[data-test=deposer]').first().click();
                await page.locator('[data-test=ouvrir-pdf]').waitFor();
            },
            montrer: '[data-test=ouvrir-pdf]',
            hauteur: 410,
        },
    ],
    details: [
        {
            titre: 'Changer le titre',
            texte: 'Dans **Mes réservations**, **Modifier** change le titre ou la description de ton créneau.',
            aller: '/amphis/mes-reservations',
            montrer: '[data-test=modifier]',
            cadrer: '[data-test=modifier] >> xpath=..',
        },
        {
            titre: 'Un seul amphi',
            texte: 'En haut du calendrier, la liste n’affiche qu’un amphi. **Aujourd’hui** revient à la semaine en cours.',
            aller: '/amphis',
            montrer: '[data-liste]:has([data-test=filtre-amphi])',
            cadrer: 'div.flex.flex-wrap.items-end:has([data-test=semaine])',
        },
    ],
    aRetenir: [
        'Un seul créneau par plage, de 5 à 30 minutes.',
        'Que du PDF, 10 Mo au plus. Tu peux le changer jusqu’à 10 minutes avant le début de la plage.',
        '**Annuler la réservation** libère ton créneau et efface ton PDF.',
    ],
    siCaCoince: [
        '**Aucune plage n’est ouverte cette semaine** : regarde la semaine suivante, ou demande au gestionnaire de l’amphi.',
        '**Le dépôt est fermé** : pour ajouter ou changer ton PDF, préviens le gestionnaire de l’amphi.',
    ],
};
