/** Saisir une livraison : Stock › Réception, au scan ou à la main, avec le ticket. */

/** Choisit une ligne dans une liste déroulante du site, par son texte (le vrai <select> est caché). */
async function choisir(page, selecteur, texte) {
    await page.locator(selecteur).evaluate((natif, voulu) => {
        const option = [...natif.options].find((o) => o.textContent.trim() === voulu);
        natif.value = option.value;
        natif.dispatchEvent(new Event('change', { bubbles: true }));
    }, texte);
}

/**
 * Entoure des éléments dans une fiche ou un menu. Ils s'affichent au-dessus de toute la page :
 * le repère du générateur (`montrer`) passerait dessous, on le dessine donc dans la fiche.
 * Sans sélecteur : enlève les repères.
 */
async function entourerDansLaFiche(page, selecteurs = []) {
    await page.evaluate(() => document.querySelectorAll('.repere-fiche').forEach((e) => e.remove()));
    if (!selecteurs.length) return;
    await page.evaluate(() => document.activeElement?.blur());
    await page.locator(selecteurs[0]).first().evaluate((e) => e.scrollIntoView({ block: 'center', behavior: 'instant' }));
    await page.waitForTimeout(400);
    for (const [i, selecteur] of selecteurs.entries()) {
        await page.locator(selecteur).first().evaluate((e, [i, n]) => {
            const r = e.getBoundingClientRect();
            // Dans la fiche, « fixed » ne part pas toujours du coin de l'écran : on mesure le décalage.
            const poser = (x, y, style, texte = '') => {
                const d = document.createElement('div');
                d.className = 'repere-fiche';
                d.textContent = texte;
                Object.assign(d.style, { position: 'fixed', left: '0px', top: '0px', zIndex: 99999, pointerEvents: 'none', boxSizing: 'border-box', ...style });
                e.closest('dialog, [data-flux-menu]').append(d);
                const origine = d.getBoundingClientRect();
                d.style.left = x - origine.left + 'px';
                d.style.top = y - origine.top + 'px';
            };
            poser(r.left - 5, r.top - 5, { width: r.width + 10 + 'px', height: r.height + 10 + 'px', border: '3px solid #c2327f', borderRadius: '12px', boxShadow: '0 0 0 4px rgba(194, 50, 127, 0.22)' });
            if (n > 1) poser(Math.max(2, r.left - 18), Math.max(2, r.top - 18), { width: '26px', height: '26px', borderRadius: '13px', background: '#c2327f', color: '#fff', font: '700 15px/26px system-ui, sans-serif', textAlign: 'center', boxShadow: '0 1px 4px rgba(0,0,0,.35)' }, String(i + 1));
        }, [i, selecteurs.length]);
    }
}

const A_LA_MAIN = 'form[wire\\:submit=ajouterALaMain]';

export default {
    cle: 'rentrer-du-stock',
    titre: 'Rentrer du stock',
    resume: 'Saisir une livraison pour que le stock du bar soit juste.',
    famille: 'bar',
    droits: ['gerer_stock'],
    ordre: 140,
    pour: 'ceux qui gèrent le stock du bar',
    chemin: 'mode service › Stock › Réception',
    ilFaut: 'la livraison et son ticket',
    compte: 'zident.bb@example.test',
    role: 'bb',
    etapes: [
        {
            titre: 'Ouvre la réception',
            texte: 'En mode service, ouvre **Stock**, puis touche l’onglet **Réception**.',
            aller: '/service/stock',
            montrer: 'a[data-flux-navbar-items][href$="/service/stock/reception"]',
            hauteur: 390,
        },
        {
            titre: 'Scanne un article',
            texte: 'Scanne le code-barres du carton, ou tape-le puis touche **Chercher**.',
            astuce: 'Le bouton **Caméra** lit le code avec ton téléphone\u00a0: ça fait pareil.',
            aller: '/service/stock/reception',
            faire: async (page) => {
                await page.locator('[data-test=champ-scan]').fill('2000000000010');
            },
            montrer: ['[data-test=champ-scan]', 'form:has([data-test=champ-scan]) button[type=submit]'],
            hauteur: 390,
        },
        {
            titre: 'Règle la ligne',
            texte: 'L’article arrive dans le **Bon de réception**. **+** et **−** changent le nombre (1). Écris le **Prix payé (€)** pour la ligne (2).',
            faire: async (page, { toucher, calme }) => {
                await toucher(page, 'form:has([data-test=champ-scan]) button[type=submit]');
                await page.locator('[data-test=ligne-reception]').waitFor();
                await toucher(page, '[data-test=ligne-reception] button[aria-label="Un de plus"]');
                await calme(page);
                await page.locator('[data-test=ligne-reception] input').fill('24,00');
                await page.locator('[data-test=ligne-reception] button[aria-label="Un de plus"]').evaluate((e) => (e.parentElement.dataset.tuto = 'nombre'));
                await page.evaluate(() => document.activeElement?.blur());
            },
            montrer: ['[data-tuto=nombre]', '[data-test=ligne-reception] input'],
            hauteur: 390,
        },
        {
            titre: 'Pas de code\u00a0? À la main',
            texte: 'Choisis l’article dans **Ou à la main** (1), écris le **Nombre** (2), puis **Ajouter** (3).',
            faire: async (page, { calme }) => {
                await choisir(page, A_LA_MAIN + ' select', 'Limonade 33 cl, Pack de 12 (12)');
                await page.locator(A_LA_MAIN + ' input[wire\\:model=nombreManuel]').fill('1');
                await calme(page);
            },
            montrer: [A_LA_MAIN + ' [data-liste]', A_LA_MAIN + ' input[wire\\:model=nombreManuel]', A_LA_MAIN + ' button[type=submit]'],
            hauteur: 390,
        },
        {
            titre: 'Joins le ticket',
            texte: 'Dans **La pièce** (1), prends le ticket en photo. Écris son **Total TTC (€)** (2).',
            astuce: 'Obligatoire dès qu’un prix est saisi\u00a0: les harpag’s s’en servent pour la compta.',
            faire: async (page, { toucher, calme }) => {
                await toucher(page, A_LA_MAIN + ' button[type=submit]');
                await page.locator('[data-test=ligne-reception]').nth(1).waitFor();
                await page.locator('[data-test=ligne-reception] input').nth(1).fill('7,80');
                await page.locator('[data-test=champ-justificatif]').setInputFiles(new URL('../fichiers/ticket-livraison.png', import.meta.url).pathname);
                await calme(page, 800);
                await page.locator('[data-test=champ-ttc]').fill('31,80');
                await page.evaluate(() => document.activeElement?.blur());
            },
            montrer: ['[data-test=bloc-justificatif] [data-flux-input-file]', '[data-test=champ-ttc]'],
            hauteur: 390,
        },
        {
            titre: 'Enregistre la réception',
            texte: 'Vérifie les lignes, puis touche **Enregistrer la réception**.',
            montrer: '[data-test=enregistrer-reception]',
            hauteur: 390,
        },
        {
            titre: 'Le stock est à jour',
            texte: 'Le message confirme. Une erreur\u00a0? Touche **Annuler cette réception**.',
            faire: async (page, { toucher }) => {
                await toucher(page, '[data-test=enregistrer-reception]');
                await page.locator('[data-test=message]').waitFor();
            },
            montrer: '[data-test=annuler-bon]',
            hauteur: 390,
        },
    ],
    details: [
        {
            titre: 'Dernières réceptions',
            texte: 'En bas de la page, chaque bon avec l’état de sa pièce. Pièce oubliée : **Joindre une pièce**. Pièce refusée : **Remplacer**.',
            taille: 'large',
            faire: async (page) => {
                await page.getByText('Dernières réceptions').evaluate((e) => e.scrollIntoView({ block: 'start' }));
            },
            cadrer: '[data-flux-heading]:text-is("Dernières réceptions") >> xpath=..',
        },
        {
            titre: 'Fournisseur et date',
            texte: 'Sous les lignes du bon, **Fournisseur** (facultatif) et **Reçu le** : change la date si tu saisis la livraison un autre jour.',
        },
        {
            titre: 'Retirer une ligne',
            texte: 'La croix au bout d’une ligne du bon la retire, avant d’enregistrer.',
        },
    ],
    aRetenir: [
        'Un carton scanné compte tous ses articles\u00a0: un pack de 24 ajoute 24 au stock.',
        'Le prix payé sert au prix d’achat moyen et à la valeur du stock.',
        'Les harpag’s vérifient la pièce. Si elle est **à refaire**, le motif s’affiche sous le bon\u00a0: touche **Remplacer**.',
    ],
    siCaCoince: [
        'Une fiche **Code inconnu** s’ouvre\u00a0: l’article n’existe pas encore. Donne son nom et ce que le code contient (une caisse de 24…), puis **Créer et ajouter**.',
        'Plus de ticket\u00a0: coche **Je n’ai plus la pièce (ticket perdu)** et écris pourquoi.',
        'Pas de bouton **Caméra**\u00a0: ton téléphone n’a pas donné la caméra au site. Tape le code ou passe par **Ou à la main**.',
    ],
};
