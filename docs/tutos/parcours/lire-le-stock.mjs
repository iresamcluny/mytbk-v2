/** Lire l'état du stock : liste de courses, seuils d'alerte, nouvel article lié à une conso. */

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

const article = (nom) => `tr:has-text("${nom}")`;
const CHAMP = (nom) => `[data-modal=article] input[wire\\:model=${nom}]`;

export default {
    cle: 'lire-le-stock',
    titre: 'Lire le stock',
    resume: 'Savoir ce qu’il reste, quoi racheter, et suivre un nouvel article.',
    famille: 'bar',
    droits: ['gerer_stock'],
    ordre: 160,
    pour: 'ceux qui gèrent le stock du bar',
    chemin: 'mode service › Stock',
    compte: 'zident.bb@example.test',
    role: 'bb',
    etapes: [
        {
            titre: 'Ouvre le stock',
            texte: 'En mode service, touche **Stock**.',
            aller: '/service',
            montrer: '[data-test=ouvrir-stock]',
            hauteur: 430,
        },
        {
            titre: 'Lis la liste de courses',
            texte: 'Elle dit quoi racheter et combien\u00a0: ce sont les articles au seuil d’alerte ou en dessous.',
            aller: '/service/stock',
            montrer: '[data-test=liste-de-courses]',
            hauteur: 430,
        },
        {
            titre: 'Lis un article',
            texte: 'Pour chaque article\u00a0: le **Stock** qu’il reste, son **Seuil**, son prix d’achat et sa valeur. **à racheter** = sous le seuil.',
            montrer: article('Chips nature'),
            hauteur: 430,
        },
        {
            titre: 'Règle le seuil d’alerte',
            texte: 'Touche **…** sur l’article, puis **Modifier, codes-barres**. Change **Seuil d’alerte** et enregistre.',
            astuce: 'Sous ce nombre, l’article passe dans la liste de courses. 0 = pas d’alerte.',
            faire: async (page, { toucher, calme }) => {
                await toucher(page, article('Cola 33 cl') + ' button[aria-label=Actions]');
                await toucher(page, '[data-flux-menu] [data-flux-menu-item]:has-text("Modifier, codes-barres")');
                await page.locator(CHAMP('seuil')).waitFor();
                await calme(page, 600);
                await page.locator(CHAMP('seuil')).fill('30');
                await entourerDansLaFiche(page, [CHAMP('seuil')]);
            },
            montrer: CHAMP('seuil'),
            hauteur: 430,
        },
        {
            titre: 'Ajoute un article',
            texte: 'En haut, touche **Nouvel article**. Donne son **Nom** (1), **Ce qu’on compte** (2) et son seuil, puis **Enregistrer**.',
            faire: async (page, { toucher, calme }) => {
                await entourerDansLaFiche(page);
                await toucher(page, '[data-modal=article] button[type=submit]');
                await calme(page, 600);
                await toucher(page, '[data-test=nouvel-article]');
                await page.locator(CHAMP('nom')).waitFor();
                await calme(page, 600);
                await page.locator(CHAMP('nom')).fill('Jus d’orange 25 cl');
                await page.locator(CHAMP('unite')).fill('bouteille');
                await page.locator(CHAMP('seuil')).fill('12');
                await entourerDansLaFiche(page, [CHAMP('nom'), CHAMP('unite')]);
            },
            montrer: CHAMP('nom'),
            hauteur: 430,
        },
        {
            titre: 'Lie-le à une conso',
            texte: 'Dans **Consos et tuiles**, touche **Modifier** sur la conso. Sous **Stock consommé à chaque vente**, écris 1 devant l’article, puis **Enregistrer**.',
            astuce: 'Chaque vente en caisse retire alors 1 du stock, toute seule.',
            faire: async (page, { toucher, calme }) => {
                await entourerDansLaFiche(page);
                await toucher(page, '[data-modal=article] button[type=submit]');
                await calme(page, 600);
                await page.goto(page.url().replace('/service/stock', '/service/consos'));
                await calme(page);
                await toucher(page, '[data-test=ligne-conso]:has-text("Jus d’orange") [data-test=modifier-conso]');
                const champ = page.locator('[data-modal=conso] label:has-text("Jus d’orange 25 cl") input');
                await champ.waitFor({ state: 'attached' });
                await calme(page, 600);
                await champ.fill('1');
                await entourerDansLaFiche(page, ['[data-modal=conso] label:has-text("Jus d’orange 25 cl")']);
            },
            montrer: '[data-modal=conso] label:has-text("Jus d’orange 25 cl")',
            hauteur: 430,
        },
    ],
    details: [
        {
            titre: 'La valeur du stock',
            texte: 'Sous le titre : tout ce qui est sur l’étagère, au prix d’achat moyen.',
            aller: '/service/stock',
            cadrer: '[data-test=valeur-stock] >> xpath=../..',
        },
        {
            titre: 'Un code-barres de plus',
            texte: 'Dans **Modifier, codes-barres**, **Ajouter un conditionnement** : le code d’un pack et combien d’articles il contient. Le scan le reconnaît ensuite.',
        },
        {
            titre: 'Ne plus suivre',
            texte: 'Un article que tu n’achètes plus ? Menu **…** › **Ne plus suivre** : il sort de la liste.',
        },
    ],
    aRetenir: [
        'Le stock bouge tout seul\u00a0: une vente en caisse le retire, un buquage annulé le remet.',
        'La liste de courses conseille de quoi revenir au double du seuil.',
        '**Derniers mouvements**, en bas de la page, montre qui a fait quoi. **Annuler** corrige une erreur de saisie.',
    ],
    siCaCoince: [
        'Un stock négatif\u00a0: on a vendu plus que ce qui a été rentré. Saisis la livraison oubliée (tuto «\u00a0Rentrer du stock\u00a0») ou fais un inventaire.',
        'Une conso ne retire rien du stock\u00a0: elle n’est liée à aucun article. Refais l’étape 6.',
        'Une pression ne se lie pas à un article\u00a0: c’est le fût qui se décompte (tuto «\u00a0Percuter un fût\u00a0»).',
    ],
};
