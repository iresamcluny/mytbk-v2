/** Servir sur le PC du bar : la caisse plein écran, au clavier ou à la souris, PIN à chaque buquage. */

/**
 * Préparation : ce navigateur devient la caisse du bar. Un admin (dans une autre fenêtre) génère le code, on le tape
 * dans « caisse/enregistrer ».
 */
async function enregistrerLePc(page, site, bar) {
    const contexte = await page.context().browser().newContext({ viewport: { width: 1180, height: 900 }, locale: 'fr-FR' });
    const admin = await contexte.newPage();
    await admin.goto(site + '/login');
    await admin.fill('input[type=email]', 'admin@example.test');
    await admin.fill('input[type=password]', 'password');
    await Promise.all([admin.waitForNavigation(), admin.click('button[type=submit]')]);
    await admin.waitForLoadState('networkidle');
    if (admin.url().includes('/charte/accepter')) {
        await admin.locator('[data-test=accepter-charte]').click();
        await admin.waitForURL((adresse) => !adresse.pathname.includes('/charte/'));
    }
    await admin.goto(site + '/admin/pians');
    const carte = admin.locator('[data-flux-card]').filter({ has: admin.getByText(bar, { exact: true }) }).first();
    await carte.getByRole('button', { name: /Enregistrer un PC|Changer de PC/ }).first().click();
    const code = (await carte.locator('span.font-mono').first().textContent()).trim();
    await contexte.close();

    await page.goto(site + '/caisse/enregistrer');
    await page.locator('input').first().fill(code);
    await Promise.all([page.waitForURL((adresse) => adresse.pathname === '/caisse'), page.locator('button[type=submit]').click()]);
}


/** Préparation : le serveur a déjà son PIN (tuto « Créer mon PIN serveur »). On le garde pour le taper plus loin. */
async function genererLePin(page, site) {
    await page.goto(site + '/mon-pin');
    page.once('dialog', (fenetre) => fenetre.accept());
    await page.locator('button[wire\\:click=generer]').click();
    await page.locator('[data-test=pin]').waitFor();
    return (await page.locator('[data-test=pin]').textContent()).trim();
}

/**
 * Pose un cadre invisible sur une zone de l'écran, pour ne garder qu'elle dans la
 * capture (« cadrer » ne sait prendre qu'un élément entier). Il couvre la page :
 * pas de « montrer » en même temps (voir « entourer »), et on le retire avant le geste suivant.
 */
async function poserUnCadre(page, x, y, largeur, hauteur) {
    await page.evaluate(([gauche, haut, l, h]) => {
        document.getElementById('tuto-cadre')?.remove();
        const cadre = document.createElement('div');
        cadre.id = 'tuto-cadre';
        Object.assign(cadre.style, { position: 'fixed', zIndex: 2147482000, left: gauche + 'px', top: haut + 'px', width: l + 'px', height: h + 'px' });
        document.body.append(cadre);
    }, [x, y, largeur, hauteur]);
}
/**
 * Entoure un élément comme le fait « montrer ». À utiliser pour un bouton collé en bas
 * de la caisse du PC : « montrer » fait défiler la page jusqu'à lui, or cette page ne défile pas.
 */
async function entourer(page, selecteur) {
    await page.locator(selecteur).evaluate((e) => {
        const r = e.getBoundingClientRect();
        const repere = document.createElement('div');
        repere.dataset.tutoEntoure = '';
        Object.assign(repere.style, { position: 'fixed', zIndex: 2147483000, pointerEvents: 'none', border: '3px solid #c2327f', borderRadius: '12px', boxShadow: '0 0 0 4px rgba(194, 50, 127, 0.22)',
            left: r.left - 5 + 'px', top: r.top - 5 + 'px', width: r.width + 10 + 'px', height: r.height + 10 + 'px' });
        document.body.append(repere);
    });
}
const retirerLeCadre = (page) => page.evaluate(() => document.querySelectorAll('#tuto-cadre, [data-tuto-entoure]').forEach((e) => e.remove()));

let pin = '';

export default {
    cle: 'servir-sur-le-pc-du-bar',
    titre: 'Servir sur le PC du bar',
    resume: 'Buquer une conso sur la caisse du bar, au clavier ou à la souris, avec ton PIN.',
    famille: 'bar',
    droits: ['buquer'],
    ordre: 20,
    pour: 'les serveurs d’un bar',
    chemin: 'le PC du bar, déjà ouvert sur la caisse',
    ilFaut: 'ton PIN serveur',
    compte: 'zident.bb@example.test',
    ecran: 'pc',
    etapes: [
        {
            titre: 'Cherche le client',
            texte: 'Tape directement sa buque, sa fam’s ou son nom : pas besoin de cliquer. Choisis sa ligne avec **↑ ↓** puis **Entrée**, ou clique dessus.',
            astuce: 'Les clients servis dans l’heure sont proposés en premier. Un nom en rouge = en negat’ss.',
            faire: async (page, { site, calme }) => {
                pin = await genererLePin(page, site);
                await enregistrerLePc(page, site, 'bb');
                await calme(page);
                await page.keyboard.type('mar', { delay: 80 });
                await page.locator('[data-test=resultats-client] button').first().waitFor();
                await page.evaluate(() => {
                    const solde = (ligne) => parseFloat(ligne.querySelector('[data-test=resultat-solde]').textContent.replace('−', '-').replace(',', '.').replace(/[^0-9.-]/g, ''));
                    const lignes = [...document.querySelectorAll('[data-test=resultats-client] button')];
                    lignes.sort((a, b) => solde(b) - solde(a))[0].dataset.tuto = 'client';
                });
            },
            montrer: ['[data-test=recherche-client]', '[data-tuto=client]'],
            hauteur: 305,
        },
        {
            titre: 'Ajoute les consos',
            texte: 'Clique une tuile, ou appuie sur sa touche (**F1**, **F2**… écrite dans son coin). Chaque appui en ajoute une. Le **Panier** à droite fait le total.',
            astuce: 'Plusieurs d’un coup : tape **12** puis la tuile. Une erreur : **−** ou **✕** sur la ligne du panier.',
            faire: async (page) => {
                await page.locator('[data-tuto=client]').click();
                await page.locator('[data-test=client-choisi]').waitFor();
                await page.keyboard.press('F1');
                await page.keyboard.press('F1');
                await page.locator('[data-test=tuile]').nth(7).click();
            },
            montrer: ['[data-test=tuile]', '[data-test=panier] .ligne-arrive'],
        },
        {
            titre: 'Buque',
            texte: 'Vérifie le **Total** et le **Solde après**. Clique **Buquer** ou appuie sur **Entrée**.',
            faire: async (page) => {
                await poserUnCadre(page, 590, 420, 590, 320);
                await entourer(page, '[data-test=bouton-buquer]');
            },
            cadrer: '#tuto-cadre',
            taille: 'demi',
        },
        {
            titre: 'Tape ton PIN',
            texte: 'La caisse demande ton **PIN serveur**. Tape les chiffres au clavier : pas besoin d’Entrée.',
            astuce: '**Échap** pour revenir au panier.',
            faire: async (page) => {
                await retirerLeCadre(page);
                await page.keyboard.press('Enter');
                await page.locator('[data-test=pin] .grid').waitFor();
                await page.keyboard.press(pin[0]);
                const boite = await page.locator('[data-test=pin] > div').boundingBox();
                await poserUnCadre(page, 240, boite.y - 10, 700, boite.height + 20);
            },
            cadrer: '#tuto-cadre',
            taille: 'demi',
        },
        {
            titre: 'C’est buqué',
            texte: 'Le message vert confirme, et la caisse est prête pour le client suivant. Tu t’es trompé ? **Annuler** dans les 10 secondes.',
            faire: async (page) => {
                await retirerLeCadre(page);
                await page.keyboard.type(pin.slice(1), { delay: 80 });
                await page.locator('[data-test=message]').waitFor();
            },
            montrer: '[data-test=annuler-dernier]',
            hauteur: 230,
        },
    ],
    details: [
        {
            titre: 'Récents',
            texte: 'Le bouton **Récents**, en haut à droite, liste tes derniers buquages : tu peux encore en annuler un pendant 15 minutes, avec un motif et ton PIN (tuto « Annuler un buquage »).',
        },
        {
            titre: 'Comme d’habitude',
            texte: 'Une fois le client choisi, **Comme d’habitude** remet d’un coup son dernier buquage dans le panier.',
        },
        {
            titre: 'Recharger, c’est ailleurs',
            texte: 'Le PC du bar ne recharge pas les comptes : le client recharge en ligne, ou au QR code sur le téléphone d’un serveur (tuto « Recharger un client par QR code »).',
        },
    ],
    aRetenir: [
        '**Vert** : c’est buqué. **Orange** : buqué, mais le client est en negat’ss. **Rouge** : rien n’est buqué (lis le message).',
        '**Échap** efface la recherche, puis vide le panier, puis retire le client. **Ctrl + Z** rétablit un panier vidé par erreur.',
        'Le buquage est à ton nom : ne tape jamais le PIN de quelqu’un d’autre.',
    ],
    siCaCoince: [
        'La page demande un code (« Enregistrer ce PC comme caisse ») : ce PC n’est pas encore une caisse. Vois un admin (tuto « Enregistrer le PC du bar »).',
        'PIN refusé : vérifie-le, ou génère-en un nouveau dans **Mon PIN serveur**. Après 3 erreurs, la caisse se bloque 30 secondes.',
        'Une tuile dit « Refusé pour ce compte » : ce client n’a pas droit à cette conso (sans alcool, par exemple).',
    ],
};
