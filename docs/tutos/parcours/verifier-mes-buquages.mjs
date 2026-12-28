/** Relire ses buquages et en contester un auprès du trésorier. */
export default {
    cle: 'verifier-mes-buquages',
    titre: 'Vérifier mes buquages',
    resume: 'Relire tout ce qui a bougé sur tes comptes et contester un montant qui ne va pas.',
    famille: 'pg',
    ordre: 40,
    pour: 'tous les PG',
    chemin: 'menu › Mes buquages',
    compte: 'tresorier.asso@example.test',
    etapes: [
        {
            titre: 'Ouvre Mes buquages',
            texte: 'Ouvre le menu et touche **Mes buquages**.',
            astuce: 'Ou, sur l’accueil : **Un montant qui ne va pas ? Mes buquages**.',
            aller: '/accueil',
            faire: async (page, { ouvrirLeMenu }) => {
                await ouvrirLeMenu(page);
            },
            montrer: '[data-flux-sidebar] a[href$="/contestations"]',
            hauteur: 410,
        },
        {
            titre: 'Relis la liste',
            texte: 'Chaque ligne : le bar, la date et le montant. Tes recharges et tes envois y sont aussi. Point bleu = compte Asso, violet = compte MP.',
            aller: '/contestations',
            montrer: '[data-test=contestables]',
            hauteur: 410,
        },
        {
            titre: 'Dis pourquoi',
            texte: 'Sous le buquage qui cloche, écris **Pourquoi tu contestes** (1), puis touche **Contester** (2).',
            faire: async (page) => {
                await page.locator('[data-test=contestable] input').first().fill('Je n’étais pas au bar ce soir-là');
            },
            montrer: ['[data-test=contestable] input', '[data-test=contestable] [data-test=contester]'],
            hauteur: 410,
        },
        {
            titre: 'C’est transmis',
            texte: 'Le message vert confirme : le trésorier est prévenu.',
            faire: async (page) => {
                await page.locator('[data-test=contester]').first().click();
                await page.locator('[data-test=message]').waitFor();
            },
            montrer: '[data-test=message]',
            hauteur: 410,
        },
        {
            titre: 'Suis la réponse',
            texte: 'Plus bas, **Tes contestations** donne l’état et la date de réponse. Tu t’es trompé ? Touche **Retirer**.',
            montrer: '[data-test=contestation]',
            hauteur: 410,
        },
    ],
    details: [
        {
            titre: 'Lire la réponse',
            texte: 'Sous **Tes contestations**, l’étiquette passe de **En attente** à **Acceptée** ou **Refusée**, avec la **Réponse du trésorier** juste dessous.',
        },
        {
            titre: 'Réponse en retard',
            texte: 'Écrit en orange quand le trésorier tarde : va le voir, ou relance-le.',
        },
    ],
    aRetenir: [
        'Tu peux contester un buquage jusqu’à 60 jours après.',
        'Le trésorier répond sous 7 jours. S’il accepte, le buquage est annulé et l’argent revient sur ton compte.',
        'Tu es prévenu de la réponse par mail.',
    ],
    siCaCoince: [
        'Le message rouge demande un motif : écris pourquoi avant de toucher **Contester**.',
        'Pas de bouton **Contester** : le buquage est trop vieux, annulé ou déjà contesté. Vois le trésorier.',
    ],
};
