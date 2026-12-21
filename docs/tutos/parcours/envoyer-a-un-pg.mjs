/** Envoyer de l'argent à un autre PG : préparer, relire, confirmer avec son mot de passe. */
export default {
    cle: 'envoyer-a-un-pg',
    titre: 'Envoyer de l’argent à un PG',
    resume: 'Rembourser un pote : l’argent passe de ton compte au sien.',
    famille: 'pg',
    ordre: 30,
    pour: 'tous les PG',
    chemin: 'menu › Envoyer à un PG',
    ilFaut: 'ton mot de passe',
    compte: 'tresorier.asso@example.test',
    etapes: [
        {
            titre: 'Ouvre la page',
            texte: 'Sur l’accueil, sous tes soldes, touche **Envoyer à un PG**.',
            aller: '/accueil',
            montrer: '[data-test=lien-envoyer]',
            hauteur: 370,
        },
        {
            titre: 'Cherche le PG',
            texte: 'Choisis ton compte (1). Tape sa buque, sa fam’s ou son nom, puis touche sa ligne (2).',
            aller: '/envoyer',
            faire: async (page) => {
                await page.evaluate(() => window.scrollTo(0, 0));
                await page.locator('[data-test=recherche] input, input[data-test=recherche]').first().pressSequentially('zizou', { delay: 60 });
                await page.locator('[data-test=resultat]').first().waitFor();
            },
            montrer: ['[data-liste]:has([data-test=entite])', '[data-test=resultat]'],
            hauteur: 370,
        },
        {
            titre: 'Tape le montant',
            texte: 'Écris le **Montant** (1) et, si tu veux, un motif. Touche **Continuer** (2).',
            faire: async (page) => {
                await page.locator('[data-test=resultat]').first().click();
                await page.locator('[data-test=destinataire]').waitFor();
                await page.locator('[data-test=montant] input, input[data-test=montant]').first().fill('5,00');
                await page.locator('[data-test=motif] input, input[data-test=motif]').first().fill('La pizza d’hier');
            },
            montrer: ['[data-test=montant]', '[data-test=continuer]'],
            hauteur: 370,
        },
        {
            titre: 'Relis',
            texte: 'Vérifie le nom et le montant. Une erreur ? Touche **Modifier**.',
            faire: async (page) => {
                await page.locator('[data-test=continuer]').click();
                await page.locator('[data-test=confirmer]').waitFor();
            },
            montrer: 'dl',
            hauteur: 370,
        },
        {
            titre: 'Confirme',
            texte: 'Tape **Ton mot de passe** (1), puis touche **Envoyer** (2).',
            faire: async (page) => {
                await page.locator('[data-test=mot-de-passe] input, input[data-test=mot-de-passe]').first().fill('password');
            },
            montrer: ['[data-test=mot-de-passe]', '[data-test=envoyer]'],
            hauteur: 370,
        },
        {
            titre: 'C’est envoyé',
            texte: 'Le message vert confirme. L’envoi est rangé dans **Mes derniers envois**.',
            faire: async (page) => {
                await page.locator('[data-test=envoyer]').click();
                await page.locator('[data-test=message]').waitFor();
            },
            montrer: '[data-test=message]',
            hauteur: 370,
        },
    ],
    details: [
        {
            titre: 'Tes envois',
            texte: '**Mes derniers envois**, en bas de la page : ce que tu as envoyé, et en vert ce que tu as reçu. Un envoi annulé par le trésorier est barré.',
            taille: 'large',
            aller: '/envoyer',
            montrer: '[data-test=envoi]',
            cadrer: '[data-test=derniers]',
        },
        {
            titre: 'Mauvais PG ?',
            texte: 'Touche **Changer** à côté de son nom, et cherche de nouveau.',
            faire: async (page) => {
                await page.evaluate(() => window.scrollTo(0, 0));
                await page.locator('[data-test=recherche] input, input[data-test=recherche]').first().pressSequentially('zizou', { delay: 40 });
                await page.locator('[data-test=resultat]').first().click();
                await page.locator('[data-test=destinataire]').waitFor();
            },
            montrer: '[data-test=destinataire] button',
            cadrer: '[data-test=destinataire]',
        },
    ],
    aRetenir: [
        'L’argent reste sur le même compte : Asso vers Asso, MP vers MP.',
        'Jamais en négatif : tu envoies au plus ton solde.',
        'Tu ne peux pas annuler toi-même : en cas d’erreur, vois le trésorier.',
    ],
    siCaCoince: [
        '**Personne de trouvé** : le PG n’a pas de compte sur ce compte-là. Change de compte, ou essaie sa fam’s.',
        '5 mots de passe faux : l’envoi est bloqué 15 minutes. Attends, ou change ton mot de passe.',
    ],
};
