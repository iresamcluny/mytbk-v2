/** Gérer l'équipe d'un bar : la page du rôle vue par le chef² (ajouter, changer de niveau, retirer). */

const MEMBRE = 'tr:has-text("Castor")';

/** Choisit une ligne dans une liste déroulante du site, par le début de son texte (le vrai <select> est caché). */
async function choisir(page, selecteur, debut) {
    await page.locator(selecteur).first().evaluate((natif, voulu) => {
        natif.value = [...natif.options].find((o) => o.textContent.trim().startsWith(voulu)).value;
        natif.dispatchEvent(new Event('input', { bubbles: true }));
        natif.dispatchEvent(new Event('change', { bubbles: true }));
    }, debut);
}

export default {
    cle: 'gerer-mon-equipe',
    titre: 'Gérer mon équipe',
    resume: 'Ajouter un serveur à ton bar, changer son niveau ou le retirer.',
    famille: 'bar',
    droits: ['chef'],
    ordre: 90,
    pour: 'le chef² d’un bar (le zident)',
    chemin: 'mode service › Gérer le rôle',
    compte: 'zident.bb@example.test',
    role: 'bb',
    etapes: [
        {
            titre: 'Ouvre ton rôle',
            texte: 'En mode service, en bas de tes outils, touche **Gérer le rôle bb**.',
            aller: '/service',
            montrer: 'a[href*="/roles/"]',
            hauteur: 430,
        },
        {
            titre: 'Cherche le PG',
            texte: 'Sous **Membres**, tape sa buque dans **Ajouter un PG**, puis touche son nom.',
            faire: async (page, { toucher }) => {
                await toucher(page, 'a[href*="/roles/"]');
                await page.waitForURL(/\/roles\/\d+/);
                await page.getByLabel('Ajouter un PG').pressSequentially('Castor', { delay: 50 });
                await page.locator('button.underline', { hasText: 'Castor' }).first().waitFor();
            },
            montrer: 'form[wire\\:submit=ajouterMembre] li:first-child button',
            hauteur: 430,
        },
        {
            titre: 'Choisis son niveau',
            texte: 'Choisis le **Niveau** (1) : **motiv’ss** pour un serveur. Puis touche **Ajouter** (2).',
            astuce: 'Le niveau dit ce qu’il peut faire : un motiv’ss buque, un zident gère aussi consos et stock.',
            faire: async (page, { calme }) => {
                await page.locator('form[wire\\:submit=ajouterMembre] li:first-child button').click();
                await calme(page);
                await choisir(page, 'select[wire\\:model=niveauPourNouveau]', 'motiv');
                await calme(page);
            },
            montrer: ['form[wire\\:submit=ajouterMembre] [data-liste-bouton]', 'form[wire\\:submit=ajouterMembre] button[type=submit]'],
            hauteur: 430,
        },
        {
            titre: 'Il est dans l’équipe',
            texte: 'Sa ligne apparaît dans **Membres**. Il peut passer en mode service et servir tout de suite.',
            faire: async (page) => {
                await page.locator('form[wire\\:submit=ajouterMembre] button[type=submit]').click();
                await page.locator(MEMBRE).waitFor();
            },
            montrer: MEMBRE,
            hauteur: 430,
        },
        {
            titre: 'Change son niveau',
            texte: 'Sur sa ligne, touche le niveau et choisis-en un autre. C’est enregistré tout de suite.',
            faire: async (page, { calme }) => {
                await choisir(page, `${MEMBRE} select`, 'zident');
                await calme(page);
            },
            montrer: `${MEMBRE} [data-liste-bouton]`,
            hauteur: 430,
        },
        {
            titre: 'Retire-le',
            texte: 'Il quitte le bar ? Touche **Retirer** sur sa ligne, puis confirme.',
            montrer: `${MEMBRE} button:has-text("Retirer")`,
            hauteur: 430,
        },
    ],
    details: [
        {
            titre: 'Toute une promo d’un coup',
            texte: 'Sous **Ajouter plusieurs PG, ou une promo entière**, remplis la sélection, choisis **Niveau pour tous**, puis ajoute-les ensemble.',
            faire: async (page) => {
                page.once('dialog', (fenetre) => fenetre.accept());
                await page.locator(`${MEMBRE} button:has-text("Retirer")`).click();
                await page.locator(MEMBRE).waitFor({ state: 'detached' });
            },
            cadrer: '[data-test=ajout-en-lot]',
        },
        {
            titre: 'Ce que fait chaque niveau',
            texte: 'Sous **Niveaux**, **Modifier** coche ce qu’un niveau peut faire. **Nouveau niveau** en crée un (ex. « barman »).',
        },
        {
            titre: 'Passer la main',
            texte: 'Fin de mandat : **Passer la main** fait de ton successeur le chef². Toi, tu restes au niveau choisi ou tu quittes le rôle.',
        },
    ],
    aRetenir: [
        'Chaque ajout, retrait ou changement de niveau est noté dans l’**Historique du rôle**, en bas de la page.',
        'Un PG ajouté voit ton bar dans son sélecteur de mode, en haut du menu.',
    ],
    siCaCoince: [
        'Pas de bouton **Gérer le rôle** : seul le chef² le voit, et seulement si un admin a délégué la gestion du rôle.',
        'Le PG n’apparaît pas sous la recherche : essaie sa fam’s ou son nom.',
        '« Choisis un niveau. » : tu as oublié le **Niveau** avant **Ajouter**.',
    ],
};
