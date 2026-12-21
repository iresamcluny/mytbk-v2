/** Mes données (RGPD) : voir ce qui est gardé, relire la charte, tout télécharger, demander l'effacement. */
const GARDE = 'div:has(> [data-flux-heading]:text-is("Ce que MyTBK garde"))';
const EFFACER = '[data-test=effacement] button';

export default {
    cle: 'recuperer-mes-donnees',
    titre: 'Récupérer ou effacer mes données',
    resume: 'Voir ce que MyTBK garde sur toi, le télécharger, ou demander à tout effacer.',
    famille: 'pg',
    ordre: 150,
    pour: 'tous les PG',
    chemin: 'tes initiales › Mon compte › Mes données',
    compte: 'tresorier.asso@example.test',
    etapes: [
        {
            titre: 'Ouvre Mes données',
            texte: 'Dans **Mon compte** (tes initiales en haut à droite), touche **Mes données**.',
            aller: '/settings/compte',
            montrer: 'a[href$="/settings/donnees"]',
            hauteur: 430,
        },
        {
            titre: 'Vois ce qui est gardé',
            texte: '**Ce que MyTBK garde** : tes comptes, tes groupes, tes rôles, et la date où tu as accepté la charte.',
            aller: '/settings/donnees',
            montrer: GARDE,
            hauteur: 430,
        },
        {
            titre: 'Relis la charte',
            texte: 'Sur la ligne **Charte**, touche **relire** pour la lire en entier.',
            montrer: `${GARDE} a[href$="/charte"]`,
            hauteur: 430,
        },
        {
            titre: 'Télécharge tout',
            texte: 'Touche **Télécharger (JSON)** : un fichier avec ton compte et tous tes mouvements.',
            montrer: '[data-test=exporter]',
            hauteur: 430,
        },
        {
            titre: 'Demande l’effacement',
            texte: 'Tu quittes l’école ? Touche **Demander l’effacement**, puis **OK** pour confirmer.',
            montrer: EFFACER,
            hauteur: 430,
        },
        {
            titre: 'C’est demandé',
            texte: '**Demande envoyée** : l’I-Resam la traite sous un mois. D’ici là, **Retirer ma demande** l’annule.',
            faire: async (page) => {
                page.once('dialog', (dialogue) => dialogue.accept());
                await page.locator(EFFACER).click();
                await page.locator('[data-test=effacement]').getByText('Demande envoyée').waitFor();
            },
            montrer: '[data-test=effacement] .rounded-lg',
            hauteur: 430,
        },
    ],
    details: [
        {
            titre: 'Corriger ton nom',
            texte: 'Sous **Identité**, touche **Corriger** pour changer ton prénom ou ton nom. Une erreur ? **Annuler** juste après.',
            aller: '/settings/donnees',
            faire: async (page) => {
                // On retire la demande d'effacement du parcours, pour laisser le compte de démo propre.
                await page.locator('[data-test=effacement] button').click();
                await page.locator('[data-test=effacement]').getByText('Demander l’effacement').waitFor();
            },
            montrer: '[data-test=identite] button',
            cadrer: '[data-test=identite]',
        },
        {
            titre: 'Pourquoi et combien de temps',
            texte: 'Le lien **Confidentialité**, sous la liste, dit à quoi sert chaque donnée et quand elle est effacée.',
        },
    ],
    aRetenir: [
        'Effacer = ton nom, ta buque, ta fam’s et ton mail disparaissent, et ton compte est fermé. Tes mouvements restent dans la compta, sans ton nom.',
        'Ton solde doit être à **zéro** : sinon, règle-le ou fais-toi rembourser avant.',
    ],
    siCaCoince: [
        'Ta buque, ta fam’s ou ton mail sont faux : seul l’I-Resam les corrige.',
        'Un cadre orange dit que ta demande n’a pas pu être traitée : lis la raison, règle-la, puis redemande.',
    ],
};
