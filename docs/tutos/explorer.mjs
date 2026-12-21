// Usage : node explorer.mjs <email> <role|-> <telephone|pc> <chemin> [js à évaluer dans la page]
// Affiche les data-test visibles + le résultat du JS, et écrit une capture (variable VUE, par défaut /tmp/tuto-vue.png ; ENTIER=1 = toute la page)
import { chromium } from 'playwright';
const [email, role, ecran, chemin, js] = process.argv.slice(2);
const SITE = process.env.SITE ?? 'http://127.0.0.1:8000';
const b = await chromium.launch();
const c = await b.newContext(ecran === 'pc' ? { viewport: { width: 1180, height: 740 } } : { viewport: { width: 390, height: 760 }, isMobile: true, hasTouch: true });
const p = await c.newPage();
await p.goto(SITE + '/login');
await p.fill('input[type=email]', email);
await p.fill('input[type=password]', 'password');
await p.click('button[type=submit]');
await p.waitForLoadState('networkidle');
if (p.url().includes('/charte/accepter')) { await p.click('[data-test=accepter-charte]'); await p.waitForLoadState('networkidle'); await p.waitForTimeout(500); }
for (let i = 0; i < 5 && p.url().includes('/annonces/a-lire'); i++) { await p.locator('[data-test=jai-lu]').first().click(); await p.waitForLoadState('networkidle'); await p.waitForTimeout(400); }
if (role && role !== '-') {
    await p.goto(SITE + '/accueil');
    await p.evaluate((nom) => [...document.querySelectorAll('form')].filter((f) => f.querySelector('input[name=membre_role_id]')).find((f) => f.textContent.trim().toLowerCase().startsWith(nom.toLowerCase()))?.submit(), role);
    await p.waitForLoadState('networkidle');
}
await p.goto(SITE + chemin);
await p.waitForLoadState('networkidle');
await p.waitForTimeout(400);
if (js) console.log('JS →', JSON.stringify(await p.evaluate(js), null, 1));
console.log('URL', p.url());
console.log('data-test visibles :', await p.evaluate(() => [...new Set([...document.querySelectorAll('[data-test]')].filter((e) => e.offsetParent !== null).map((e) => e.dataset.test))].join(' ')));
await p.screenshot({ path: process.env.VUE ?? '/tmp/tuto-vue.png', fullPage: process.env.ENTIER === '1' });
await b.close();
