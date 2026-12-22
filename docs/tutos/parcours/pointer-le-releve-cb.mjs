/** Le trésorier importe le relevé de la banque et le rapproche des dépenses déclarées à la carte bleue (sur un PC). */
import { readFileSync } from 'node:fs';
import { repos, TICKET } from '../preparer.mjs';

const RELEVE = new URL('../fichiers/releve-carte-bleue.csv', import.meta.url).pathname;

/** Déclare une dépense à une date donnée (AAAA-MM-JJ), avec le faux ticket : ce que les harpag’s ont fait pendant le mois. */
async function declarer(page, site, montant, date, commercant, motif) {
    await page.goto(site + '/service/carte-bleue');
    await repos(page);
    await page.locator('[data-test=montant]').fill(montant);
    await page.locator('[data-test=date]').fill(date);
    await page.locator('[data-test=commercant]').fill(commercant);
    await page.locator('[data-test=motif]').fill(motif);
    await page.locator('input[type=file][wire\\:model=fichier]').setInputFiles(TICKET);
    await repos(page, 1200);
    await page.locator('[data-test=declarer]').click();
    await page.locator('[data-test=message]').waitFor();
    await repos(page);
}

/** Pose le contenu du relevé (le vrai fichier d'exemple) par-dessus la page, comme ouvert dans un tableur. */
const montrerLeFichier = (page) =>
    page.evaluate((contenu) => {
        const lignes = contenu.replace(/^\uFEFF/, '').trim().split(/\r?\n/).map((l) => l.split(';'));
        const cadre = document.createElement('div');
        cadre.id = 'tuto-fichier';
        cadre.style.cssText = 'position:fixed;inset:0;z-index:2147482000;background:#f4f4f6;display:flex;align-items:flex-start;justify-content:center;padding:28px;font:15px system-ui,sans-serif;color:#1c1c22';
        const cellule = (texte, titre, numero) => `<td style="border:1px solid #cfcfd8;padding:7px 10px;white-space:nowrap;${titre ? 'font-weight:700;background:#ece9f8;' : 'background:#fff;'}${numero ? 'color:#6a6a75;background:#e9e9ee;text-align:center;' : ''}">${texte}</td>`;
        cadre.innerHTML = `<div data-tuto="fichier" style="background:#fff;border:1px solid #cfcfd8;border-radius:10px;padding:14px 16px;box-shadow:0 2px 10px rgba(0,0,0,.08)">
            <div style="font-weight:700;margin-bottom:10px">releve-carte-bleue.csv <span style="font-weight:400;color:#6a6a75">(ouvert dans un tableur)</span></div>
            <table style="border-collapse:collapse">${lignes.map((l, i) => `<tr data-tuto-ligne="${i}">${cellule(i + 1, false, true)}${l.map((c) => cellule(c, i === 0)).join('')}</tr>`).join('')}</table>
        </div>`;
        document.body.append(cadre);
    }, readFileSync(RELEVE, 'utf8'));

export default {
    cle: 'pointer-le-releve-cb',
    titre: 'Pointer le relevé de la carte bleue',
    resume: 'Importer le relevé de la banque et vérifier que chaque débit de la carte de l’asso a sa dépense déclarée.',
    famille: 'tresorerie',
    droits: ['gerer_carte_bleue'],
    ordre: 90,
    pour: 'le trésorier et les harpag’s qui gèrent la carte bleue',
    chemin: 'mode service › Carte bleue de l’asso › Relevé bancaire',
    ilFaut: 'le relevé de la banque en CSV',
    compte: 'harpags.ha@example.test',
    role: 'Harpag',
    ecran: 'pc',
    etapes: [
        {
            titre: 'Ouvre le relevé',
            texte: 'Dans **Carte bleue de l’asso**, clique sur l’onglet **Relevé bancaire**.',
            faire: async (page, { site }) => {
                // Pendant le mois, deux dépenses ont été déclarées (comme dans « Déclarer une dépense à la carte bleue »).
                await declarer(page, site, '54,20', '2026-12-15', 'Épicerie du Cèdre', 'Courses du gala');
                await declarer(page, site, '23,50', '2026-12-16', 'Quincaillerie du Pont', 'Vis pour la scène');
                // Une fenêtre plus étroite : la page se resserre et reste lisible dans une demi-colonne.
                await page.setViewportSize({ width: 760, height: 640 });
                await page.goto(site + '/service/carte-bleue');
                await repos(page);
            },
            montrer: '[data-test=onglets-carte-bleue] a:has-text("Relevé bancaire")',
            hauteur: 330,
            taille: 'demi',
        },
        {
            titre: 'Prends le modèle',
            texte: 'Le fichier a trois colonnes : **Date**, **Libellé**, **Montant**. Un débit est négatif. Au besoin, **Télécharger le modèle CSV**.',
            aller: '/service/carte-bleue/releve',
            montrer: '[data-test=modele]',
            cadrer: '[data-test=import]',
            taille: 'demi',
        },
        {
            titre: 'Prépare le fichier',
            texte: 'Exporte le relevé depuis le site de la banque, mets-le dans ces colonnes. Les crédits (montant positif) seront ignorés.',
            faire: async (page) => {
                await montrerLeFichier(page);
            },
            montrer: '[data-tuto-ligne="1"]',
            cadrer: '[data-tuto=fichier]',
            taille: 'demi',
        },
        {
            titre: 'Lis l’aperçu',
            texte: 'Choisis le fichier dans **Fichier CSV**, clique sur **Voir l’aperçu**. Les débits sont listés : rien n’est encore importé.',
            faire: async (page, { calme }) => {
                await page.evaluate(() => document.getElementById('tuto-fichier')?.remove());
                await page.locator('[data-test=import] input[type=file]').setInputFiles(RELEVE);
                await calme(page, 900);
                await page.locator('[data-test=import] button[type=submit]').click();
                await page.locator('[data-test=apercu]').waitFor();
                await calme(page);
            },
            montrer: '[data-test=confirmer-import]',
            cadrer: '[data-test=import]',
            taille: 'demi',
        },
        {
            titre: 'Importe',
            texte: 'Clique sur **Importer**. Chaque débit qui a une dépense au même montant, à quelques jours près, est rapproché tout seul (1). Les compteurs (2) disent ce qui reste.',
            faire: async (page, { calme }) => {
                await page.locator('[data-test=confirmer-import]').click();
                await page.locator('[data-test=message]').waitFor();
                await calme(page);
            },
            montrer: ['[data-test=message]', '[data-test=anomalies]'],
            hauteur: 600,
            taille: 'demi',
        },
        {
            titre: 'Rapproche le reste à la main',
            texte: 'Sous **Sans dépense déclarée**, choisis la dépense qui va avec une ligne (1), puis **Rapprocher** (2). Un montant différent est signalé en écart.',
            faire: async (page, { calme }) => {
                await page.locator('[data-test=ligne]:has-text("CB QUINCAILLERIE") select[wire\\:model^=choix]').evaluate((natif) => {
                    const option = [...natif.options].find((o) => o.textContent.includes('Quincaillerie'));
                    natif.value = option.value;
                    natif.dispatchEvent(new Event('change', { bubbles: true }));
                });
                await calme(page);
                await page.locator('[data-test=ligne]:has-text("CB QUINCAILLERIE")').evaluate((e) => e.scrollIntoView({ block: 'center' }));
            },
            montrer: ['[data-test=ligne]:has-text("CB QUINCAILLERIE") [data-liste-bouton]', '[data-test=ligne]:has-text("CB QUINCAILLERIE") [data-test=rapprocher-a-main]'],
            cadrer: '[data-test=lignes]',
            taille: 'demi',
        },
    ],
    details: [
        {
            titre: 'Tout le relevé',
            texte: 'Dans **Afficher**, choisis **Tout le relevé** : les lignes rapprochées montrent leur dépense, avec **Défaire** en cas d’erreur.',
            faire: async (page, { calme }) => {
                await page.locator('[data-test=ligne]:has-text("CB QUINCAILLERIE") [data-test=rapprocher-a-main]').click();
                await calme(page);
                await page.locator('select[wire\\:model\\.live=filtre]').evaluate((natif) => {
                    natif.value = 'tout';
                    natif.dispatchEvent(new Event('change', { bubbles: true }));
                });
                await page.locator('[data-test=defaire]').first().waitFor();
                await calme(page);
            },
            montrer: '[data-test=defaire]',
            cadrer: '[data-test=lignes]',
            taille: 'large',
        },
        {
            titre: 'Les budgets',
            texte: 'Onglet **Budgets** : une enveloppe par projet (**Nom**, **Prévu**). Les dépenses rattachées s’y additionnent, le **Reste** passe en rouge s’il est dépassé.',
            aller: '/service/carte-bleue/budgets',
            faire: async (page, { calme }) => {
                await page.locator('[data-test=intitule]').fill('Gala 2027');
                await page.locator('[data-test=montant-budget]').fill('500,00');
                await page.locator('[data-test=enregistrer-budget]').click();
                await page.locator('[data-test=budget]').first().waitFor();
                await calme(page);
            },
            montrer: '[data-test=budget]',
            cadrer: '[data-test=budgets]',
            taille: 'large',
        },
        {
            titre: 'Pour la compta',
            texte: '**Relevé (CSV)** télécharge le relevé avec, pour chaque ligne, la dépense rapprochée.',
        },
    ],
    aRetenir: [
        'Les trois compteurs disent ce qui cloche : débits sans dépense, dépenses absentes du relevé, montants différents. Le but : trois zéros.',
        'Une ligne déjà importée n’est jamais comptée deux fois : tu peux réimporter un relevé qui chevauche le précédent.',
        'Un débit sans dépense ? Retrouve qui avait la carte et demande-lui de déclarer la dépense avec son ticket.',
    ],
    siCaCoince: [
        'Pas d’onglet **Relevé bancaire** : ton rôle peut déclarer, pas gérer la carte. Vois avec le trésorier.',
        'Erreurs en rouge dans l’aperçu : une date ou un montant illisible. Corrige la ligne et renvoie le fichier.',
        'La dépense n’est pas dans la liste : elle est retirée, ou déjà rapprochée d’une autre ligne.',
    ],
};
