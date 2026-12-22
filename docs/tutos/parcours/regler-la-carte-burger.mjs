/** Régler la carte du service burger : les options (« sans oignon », « bacon »), et où se règlent les burgers. */
export default {
    cle: 'regler-la-carte-burger',
    titre: 'Régler la carte du burger',
    resume: 'Ajouter, modifier ou masquer une option (« sans oignon », « bacon ») de la carte du service burger.',
    famille: 'bar',
    droits: ['gerer_produits'],
    ordre: 220,
    pour: 'le chef du service burger',
    chemin: 'mode service › Options de la carte',
    compte: 'burgers@example.test',
    role: 'Burgers',
    etapes: [
        {
            titre: 'Ouvre les options',
            texte: 'En mode service, touche **Options de la carte**.',
            aller: '/service',
            montrer: '[data-test=ouvrir-options-commandes]',
            hauteur: 430,
        },
        {
            titre: 'Ajoute une option',
            texte: 'Les options sont rangées par paquet. Touche **Nouvelle option**.',
            aller: '/service/commandes/options',
            montrer: '[data-test=nouvelle-option]',
            hauteur: 430,
        },
        {
            titre: 'Remplis la fiche',
            texte: 'Écris son **Nom**, son paquet (**Titre du paquet**) et son **Supplément**. Vide = gratuit. Puis touche **Enregistrer**.',
            faire: async (page) => {
                await page.locator('[data-test=nouvelle-option]').click();
                await page.locator('[data-test=champ-nom]').waitFor();
                await page.locator('[data-test=champ-nom]').fill('Oignons frits');
                await page.locator('[data-test=champ-groupe]').fill('Suppléments');
                await page.locator('[data-test=champ-supplement]').fill('0,50');
                await page.locator('[data-test=champ-supplement]').blur();
            },
            montrer: '[data-test=enregistrer-option]',
            hauteur: 430,
        },
        {
            titre: 'Elle est sur la carte',
            texte: 'L’option est rangée dans son paquet. Le comptoir peut la cocher tout de suite.',
            astuce: 'Les flèches changent l’ordre dans le paquet.',
            faire: async (page) => {
                await page.locator('[data-test=enregistrer-option]').click();
                await page.locator('[data-test=ligne-option]', { hasText: 'Oignons frits' }).waitFor();
            },
            montrer: '[data-test=ligne-option]:has-text("Oignons frits")',
            hauteur: 430,
        },
        {
            titre: 'Modifie ou masque',
            texte: '**Modifier** (1) change le nom ou le prix. **Masquer** (2) retire l’option de la carte sans la supprimer.',
            astuce: 'Une option masquée se remet avec **Réafficher**.',
            montrer: ['[data-test=ligne-option]:has-text("Sans sauce") [data-test=modifier-option]', '[data-test=ligne-option]:has-text("Sans sauce") [data-test=masquer-option]'],
            hauteur: 430,
        },
        {
            titre: 'Et les burgers ?',
            texte: 'Burgers, frites et boissons sont des consos. Leur nom et leur prix se règlent dans **Consos et tuiles**.',
            aller: '/service',
            montrer: '[data-test=ouvrir-consos]',
            hauteur: 430,
        },
    ],
    aRetenir: [
        'Une option peut se cocher sur n’importe quelle conso du service.',
        'Le supplément s’ajoute au prix du burger au moment de la commande.',
        'Plus de bacon ce soir ? Pas besoin de masquer : la cuisine le met en **rupture** depuis son écran.',
    ],
    siCaCoince: [
        'Message rouge sur le supplément : écris un prix entre 0 et 100 €, par exemple 0,50.',
        '**Options de la carte** n’apparaît pas : tu n’as pas le droit de gérer la carte. Demande au chef du service.',
    ],
};
