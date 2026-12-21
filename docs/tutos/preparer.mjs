/**
 * Aides de préparation pour les parcours des tutos (ce n'est pas un parcours).
 *
 * Certains tutos ont besoin qu'une AUTRE personne ait agi avant (un PG a
 * contesté, un bar a envoyé une liste, l'admin a donné un droit). Ces aides
 * ouvrent une deuxième fenêtre de navigateur, y connectent un autre compte de
 * démo et font le geste par l'interface du site, comme le ferait la personne.
 */
const MOT_DE_PASSE = 'password';

/** Attend que la page ait fini de bouger. */
export async function repos(page, pause = 350) {
    await page.waitForLoadState('networkidle').catch(() => {});
    await page.waitForTimeout(pause);
}

/**
 * Joue `action(autrePage)` connecté avec un autre compte de démo, dans une
 * fenêtre à part (le compte du tuto reste connecté dans la sienne).
 * `role` = début du nom du rôle pour passer en mode service (facultatif).
 */
export async function enTantQue(page, site, email, role, action) {
    const contexte = await page.context().browser().newContext({ viewport: { width: 1180, height: 900 }, baseURL: site, locale: 'fr-FR', timezoneId: 'Europe/Paris' });
    const autre = await contexte.newPage();
    autre.setDefaultTimeout(15000);
    try {
        await autre.goto(site + '/login');
        await autre.fill('input[name=email], input[type=email]', email);
        await autre.fill('input[type=password]', MOT_DE_PASSE);
        await Promise.all([autre.waitForNavigation(), autre.click('button[type=submit]')]);
        await repos(autre);
        if (autre.url().includes('/charte/accepter')) {
            await autre.locator('[data-test=accepter-charte]').click();
            await autre.waitForURL((adresse) => !adresse.pathname.includes('/charte/'));
            await repos(autre);
        }
        for (let i = 0; i < 5 && autre.url().includes('/annonces/a-lire'); i++) {
            await autre.locator('[data-test=jai-lu]').first().click();
            await repos(autre);
        }
        if (role) {
            await autre.goto(site + '/accueil');
            const trouve = await autre.evaluate((nom) => {
                const formulaires = [...document.querySelectorAll('form')].filter((f) => f.querySelector('input[name=membre_role_id]'));
                const leBon = formulaires.find((f) => f.textContent.trim().toLowerCase().startsWith(nom.toLowerCase()));
                leBon?.submit();
                return Boolean(leBon);
            }, role);
            if (!trouve) throw new Error(`Préparation : rôle « ${role} » introuvable pour ${email}.`);
            await autre.waitForLoadState('load');
            await repos(autre);
        }
        return await action(autre);
    } finally {
        await contexte.close();
    }
}

/**
 * L'admin de démo autorise une permission pour un rôle et la donne à son
 * niveau chef² (page du rôle, mêmes contrôles que les cases à cocher).
 * `code` = le code de la permission (ex. « recharger_a_l_ancienne »).
 */
export async function donnerLaPermission(page, site, nomDuRole, code) {
    await enTantQue(page, site, 'admin@example.test', null, async (admin) => {
        await admin.goto(site + '/admin/roles');
        await repos(admin);
        const adresse = await admin.evaluate((nom) => [...document.querySelectorAll('a[href*="/roles/"]')].find((a) => a.textContent.trim() === nom)?.href, nomDuRole);
        if (!adresse) throw new Error(`Préparation : rôle « ${nomDuRole} » introuvable dans la liste des rôles.`);
        await admin.goto(adresse);
        await repos(admin);
        const composant = () => window.Livewire.all().find((c) => Array.isArray(c.$wire.permissionsAutorisees)).$wire;
        // 1. La permission est autorisée pour le rôle.
        await admin.evaluate(async ([fabrique, leCode]) => {
            const wire = new Function('return (' + fabrique + ')()')();
            if (!wire.permissionsAutorisees.includes(leCode)) {
                await wire.set('permissionsAutorisees', [...wire.permissionsAutorisees, leCode], false);
                await wire.enregistrerPermissionsAutorisees();
            }
        }, [composant.toString(), code]);
        await repos(admin);
        // 2. Le niveau chef² (le premier de la liste) la reçoit.
        await admin.evaluate(async ([fabrique, leCode]) => {
            const wire = new Function('return (' + fabrique + ')()')();
            const bouton = document.querySelector('[wire\\:click^="editerNiveau("]:not([wire\\:click="editerNiveau"])');
            const id = parseInt(bouton.getAttribute('wire:click').match(/\d+/)[0], 10);
            await wire.editerNiveau(id);
            if (!wire.permissionsNiveau.includes(leCode)) {
                await wire.set('permissionsNiveau', [...wire.permissionsNiveau, leCode], false);
            }
            await wire.enregistrerNiveau();
        }, [composant.toString(), code]);
        await repos(admin);
    });
}

/** Un harpag's de démo buque un PG au nom du premier service proposé (écran « Buquer pour un service »). */
export async function buquerPourUnService(harpags, site, recherche, montant, description) {
    await harpags.goto(site + '/service/harpags/buquer');
    await repos(harpags);
    await harpags.locator('[data-test=un-buquage] input[placeholder^=Buque]').pressSequentially(recherche, { delay: 40 });
    await harpags.locator('[data-test=un-buquage] button[wire\\:key^=cible-]').first().click();
    await repos(harpags);
    await harpags.locator('[data-test=un-buquage] input[wire\\:model=montant]').fill(montant);
    await harpags.locator('[data-test=un-buquage] input[wire\\:model=description]').fill(description);
    await harpags.locator('[data-test=buquer]').click();
    await harpags.locator('[data-test=message]').waitFor();
    await repos(harpags);
}

/** Le zident d'un bar (déjà en mode service) prépare une liste de buquage de trois PG et l'envoie aux harpag's. */
export async function envoyerUneListe(zident, site, description, montant, recherche = 'bis') {
    await zident.goto(site + '/service/listes/nouvelle');
    await repos(zident);
    await zident.locator('[data-test=nouvelle-liste] input[placeholder="Cotisation gala"]').fill(description);
    await zident.locator('[data-test=nouvelle-liste] input[placeholder="15,00"]').fill(montant);
    await ajouterTroisPg(zident, recherche);
    await zident.locator('[data-test=soumettre]').click();
    await zident.locator('[data-test=message]').waitFor();
    await repos(zident);
}

/** Sur l'écran « Liste de buquage », ajoute un par un les trois premiers PG trouvés. */
export async function ajouterTroisPg(zident, recherche = 'bis') {
    const champ = zident.locator('[data-test=nouvelle-liste] input[placeholder^=Buque]');
    for (let i = 0; i < 3; i++) {
        await champ.fill('');
        await champ.pressSequentially(recherche, { delay: 40 });
        await zident.locator('[data-test=nouvelle-liste] button[wire\\:key^=res-]').nth(i).waitFor();
        await zident.locator('[data-test=nouvelle-liste] button[wire\\:key^=res-]').nth(i).click();
        await repos(zident);
    }
}

/** La date d'il y a `jours` jours, comme l'attend un champ de date (AAAA-MM-JJ), à l'heure du navigateur. */
export async function ilYA(page, jours) {
    return page.evaluate((n) => {
        const j = new Date(Date.now() - n * 86400000);
        return `${j.getFullYear()}-${String(j.getMonth() + 1).padStart(2, '0')}-${String(j.getDate()).padStart(2, '0')}`;
    }, jours);
}

/** Le chemin du faux ticket de caisse (54,20 €) joint aux dépenses et aux réceptions des tutos. */
export const TICKET = new URL('./fichiers/ticket-de-courses.png', import.meta.url).pathname;

/** Sur la page « Carte bleue de l'asso », déclare une dépense d'hier avec le faux ticket. */
export async function declarerUneDepense(page, site, montant, commercant, motif) {
    await page.goto(site + '/service/carte-bleue');
    await repos(page);
    await page.locator('[data-test=montant]').fill(montant);
    await page.locator('[data-test=date]').fill(await ilYA(page, 1));
    await page.locator('[data-test=commercant]').fill(commercant);
    await page.locator('[data-test=motif]').fill(motif);
    await page.locator('input[type=file][wire\\:model=fichier]').setInputFiles(TICKET);
    await repos(page, 1200);
    await page.locator('[data-test=declarer]').click();
    await page.locator('[data-test=message]').waitFor();
    await repos(page);
}

/**
 * Le zident d'un bar (déjà en mode service) enregistre une réception de stock
 * avec sa pièce : deux fois le premier article de la liste, payé `paye`, pour
 * une pièce de `ttc`.
 */
export async function recevoirDuStock(zident, site, fournisseur, paye, ttc) {
    await zident.goto(site + '/service/stock/reception');
    await repos(zident);
    await zident.locator('select[wire\\:model=conditionnementManuel]').evaluate((liste) => {
        liste.value = [...liste.options].find((o) => o.value !== '').value;
        liste.dispatchEvent(new Event('change', { bubbles: true }));
    });
    await zident.locator('input[wire\\:model=nombreManuel]').fill('2');
    await zident.locator('form[wire\\:submit=ajouterALaMain] button[type=submit]').click();
    await zident.locator('[data-test=ligne-reception]').first().waitFor();
    await repos(zident);
    await zident.locator('[data-test=ligne-reception] input[placeholder^="Prix payé"]').first().fill(paye);
    await zident.locator('input[wire\\:model=fournisseur]').fill(fournisseur);
    // Reçu hier : une livraison se saisit souvent le lendemain.
    await zident.locator('input[wire\\:model=recuLe]').fill(await ilYA(zident, 1));
    await zident.locator('[data-test=bloc-justificatif] input[type=file]').first().setInputFiles(TICKET);
    await repos(zident, 1200);
    await zident.locator('input[wire\\:model=ttc]').fill(ttc);
    await zident.locator('[data-test=enregistrer-reception]').click();
    await zident.locator('[data-test=message]').waitFor();
    await repos(zident);
}
