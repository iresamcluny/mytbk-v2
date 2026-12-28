/**
 * Contrôle du mode hors ligne de la caisse, dans un vrai navigateur : on coupe
 * le réseau, on buque, on le rétablit, et la vente doit être sur le serveur.
 * La CI le lance après les débordements (.github/workflows/tests.yml).
 *
 * Le lancer chez soi (site démarré avec de fausses données) :
 *   php artisan migrate:fresh --seed && php artisan serve --port=8000
 *   node tests/navigateur/hors-ligne.mjs
 */
import { execFileSync } from 'node:child_process';
import { chromium } from 'playwright';

const SITE = process.env.SITE ?? 'http://127.0.0.1:8000';

function verifier(condition, message) {
    if (!condition) throw new Error(`Échec : ${message}`);
    console.log(`ok  ${message}`);
}

/** Exécute du PHP dans le site (pour préparer un PC de caisse et lire le résultat). */
const php = (code) => execFileSync('php', ['artisan', 'tinker', '--execute', code], { encoding: 'utf8' }).trim();

const navigateur = await chromium.launch();
const erreurs = [];

async function ouvrir() {
    const contexte = await navigateur.newContext({ viewport: { width: 1280, height: 800 } });
    const page = await contexte.newPage();
    page.on('pageerror', (e) => erreurs.push(e.message));
    return page;
}

/** La copie des comptes que la caisse a gardée sur l'appareil (attend qu'elle arrive). */
async function laCopie(page) {
    for (let essais = 0; essais < 80; essais++) {
        const copie = await page.evaluate(
            () =>
                new Promise((ok) => {
                    const demande = indexedDB.open('mytbk-caisse');
                    demande.onsuccess = () => {
                        const db = demande.result;
                        if (!db.objectStoreNames.contains('copies')) return ok(null);
                        const lecture = db.transaction('copies').objectStore('copies').getAll();
                        lecture.onsuccess = () => ok(lecture.result[0] ?? null);
                    };
                    demande.onerror = () => ok(null);
                }),
        );
        if (copie) return copie;
        await page.waitForTimeout(250);
    }
    throw new Error('Échec : la caisse n’a pas gardé de copie des comptes.');
}

/** Un client de la copie qu'on peut servir largement. */
async function unClient(page) {
    return (await laCopie(page)).comptes.find((c) => c.r === null && c.a && c.s >= 2000 && c.q !== '');
}

async function choisirHorsLigne(page, client) {
    await page.fill('[data-test=recherche-locale]', client.q);
    await page.locator('[data-test=resultat-local]').filter({ hasText: client.n }).first().click();
}

const enAttente = (page) => page.locator('[data-test=vente-en-attente]').count();
const buquagesDe = (id) => Number(php(`echo App\\Domaines\\Argent\\Mouvement::de(App\\Domaines\\Argent\\Entite::Asso)->where('pg_id', ${id})->where('type', 'conso')->count();`));
const attendreLEnvoi = (page) => page.waitForFunction(() => document.querySelectorAll('[data-test=vente-en-attente]').length === 0, null, { timeout: 30000 });

// --- 1. Mode service : coupure franche ----------------------------------------
{
    const page = await ouvrir();
    await page.goto(`${SITE}/login`);
    await page.fill('input[name=email]', 'zident.bb@example.test');
    await page.fill('input[name=password]', 'password');
    await Promise.all([page.waitForURL((u) => !String(u).includes('/login')), page.click('button[type=submit]')]);
    await page.goto(`${SITE}/accueil`, { waitUntil: 'networkidle' });
    for (let essais = 0; essais < 30 && !page.url().endsWith('/accueil'); essais++) {
        const bouton = page.locator('[data-test=accepter-charte], [data-test=jai-lu]').first();
        if (await bouton.isVisible()) await bouton.click({ timeout: 5000 }).catch(() => {});
        await page.waitForTimeout(500);
    }
    const role = await page.locator('input[name=membre_role_id]').first().getAttribute('value');
    const jeton = decodeURIComponent((await page.context().cookies()).find((c) => c.name === 'XSRF-TOKEN').value);
    await page.request.post(`${SITE}/mode/service`, { headers: { 'X-XSRF-TOKEN': jeton }, form: { membre_role_id: role } });

    await page.goto(`${SITE}/service/caisse`, { waitUntil: 'networkidle' });
    const client = await unClient(page);

    // Un prix change pendant qu'un panier est ouvert : le panier reste, au nouveau prix, et la caisse prévient.
    {
        const caisse = () => window.Alpine.$data(document.querySelector('[data-test=ecran-caisse]'));
        await page.locator('[data-test=tuile]:visible').first().click();
        const { id, total } = await page.evaluate(`(${caisse})().panier[0].id`).then(async (id) => ({ id, total: await page.evaluate(`(${caisse})().total`) }));
        php(`App\\Domaines\\Caisse\\Produit::whereKey(${id})->increment('prix_centimes', 10);`);
        await page.fill('[data-test=recherche-client]', client.q);
        await page.locator(`[data-test=resultats-client] [wire\\:key="resultat-${client.i}"]`).click();
        await page.locator('[data-test=client-choisi]').waitFor();
        await page.locator('[data-test=carte-changee]:visible').first().waitFor();
        verifier((await page.evaluate(`(${caisse})().total`)) === total + 10, 'un prix change pendant le service : le panier reste, au nouveau prix');
        php(`App\\Domaines\\Caisse\\Produit::whereKey(${id})->decrement('prix_centimes', 10);`);

        // Au clavier, le curseur est dans le filtre des consos : Échap vide le panier, Ctrl+Z le rétablit.
        await page.locator('[data-test=filtre-consos]').focus();
        await page.keyboard.press('Escape');
        verifier((await page.evaluate(`(${caisse})().panier.length`)) === 0, 'Échap vide le panier');
        await page.keyboard.press('Control+z');
        verifier((await page.evaluate(`(${caisse})().panier.length`)) === 1, 'Ctrl+Z rétablit le panier, même depuis le filtre des consos');

        // Le serveur répond par une erreur : la caisse le dit, ne reste pas figée, et le nouvel essai buque une seule fois.
        const debut = buquagesDe(client.i);
        // (Seulement la demande de buquage : l'estimation du panier part aussi toute seule.)
        let enPanne = true;
        await page.route(/livewire.*\/update/, (route) => {
            if (!enPanne || !route.request().postData()?.includes('"buquer"')) return route.continue();
            enPanne = false;
            return route.fulfill({ status: 500, body: 'Erreur' });
        });
        await page.click('[data-test=bouton-buquer]');
        await page.getByText('Le serveur a répondu par une erreur').waitFor();
        verifier(buquagesDe(client.i) === debut, 'erreur du serveur : rien n’est buqué');
        await page.click('[data-test=bouton-buquer]');
        await page.waitForFunction(`(${caisse})().panier.length === 0`);
        verifier(buquagesDe(client.i) === debut + 1, 'après l’erreur, « Buquer » marche encore et buque une seule fois');
        await page.reload({ waitUntil: 'networkidle' });
    }
    const avant = buquagesDe(client.i);

    await page.context().setOffline(true);
    await page.locator('[data-test=bandeau-hors-ligne]').waitFor();
    verifier(true, 'réseau coupé : le bandeau « Hors ligne » s’affiche');

    await choisirHorsLigne(page, client);
    await page.locator('[data-test=tuile]:visible').first().click();
    await page.click('[data-test=bouton-buquer]');
    await page.locator('[data-test=note-hors-ligne]').filter({ hasText: 'Gardé hors ligne' }).waitFor();
    verifier((await enAttente(page)) === 1, 'la vente est gardée sur l’appareil');

    // Le plafond (10 € par défaut) arrête la suite.
    await choisirHorsLigne(page, client);
    for (let i = 0; i < 12; i++) await page.locator('[data-test=tuile]:visible').first().click();
    await page.click('[data-test=bouton-buquer]');
    await page.locator('[data-test=note-hors-ligne]').filter({ hasText: 'Plafond' }).waitFor();
    verifier((await enAttente(page)) === 1, 'au-delà du plafond, rien n’est gardé');

    await page.context().setOffline(false);
    await attendreLEnvoi(page);
    verifier(buquagesDe(client.i) === avant + 1, 'réseau revenu : la vente est sur le serveur, une seule fois');

    // Si le réseau recoupe aussitôt, la copie doit déjà compter la vente envoyée.
    const soldeDuServeur = Number(php(`echo app(App\\Domaines\\Argent\\Journal::class)->solde(App\\Domaines\\Argent\\Entite::Asso, ${client.i});`));
    let copie;
    for (let essais = 0; essais < 20 && copie !== soldeDuServeur; essais++) {
        copie = (await laCopie(page)).comptes.find((c) => c.i === client.i).s;
        await page.waitForTimeout(250);
    }
    verifier(copie === soldeDuServeur, 'après l’envoi, la copie des comptes a le nouveau solde');
    await page.context().close();
}

// --- 2. PC de caisse : la demande part, la réponse ne vient pas ---------------
{
    const code = php(
        "$c = App\\Domaines\\Caisse\\Caisse::first(); echo app(App\\Domaines\\Caisse\\EnrolementCaisse::class)->genererCode(App\\Domaines\\Annuaire\\Pg::where('email', 'admin@example.test')->first(), $c);",
    );
    const pin = php("echo app(App\\Domaines\\Caisse\\PinServeur::class)->generer(App\\Domaines\\Annuaire\\Pg::where('email', 'zident.bb@example.test')->first());");

    const page = await ouvrir();
    await page.goto(`${SITE}/caisse/enregistrer`, { waitUntil: 'networkidle' });
    await page.locator('input').first().fill(code);
    await page.keyboard.press('Enter');
    await page.waitForURL(`${SITE}/caisse`);
    const client = await unClient(page);
    const avant = buquagesDe(client.i);

    await page.fill('[data-test=recherche-client]', client.q);
    // Par son numéro : deux faux PG peuvent porter la même buque.
    await page.locator(`[data-test=resultats-client] [wire\\:key="resultat-${client.i}"]`).click();
    await page.locator('[data-test=client-choisi]').waitFor();
    await page.locator('[data-test=tuile]:visible').first().click();
    await page.waitForTimeout(1500);

    // Le réseau lâche au dernier chiffre du PIN, sans que le navigateur le sache.
    await page.click('[data-test=bouton-buquer]');
    for (const chiffre of pin.slice(0, -1)) await page.keyboard.press(chiffre);
    await page.route('**/*', (route) => route.abort('internetdisconnected'));
    await page.keyboard.press(pin.slice(-1));
    await page.locator('[data-test=note-hors-ligne]').filter({ hasText: 'Gardé hors ligne' }).waitFor({ timeout: 20000 });
    verifier((await enAttente(page)) === 1, 'sans réponse du serveur, le PC de caisse garde la vente');

    await page.unroute('**/*');
    await attendreLEnvoi(page);
    verifier(buquagesDe(client.i) === avant + 1, 'le PC de caisse l’envoie au retour, une seule fois');
    await page.context().close();
}

await navigateur.close();
verifier(erreurs.length === 0, `aucune erreur JavaScript ${erreurs.join(' | ')}`);
