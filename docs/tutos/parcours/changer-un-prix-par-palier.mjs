/** Les groupes de prix (paliers) : un prix commun à plusieurs consos, changé d'un seul coup. */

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

const PALIER = '[data-modal=conso] [data-liste]:has(select[wire\\:model\\.live=groupePrixId])';
const PRIX = '[data-modal=conso] input[wire\\:model\\.live\\.debounce\\.300ms=prix]';
const ligne = (nom) => `[data-test=ligne-conso]:has-text("${nom}")`;

/** Ouvre la fiche d'une conso et la met dans le palier. */
async function mettreDansLePalier(page, { toucher, calme }, nom) {
    await toucher(page, ligne(nom) + ' [data-test=modifier-conso]');
    await page.locator('[data-modal=conso] select[wire\\:model\\.live=groupePrixId]').waitFor({ state: 'attached' });
    await calme(page, 600);
    await choisir(page, '[data-modal=conso] select[wire\\:model\\.live=groupePrixId]', 'Snacks à 1 € (1,00 €)');
    await calme(page, 600);
}

export default {
    cle: 'changer-un-prix-par-palier',
    titre: 'Changer un prix par palier',
    resume: 'Donner le même prix à plusieurs consos et le changer d’un seul coup.',
    famille: 'bar',
    droits: ['gerer_produits'],
    ordre: 130,
    pour: 'le zident et ceux qui gèrent la carte du bar',
    chemin: 'mode service › Consos et tuiles › Groupes de prix',
    compte: 'zident.bb@example.test',
    role: 'bb',
    etapes: [
        {
            titre: 'Ouvre Groupes de prix',
            texte: 'Tout en bas de **Consos et tuiles**, touche **Groupes de prix**.',
            astuce: 'Un groupe de prix s’appelle aussi un palier.',
            aller: '/service/consos',
            montrer: '[data-test=repli-paliers]',
            hauteur: 430,
        },
        {
            titre: 'Crée un palier',
            texte: 'Écris son nom dans **Nouveau palier** (1) et son **Prix** (2), puis touche **Ajouter** (3).',
            faire: async (page, { toucher, calme }) => {
                await toucher(page, '[data-test=repli-paliers]');
                await page.locator('[data-repli=paliers] input[wire\\:model=nouveauPalier]').fill('Snacks à 1 €');
                await page.locator('[data-repli=paliers] input[wire\\:model=prixNouveauPalier]').fill('1,00');
                await calme(page);
            },
            montrer: ['[data-repli=paliers] input[wire\\:model=nouveauPalier]', '[data-repli=paliers] input[wire\\:model=prixNouveauPalier]', '[data-repli=paliers] form[wire\\:submit=creerPalier] button[type=submit]'],
            hauteur: 430,
        },
        {
            titre: 'Mets une conso dedans',
            texte: 'Touche **Modifier** sur une conso et choisis le palier dans **Groupe de prix**. Son prix se grise\u00a0: le palier décide.',
            faire: async (page, aides) => {
                await aides.toucher(page, '[data-repli=paliers] form[wire\\:submit=creerPalier] button[type=submit]');
                await page.locator('[data-repli=paliers] li').first().waitFor();
                await mettreDansLePalier(page, aides, 'Chips');
                await entourerDansLaFiche(page, [PALIER]);
            },
            montrer: PRIX, // sert seulement à cadrer la capture un peu plus haut, pour voir le prix grisé
            hauteur: 430,
        },
        {
            titre: 'Ajoute les autres',
            texte: 'Touche **Enregistrer**. Fais pareil pour chaque conso du palier\u00a0: son nom s’affiche sous la tuile.',
            faire: async (page, aides) => {
                await entourerDansLaFiche(page);
                await aides.toucher(page, '[data-test=enregistrer-conso]');
                await page.locator('[data-test=message]', { hasText: 'Chips' }).waitFor();
                await mettreDansLePalier(page, aides, 'Cacahuètes');
                await aides.toucher(page, '[data-test=enregistrer-conso]');
                await page.locator('[data-test=message]', { hasText: 'Cacahuètes' }).waitFor();
                await aides.calme(page);
                await page.locator(ligne('Cacahuètes')).evaluate((e) => e.scrollIntoView({ block: 'center', behavior: 'instant' }));
                for (const nom of ['Chips', 'Cacahuètes']) {
                    await page.locator(ligne(nom) + ' [data-test=modifier-conso]').evaluate((e, n) => (e.closest('[data-test=ligne-conso]').children[2].dataset.tuto = 'palier-' + n), nom);
                }
            },
            montrer: ['[data-tuto=palier-Chips]', '[data-tuto=palier-Cacahuètes]'],
            hauteur: 430,
        },
        {
            titre: 'Change le prix du palier',
            texte: 'Dans **Groupes de prix**, tape le nouveau prix sur la ligne du palier (1) et touche **Changer** (2).',
            faire: async (page, { calme }) => {
                await page.locator('[data-repli=paliers] li input').first().fill('1,20');
                await calme(page);
            },
            montrer: ['[data-repli=paliers] li input', '[data-repli=paliers] li button[type=submit]'],
            hauteur: 430,
        },
        {
            titre: 'Tout le palier suit',
            texte: 'Le message dit combien de consos ont changé de prix. C’est fait en caisse aussi.',
            faire: async (page, { toucher }) => {
                await toucher(page, '[data-repli=paliers] li button[type=submit]');
                await page.locator('[data-test=message]', { hasText: 'Palier' }).waitFor();
            },
            montrer: '[data-test=message]',
            hauteur: 430,
        },
    ],
    aRetenir: [
        'Un palier fixe le prix de **toutes** ses consos\u00a0: tu changes le palier, elles suivent.',
        'Pratique pour les snacks ou les softs vendus au même prix.',
        'Supprimer un palier ne change rien en caisse\u00a0: ses consos gardent leur prix du moment.',
    ],
    siCaCoince: [
        'Message **Prix illisible**\u00a0: écris le prix en euros avec une virgule, comme 0,30.',
        'Tu veux un prix à part pour une conso\u00a0: dans sa fiche, remets **Groupe de prix** sur **Aucun (prix propre)**.',
    ],
};
