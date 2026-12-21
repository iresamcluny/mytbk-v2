/**
 * Recharger son compte Asso en ligne (HelloAsso).
 * Il faut que le rechargement en ligne soit ouvert (réglages helloasso.* et
 * rechargement.helloasso_actif) : sans eux, la page dit « fermé ». Le paiement
 * lui-même se fait chez HelloAsso : le parcours s'arrête au bouton.
 */
export default {
    cle: 'recharger-mon-compte',
    titre: 'Recharger mon compte',
    resume: 'Remettre de l’argent sur ton compte Asso, par carte, depuis ton téléphone.',
    famille: 'pg',
    ordre: 20,
    pour: 'tous les PG',
    chemin: 'menu › Recharger mon compte',
    ilFaut: 'ta carte bancaire',
    compte: 'tresorier.asso@example.test',
    etapes: [
        {
            titre: 'Ouvre la page',
            texte: 'Sur l’accueil, sous tes soldes, touche **Recharger mon compte**.',
            astuce: 'Solde déjà haut ? Le bouton disparaît : passe par le menu.',
            aller: '/accueil',
            montrer: '[data-test=lien-recharger]',
            hauteur: 410,
        },
        {
            titre: 'Choisis le montant',
            texte: 'Touche un montant tout prêt (1), ou tape le tien dans **Montant (€)** (2).',
            aller: '/recharger',
            faire: async (page) => {
                await page.locator('[data-test=suggestion]').nth(1).click();
            },
            montrer: ['[data-test=suggestion]:nth-of-type(2)', '[data-test=montant]'],
            hauteur: 410,
        },
        {
            titre: 'Lance le paiement',
            texte: 'Touche **Payer avec HelloAsso**. Tu quittes MyTBK pour le site de paiement.',
            montrer: '[data-test=valider]',
            hauteur: 410,
        },
        {
            titre: 'Paye par carte',
            texte: 'Chez HelloAsso, tape ta carte et valide. HelloAsso te ramène ensuite sur MyTBK, qui t’annonce **Paiement reçu**.',
            astuce: 'HelloAsso propose une contribution pour son fonctionnement. Elle est facultative : tu peux la mettre à 0 €.',
            sansImage: true,
            taille: 'large',
        },
    ],
    details: [
        {
            titre: 'Au bar, par QR code',
            texte: 'Le serveur peut t’afficher un QR code : scanne-le avec l’appareil photo et paye, sans chercher la page.',
            taille: 'large',
        },
    ],
    aRetenir: [
        'Seul le compte **Asso** se recharge en ligne. Le compte MP se recharge en liquide, au bar MP.',
        'Le montant va de 5,00 € à 150,00 €.',
        'MyTBK affiche **Paiement en attente de confirmation** ? Ton compte est crédité dès que HelloAsso confirme, en général en moins d’une minute.',
    ],
    siCaCoince: [
        '**Le rechargement en ligne est fermé pour l’instant** : recharge au bar, ou auprès des harpag’s (liquide, chèque, virement, CB).',
        'Tu as payé mais rien n’arrive : reviens sur la page et touche **Revérifier** à côté du paiement en attente.',
    ],
};
