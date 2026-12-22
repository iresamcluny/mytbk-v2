/** Les raccourcis de la caisse : clients « À l'instant », « Comme d'habitude », favoris, recherche, quantités, réglage « Ma caisse ». */

/** Choisit le client de démo (le plus gros solde parmi « mar »). */
async function choisirLeClient(page) {
    await page.locator('[data-test=recherche-client]').pressSequentially('mar', { delay: 60 });
    await page.locator('[data-test=resultats-client] button').first().waitFor();
    await page.evaluate(() => {
        const solde = (ligne) => parseFloat(ligne.querySelector('[data-test=resultat-solde]').textContent.replace('−', '-').replace(',', '.').replace(/[^0-9.-]/g, ''));
        const lignes = [...document.querySelectorAll('[data-test=resultats-client] button')];
        lignes.sort((a, b) => solde(b) - solde(a))[0].dataset.tuto = 'client';
    });
    await page.locator('[data-tuto=client]').click();
    await page.locator('[data-test=client-choisi]').waitFor();
}

export default {
    cle: 'servir-plus-vite',
    titre: 'Servir plus vite',
    resume: 'Les raccourcis de la caisse quand il y a la queue au bar.',
    famille: 'bar',
    droits: ['buquer'],
    ordre: 40,
    pour: 'les serveurs d’un bar',
    chemin: 'mode service › Caisse',
    compte: 'zident.bb@example.test',
    role: 'bb',
    etapes: [
        {
            titre: 'Reprends un client',
            texte: 'Les clients servis dans l’heure sont en haut, sur la ligne **À l’instant**. Touche son nom : pas besoin de le chercher.',
            aller: '/service/caisse',
            faire: async (page, { toucher, calme }) => {
                // Préparation : un premier buquage, pour que le client soit « À l'instant » et ait une habitude.
                await choisirLeClient(page);
                await page.locator('[data-test=tuile]').nth(0).click();
                await page.locator('[data-test=tuile]').nth(0).click();
                await page.locator('[data-test=tuile]').nth(10).click();
                await toucher(page, '[data-test=barre-panier] button:last-child');
                await page.locator('[data-test=message]').waitFor();
                await page.goto(page.url());
                await calme(page);
            },
            montrer: 'button[wire\\:key^=recent-]',
            hauteur: 430,
        },
        {
            titre: 'Comme d’habitude',
            texte: 'Il reprend la même chose ? Touche **Comme d’habitude** : son dernier buquage revient dans le panier.',
            faire: async (page) => {
                await page.locator('button[wire\\:key^=recent-]').first().click();
                await page.locator('[data-test=comme-d-habitude]').waitFor();
            },
            montrer: '[data-test=comme-d-habitude]',
            hauteur: 430,
        },
        {
            titre: 'Favoris et recherche',
            texte: 'Tape le début d’un nom dans **Chercher une conso** (1). Ou touche l’onglet **Favoris** (2) : les consos que le zident a mises en avant.',
            faire: async (page, { toucher }) => {
                await toucher(page, 'button:has-text("Favoris")');
            },
            montrer: ['input[placeholder="Chercher une conso"]', 'button:has-text("Favoris")'],
            hauteur: 430,
        },
        {
            titre: 'Change les quantités',
            texte: 'Touche plusieurs fois la tuile, ou ouvre le **Panier** : **+** et **−** changent la quantité, **✕** retire la ligne.',
            faire: async (page, { toucher }) => {
                await toucher(page, '[data-test=comme-d-habitude]');
                await toucher(page, '[data-test=barre-panier] button:first-child');
                await page.waitForTimeout(500);
            },
            montrer: '[data-test=panier] .ligne-arrive > div:first-child',
            hauteur: 430,
        },
        {
            titre: 'Règle ta caisse',
            texte: 'Dans **Mon compte › Apparence**, tout en bas : **Ma caisse**. Choisis ce que tu veux voir, puis **Enregistrer**.',
            astuce: '**« En ce moment »** ajoute les consos les plus vendues à cette heure-ci.',
            aller: '/settings/appearance',
            montrer: '[data-test=preferences-caisse]',
            hauteur: 430,
        },
    ],
    aRetenir: [
        'Sur le **PC du bar**, tout se fait au clavier : **F1**…**F12** = la conso de cette touche, **12** puis une tuile = 12 fois, **+** / **−** = la dernière ligne, **Entrée** = buquer.',
        'C’est le zident qui choisit les favoris, l’ordre des tuiles et les touches **F1**… (tuto sur les consos).',
        'Panier vidé par erreur ? **Rétablir** (ou **Ctrl + Z**) le remet pendant 15 secondes.',
    ],
    siCaCoince: [
        'Pas de bouton **Comme d’habitude** : ce client n’a encore rien pris dans ce bar, ou tu l’as caché dans **Ma caisse**.',
        'Pas d’onglet **Favoris** : aucune conso du bar n’est en favori. Demande au zident.',
    ],
};
