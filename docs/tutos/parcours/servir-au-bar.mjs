/** Servir au bar depuis son téléphone, en mode service (pas de PIN). */
export default {
    cle: 'servir-au-bar',
    titre: 'Servir au bar',
    resume: 'Buquer une conso sur le compte d’un PG, depuis ton téléphone.',
    famille: 'bar',
    droits: ['buquer'],
    ordre: 10,
    pour: 'les serveurs d’un bar',
    chemin: 'mode service › Caisse',
    compte: 'zident.bb@example.test',
    role: 'bb',
    etapes: [
        {
            titre: 'Passe en mode service',
            texte: 'Ouvre le menu, touche **Mode PG** tout en haut et choisis ton bar.',
            aller: '/accueil',
            faire: async (page, { ouvrirLeMenu }) => {
                await ouvrirLeMenu(page);
                await page.locator('[data-test=selecteur-de-mode]').click();
            },
            montrer: '[data-flux-menu] form:has(input[name=membre_role_id])',
            hauteur: 430,
        },
        {
            titre: 'Ouvre la caisse',
            texte: 'Tes outils s’affichent. Touche **Ouvrir la caisse**.',
            aller: '/service',
            montrer: '[data-test=ouvrir-la-caisse]',
            hauteur: 430,
        },
        {
            titre: 'Cherche le client',
            texte: 'Tape sa buque, sa fam’s ou son nom, puis touche sa ligne.',
            astuce: 'Les clients servis dans l’heure sont proposés en premier.',
            aller: '/service/caisse',
            faire: async (page) => {
                await page.locator('[data-test=recherche-client]').pressSequentially('mar', { delay: 60 });
                await page.locator('[data-test=resultats-client] button').first().waitFor();
                // Pour montrer le message vert, on sert le client qui a le plus gros solde.
                await page.evaluate(() => {
                    const solde = (ligne) => parseFloat(ligne.querySelector('[data-test=resultat-solde]').textContent.replace('−', '-').replace(',', '.').replace(/[^0-9.-]/g, ''));
                    const lignes = [...document.querySelectorAll('[data-test=resultats-client] button')];
                    lignes.sort((a, b) => solde(b) - solde(a))[0].dataset.tuto = 'client';
                });
            },
            montrer: '[data-tuto=client]',
            hauteur: 430,
        },
        {
            titre: 'Touche les consos',
            texte: 'Une touche = une conso de plus. Le **panier** en bas fait le total.',
            astuce: 'Une erreur ? Ouvre le panier pour retirer une ligne.',
            faire: async (page) => {
                await page.locator('[data-tuto=client]').click();
                await page.locator('[data-test=tuile]').nth(0).click();
                await page.locator('[data-test=tuile]').nth(0).click();
                await page.locator('[data-test=tuile]').nth(7).click();
            },
            montrer: ['[data-test=tuile]', '[data-test=barre-panier]'],
            hauteur: 560,
        },
        {
            titre: 'Buque',
            texte: 'Vérifie le nom et le total, puis touche **Buquer**.',
            montrer: '[data-test=barre-panier] button:last-child',
            hauteur: 430,
        },
        {
            titre: 'C’est buqué',
            texte: 'Le message vert confirme. Tu t’es trompé ? Touche **Annuler** dans les 10 secondes.',
            faire: async (page, { toucher }) => {
                await toucher(page, '[data-test=barre-panier] button:last-child');
                await page.locator('[data-test=message]').waitFor();
            },
            montrer: '[data-test=annuler-dernier]',
            hauteur: 430,
        },
    ],
    details: [
        {
            titre: 'Le détail du panier',
            texte: 'Touche **Panier** en bas : chaque ligne a son **−** et son **+**, la croix retire la ligne, **Vider** enlève tout.',
            taille: 'large',
            aller: '/service/caisse',
            faire: async (page, { toucher }) => {
                await page.locator('[data-test=tuile]').nth(0).click();
                await page.locator('[data-test=tuile]').nth(0).click();
                await page.locator('[data-test=tuile]').nth(7).click();
                await toucher(page, '[data-test=barre-panier] button:first-child');
                await page.waitForTimeout(500);
            },
            montrer: '[data-test=panier] button[aria-label="Un de moins"] >> xpath=..',
            cadrer: '[data-test=panier]',
        },
        {
            titre: 'Comme d’habitude',
            texte: 'Une fois le client choisi, ce bouton remet d’un coup son dernier buquage.',
        },
        {
            titre: 'Chercher une conso',
            texte: 'Trop de tuiles ? Tape le début du nom dans **Chercher une conso**, ou change d’onglet (Bières, Softs…).',
        },
    ],
    aRetenir: [
        '**Vert** : c’est buqué. **Orange** : buqué, mais le client est en negat’ss. **Rouge** : rien n’est buqué (lis le message).',
        'Après 10 secondes, tu peux encore annuler pendant 15 minutes avec l’horloge en haut à droite (**Récents**).',
        'Sans rien faire pendant 15 minutes, tu reviens tout seul en mode PG.',
    ],
    siCaCoince: [
        'Ton bar n’apparaît pas dans le menu : tu n’es pas encore dans son rôle. Demande au zident de t’ajouter.',
        'Le client est introuvable : essaie sa fam’s, ou seulement le début de son nom.',
    ],
};
