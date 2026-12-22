/** Ranger la caisse : ordre des tuiles, groupes (les onglets), favoris et raccourcis clavier. */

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

const GROUPE = '[data-modal=conso] [data-liste]:has(select[wire\\:model=groupeId])';
const TOUCHE = '[data-modal=conso] [data-liste]:has(select[wire\\:model\\.live=touche])';
const FAVORI = '[data-modal=conso] [data-flux-field]:has([data-flux-switch])';
const ligne = (nom) => `[data-test=ligne-conso]:has-text("${nom}")`;

export default {
    cle: 'ranger-les-tuiles',
    titre: 'Ranger les tuiles',
    resume: 'Mettre la caisse dans le bon ordre\u00a0: groupes, favoris, raccourcis.',
    famille: 'bar',
    droits: ['gerer_produits'],
    ordre: 120,
    pour: 'le zident et ceux qui gèrent la carte du bar',
    chemin: 'mode service › Consos et tuiles',
    compte: 'zident.bb@example.test',
    role: 'bb',
    etapes: [
        {
            titre: 'Change l’ordre',
            texte: 'Les flèches à gauche d’une conso la montent ou la descendent dans son groupe. La caisse suit le même ordre.',
            aller: '/service/consos',
            faire: async (page) => {
                await page.locator(ligne('Limonade') + ' button[aria-label=Monter]').evaluate((e) => (e.parentElement.dataset.tuto = 'fleches'));
            },
            montrer: '[data-tuto=fleches]',
            hauteur: 430,
        },
        {
            titre: 'Crée un groupe',
            texte: 'Tout en bas, ouvre **Groupes de tuiles**. Écris le nom dans **Nouveau groupe**, choisis **Dans**, puis **Ajouter**.',
            astuce: 'Un groupe = un onglet de la caisse. **(premier niveau)** ou dans un autre groupe\u00a0: deux niveaux au plus.',
            faire: async (page, { toucher, calme }) => {
                await toucher(page, '[data-test=repli-groupes]');
                await page.locator('[data-repli=groupes] input[wire\\:model=nouveauGroupe]').fill('Sirops');
                await choisir(page, '[data-repli=groupes] select[wire\\:model=parentNouveauGroupe]', 'Softs');
                await calme(page);
                await page.locator('[data-repli=groupes] form[wire\\:submit=creerGroupe]').evaluate((e) => (e.dataset.tuto = 'nouveau-groupe'));
            },
            montrer: '[data-tuto=nouveau-groupe]',
            hauteur: 430,
        },
        {
            titre: 'Range les groupes',
            texte: 'Sur chaque groupe\u00a0: les flèches changent l’ordre des onglets, le crayon renomme, la corbeille supprime.',
            faire: async (page, { toucher, calme }) => {
                await toucher(page, '[data-repli=groupes] form[wire\\:submit=creerGroupe] button[type=submit]');
                await page.locator('[data-repli=groupes] li', { hasText: 'Sirops' }).waitFor();
                await calme(page);
                await page.locator('[data-repli=groupes] li', { hasText: 'Sirops' }).evaluate((e) => (e.dataset.tuto = 'groupe'));
            },
            montrer: '[data-tuto=groupe]',
            hauteur: 430,
        },
        {
            titre: 'Mets une conso dedans',
            texte: 'Touche **Modifier** sur la conso, puis choisis son **Groupe de tuiles**.',
            faire: async (page, { toucher, calme }) => {
                await toucher(page, ligne('Jus d’orange') + ' [data-test=modifier-conso]');
                await page.locator('[data-modal=conso] select[wire\\:model=groupeId]').waitFor({ state: 'attached' });
                await calme(page, 600);
                await choisir(page, '[data-modal=conso] select[wire\\:model=groupeId]', 'Softs › Sirops');
                await entourerDansLaFiche(page, [GROUPE]);
            },
            montrer: GROUPE,
            hauteur: 430,
        },
        {
            titre: 'Favori et raccourci',
            texte: 'Dans la même fiche\u00a0: **Raccourci clavier** (1) pour le PC du bar, **Favori** (2) pour l’onglet Favoris. Puis **Enregistrer**.',
            faire: async (page, { calme }) => {
                await choisir(page, '[data-modal=conso] select[wire\\:model\\.live=touche]', 'F11');
                await calme(page, 500);
                await page.locator('[data-modal=conso] [data-flux-switch]').click();
                await calme(page, 500);
                await entourerDansLaFiche(page, [TOUCHE, FAVORI]);
            },
            montrer: TOUCHE,
            hauteur: 430,
        },
        {
            titre: 'Regarde la caisse',
            texte: 'Ouvre la caisse\u00a0: l’onglet **Favoris** montre ta conso avec les autres favoris.',
            faire: async (page, { toucher, calme }) => {
                await entourerDansLaFiche(page);
                await toucher(page, '[data-test=enregistrer-conso]');
                await page.locator('[data-test=message]').waitFor();
                await page.goto(page.url().replace('/service/consos', '/service/caisse'));
                await calme(page);
                await toucher(page, 'button:has-text("Favoris")');
                await calme(page);
                await page.locator('[data-test=tuile]', { hasText: 'Jus d’orange' }).first().evaluate((e) => (e.dataset.tuto = 'favori'));
            },
            montrer: '[data-tuto=favori]',
            hauteur: 430,
        },
    ],
    details: [
        {
            titre: 'Les sous-groupes en caisse',
            texte: 'Un groupe créé **Dans** un autre s’affiche en caisse en petits onglets soulignés, sous l’onglet de son groupe.',
        },
        {
            titre: 'Voir la caisse',
            texte: 'En haut de **Consos et tuiles**, **Voir la caisse** ouvre la caisse pour vérifier ton rangement.',
        },
    ],
    aRetenir: [
        'L’ordre de la page **Consos et tuiles** est celui de la caisse, sur tous les postes.',
        'Un raccourci (F1 à F12) sert sur le PC du bar\u00a0: une touche du clavier = une conso de plus.',
        'Garde peu de favoris\u00a0: ce sont les consos qu’on sert tout le temps.',
    ],
    siCaCoince: [
        'La corbeille refuse de supprimer un groupe\u00a0: il n’est pas vide. Déplace d’abord ses consos et ses sous-groupes.',
        'Un raccourci est marqué **pris par…**\u00a0: une autre conso l’utilise déjà. Choisis-en un autre.',
        'Les flèches sont grises\u00a0: la conso est déjà la première ou la dernière de son groupe.',
    ],
};
