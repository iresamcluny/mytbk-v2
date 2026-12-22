/** Lire le bilan d'une journée du service burger. */
export default {
    cle: 'lire-le-bilan-burger',
    titre: 'Lire le bilan du burger',
    resume: 'Voir ce que le service burger a vendu, encaissé et remboursé dans la journée.',
    famille: 'bar',
    droits: ['cuisine'],
    ordre: 230,
    pour: 'ceux qui tiennent la cuisine du service burger',
    chemin: 'mode service › Cuisine › Bilan',
    compte: 'burgers@example.test',
    role: 'Burgers',
    etapes: [
        {
            titre: 'Ouvre le bilan',
            texte: 'Sur l’écran **Cuisine**, touche **Bilan**.',
            aller: '/service/commandes/cuisine',
            faire: async (page) => {
                // Un ticket annulé avant sa préparation, pour que le bilan montre aussi un remboursement.
                await page.locator('[data-ticket="B-003"] [data-test=annuler]').click();
                await page.locator('[data-test=confirmer-annulation]').click();
                await page.locator('[data-ticket="B-003"]').waitFor({ state: 'detached' });
                await page.goto(page.url());
            },
            montrer: '[data-test=lien-bilan]',
            hauteur: 430,
        },
        {
            titre: 'Lis les chiffres du jour',
            texte: 'Les tickets pris, les consos servies, l’argent **encaissé** et **remboursé**. Dessous : l’attente moyenne des clients.',
            aller: '/service/commandes/bilan',
            montrer: '[data-test=bilan] > [data-flux-card]',
            hauteur: 430,
        },
        {
            titre: 'Vois ce qui s’est vendu',
            texte: 'Chaque conso avec sa quantité, ses options et son montant. Pratique pour prévoir les courses.',
            montrer: '[data-test=bilan] > section:nth-of-type(1) [data-flux-card]',
            hauteur: 430,
        },
        {
            titre: 'Vérifie les annulations',
            texte: 'Chaque ticket annulé est listé avec son motif et le montant rendu au client.',
            montrer: '[data-test=bilan-annulation]',
            hauteur: 430,
        },
        {
            titre: 'Remonte les jours',
            texte: '**Jour d’avant** affiche le service de la veille. **Aujourd’hui** te ramène au bilan du jour.',
            faire: async (page) => {
                await page.locator('[data-test=veille]').click();
                await page.locator('[data-test=lendemain]').waitFor();
            },
            montrer: '[data-test=veille]',
            hauteur: 430,
        },
    ],
    aRetenir: [
        'La journée change à 5 h du matin : un service qui finit à 2 h reste dans le bilan de la veille.',
        'Les tickets annulés ne comptent pas dans « Ce qui s’est vendu » : ils sont remboursés.',
        'Les numéros de ticket repartent à 001 chaque jour.',
    ],
    siCaCoince: [
        'Pas de bouton **Bilan** : il faut être de la cuisine. Demande au chef du service.',
        '« Pas d’attente à calculer » : aucune commande n’est encore passée à **Prête** ce jour-là.',
    ],
};
