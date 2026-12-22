/** Créer une conso (une tuile de la caisse) depuis « Consos et tuiles ». */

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
const GROUPE = '[data-modal=conso] [data-liste]:has(select[wire\\:model=groupeId])';

export default {
    cle: 'ajouter-une-conso',
    titre: 'Ajouter une conso',
    resume: 'Créer une nouvelle tuile dans la caisse de ton bar.',
    famille: 'bar',
    droits: ['gerer_produits'],
    ordre: 100,
    pour: 'le zident et ceux qui gèrent la carte du bar',
    chemin: 'mode service › Consos et tuiles',
    ilFaut: 'le nom et le prix de la conso',
    compte: 'zident.bb@example.test',
    role: 'bb',
    etapes: [
        {
            titre: 'Ouvre les consos',
            texte: 'En mode service, touche **Consos et tuiles**.',
            aller: '/service',
            montrer: '[data-test=ouvrir-consos]',
            hauteur: 430,
        },
        {
            titre: 'Touche Nouvelle conso',
            texte: 'Le bouton **Nouvelle conso** est en haut de la page.',
            aller: '/service/consos',
            montrer: '[data-test=nouvelle-conso]',
            hauteur: 430,
        },
        {
            titre: 'Écris le nom et le prix',
            texte: 'Remplis **Nom** et **Prix (€)**. L’aperçu en haut montre la tuile.',
            astuce: 'Le prix s’écrit en euros, avec une virgule : 1,50.',
            faire: async (page, { toucher, calme }) => {
                await toucher(page, '[data-test=nouvelle-conso]');
                await page.locator(NOM).fill('Thé glacé');
                await page.locator(PRIX).fill('1,50');
                await calme(page, 700);
                await entourerDansLaFiche(page, [NOM, PRIX]);
            },
            montrer: NOM,
            hauteur: 430,
        },
        {
            titre: 'Choisis son groupe',
            texte: '**Groupe de tuiles** : c’est l’onglet de la caisse où la tuile sera rangée.',
            astuce: 'De l’alcool ? Remplis aussi **Degré d’alcool (%)** et **Volume (cl)** : les deux sont obligatoires.',
            faire: async (page) => {
                await choisir(page, '[data-modal=conso] select[wire\\:model=groupeId]', 'Softs');
                await entourerDansLaFiche(page, [GROUPE]);
            },
            montrer: GROUPE,
            hauteur: 430,
        },
        {
            titre: 'Enregistre',
            texte: 'Descends en bas de la fiche et touche **Enregistrer**.',
            faire: async (page) => {
                await entourerDansLaFiche(page, ['[data-test=enregistrer-conso]']);
            },
            montrer: '[data-test=enregistrer-conso]',
            hauteur: 430,
        },
        {
            titre: 'Elle est en caisse',
            texte: 'Ouvre la caisse : la tuile est là, dans l’onglet **Softs**.',
            faire: async (page, { toucher, calme }) => {
                await toucher(page, '[data-test=enregistrer-conso]');
                await page.locator('[data-test=message]').waitFor();
                await toucher(page, 'a:has-text("Voir la caisse")');
                await page.waitForURL('**/service/caisse');
                await calme(page);
                await toucher(page, 'button:has-text("Softs")');
                await calme(page);
                await page.locator('[data-test=tuile]', { hasText: 'Thé glacé' }).first().evaluate((e) => (e.dataset.tuto = 'nouvelle'));
            },
            montrer: '[data-tuto=nouvelle]',
            hauteur: 430,
        },
    ],
    details: [
        {
            titre: 'Des mots-clés',
            texte: 'Dans la fiche, **Mots-clés pour la recherche** (ex. « soda, canette ») : la conso sort aussi quand on tape ces mots dans **Chercher une conso** en caisse.',
        },
        {
            titre: 'Voir la caisse',
            texte: 'En haut de **Consos et tuiles**, **Voir la caisse** ouvre la caisse pour vérifier ta tuile, sans passer par le menu.',
        },
    ],
    aRetenir: [
        'La conso est en vente **tout de suite**, sur tous les postes du bar.',
        'Couleur, image, favori, raccourci : tout se règle dans la même fiche (tuto « Modifier une conso »).',
        'Une conso vendue ne se supprime pas : on la **masque**.',
    ],
    siCaCoince: [
        'Pas de **Consos et tuiles** dans tes outils : ton rôle n’a pas le droit de modifier les consos. Demande au zident.',
        'Message rouge sur une bière : il manque le degré ou le volume.',
        'Le champ **Prix (€)** est grisé : un **Groupe de prix** est choisi, c’est lui qui fixe le prix.',
    ],
};
