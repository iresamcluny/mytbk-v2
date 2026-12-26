/**
 * Contrôle « rien ne dépasse de l'écran ».
 *
 * Ouvre TOUTES les pages du site dans un vrai navigateur, sur un petit
 * téléphone, dans les trois tailles de texte (réglage Apparence), avec chaque
 * compte de démo (mode PG, puis chacun de ses rôles en mode service).
 * Échoue si une page peut se faire défiler de côté ou si un élément sort de
 * l'écran. La CI le lance à chaque pull request (.github/workflows/tests.yml).
 *
 * Le lancer chez soi (site démarré avec de fausses données) :
 *   php artisan migrate:fresh --seed && php artisan serve --port=8000
 *   node tests/navigateur/debordements.mjs
 *
 * Une page qui échoue : lire docs/guides/ui-et-accessibilite.md, « Rien ne
 * dépasse de l'écran ». On corrige la page, on n'ajoute pas d'exception ici.
 */
import { execFileSync } from 'node:child_process';
import { chromium } from 'playwright';

const SITE = process.env.SITE ?? 'http://127.0.0.1:8000';

/** Largeurs de téléphone testées : 360 px (Android courant) et 320 px (le plus étroit). */
const LARGEURS = [360, 320];

/** Les trois tailles du réglage Apparence (attribut data-taille de <html>). */
const TAILLES = ['normal', 'grand', 'tres-grand'];

/** Comptes de démo des seeders (mot de passe « password »). */
const COMPTES = [
    'admin@example.test',
    'zident.bb@example.test',
    'foys@example.test',
    'harpags.ha@example.test',
    'tresorier.asso@example.test',
    'tresorier.mp@example.test',
    'mp@example.test',
    'micromarche@example.test',
    'burgers@example.test',
    'amphis@example.test',
    'annonces@example.test',
    'bureau@example.test',
];

/** Pages dont l'adresse contient un numéro : exemples pris dans les fausses données. */
const PAGES_AVEC_NUMERO = [
    'admin/pg/2',
    'roles/1',
    'roles/2',
    'sondages/1',
    'sondages/1/gerer',
    'sondages/2',
    'service/amphis/plages/1',
];

/** Pages publiques, testées sans connexion. */
const PAGES_PUBLIQUES = ['login', 'forgot-password', 'charte', 'confidentialite', 'mentions-legales'];

/** Adresses qui ne sont pas des pages à lire sur téléphone (fichiers, écran de projection, kiosque du PC du bar). */
const HORS_SUJET = /\.(csv|zip)$|^(up|caisse|caisse\/enregistrer|caisse\/hors-ligne\/donnees|settings|settings\/donnees\/export|confirm-password)$|^(_|livewire|flux|storage)/;

/** Toutes les pages sans paramètre, lues dans les routes de Laravel : une nouvelle page est testée d'office. */
function pagesDuSite() {
    const routes = JSON.parse(execFileSync('php', ['artisan', 'route:list', '--json', '--method=GET'], { encoding: 'utf8' }));

    return routes
        .map((r) => r.uri)
        .filter((uri) => !uri.includes('{') && uri !== '/' && !HORS_SUJET.test(uri) && !PAGES_PUBLIQUES.includes(uri));
}

/**
 * Dans la page : ce qui dépasse. Une rangée qui défile exprès de côté
 * (overflow-x: auto, comme les onglets de la caisse ou un grand tableau) ne
 * compte pas ; le menu replié hors de l'écran non plus.
 */
function mesurer() {
    const largeur = document.documentElement.clientWidth;
    const depassement = document.documentElement.scrollWidth - largeur;

    const cache = (e) => {
        for (let p = e; p; p = p.parentElement) {
            const s = getComputedStyle(p);
            if (s.display === 'none' || s.visibility === 'hidden' || s.opacity === '0' || p.classList.contains('sr-only')) return true;
        }
        return false;
    };
    const dansUneZoneQuiDefile = (e) => {
        for (let p = e.parentElement; p; p = p.parentElement) {
            if (/(auto|scroll)/.test(getComputedStyle(p).overflowX) && p.scrollWidth > p.clientWidth + 1) return true;
        }
        return false;
    };
    const decrire = (e) => {
        const r = e.getBoundingClientRect();
        const classes = String(e.className?.baseVal ?? e.className).split(/\s+/).filter(Boolean).slice(0, 4).join('.');
        const test = e.dataset.test ? `[data-test=${e.dataset.test}]` : '';
        const texte = (e.textContent ?? '').trim().replace(/\s+/g, ' ').slice(0, 30);
        return `<${e.tagName.toLowerCase()}${test}${classes ? '.' + classes : ''}> « ${texte} » va jusqu'à ${Math.round(r.right)} px`;
    };

    const dehors = [];
    for (const e of document.body.querySelectorAll('*')) {
        const r = e.getBoundingClientRect();
        if (!r.width || !r.height || r.right <= largeur + 1 || r.left >= largeur) continue;
        if (e.closest('[data-flux-sidebar]') || (getComputedStyle(e).position === 'fixed' && r.left <= 0)) continue;
        if (cache(e) || dansUneZoneQuiDefile(e)) continue;
        dehors.push(e);
    }
    const lesPlusPrecis = dehors.filter((e) => !dehors.some((autre) => autre !== e && e.contains(autre)));

    return { depassement, elements: lesPlusPrecis.slice(0, 4).map(decrire) };
}

const navigateur = await chromium.launch();
const fautes = [];
const vues = new Set();
let mesures = 0;

/** Mesure la page ouverte dans chaque largeur et chaque taille de texte, sans la recharger. */
async function controler(page, qui, adresse) {
    for (const largeur of LARGEURS) {
        await page.setViewportSize({ width: largeur, height: 780 });
        for (const taille of TAILLES) {
            await page.evaluate((t) => {
                t === 'normal' ? delete document.documentElement.dataset.taille : (document.documentElement.dataset.taille = t);
            }, taille);
            await page.waitForTimeout(60);
            const m = await page.evaluate(mesurer);
            mesures++;
            if (m.depassement > 0 || m.elements.length) {
                fautes.push(`/${adresse} (${qui}, ${largeur} px, texte ${taille}) : la page dépasse de ${m.depassement} px\n${m.elements.map((e) => '      ' + e).join('\n')}`);
            }
        }
    }
}

async function visiter(page, qui, adresses) {
    for (const adresse of adresses) {
        const reponse = await page.request.get(`${SITE}/${adresse}`, { maxRedirects: 0 }).catch(() => null);
        if (!reponse || reponse.status() !== 200) continue; // pas le droit, module éteint, redirection : un autre compte la verra

        await page.setViewportSize({ width: LARGEURS[0], height: 780 });
        await page.goto(`${SITE}/${adresse}`, { waitUntil: 'networkidle' });
        vues.add(adresse);
        await controler(page, qui, adresse);
    }
}

async function nouvellePage() {
    const contexte = await navigateur.newContext({ viewport: { width: LARGEURS[0], height: 780 }, isMobile: true, hasTouch: true });

    return contexte.newPage();
}

// 1. Pages publiques.
{
    const page = await nouvellePage();
    await visiter(page, 'sans connexion', PAGES_PUBLIQUES);
    await page.context().close();
}

// 2. Chaque compte de démo : mode PG, puis chacun de ses rôles en mode service.
const pages = [...pagesDuSite(), ...PAGES_AVEC_NUMERO];

for (const mail of COMPTES) {
    const page = await nouvellePage();
    await page.goto(`${SITE}/login`);
    await page.fill('input[name=email]', mail);
    await page.fill('input[name=password]', 'password');
    await Promise.all([page.waitForURL((u) => !String(u).includes('/login')), page.click('button[type=submit]')]);

    // Première connexion : accepter la charte, puis lire les annonces importantes.
    await page.goto(`${SITE}/accueil`, { waitUntil: 'networkidle' });
    // Après un clic, la page suivante peut mettre un instant à arriver : on n'attend
    // le bouton que brièvement, puis on regarde de nouveau où l'on est.
    for (let essais = 0; essais < 30 && !page.url().endsWith('/accueil'); essais++) {
        const bouton = page.locator('[data-test=accepter-charte], [data-test=jai-lu]').first();
        if (await bouton.isVisible()) {
            const ici = new URL(page.url()).pathname.slice(1);
            vues.add(ici);
            await controler(page, mail, ici);
            await page.setViewportSize({ width: LARGEURS[0], height: 780 });
            await bouton.click({ timeout: 5000 }).catch(() => {});
        }
        await page.waitForTimeout(500);
        await page.waitForLoadState('networkidle');
    }
    if (!page.url().endsWith('/accueil')) throw new Error(`${mail} n'arrive pas à l'accueil (${page.url()})`);

    const roles = await page.locator('input[name=membre_role_id]').evaluateAll((champs) => [...new Set(champs.map((c) => c.value))]);

    await visiter(page, `${mail}, mode PG`, pages.filter((a) => !a.startsWith('service')));

    for (const role of roles) {
        const jeton = decodeURIComponent((await page.context().cookies()).find((c) => c.name === 'XSRF-TOKEN').value);
        await page.request.post(`${SITE}/mode/service`, { headers: { 'X-XSRF-TOKEN': jeton }, form: { membre_role_id: role } });
        await visiter(page, `${mail}, mode service`, pages.filter((a) => a.startsWith('service')));
    }

    await page.context().close();
}

await navigateur.close();

// Une page que personne n'a pu ouvrir n'est pas contrôlée : il lui faut un compte de démo.
const jamaisVues = pages.filter((a) => !vues.has(a));

console.log(`${vues.size} pages ouvertes, ${mesures} mesures (${LARGEURS.join(' et ')} px, ${TAILLES.length} tailles de texte).`);
if (jamaisVues.length) {
    console.log(`\nPages qu'aucun compte de démo n'a pu ouvrir (non contrôlées) :\n${jamaisVues.map((a) => '  /' + a).join('\n')}`);
}
if (fautes.length) {
    console.log(`\n${fautes.length} débordement(s) :\n\n${fautes.map((f) => '  ' + f).join('\n\n')}`);
    console.log('\nComment corriger : docs/guides/ui-et-accessibilite.md, « Rien ne dépasse de l’écran ».');
    process.exit(1);
}
console.log('Rien ne dépasse.');
