/**
 * Changer son mot de passe, puis son adresse mail. Pour que le compte de démo
 * reste utilisable par les autres tutos, le « nouveau » mot de passe est
 * « password », comme l'ancien.
 */
const champ = (id) => `[data-flux-field]:has(#${id})`;

export default {
    cle: 'changer-mon-mot-de-passe',
    titre: 'Changer mon mot de passe ou mon mail',
    resume: 'Mettre un nouveau mot de passe, ou une nouvelle adresse mail, sur ton compte.',
    famille: 'pg',
    ordre: 140,
    pour: 'tous les PG',
    chemin: 'tes initiales › Mon compte › Mot de passe',
    ilFaut: 'ton mot de passe actuel',
    compte: 'tresorier.asso@example.test',
    etapes: [
        {
            titre: 'Ouvre Mot de passe',
            texte: 'Dans **Mon compte** (tes initiales en haut à droite), touche **Mot de passe**.',
            aller: '/settings/compte',
            montrer: 'a[href$="/settings/password"]',
            hauteur: 430,
        },
        {
            titre: 'Tape les trois',
            texte: 'Ton **Mot de passe actuel** (1), puis le **Nouveau mot de passe** (2), deux fois (3).',
            astuce: 'L’œil à droite affiche ce que tu tapes.',
            aller: '/settings/password',
            faire: async (page) => {
                await page.locator('#update_password_current_passwordpassword').fill('password');
                await page.locator('#update_password_password').fill('password');
                await page.locator('#update_password_password_confirmation').fill('password');
            },
            montrer: [champ('update_password_current_passwordpassword'), champ('update_password_password'), champ('update_password_password_confirmation')],
            hauteur: 430,
        },
        {
            titre: 'Enregistre',
            texte: 'Touche **Enregistrer**. **Mot de passe changé** s’affiche à côté.',
            faire: async (page) => {
                await page.locator('form:has(#update_password_password) button[type=submit]').click();
                await page.locator('form:has(#update_password_password) .sauvegarde-ok').waitFor();
            },
            montrer: 'form:has(#update_password_password) .sauvegarde',
            hauteur: 430,
        },
        {
            titre: 'Change ton mail',
            texte: 'Dans **Mon compte**, sous **Adresse mail** : tape la **Nouvelle adresse** (1) et **Ton mot de passe** (2).',
            aller: '/settings/compte',
            faire: async (page) => {
                await page.locator('[data-test=email-saisie] input, input[data-test=email-saisie]').first().fill('zoe.nouvelle@example.test');
                await page.locator('[data-test=email-mot-de-passe] input, input[data-test=email-mot-de-passe]').first().fill('password');
            },
            montrer: [
                '[data-test=email] [data-flux-field]:has([data-test=email-saisie])',
                '[data-test=email] [data-flux-field]:has([data-test=email-mot-de-passe])',
            ],
            hauteur: 430,
        },
        {
            titre: 'Envoie le lien',
            texte: 'Touche **Envoyer le lien de confirmation**.',
            montrer: '[data-test=demander-email]',
            hauteur: 430,
        },
        {
            titre: 'Confirme',
            texte: 'Ouvre le mail reçu sur la **nouvelle** adresse et touche le lien. Jusque-là, l’ancienne marche toujours.',
            faire: async (page) => {
                await page.locator('[data-test=demander-email]').click();
                await page.locator('[data-test=email-en-attente]').waitFor();
            },
            montrer: '[data-test=email-en-attente]',
            hauteur: 430,
        },
    ],
    details: [
        {
            titre: 'Tu t’es trompé d’adresse',
            texte: 'Touche **Annuler** dans le cadre **En attente de confirmation**, puis recommence.',
        },
        {
            titre: 'Mot de passe oublié',
            texte: 'Déconnecté ? Sur la page de connexion, touche **Mot de passe oublié ?** : un lien arrive par mail.',
        },
    ],
    aRetenir: [
        'Le lien marche une heure. Ouvre-le **en étant connecté** à MyTBK.',
        'Ton ancienne adresse reçoit un mail qui la prévient du changement.',
    ],
    siCaCoince: [
        'Message rouge sous le mot de passe : l’actuel est faux, ou les deux nouveaux ne sont pas pareils. Retape les trois.',
        '**Ce lien a expiré** : refais la demande depuis Mon compte.',
    ],
};
