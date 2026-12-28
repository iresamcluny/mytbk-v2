/** Les fûts du bar : lire les jauges de la caisse, déclarer un fût vide, percuter le suivant. */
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
            // « absolute » : le repère suit la fiche si elle se replace avant la capture. Elle ne part
            // pas du coin de l'écran, on mesure donc le décalage.
            const poser = (x, y, style, texte = '') => {
                const d = document.createElement('div');
                d.className = 'repere-fiche';
                d.textContent = texte;
                Object.assign(d.style, { position: 'absolute', left: '0px', top: '0px', zIndex: 99999, pointerEvents: 'none', boxSizing: 'border-box', ...style });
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

export default {
    cle: 'percuter-un-fut',
    titre: 'Percuter un fût',
    resume: 'Dire au site qu’un fût est vide et percuter le suivant, depuis la caisse.',
    famille: 'bar',
    droits: ['buquer'],
    ordre: 170,
    pour: 'les serveurs d’un bar qui a des tireuses',
    chemin: 'mode service › Caisse',
    compte: 'foys@example.test',
    role: 'foy',
    etapes: [
        {
            titre: 'Lis les jauges',
            texte: 'En haut de la caisse, chaque fût branché à une tireuse a sa jauge. Elle dit combien de litres il reste, et combien de fûts pleins attendent **en réserve**.',
            astuce: 'Orange = **bientôt vide**. Chaque pression ou pinte buquée fait baisser la jauge.',
            aller: '/service/caisse',
            montrer: '[data-test=futs-en-perce]',
            hauteur: 430,
        },
        {
            titre: 'Le fût est vide\u00a0?',
            texte: 'La tireuse crache\u00a0? Touche la jauge du fût.',
            faire: async (page) => {
                await page.locator('[data-test^=fut-clic-]', { hasText: 'bientôt vide' }).evaluate((e) => (e.dataset.tuto = 'jauge'));
            },
            montrer: '[data-tuto=jauge]',
            hauteur: 430,
        },
        {
            titre: 'Percute le suivant',
            texte: 'Change le fût, puis touche **Vide, percuter le suivant**.',
            astuce: 'Pas de fût neuf branché\u00a0? **Vide, sans percuter**.',
            faire: async (page, { toucher }) => {
                await toucher(page, '[data-tuto=jauge]');
                await page.locator('[data-test=fut-vide-et-suivant]').waitFor();
            },
            montrer: '[data-test=fut-vide-et-suivant]',
            hauteur: 430,
        },
        {
            titre: 'La jauge repart pleine',
            texte: 'La jauge du fût repart pleine\u00a0: le fût neuf est sorti de la réserve.',
            faire: async (page, { toucher, calme }) => {
                await toucher(page, '[data-test=fut-vide-et-suivant]');
                await page.locator('[data-test=message]').waitFor();
                await calme(page, 800);
                await page.locator('[data-test^=fut-]:not([data-test^=fut-clic]):not([data-test^=fut-vide])', { hasText: 'triple' }).evaluate((e) => (e.dataset.tuto = 'neuf'));
            },
            montrer: '[data-tuto=neuf]',
            hauteur: 430,
        },
        {
            titre: 'Fût pas encore percuté',
            texte: 'Tu buques une conso d’un fût marqué **à percuter**\u00a0? La caisse demande. Touche **Percuter et buquer**.',
            astuce: '**Buquer sans percuter**\u00a0: la conso est buquée, le fût reste en réserve.',
            faire: async (page, { toucher, calme }) => {
                // Le message de l'étape d'avant s'en va tout seul : on attend, il ne doit plus traîner.
                await page.locator('[data-test=message]').waitFor({ state: 'hidden', timeout: 14000 }).catch(() => {});
                await page.locator('[data-test=recherche-client]').pressSequentially('biscotte z', { delay: 60 });
                await toucher(page, '[data-test=resultats-client] button');
                await toucher(page, '[data-test=tuile]:has-text("Limonade pression")');
                await calme(page);
                await toucher(page, '[data-test=barre-panier] button:last-child');
                await page.locator('[data-test=percussion-oui]').waitFor();
            },
            montrer: '[data-test=percussion-oui]',
            hauteur: 430,
        },
        {
            titre: 'Ou depuis le stock',
            texte: 'Dans **Stock**, touche **…** sur le fût\u00a0: **Percuter un fût** (1) ou **Le fût est vide** (2).',
            faire: async (page, { toucher, calme }) => {
                await toucher(page, '[data-test=percussion-oui]');
                await page.locator('[data-test=message]').waitFor();
                await page.goto(page.url().replace('/service/caisse', '/service/stock'));
                await calme(page);
                await toucher(page, 'tr:has-text("Fût de blonde") button[aria-label=Actions]');
                await page.locator('[data-flux-menu] [data-test^=percuter-]:visible').waitFor();
                await calme(page);
                await entourerDansLaFiche(page, ['[data-flux-menu] [data-test^=percuter-]:visible', '[data-flux-menu] [data-test^=fut-vide-]:visible']);
            },
            montrer: '[data-flux-menu] [data-test^=percuter-]:visible',
            hauteur: 430,
        },
    ],
    details: [
        {
            titre: 'Noter la tireuse',
            texte: 'En percutant depuis **Stock**, **Tireuse (facultatif)** dit où le fût est branché : utile quand il y en a plusieurs.',
        },
        {
            titre: 'Un nouveau fût',
            texte: 'Un article est suivi comme un fût quand sa fiche a **C’est un fût de… (litres, facultatif)** rempli.',
        },
    ],
    aRetenir: [
        'Une pression ne retire rien du stock\u00a0: c’est **percuter** qui sort un fût de la réserve.',
        'Déclare le fût vide dès qu’il l’est en vrai, même si la jauge dit qu’il en reste\u00a0: l’écart part dans les stats.',
        'Un fût percuté par erreur s’annule dans **Stock**, sous **Derniers mouvements**.',
    ],
    siCaCoince: [
        'Pas de jauge pour une bière\u00a0: sa conso n’est liée à aucun fût. Le zident le règle dans **Consos et tuiles** («\u00a0Pression ou pinte\u00a0: de quel fût\u00a0?\u00a0»).',
        'Le bouton **Vide, percuter le suivant** n’est pas là\u00a0: il n’y a plus de fût en réserve. Rentre la livraison (tuto «\u00a0Rentrer du stock\u00a0»).',
    ],
};
