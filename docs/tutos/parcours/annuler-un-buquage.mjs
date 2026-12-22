/** Annuler un buquage fait par erreur : tout de suite, ou dans le quart d'heure avec un motif. */

/** Choisit le client de démo (le plus gros solde parmi « mar ») et buque une conso. */
async function buquerUneConso(page, toucher) {
    await page.locator('[data-test=recherche-client]').pressSequentially('mar', { delay: 60 });
    await page.locator('[data-test=resultats-client] button').first().waitFor();
    await page.evaluate(() => {
        const solde = (ligne) => parseFloat(ligne.querySelector('[data-test=resultat-solde]').textContent.replace('−', '-').replace(',', '.').replace(/[^0-9.-]/g, ''));
        const lignes = [...document.querySelectorAll('[data-test=resultats-client] button')];
        lignes.sort((a, b) => solde(b) - solde(a))[0].dataset.tuto = 'client';
    });
    await page.locator('[data-tuto=client]').click();
    await page.locator('[data-test=tuile]').nth(1).click();
    await toucher(page, '[data-test=barre-panier] button:last-child');
    await page.locator('[data-test=message]').waitFor();
}

export default {
    cle: 'annuler-un-buquage',
    titre: 'Annuler un buquage',
    resume: 'Mauvais client, mauvaise conso ? Rends l’argent en deux gestes.',
    famille: 'bar',
    droits: ['buquer'],
    ordre: 30,
    pour: 'les serveurs d’un bar',
    chemin: 'mode service › Caisse',
    compte: 'zident.bb@example.test',
    role: 'bb',
    etapes: [
        {
            titre: 'Tout de suite : Annuler',
            texte: 'Juste après le buquage, touche **Annuler** dans le message vert. Tu as 10 secondes : le cercle se vide.',
            astuce: 'Rien d’autre à faire : le client est remboursé.',
            aller: '/service/caisse',
            faire: (page, { toucher }) => buquerUneConso(page, toucher),
            montrer: '[data-test=annuler-dernier]',
            hauteur: 430,
        },
        {
            titre: 'Trop tard ? Récents',
            texte: 'Le message a disparu : touche l’**horloge**, en haut à droite de la caisse.',
            faire: async (page) => {
                // On laisse vraiment passer les 10 secondes : le message s'en va tout seul.
                await page.locator('[data-test=message]').waitFor({ state: 'detached', timeout: 20000 });
                await page.evaluate(() => window.scrollTo(0, 0));
            },
            montrer: '[data-test=bouton-recents]',
            hauteur: 430,
        },
        {
            titre: 'Touche le buquage',
            texte: 'Tu vois les **Buquages récents** que tu peux annuler : l’heure, le client, les consos. Touche le bon.',
            faire: async (page) => {
                await page.locator('[data-test=bouton-recents]').click();
                await page.locator('button[wire\\:key^=buquage-]').first().waitFor();
            },
            montrer: 'button[wire\\:key^=buquage-]',
            hauteur: 430,
        },
        {
            titre: 'Donne le motif, annule',
            texte: 'Touche un motif tout prêt ou écris le tien (1) : il est obligatoire. Puis touche **Annuler ce buquage** (2).',
            astuce: 'Tu as changé d’avis ? **Retour**.',
            faire: async (page) => {
                await page.locator('button[wire\\:key^=buquage-]').first().click();
                await page.locator('[data-test=motif]').waitFor();
                await page.getByRole('button', { name: 'Mauvaise conso' }).click();
            },
            montrer: ['[data-test=motif]', 'button[x-on\\:click="confirmerAnnulation()"]'],
            hauteur: 430,
        },
        {
            titre: 'C’est annulé',
            texte: 'Le message confirme : le client a retrouvé son argent, et la conso est revenue dans le stock.',
            faire: async (page) => {
                await page.locator('button[x-on\\:click="confirmerAnnulation()"]').click();
                await page.locator('[data-test=message]').waitFor();
            },
            montrer: '[data-test=message] > div',
            hauteur: 430,
        },
    ],
    aRetenir: [
        '**10 secondes** : bouton **Annuler**, sans motif. **Jusqu’à 15 minutes** : **Récents**, avec un motif.',
        '**Après 15 minutes** : tu ne peux plus. Demande à un zident de ton bar ou au trésorier.',
        'Tu n’annules que **tes** buquages. Sur le PC du bar, ton PIN est demandé pour annuler.',
    ],
    siCaCoince: [
        '« Délai dépassé : demande à un zident ou au trésorier » : les 15 minutes sont passées.',
        'Le formulaire tremble quand tu touches **Annuler ce buquage** : il manque le motif.',
        'Tu voulais juste changer une conso ? Annule tout le buquage, puis refais-le.',
    ],
};
