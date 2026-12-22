/**
 * Refait les tutos en PDF du site (page Aide, bulle « i » des pages).
 *
 * Un tuto = un fichier de docs/tutos/parcours : la liste des étapes d'un
 * parcours (« Servir au bar », « Rentrer du stock »…). Ce script joue chaque
 * parcours dans un vrai navigateur sur le site lancé avec de FAUSSES données,
 * prend une capture par étape, entoure ce qu'il faut toucher, puis met le tout
 * en page dans un PDF : resources/tutos/<cle>.pdf, et la liste dans
 * resources/tutos/catalogue.json.
 *
 * Le lancer chez soi :
 *   php artisan migrate:fresh --seed && php artisan serve --port=8000
 *   node docs/tutos/generer.mjs                 (tous les tutos)
 *   node docs/tutos/generer.mjs servir-au-bar   (un seul, ou plusieurs clés)
 *
 * Écrire ou corriger un tuto : docs/guides/refaire-les-tutos.md.
 */
import { mkdirSync, readdirSync, readFileSync, writeFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';
import { chromium } from 'playwright';
import { FAMILLES, pageDuTuto } from './gabarit.mjs';

const SITE = process.env.SITE ?? 'http://127.0.0.1:8000';
const MOT_DE_PASSE = 'password';
const ICI = dirname(fileURLToPath(import.meta.url));
const SORTIE = join(ICI, '..', '..', 'resources', 'tutos');

/** Les deux écrans des captures : le téléphone (par défaut) et le PC du bar. */
const ECRANS = {
    telephone: { viewport: { width: 390, height: 700 }, deviceScaleFactor: 1.5, isMobile: true, hasTouch: true },
    pc: { viewport: { width: 1180, height: 740 }, deviceScaleFactor: 1.5 },
};

/**
 * Posé dans chaque page avant une capture : plus d'animation (une capture en
 * plein mouvement est floue), pas de bandeau « environnement de test », et le
 * style du repère qui entoure ce qu'il faut toucher.
 */
const STYLE = `
    *, *::before, *::after { transition: none !important; animation: none !important; caret-color: transparent !important; }
    [data-test="bandeau-test"], [data-test="bandeau-test"] ~ .fixed, body > .pointer-events-none.fixed { display: none !important; }
    .tuto-repere { position: fixed; z-index: 2147483000; pointer-events: none; border: 3px solid #c2327f; border-radius: 12px;
        box-shadow: 0 0 0 4px rgba(194, 50, 127, 0.22); }
    .tuto-pastille { position: fixed; z-index: 2147483001; pointer-events: none; width: 26px; height: 26px; border-radius: 13px;
        background: #c2327f; color: #fff; font: 700 15px/26px system-ui, sans-serif; text-align: center; box-shadow: 0 1px 4px rgba(0,0,0,.35); }
`;

/** Attend que la page ait fini de bouger (Livewire répond, les images arrivent). */
export async function calme(page, pause = 350) {
    await page.waitForLoadState('networkidle').catch(() => {});
    await page.waitForTimeout(pause);
}

async function connecter(page, email) {
    await page.goto(SITE + '/login');
    await page.fill('input[name=email], input[type=email]', email);
    await page.fill('input[type=password]', MOT_DE_PASSE);
    await Promise.all([page.waitForNavigation(), page.click('button[type=submit]')]);
    await calme(page);

    // Première connexion d'un faux compte : la charte, puis les annonces importantes.
    if (page.url().includes('/charte/accepter')) {
        await page.locator('[data-test=accepter-charte]').click();
        await page.waitForURL((adresse) => !adresse.pathname.includes('/charte/'));
        await calme(page);
    }
    for (let i = 0; i < 5 && page.url().includes('/annonces/a-lire'); i++) {
        await page.locator('[data-test=jai-lu]').first().click();
        await calme(page);
    }
}

/** Sur téléphone, ouvre le menu latéral (le bouton à deux traits en haut à gauche). */
export async function ouvrirLeMenu(page) {
    await page.locator('header button').first().click();
    await page.waitForTimeout(400);
}

/**
 * Le premier élément qui correspond ET qu'on voit vraiment. Une page a souvent
 * une copie cachée du même bouton pour l'autre taille d'écran (le panier du PC
 * replié hors de l'écran sur téléphone) : on prend celui qu'un doigt peut
 * toucher, quitte à faire défiler jusqu'à lui.
 */
export async function trouver(page, selecteur, attente = 8000) {
    const fin = Date.now() + attente;
    for (;;) {
        for (const element of await page.locator(selecteur).elementHandles()) {
            const ok = await element.evaluate((e) => {
                const dansLEcran = () => {
                    const r = e.getBoundingClientRect();
                    if (!r.width || !r.height) return false;
                    const x = Math.min(Math.max(r.left + r.width / 2, 1), innerWidth - 1);
                    const y = Math.min(Math.max(r.top + r.height / 2, 1), innerHeight - 1);
                    const dessus = document.elementFromPoint(x, y);
                    return r.right > 0 && r.left < innerWidth && Boolean(dessus) && (e.contains(dessus) || dessus.contains(e));
                };
                if (dansLEcran()) return true;
                e.scrollIntoView({ block: 'center', inline: 'nearest' });
                return dansLEcran();
            }).catch(() => false);
            if (ok) return element;
        }
        if (Date.now() > fin) throw new Error(`Rien de visible pour « ${selecteur} ».`);
        await page.waitForTimeout(200);
    }
}

/** Touche le premier élément visible qui correspond. */
export async function toucher(page, selecteur) {
    await (await trouver(page, selecteur)).click();
}

/** Passe en mode service dans le rôle dont le nom est donné (comme le sélecteur de mode du menu). */
async function passerEnService(page, role) {
    await page.goto(SITE + '/accueil');
    const trouve = await page.evaluate((nom) => {
        const formulaires = [...document.querySelectorAll('form')].filter((f) => f.querySelector('input[name=membre_role_id]'));
        const leBon = formulaires.find((f) => f.textContent.trim().toLowerCase().startsWith(nom.toLowerCase()));
        leBon?.submit();
        return Boolean(leBon);
    }, role);
    if (!trouve) throw new Error(`Rôle « ${role} » introuvable dans le sélecteur de mode de ce compte.`);
    await page.waitForLoadState('load');
    await calme(page);
}

/** Entoure les éléments à montrer (numérotés s'il y en a plusieurs) et fait défiler jusqu'au premier. */
async function entourer(page, selecteurs) {
    const cibles = [];
    for (const selecteur of selecteurs) cibles.push(await trouver(page, selecteur));
    if (cibles.length) {
        await cibles[0].evaluate((e) => {
            const r = e.getBoundingClientRect();
            if (r.top < 70 || r.bottom > innerHeight - 90) e.scrollIntoView({ block: 'center', inline: 'nearest' });
        });
        await page.waitForTimeout(150);
    }
    await page.evaluate((elements) => {
        elements.forEach((e, i) => {
            const r = e.getBoundingClientRect();
            const marge = 5;
            const repere = document.createElement('div');
            repere.className = 'tuto-repere';
            Object.assign(repere.style, { left: r.left - marge + 'px', top: r.top - marge + 'px', width: r.width + 2 * marge + 'px', height: r.height + 2 * marge + 'px' });
            document.body.append(repere);
            if (elements.length > 1) {
                const pastille = document.createElement('div');
                pastille.className = 'tuto-pastille';
                pastille.textContent = String(i + 1);
                Object.assign(pastille.style, { left: Math.max(2, r.left - marge - 13) + 'px', top: Math.max(2, r.top - marge - 13) + 'px' });
                document.body.append(pastille);
            }
        });
    }, cibles);
}

async function capturer(page, etape) {
    await page.evaluate((css) => {
        document.querySelectorAll('.tuto-repere, .tuto-pastille').forEach((e) => e.remove());
        if (!document.getElementById('tuto-style')) {
            const style = document.createElement('style');
            style.id = 'tuto-style';
            style.textContent = css;
            document.head.append(style);
        }
    }, STYLE);
    await page.waitForTimeout(100);

    if (etape.haut !== false && !etape.montrer) await page.evaluate(() => window.scrollTo(0, 0));
    await entourer(page, [etape.montrer ?? []].flat());

    let clip;
    if (etape.cadrer) {
        const boite = await (await trouver(page, etape.cadrer)).boundingBox();
        const ecran = page.viewportSize();
        const marge = 12;
        const x = Math.max(0, boite.x - marge);
        const y = Math.max(0, boite.y - marge);
        clip = { x, y, width: Math.min(ecran.width - x, boite.width + 2 * marge), height: Math.min(ecran.height - y, boite.height + 2 * marge) };
    }
    if (etape.hauteur && !clip) {
        // On ne garde qu'une bande de l'écran, autour de ce qui est entouré (ou le haut de la page).
        const ecran = page.viewportSize();
        const repere = await page.locator('.tuto-repere').first().boundingBox().catch(() => null);
        const milieu = repere ? repere.y + repere.height / 2 : 0;
        const y = Math.max(0, Math.min(ecran.height - etape.hauteur, milieu - etape.hauteur / 2));
        clip = { x: 0, y, width: ecran.width, height: Math.min(etape.hauteur, ecran.height) };
    }
    const image = await page.screenshot({ type: 'jpeg', quality: 80, clip });
    await page.evaluate(() => document.querySelectorAll('.tuto-repere, .tuto-pastille').forEach((e) => e.remove()));

    return 'data:image/jpeg;base64,' + image.toString('base64');
}

async function jouer(navigateur, tuto) {
    const ecran = tuto.ecran ?? 'telephone';
    const contexte = await navigateur.newContext({ ...ECRANS[ecran], baseURL: SITE, locale: 'fr-FR', timezoneId: 'Europe/Paris', colorScheme: 'light' });
    const page = await contexte.newPage();
    page.setDefaultTimeout(15000);

    if (tuto.compte) {
        await connecter(page, tuto.compte);
        if (tuto.role) await passerEnService(page, tuto.role);
    }

    // Les étapes, puis les « petits plus » (tuto.details) : mêmes gestes, mêmes captures, affichés en plus petit.
    const jouees = { etapes: [], details: [] };
    for (const sorte of ['etapes', 'details']) {
        for (const [i, etape] of (tuto[sorte] ?? []).entries()) {
            const ou = `${tuto.cle}, ${sorte === 'etapes' ? 'étape' : 'petit plus'} ${i + 1} (« ${etape.titre} »)`;
            const rate = `/tmp/tuto-${tuto.cle}-${sorte === 'etapes' ? 'etape' : 'detail'}-${i + 1}.png`;
            try {
                if (etape.aller) {
                    await page.goto(SITE + etape.aller);
                    await calme(page);
                }
                if (etape.faire) {
                    await etape.faire(page, { calme, ouvrirLeMenu, toucher, trouver, site: SITE });
                    await calme(page);
                }
                // Un petit plus sans geste ni cible n'a pas de capture : c'est une simple phrase.
                const sansImage = etape.sansImage || (sorte === 'details' && !etape.aller && !etape.faire && !etape.montrer && !etape.cadrer);
                jouees[sorte].push({ ...etape, image: sansImage ? null : await capturer(page, etape) });
            } catch (erreur) {
                await page.screenshot({ path: rate }).catch(() => {});
                throw new Error(`${ou} : ${erreur.message.split('\n')[0]}\n  page : ${page.url()}\n  capture : ${rate}`);
            }
        }
    }
    await contexte.close();

    return jouees;
}

async function ecrirePdf(navigateur, tuto, jouees) {
    const page = await navigateur.newPage();
    await page.setContent(pageDuTuto(tuto, jouees.etapes, jouees.details), { waitUntil: 'load' });
    await page.pdf({ path: join(SORTIE, tuto.cle + '.pdf'), format: 'A4', printBackground: true, margin: { top: '0', right: '0', bottom: '0', left: '0' } });
    await page.close();
}

// --- Lecture des parcours ----------------------------------------------------

const fichiers = readdirSync(join(ICI, 'parcours')).filter((f) => f.endsWith('.mjs')).sort();
const tutos = [];
for (const fichier of fichiers) {
    const tuto = (await import(pathToFileURL(join(ICI, 'parcours', fichier)).href)).default;
    if (tuto.cle + '.mjs' !== fichier) throw new Error(`${fichier} : la clé « ${tuto.cle} » doit être le nom du fichier.`);
    if (!FAMILLES[tuto.famille]) throw new Error(`${fichier} : famille « ${tuto.famille} » inconnue (${Object.keys(FAMILLES).join(', ')}).`);
    tutos.push(tuto);
}
tutos.sort((a, b) => Object.keys(FAMILLES).indexOf(a.famille) - Object.keys(FAMILLES).indexOf(b.famille) || (a.ordre ?? 50) - (b.ordre ?? 50) || a.titre.localeCompare(b.titre));

const demandes = process.argv.slice(2);
const inconnues = demandes.filter((cle) => !tutos.some((t) => t.cle === cle));
if (inconnues.length) throw new Error(`Tuto inconnu : ${inconnues.join(', ')}`);

mkdirSync(SORTIE, { recursive: true });
// En français jusque dans les champs du navigateur (dates, « Choisir un fichier »).
const navigateur = await chromium.launch({ args: ['--lang=fr-FR'] });
const rates = [];
for (const tuto of tutos.filter((t) => !demandes.length || demandes.includes(t.cle))) {
    try {
        const jouees = await jouer(navigateur, tuto);
        await ecrirePdf(navigateur, tuto, jouees);
        const poids = Math.round(readFileSync(join(SORTIE, tuto.cle + '.pdf')).length / 1024);
        console.log(`✓ ${tuto.cle}.pdf (${jouees.etapes.length} étapes, ${jouees.details.length} petits plus, ${poids} ko)`);
    } catch (erreur) {
        rates.push(tuto.cle);
        console.error(`✗ ${erreur.message}`);
    }
}
await navigateur.close();

// Le catalogue ne liste que les tutos dont le PDF existe : le site ne propose jamais un fichier absent.
const catalogue = tutos
    .filter((t) => readdirSync(SORTIE).includes(t.cle + '.pdf'))
    // droits : qui voit ce tuto sur le site (permissions, ou 'chef' ; vide = tout PG). Voir App\Domaines\Aide\Tutos.
    .map(({ cle, titre, resume, famille, droits }) => ({ cle, titre, resume, famille, droits: droits ?? [] }));
writeFileSync(join(SORTIE, 'catalogue.json'), JSON.stringify(catalogue, null, 4) + '\n');
console.log(`${catalogue.length} tutos au catalogue.`);

if (rates.length) {
    console.error(`Ratés : ${rates.join(', ')}`);
    process.exit(1);
}
