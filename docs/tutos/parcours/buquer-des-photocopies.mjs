/** Buquer des photocopies au zapointe : le panneau Repro de la caisse (format, couleur, recto-verso, quantité). */
import { enTantQue, repos } from '../preparer.mjs';

/**
 * Préparation : les fausses données n'ont ni compte à adresse fixe au zapointe, ni prix du Repro.
 * L'admin (autre fenêtre) ajoute le compte de démo au rôle « zapointe » au niveau chef², puis ce
 * compte remplit la grille de prix (écran « Prix du Repro », comme le tuto « Régler les prix du Repro »).
 */
async function preparerLeZapointe(page, site) {
    await enTantQue(page, site, 'admin@example.test', null, async (admin) => {
        await admin.goto(site + '/admin/roles');
        await admin.locator('a.underline', { hasText: /^zapointe$/ }).click();
        await admin.waitForURL(/\/roles\/\d+/);
        await repos(admin);
        await admin.getByLabel('Ajouter un PG').pressSequentially('Zizou', { delay: 40 });
        await admin.locator('button.underline', { hasText: 'Zizou' }).first().click();
        await repos(admin);
        await admin.evaluate(() => {
            const liste = document.querySelector('select[wire\\:model=niveauPourNouveau]');
            liste.value = [...liste.options].find((o) => o.textContent.trim().startsWith('chef'))?.value ?? liste.options[1].value;
            liste.dispatchEvent(new Event('input', { bubbles: true }));
            liste.dispatchEvent(new Event('change', { bubbles: true }));
        });
        await admin.getByRole('button', { name: 'Ajouter', exact: true }).click();
        await admin.locator('table', { hasText: 'Zizou' }).waitFor();
    });

    await page.goto(site + '/accueil');
    await Promise.all([
        page.waitForNavigation(),
        page.evaluate(() => [...document.querySelectorAll('form')].filter((f) => f.querySelector('input[name=membre_role_id]')).find((f) => f.textContent.trim().toLowerCase().startsWith('zapointe')).submit()),
    ]);
    await repos(page);
    await page.goto(site + '/service/repro');
    await repos(page);
    for (const [cle, valeur] of [
        ['a4-nb-recto', '0,10'], ['a4-nb-rectoverso', '0,15'], ['a4-couleur-recto', '0,30'], ['a4-couleur-rectoverso', '0,50'],
        ['a3-nb-recto', '0,20'], ['a3-nb-rectoverso', '0,30'], ['a3-couleur-recto', '0,60'], ['a3-couleur-rectoverso', '1,00'],
        ['option-plastification', '0,50'], ['option-enveloppe', '0,20'],
    ]) {
        await page.locator(`[data-test=prix-${cle}]`).fill(valeur);
    }
    await page.locator('[data-test=enregistrer-grille]').click();
    await page.locator('[data-test=message]').waitFor();
}

export default {
    cle: 'buquer-des-photocopies',
    titre: 'Buquer des photocopies',
    resume: 'Faire payer des photocopies au zapointe : format, couleur, recto-verso et nombre de feuilles.',
    famille: 'bar',
    droits: ['buquer'],
    ordre: 70,
    pour: 'les serveurs du zapointe',
    chemin: 'mode service › Caisse › Repro',
    compte: 'zident.bb@example.test',
    etapes: [
        {
            titre: 'Ouvre l’onglet Repro',
            texte: 'Dans la caisse du zapointe, touche l’onglet **Repro**, à côté des groupes de consos.',
            faire: async (page, { site, calme }) => {
                await preparerLeZapointe(page, site);
                await page.goto(site + '/service/caisse');
                await calme(page);
            },
            montrer: '[data-test=onglet-repro]',
            hauteur: 430,
        },
        {
            titre: 'Choisis la feuille',
            texte: 'Une ligne par choix : le format (1), **N&B** ou **Couleur** (2), **Recto** ou **Recto-verso** (3). Le choix est en noir.',
            faire: async (page, { toucher }) => {
                await toucher(page, '[data-test=onglet-repro]');
                await page.locator('[data-test=repro-ajouter]').waitFor();
                await toucher(page, '[data-test=repro-couleur-couleur]');
                await toucher(page, '[data-test=repro-faces-rectoverso]');
            },
            montrer: ['[data-test=repro-format-a4]', '[data-test=repro-couleur-couleur]', '[data-test=repro-faces-rectoverso]'],
            hauteur: 430,
        },
        {
            titre: 'Donne le nombre',
            texte: 'Tape le nombre de feuilles (1). Le bouton (2) affiche le prix total : touche **Ajouter 12 feuilles**.',
            astuce: '**−** et **+** ajustent, **10**, **50**, **100** vont plus vite.',
            faire: async (page) => {
                await page.locator('[data-test=repro-quantite]').fill('12');
            },
            montrer: ['[data-test=repro-quantite]', '[data-test=repro-ajouter]'],
            hauteur: 430,
        },
        {
            titre: 'Cherche le client',
            texte: 'En haut, tape sa buque, sa fam’s ou son nom, puis touche sa ligne.',
            faire: async (page, { toucher }) => {
                await toucher(page, '[data-test=repro-ajouter]');
                await page.evaluate(() => window.scrollTo(0, 0));
                await toucher(page, '[data-test=recherche-client]');
                await page.keyboard.type('mar', { delay: 60 });
                await page.locator('[data-test=resultats-client] button').first().waitFor();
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
            titre: 'Buque',
            texte: 'Vérifie le total du **Panier**, puis touche **Buquer**.',
            faire: async (page) => {
                await page.locator('[data-tuto=client]').click();
                await page.locator('[data-test=client-choisi]').first().waitFor();
            },
            montrer: '[data-test=barre-panier] button:last-child',
            hauteur: 430,
        },
        {
            titre: 'C’est buqué',
            texte: 'Le message vert confirme. Une erreur ? Touche **Annuler** dans les 10 secondes.',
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
            titre: 'Les options',
            texte: 'Sous le bouton, **+ Plastification** ou **+ Enveloppe** ajoute une pièce au panier d’un appui.',
            aller: '/service/caisse',
            faire: async (page, { toucher }) => {
                await toucher(page, '[data-test=onglet-repro]');
                await page.locator('[data-test=repro-options] button').first().waitFor();
            },
            montrer: '[data-test=repro-option-plastification]',
            cadrer: '[data-test=repro-options]',
        },
        {
            titre: 'Changer le nombre après coup',
            texte: 'Touche **Panier** en bas : la ligne de photocopies a son **−** et son **+**, la croix la retire.',
            faire: async (page, { toucher }) => {
                await toucher(page, '[data-test=repro-ajouter]');
                await toucher(page, '[data-test=repro-option-plastification]');
                await toucher(page, '[data-test=barre-panier] button:first-child');
                await page.waitForTimeout(500);
            },
            montrer: '[data-test=panier] button[aria-label="Un de moins"] >> xpath=..',
            cadrer: '[data-test=panier]',
        },
        {
            titre: 'En tuiles aussi',
            texte: 'Chaque ligne du Repro existe aussi en tuile (groupe **Repro détail**) : pratique pour un favori.',
        },
    ],
    aRetenir: [
        'Le prix affiché est celui d’**une feuille** : la caisse multiplie par le nombre. Une feuille recto-verso compte pour une.',
        'La ligne rejoint le panier comme une conso : tu peux mélanger photocopies et consos dans le même buquage.',
    ],
    siCaCoince: [
        'Le bouton dit **Pas vendu dans ce format** : ce choix n’a pas de prix. Le zident le règle dans **Prix du Repro** (tuto « Régler les prix du Repro »).',
        'Pas d’onglet **Repro** : aucune ligne n’a de prix, ou tu n’es pas dans la caisse du zapointe.',
    ],
};
