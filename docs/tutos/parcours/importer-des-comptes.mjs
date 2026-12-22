import { readFileSync } from 'node:fs';

/** Le fichier d'exemple envoyé pendant le parcours (noms inventés). */
const FICHIER = new URL('../fichiers/comptes-a-importer.csv', import.meta.url).pathname;

/**
 * Le générateur ne sait capturer que le site. Pour montrer à quoi ressemble le
 * fichier rempli, on affiche son contenu (le vrai fichier d'exemple) dans un
 * tableau posé par-dessus la page, le temps d'une capture.
 */
const montrerLeFichier = (page) =>
    page.evaluate((contenu) => {
        const lignes = contenu.replace(/^\uFEFF/, '').trim().split(/\r?\n/).map((l) => l.split(';'));
        const cadre = document.createElement('div');
        cadre.id = 'tuto-fichier';
        cadre.style.cssText = 'position:fixed;inset:0;z-index:2147482000;background:#f4f4f6;display:flex;align-items:flex-start;justify-content:center;padding:28px;font:15px system-ui,sans-serif;color:#1c1c22';
        const cellule = (texte, titre, numero) => `<td style="border:1px solid #cfcfd8;padding:7px 10px;white-space:nowrap;${titre ? 'font-weight:700;background:#ece9f8;' : 'background:#fff;'}${numero ? 'color:#6a6a75;background:#e9e9ee;text-align:center;' : ''}">${texte}</td>`;
        cadre.innerHTML = `<div data-tuto="fichier" style="background:#fff;border:1px solid #cfcfd8;border-radius:10px;padding:14px 16px;box-shadow:0 2px 10px rgba(0,0,0,.08)">
            <div style="font-weight:700;margin-bottom:10px">comptes-a-importer.csv <span style="font-weight:400;color:#6a6a75">(ouvert dans un tableur)</span></div>
            <table style="border-collapse:collapse">${lignes.map((l, i) => `<tr data-tuto-ligne="${i}">${cellule(i + 1, false, true)}${l.map((c) => cellule(c, i === 0)).join('')}</tr>`).join('')}</table>
        </div>`;
        document.body.append(cadre);
    }, readFileSync(FICHIER, 'utf8'));

/** Importer des comptes d'un coup avec un fichier CSV (admin, sur un PC). */
export default {
    cle: 'importer-des-comptes',
    titre: 'Importer des comptes',
    resume: 'Créer toute une promo d’un coup avec un fichier CSV.',
    famille: 'gestion',
    droits: ['gerer_comptes'],
    ordre: 110,
    pour: 'les admins du site',
    chemin: 'menu › Administration › Importer des comptes',
    compte: 'admin@example.test',
    ecran: 'pc',
    etapes: [
        {
            titre: 'Télécharge le modèle',
            texte: 'Sur un PC, ouvre **Importer des comptes** et clique sur **modèle CSV**. Ouvre le fichier dans un tableur.',
            aller: '/admin/import-comptes',
            montrer: 'a:has-text("modèle CSV")',
            cadrer: '[data-flux-card]',
        },
        {
            titre: 'Remplis une ligne par PG',
            texte: 'Garde la première ligne (les titres). **Nom**, **Prénom** et **Mail** sont obligatoires. **Entités** : asso, mp ou les deux (asso,mp).',
            astuce: 'Enregistre au format CSV (UTF-8, séparateur « ; »).',
            faire: async (page) => {
                await montrerLeFichier(page);
            },
            montrer: '[data-tuto-ligne="1"]',
            cadrer: '[data-tuto=fichier]',
        },
        {
            titre: 'Envoie le fichier',
            texte: 'Choisis ton fichier dans **Fichier CSV**, puis clique sur **Voir l’aperçu**. Rien n’est encore créé.',
            astuce: 'Des extérieurs pour une soirée ? Mets une date dans **Comptes temporaires : expirent le**.',
            faire: async (page, { calme }) => {
                await page.evaluate(() => document.getElementById('tuto-fichier')?.remove());
                await page.locator('input[type=file]').setInputFiles(FICHIER);
                await calme(page, 900);
            },
            montrer: ['[data-flux-field]:has(input[type=file])', 'button:has-text("Voir l’aperçu")'],
            cadrer: '[data-flux-card]',
        },
        {
            titre: 'Lis l’aperçu, puis crée',
            texte: 'Chaque ligne est marquée **ok**, **avertissement** ou **erreur**. Tout est **ok** ? Clique sur **Créer les 4 comptes**.',
            astuce: 'Une seule erreur et rien n’est importé : corrige le fichier et renvoie-le.',
            faire: async (page, { toucher }) => {
                await toucher(page, 'button:has-text("Voir l’aperçu")');
                await page.locator('button:has-text("Créer les")').waitFor();
                // Une fenêtre moins haute : l'aperçu et son bouton tiennent dans une capture lisible.
                await page.setViewportSize({ width: 1180, height: 490 });
                await page.locator('text=/ligne\\(s\\) :/').first().evaluate((e) => window.scrollTo(0, window.scrollY + e.getBoundingClientRect().top - 24));
            },
            montrer: 'button:has-text("Créer les")',
            cadrer: '[data-flux-main]',
        },
        {
            titre: 'C’est importé',
            texte: 'Le lot apparaît dans **Derniers lots**. Chaque PG reçoit un mail pour choisir son mot de passe.',
            astuce: 'Mauvais fichier ? **Annuler le lot** retire tous ses comptes d’un coup.',
            faire: async (page, { toucher, calme }) => {
                await toucher(page, 'button:has-text("Créer les")');
                await page.locator('button:has-text("Annuler le lot")').first().waitFor();
                await page.setViewportSize({ width: 1180, height: 740 });
                await calme(page, 600);
            },
            montrer: 'button:has-text("Annuler le lot")',
            cadrer: 'table',
        },
    ],
    aRetenir: [
        'C’est **tout ou rien** : tant qu’il reste une erreur, aucun compte n’est créé.',
        'Un groupe écrit dans la colonne **Groupe** et qui n’existe pas encore est créé tout seul (ligne en **avertissement**).',
        '**Annuler le lot** supprime les comptes qui n’ont encore rien fait et désactive ceux qui ont déjà un buquage ou un rôle.',
    ],
    siCaCoince: [
        '« Colonnes obligatoires manquantes » : tu as changé la ligne des titres. Repars du **modèle CSV**.',
        '« Un compte existe déjà avec ce mail » : enlève cette ligne du fichier, le PG a déjà son compte.',
        '« Ce fichier a déjà été importé » : c’est le même fichier qu’un lot précédent. Rien à refaire.',
    ],
};
