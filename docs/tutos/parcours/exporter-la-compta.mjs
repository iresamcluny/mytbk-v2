/** Les harpag's sortent les chiffres du mois pour la compta : bilan par service et détail des mouvements, en CSV. */
import { readFileSync } from 'node:fs';

/**
 * Le générateur ne capture que le site : pour montrer le fichier téléchargé,
 * on pose son début (le vrai fichier, tout juste téléchargé) dans un tableau
 * par-dessus la page, comme s'il était ouvert dans un tableur.
 */
async function montrerLeCsv(page, chemin, nom, colonnes, lignes = 6) {
    await page.evaluate(([contenu, nom, colonnes, lignes]) => {
        const toutes = contenu.replace(/^\uFEFF/, '').trim().split(/\r?\n/).slice(0, lignes + 1).map((l) => l.split(';').map((c) => c.replace(/^"|"$/g, '')));
        const garder = colonnes.map((titre) => toutes[0].indexOf(titre)).filter((i) => i >= 0);
        const cadre = document.createElement('div');
        cadre.id = 'tuto-fichier';
        cadre.style.cssText = 'position:fixed;inset:0;z-index:2147482000;background:#f4f4f6;display:flex;align-items:flex-start;justify-content:center;padding:28px;font:15px system-ui,sans-serif;color:#1c1c22';
        const cellule = (texte, titre, numero) => `<td style="border:1px solid #cfcfd8;padding:7px 10px;white-space:nowrap;${titre ? 'font-weight:700;background:#ece9f8;' : 'background:#fff;'}${numero ? 'color:#6a6a75;background:#e9e9ee;text-align:center;' : ''}">${texte}</td>`;
        cadre.innerHTML = `<div data-tuto="fichier" style="background:#fff;border:1px solid #cfcfd8;border-radius:10px;padding:14px 16px;box-shadow:0 2px 10px rgba(0,0,0,.08)">
            <div style="font-weight:700;margin-bottom:10px">${nom} <span style="font-weight:400;color:#6a6a75">(ouvert dans un tableur, quelques colonnes)</span></div>
            <table style="border-collapse:collapse">${toutes.map((l, i) => `<tr>${cellule(i + 1, false, true)}${garder.map((c) => cellule(l[c] ?? '', i === 0)).join('')}</tr>`).join('')}</table>
        </div>`;
        document.body.append(cadre);
    }, [readFileSync(chemin, 'utf8'), nom, colonnes, lignes]);
}

const CSV = '/tmp/tuto-exporter-la-compta.csv';

export default {
    cle: 'exporter-la-compta',
    titre: 'Exporter la compta',
    resume: 'Sortir en CSV les ventes des bars et les buquages des harpag’s d’une période, pour la compta.',
    famille: 'tresorerie',
    droits: ['exporter_compta'],
    ordre: 60,
    pour: 'les harpag’s et les trésoriers',
    chemin: 'mode service › Exports compta',
    compte: 'harpags.ha@example.test',
    role: 'Harpag',
    ecran: 'pc',
    etapes: [
        {
            titre: 'Ouvre les exports',
            texte: 'Sur un PC, en mode service, clique sur **Exports compta**.',
            aller: '/service',
            montrer: '[data-test=ouvrir-exports]',
            hauteur: 330,
            taille: 'demi',
        },
        {
            titre: 'Choisis la période',
            texte: 'Le mois en cours est déjà mis. Change **Du** (1) et **Au** (2) si besoin : les deux jours sont compris.',
            aller: '/service/harpags/exports',
            faire: async (page, { calme }) => {
                // Une fenêtre plus étroite : la page se resserre et reste lisible dans une demi-colonne.
                await page.setViewportSize({ width: 720, height: 640 });
                await calme(page);
            },
            montrer: ['[data-flux-field]:has(input[wire\\:model\\.live=debut])', '[data-flux-field]:has(input[wire\\:model\\.live=fin])'],
            cadrer: '[data-flux-card]',
            taille: 'demi',
        },
        {
            titre: 'Choisis quoi exporter',
            texte: 'Dans **Quoi** : **Bars + harpag’s** (tout), seulement les ventes des bars, seulement les buquages des harpag’s… ou les rechargements.',
            faire: async (page, { toucher }) => {
                await toucher(page, '[data-liste]:has([data-test=source]) [data-liste-bouton]');
                await page.waitForTimeout(300);
            },
            montrer: '[data-liste]:has([data-test=source]) [data-liste-bouton]',
            hauteur: 480,
            taille: 'demi',
        },
        {
            titre: 'Lis le bilan',
            texte: 'Le tableau se met à jour tout seul : par service, le **Buqué**, l’**Annulé** et le **Net**.',
            faire: async (page) => {
                await page.keyboard.press('Escape');
                await page.waitForTimeout(200);
            },
            montrer: '[data-test=bilan]',
            cadrer: '[data-test=bilan]',
            taille: 'demi',
        },
        {
            titre: 'Télécharge',
            texte: '**Bilan par service (CSV)** (1) : une ligne par bar. **Détail des mouvements (CSV)** (2) : chaque buquage, un par ligne.',
            montrer: ['[data-test=exporter-bilan]', '[data-test=exporter-mouvements]'],
            cadrer: '[data-flux-card]',
            taille: 'demi',
        },
        {
            titre: 'Ouvre-le dans un tableur',
            texte: 'Le fichier s’ouvre dans Excel ou LibreOffice. Les annulations y sont, avec le n° du buquage annulé.',
            faire: async (page) => {
                const [telechargement] = await Promise.all([page.waitForEvent('download'), page.locator('[data-test=exporter-mouvements]').click()]);
                await telechargement.saveAs(CSV);
                await montrerLeCsv(page, CSV, telechargement.suggestedFilename(), ['N°', 'Date', 'Type', 'Service', 'Buque', "Fam's", 'Montant (€)']);
            },
            cadrer: '[data-tuto=fichier]',
            taille: 'demi',
        },
    ],
    details: [
        {
            titre: 'Un seul bar',
            texte: 'Dans **Service**, choisis un bar : le bilan et les deux fichiers ne gardent que lui.',
            aller: '/service/harpags/exports',
            montrer: '[data-liste]:has(select[wire\\:model\\.live=serviceId]) [data-liste-bouton]',
            cadrer: '[data-flux-field]:has(select[wire\\:model\\.live=serviceId])',
        },
        {
            titre: 'Les rechargements',
            texte: 'Dans **Quoi**, choisis **Rechargements** : un bilan par moyen (liquide, chèque, virement, CB, HelloAsso), à télécharger aussi.',
        },
        {
            titre: 'Les buquages libres',
            texte: '**Buquages libres** dans **Quoi** : ceux des trésoriers, avec un bilan débits / crédits.',
        },
    ],
    aRetenir: [
        'Chaque compte (Asso ou MP) a ses exports : tu ne vois que celui de ton rôle.',
        'Un buquage annulé reste dans le détail, avec sa contre-écriture : le **Net** tient compte des deux.',
        'Chaque export est noté dans l’historique.',
    ],
    siCaCoince: [
        'Pas de bouton **Exports compta** : ton rôle n’a pas le droit d’exporter. Demande au chef² des harpag’s.',
        '« La fin est avant le début » : remets les dates dans l’ordre.',
        '« Rien sur cette période » : élargis les dates, ou change **Quoi**.',
    ],
};
