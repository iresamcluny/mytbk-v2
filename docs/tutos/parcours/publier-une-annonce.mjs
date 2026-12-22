/** Écrire une annonce avec une image, la relire en aperçu, la publier, puis la retirer. */
const AFFICHE = new URL('../fichiers/affiche-tournoi.png', import.meta.url).pathname;

export default {
    cle: 'publier-une-annonce',
    titre: 'Publier une annonce',
    resume: 'Écrire une annonce avec une image, la relire, la mettre en ligne pour tous les PG, puis la retirer.',
    famille: 'gestion',
    droits: ['publier_annonce'],
    ordre: 10,
    pour: 'le bureau et ceux qui ont le droit de publier des annonces',
    chemin: 'Annonces › Gérer les annonces',
    compte: 'annonces@example.test',
    etapes: [
        {
            titre: 'Ouvre la gestion',
            texte: 'Dans le menu, touche **Annonces**, puis **Gérer les annonces**. Là, touche **Nouvelle annonce**.',
            aller: '/annonces/gestion',
            montrer: '[data-test=nouvelle]',
            hauteur: 430,
        },
        {
            titre: 'Écris l’annonce',
            texte: 'Un **Titre** court (1), puis le **Texte** (2) : quoi, quand, où.',
            astuce: 'Pour du gras, entoure le mot de deux étoiles de chaque côté.',
            aller: '/annonces/nouvelle',
            faire: async (page) => {
                await page.locator('[data-test=titre]').fill('Tournoi de baby-foot jeudi');
                await page.locator('[data-test=texte]').fill('Rendez-vous jeudi à 20 h au foy’s.\nInscris ton équipe de deux au bar avant mercredi.');
                await page.locator('[data-test=texte]').blur();
            },
            montrer: ['[data-test=titre]', '[data-test=texte]'],
            hauteur: 430,
        },
        {
            titre: 'Ajoute une image',
            texte: 'Sous **Ajouter une image**, choisis une photo. Décris-la en quelques mots dans la case à côté.',
            astuce: 'Six images au plus : elles défilent en carrousel.',
            faire: async (page, { calme }) => {
                await page.locator('[data-test=ajouter-image]').setInputFiles(AFFICHE);
                await page.locator('[data-test=image-en-attente]').waitFor();
                await calme(page, 600);
                await page.locator('[data-test=image-en-attente] input[type=text], [data-test=image-en-attente] input:not([type])').first().fill('Affiche du tournoi de baby-foot');
                await page.locator('[data-test=image-en-attente] input').first().blur();
            },
            montrer: '[data-test=image-en-attente]',
            hauteur: 430,
        },
        {
            titre: 'Normale ou importante ?',
            texte: 'Laisse éteint pour une info normale. Allume **Annonce importante** seulement si tout le monde doit la lire : elle s’affiche à chaque PG avec un bouton **J’ai lu**.',
            montrer: '[data-test=importante]',
            hauteur: 430,
        },
        {
            titre: 'Relis l’aperçu',
            texte: 'Touche **Aperçu** : tu vois l’annonce comme les PG la verront.',
            faire: async (page) => {
                await page.locator('[data-test=apercu]').click();
                await page.locator('[data-test=apercu-annonce]').waitFor();
            },
            montrer: '[data-test=apercu-annonce]',
            hauteur: 430,
        },
        {
            titre: 'Publie',
            texte: 'Tout est bon ? Touche **Publier**. L’annonce est en ligne tout de suite.',
            astuce: '**Enregistrer le brouillon** la garde sans la montrer.',
            montrer: '[data-test=publier]',
            hauteur: 430,
        },
        {
            titre: 'Retire-la plus tard',
            texte: 'Dans **Gérer les annonces**, ton annonce est **En ligne**. L’événement est passé ? Touche **Retirer**.',
            faire: async (page) => {
                await page.locator('[data-test=publier]').click();
                await page.waitForURL(/annonces\/gestion/);
            },
            montrer: '[data-test=ligne-annonce]:has-text("Tournoi de baby-foot jeudi") [data-test=retirer]',
            hauteur: 430,
        },
    ],
    details: [
        {
            titre: 'Qui l’a lue',
            texte: 'Pour une annonce importante : **lue par … sur …**. Tu l’as corrigée ? **Réafficher à tous** la remontre à chaque PG.',
            aller: '/annonces/gestion',
            faire: async (page) => {
                await page.locator('[data-test=lectures]').first().evaluate((e) => e.scrollIntoView({ block: 'center' }));
            },
            montrer: '[data-test=lectures]',
            cadrer: '[data-test=ligne-annonce]:has([data-test=lectures])',
            taille: 'large',
        },
        {
            titre: 'Corriger',
            texte: 'Dans **Gérer les annonces**, touche le titre d’une annonce pour la modifier.',
        },
        {
            titre: 'Ranger les images',
            texte: 'Les flèches à côté de chaque image changent l’ordre du carrousel.',
        },
    ],
    aRetenir: [
        'Une annonce normale s’affiche sur l’accueil et dans **Annonces**. Une importante s’affiche en plus à la prochaine page de chaque PG, une seule fois.',
        'Avec une date dans **En ligne à partir de** ou **Jusqu’au**, l’annonce part ou s’arrête toute seule.',
        'Une annonce retirée n’est pas perdue : **Remettre en ligne** la republie.',
    ],
    siCaCoince: [
        'Image refusée : il faut un JPEG, un PNG ou un WebP, pas trop lourd. Reprends la photo ou réduis-la.',
        'Pas de lien **Gérer les annonces** : ton rôle n’a pas le droit de publier. Demande à un admin.',
        'Trop d’annonces importantes et plus personne ne les lit : garde-les pour ce qui compte.',
    ],
};
