/** Prendre une commande au comptoir du service burger, depuis son téléphone. */
export default {
    cle: 'prendre-une-commande',
    titre: 'Prendre une commande',
    resume: 'Saisir la commande d’un PG au comptoir : il est buqué et reçoit son numéro de ticket.',
    famille: 'bar',
    droits: ['prendre_commande'],
    ordre: 200,
    pour: 'ceux qui tiennent le comptoir du service burger',
    chemin: 'mode service › Commandes',
    compte: 'burgers@example.test',
    role: 'Burgers',
    etapes: [
        {
            titre: 'Ouvre la prise de commande',
            texte: 'En mode service, touche **Prendre une commande**.',
            aller: '/service',
            montrer: '[data-test=ouvrir-prise-de-commande]',
            hauteur: 430,
        },
        {
            titre: 'Cherche le client',
            texte: 'Tape sa buque, sa fam’s ou son nom, puis touche sa ligne.',
            astuce: 'Son solde est écrit à droite.',
            aller: '/service/commandes',
            faire: async (page) => {
                await page.locator('[data-test=recherche-client]').pressSequentially('mar', { delay: 60 });
                await page.waitForTimeout(900);
                await page.locator('[data-test=resultat-client]').first().waitFor();
                // On sert le client qui a le plus gros solde : la commande passe à coup sûr.
                await page.evaluate(() => {
                    const solde = (ligne) => parseFloat(ligne.querySelector('[data-test=resultat-solde]').textContent.replace('−', '-').replace(',', '.').replace(/[^0-9.-]/g, '')) || -999;
                    const lignes = [...document.querySelectorAll('[data-test=resultat-client]')];
                    lignes.sort((a, b) => solde(b) - solde(a))[0].dataset.tuto = 'client';
                });
            },
            montrer: '[data-tuto=client]',
            hauteur: 430,
        },
        {
            titre: 'Touche la carte',
            texte: 'Une touche = une conso de plus. Puis touche **Commande**, en bas, pour l’ouvrir.',
            faire: async (page) => {
                await page.locator('[data-tuto=client]').click();
                await page.locator('[data-test=changer-client]').waitFor();
                // Le burger en dernier : ses options s'ouvrent toutes seules dans la commande.
                await page.locator('[data-test=tuile-produit]', { hasText: 'Frites' }).click();
                await page.waitForTimeout(700);
                await page.locator('[data-test=tuile-produit]', { hasText: 'Classique' }).click();
                await page.waitForTimeout(700);
            },
            montrer: '[data-test=barre-panier] button:first-child',
            hauteur: 430,
        },
        {
            titre: 'Choisis les options',
            texte: 'Sous le burger, touche ce que le client demande : **Sans oignon**, **Bacon**… Le prix suit.',
            astuce: 'Options d’une autre ligne : touche son nom. **−** et **+** changent la quantité.',
            faire: async (page, { toucher, calme }) => {
                await toucher(page, '[data-test=barre-panier] button:first-child');
                await page.waitForTimeout(500);
                await page.locator('[data-test=option]').first().waitFor();
                await page.locator('[data-test=option]', { hasText: 'Sans oignon' }).click();
                await page.locator('[data-test=option][aria-pressed=true]').first().waitFor();
                await calme(page, 600);
                await page.locator('[data-test=option]', { hasText: 'Bacon' }).click();
                await page.locator('[data-test=option][aria-pressed=true]').nth(1).waitFor();
            },
            montrer: '[data-test=options]',
            hauteur: 480,
        },
        {
            titre: 'Commande',
            texte: 'Vérifie le total, puis touche **Commander**. Le client est buqué tout de suite.',
            montrer: '[data-test=commander]',
            hauteur: 430,
        },
        {
            titre: 'Donne le numéro',
            texte: 'Le message vert donne le **numéro du ticket** : dis-le au client. Une erreur ? Touche **Annuler**.',
            faire: async (page) => {
                await page.locator('[data-test=commander]').click();
                await page.locator('[data-test=message-succes]').waitFor({ state: 'attached' });
                // La liste des derniers clients se rouvre aussitôt par-dessus le message vert
                // (défaut du site, signalé) : on la retire de la capture pour montrer le ticket.
                await page.locator('[data-test=resultats]').evaluate((liste) => { liste.style.display = 'none'; }).catch(() => {});
            },
            montrer: '[data-test=message-succes]',
            hauteur: 430,
        },
    ],
    details: [
        {
            titre: 'Changer de client',
            texte: 'Erreur de client ? La croix à côté de son nom le retire, la commande reste.',
            aller: '/service/commandes',
            faire: async (page) => {
                await page.locator('[data-test=recherche-client]').pressSequentially('mar', { delay: 60 });
                await page.locator('[data-test=resultat-client]').first().click();
                await page.locator('[data-test=changer-client]').waitFor();
            },
            montrer: '[data-test=changer-client]',
            cadrer: '[data-test=client]',
        },
        {
            titre: 'Retirer ou vider',
            texte: 'Dans la **Commande**, la croix retire une ligne, **Vider** enlève tout.',
        },
        {
            titre: 'Solde après',
            texte: 'Sous le total, le **Solde après** dit ce qu’il restera au client : en orange = il passe en negat’ss.',
        },
    ],
    aRetenir: [
        'La commande part en cuisine toute seule. Le client la suit sur son accueil MyTBK.',
        '**Annuler** marche tant que la cuisine n’a pas lancé le ticket : le client est remboursé aussitôt.',
        'Un PG ne commande pas lui-même : c’est toujours le comptoir qui saisit.',
    ],
    siCaCoince: [
        'Bandeau **Le service est fermé** : la cuisine a fermé le service. Elle le rouvre depuis l’écran cuisine.',
        'Un burger ou une option n’est plus sur la carte : la cuisine l’a mis en rupture.',
        'Message rouge **Sondage à voter** : le client vote dans MyTBK (menu **Sondages**) et il est débloqué tout de suite.',
    ],
};
