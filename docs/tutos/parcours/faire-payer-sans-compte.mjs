/**
 * Faire payer une conso par QR code à quelqu'un qui n'a pas de compte (caisse en mode service).
 *
 * Préparation obligatoire (fausses données), la même que « recharger-par-qr-en-caisse » : QR code
 * en caisse ouvert, et deux paiements « de passage » de démonstration pour le serveur (uuid
 * ci-dessous : un « en attente », un « payé », panier = 2 fois la 1re conso du bar + 1 fois la 2e).
 * Le site de démonstration n'appelle jamais HelloAsso : le parcours affiche ces deux paiements.
 */
const PAIEMENT_EN_ATTENTE = '00000000-0000-4000-8000-000000000003';
const PAIEMENT_PAYE = '00000000-0000-4000-8000-000000000004';

/** Affiche un paiement déjà commencé dans l'écran (comme si le serveur venait de toucher « Afficher le QR code »). */
const montrerLePaiement = (page, uuid) => page.evaluate((id) => {
    const racine = document.querySelector('[data-test=preparer], [data-test=qr]').closest('[wire\\:id]');
    return window.Livewire.find(racine.getAttribute('wire:id')).set('paiement', id);
}, uuid);

export default {
    cle: 'faire-payer-sans-compte',
    titre: 'Faire payer quelqu’un sans compte',
    resume: 'Un invité veut une conso ? Il la paie par carte en scannant un QR code.',
    famille: 'bar',
    droits: ['buquer'],
    ordre: 60,
    pour: 'les serveurs d’un bar du compte Asso',
    chemin: 'mode service › Caisse › QR code › Pas de compte ?',
    compte: 'zident.bb@example.test',
    role: 'bb',
    etapes: [
        {
            titre: 'Touche le QR code',
            texte: 'Dans la caisse, sans choisir de client, touche le **QR code** en haut à droite.',
            aller: '/service/caisse',
            montrer: '[data-test=bouton-recharger-qr]',
            hauteur: 430,
        },
        {
            titre: 'Pas de compte ?',
            texte: 'En bas de la page, touche **Pas de compte ? Payer une conso par QR code**.',
            faire: async (page) => {
                await page.locator('[data-test=bouton-recharger-qr]').click();
                await page.locator('[data-test=lien-sans-compte]').waitFor();
            },
            montrer: '[data-test=lien-sans-compte]',
            hauteur: 430,
        },
        {
            titre: 'Compose la commande',
            texte: 'Touche **+** à côté de chaque conso, autant de fois qu’il en veut. **−** en retire une.',
            astuce: 'Longue liste ? **Chercher une conso**.',
            faire: async (page) => {
                await page.locator('[data-test=lien-sans-compte]').click();
                await page.locator('[data-test=filtre]').waitFor();
                const plus = page.locator('[data-test^=plus-]');
                await plus.nth(0).click();
                await page.waitForTimeout(400);
                await plus.nth(0).click();
                await page.waitForTimeout(400);
                await plus.nth(1).click();
                await page.waitForFunction(() => document.querySelector('[data-test=total]')?.textContent.includes('9,50'));
            },
            montrer: '[data-test^=plus-]',
            hauteur: 430,
        },
        {
            titre: 'Affiche le QR code',
            texte: 'Annonce-lui le total écrit en bas, puis touche **Afficher le QR code**.',
            montrer: '[data-test=afficher]',
            hauteur: 430,
        },
        {
            titre: 'Il scanne et paie',
            texte: 'Tourne l’écran vers lui : il vise le QR code avec son téléphone et paie par carte. L’écran se met à jour tout seul.',
            faire: async (page) => {
                await montrerLePaiement(page, PAIEMENT_EN_ATTENTE);
                await page.locator('[data-test=qr]').waitFor();
            },
            montrer: '[data-test=qr] [role=img]',
            hauteur: 430,
        },
        {
            titre: 'Payé : sers-le',
            texte: 'Le message vert **Payé** rappelle la commande. La conso est déjà buquée : il ne te reste qu’à la servir.',
            faire: async (page) => {
                await montrerLePaiement(page, PAIEMENT_PAYE);
                await page.locator('[data-test=paye]').waitFor();
            },
            montrer: '[data-test=paye]',
            hauteur: 430,
        },
    ],
    aRetenir: [
        'Ne sers qu’**après** le message vert **Payé**.',
        'Pas d’argent liquide, pas de compte à créer : la conso est payée par carte et comptée dans le stock comme les autres.',
        'Il renonce ? **Annuler** sous le QR code. S’il a quand même payé, la conso est buquée automatiquement.',
    ],
    siCaCoince: [
        'Pas de bouton QR code dans la caisse : le QR code n’est pas ouvert pour ce bar. Un admin l’ouvre dans les Réglages.',
        '« Paiement reçu, mais la conso n’a pas pu être buquée » : sers-la quand même et préviens le trésorier.',
        '« HelloAsso ne répond pas pour l’instant » : réessaie dans un moment.',
    ],
};
