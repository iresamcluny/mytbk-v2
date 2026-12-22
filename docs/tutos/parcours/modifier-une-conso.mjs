/** Changer le prix, la couleur ou l'image d'une conso, puis en retirer une de la vente. */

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

const NOM = '[data-modal=conso] input[wire\\:model\\.live\\.debounce\\.300ms=nom]';
const PRIX = '[data-modal=conso] input[wire\\:model\\.live\\.debounce\\.300ms=prix]';
const IMAGE = '[data-modal=conso] [data-flux-input-file]';
const ligne = (nom) => `[data-test=ligne-conso]:has-text("${nom}")`;

export default {
    cle: 'modifier-une-conso',
    titre: 'Modifier une conso',
    resume: 'Changer le prix, le nom, la couleur ou l’image d’une tuile, ou la retirer de la vente.',
    famille: 'bar',
    droits: ['gerer_produits'],
    ordre: 110,
    pour: 'le zident et ceux qui gèrent la carte du bar',
    chemin: 'mode service › Consos et tuiles',
    compte: 'zident.bb@example.test',
    role: 'bb',
    etapes: [
        {
            titre: 'Touche Modifier',
            texte: 'Dans **Consos et tuiles**, trouve la conso et touche **Modifier**.',
            astuce: 'Longue liste\u00a0? Tape son nom dans **Chercher une conso**.',
            aller: '/service/consos',
            montrer: ligne('Cola') + ' [data-test=modifier-conso]',
            hauteur: 430,
        },
        {
            titre: 'Change le nom ou le prix',
            texte: 'Corrige **Nom** ou **Prix (€)**. L’aperçu en haut suit ce que tu tapes.',
            faire: async (page, { toucher, calme }) => {
                await toucher(page, ligne('Cola') + ' [data-test=modifier-conso]');
                await page.locator(PRIX).fill('1,80');
                await calme(page, 700);
                await entourerDansLaFiche(page, [NOM, PRIX]);
            },
            montrer: NOM,
            hauteur: 430,
        },
        {
            titre: 'Choisis une couleur',
            texte: 'Sous **Couleur de la tuile**, touche une pastille\u00a0: c’est la bande à gauche de la tuile.',
            faire: async (page, { calme }) => {
                const pastille = page.locator('[data-modal=conso] button[aria-label="Sans couleur"] ~ button').nth(5);
                await pastille.click();
                await calme(page, 500);
                await page.locator('[data-modal=conso] button[aria-label="Sans couleur"]').evaluate((e) => (e.parentElement.dataset.tuto = 'couleurs'));
                await entourerDansLaFiche(page, ['[data-tuto=couleurs]']);
            },
            montrer: '[data-tuto=couleurs]',
            hauteur: 430,
        },
        {
            titre: 'Ajoute une image',
            texte: 'Sous **Image de la tuile**, choisis un logo ou une photo. Elle s’affiche à droite de la tuile.',
            astuce: 'Pour l’enlever plus tard\u00a0: **Retirer l’image**, puis **Enregistrer**.',
            faire: async (page, { calme }) => {
                await page.locator('[data-test=choisir-image]').setInputFiles(new URL('../fichiers/logo-cola.png', import.meta.url).pathname);
                await page.locator('[data-test=image-choisie]').waitFor();
                await calme(page, 500);
                // Le vrai champ de fichier est caché : on entoure le bouton qui le remplace.
                await entourerDansLaFiche(page, [IMAGE]);
            },
            montrer: IMAGE,
            hauteur: 430,
        },
        {
            titre: 'Enregistre',
            texte: 'En bas de la fiche, touche **Enregistrer**.',
            faire: async (page) => {
                await entourerDansLaFiche(page, ['[data-test=enregistrer-conso]']);
            },
            montrer: '[data-test=enregistrer-conso]',
            hauteur: 430,
        },
        {
            titre: 'C’est changé',
            texte: 'La ligne montre la nouvelle tuile. La caisse l’affiche pareil, tout de suite.',
            faire: async (page, { toucher }) => {
                await entourerDansLaFiche(page);
                await toucher(page, '[data-test=enregistrer-conso]');
                await page.locator('[data-test=message]').waitFor();
                await page.locator(ligne('Cola') + ' [data-test=modifier-conso]').evaluate((e) => (e.closest('[data-test=ligne-conso]').children[1].dataset.tuto = 'tuile'));
            },
            montrer: '[data-tuto=tuile]',
            hauteur: 430,
        },
        {
            titre: 'Retire une conso',
            texte: 'Une conso que tu ne vends plus\u00a0? Touche **Masquer** sur sa ligne.',
            faire: async (page) => {
                await page.locator(ligne('Eau pétillante') + ' button:has-text("Masquer")').evaluate((e) => (e.dataset.tuto = 'masquer'));
            },
            montrer: '[data-tuto=masquer]',
            hauteur: 430,
        },
        {
            titre: 'Elle est masquée',
            texte: 'Elle disparaît de la caisse. Une erreur\u00a0? Touche **Annuler** dans le message.',
            astuce: 'Plus tard, tu la retrouves tout en bas, dans **Masquées**.',
            faire: async (page, { toucher }) => {
                await toucher(page, '[data-tuto=masquer]');
                await page.locator('[data-test=annuler-masquage]').waitFor();
            },
            montrer: '[data-test=annuler-masquage]',
            hauteur: 430,
        },
    ],
    details: [
        {
            titre: 'Tout replier',
            texte: 'À côté de **Chercher une conso**, **Tout replier** ferme tous les groupes : on retrouve vite le bon. **Tout déplier** les rouvre.',
        },
        {
            titre: 'Enlever la couleur',
            texte: 'Sous **Couleur de la tuile**, la première pastille **Sans couleur** retire la bande.',
        },
    ],
    aRetenir: [
        'Le nouveau prix vaut pour les **prochains** buquages. Ce qui est déjà buqué ne change pas.',
        'Une conso déjà vendue ne se supprime jamais\u00a0: on la masque, son historique reste.',
        'Image\u00a0: JPEG, PNG ou WebP. Le site la réduit tout seul.',
    ],
    siCaCoince: [
        'Le champ **Prix (€)** est grisé\u00a0: la conso suit un **Groupe de prix**. Change le prix du palier (tuto «\u00a0Changer un prix par palier\u00a0»).',
        'Image refusée\u00a0: ni GIF ni SVG. Prends une photo ou une capture d’écran.',
        'Message rouge sur une bière\u00a0: remplis **Degré d’alcool (%)** et **Volume (cl)**.',
    ],
};
