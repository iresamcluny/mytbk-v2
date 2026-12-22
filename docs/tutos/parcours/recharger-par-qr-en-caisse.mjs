/**
 * Recharger le compte d'un client par QR code HelloAsso, depuis la caisse en mode service.
 *
 * Préparation obligatoire (fausses données) : le QR code en caisse doit être ouvert
 * (réglages rechargement.helloasso_actif et rechargement.qr_caisse_actif à 1, réglages
 * helloasso.* remplis) et deux paiements de démonstration doivent exister pour le serveur
 * (uuid ci-dessous : un « en attente », un « payé »). Le site de démonstration n'appelle
 * jamais HelloAsso : pour montrer le QR code puis « Payé », le parcours affiche ces deux paiements.
 */
const PAIEMENT_EN_ATTENTE = '00000000-0000-4000-8000-000000000001';
const PAIEMENT_PAYE = '00000000-0000-4000-8000-000000000002';

/** Affiche un paiement déjà commencé dans l'écran (comme si le serveur venait de toucher « Afficher le QR code »). */
const montrerLePaiement = (page, uuid) => page.evaluate((id) => {
    const racine = document.querySelector('[data-test=preparer], [data-test=qr]').closest('[wire\\:id]');
    return window.Livewire.find(racine.getAttribute('wire:id')).set('paiement', id);
}, uuid);

export default {
    cle: 'recharger-par-qr-en-caisse',
    titre: 'Recharger un client par QR code',
    resume: 'Le client scanne un QR code à la caisse, paie par carte sur son téléphone, et son compte est crédité.',
    famille: 'bar',
    droits: ['buquer'],
    ordre: 50,
    pour: 'les serveurs d’un bar du compte Asso',
    chemin: 'mode service › Caisse › QR code',
    compte: 'zident.bb@example.test',
    role: 'bb',
    etapes: [
        {
            titre: 'Choisis le client',
            texte: 'Dans la caisse, cherche le client comme pour le servir. Puis touche le **QR code**, en haut à droite.',
            aller: '/service/caisse',
            faire: async (page) => {
                await page.locator('[data-test=recherche-client]').pressSequentially('mar', { delay: 60 });
                await page.locator('[data-test=resultats-client] button').first().waitFor();
                await page.evaluate(() => {
                    const solde = (ligne) => parseFloat(ligne.querySelector('[data-test=resultat-solde]').textContent.replace('−', '-').replace(',', '.').replace(/[^0-9.-]/g, ''));
                    const lignes = [...document.querySelectorAll('[data-test=resultats-client] button')];
                    lignes.sort((a, b) => solde(b) - solde(a))[0].dataset.tuto = 'client';
                });
                await page.locator('[data-tuto=client]').click();
                await page.locator('[data-test=client-choisi]').waitFor();
            },
            montrer: '[data-test=bouton-recharger-qr]',
            hauteur: 430,
        },
        {
            titre: 'Choisis le montant',
            texte: 'Le client est déjà rempli. Touche **10**, **20** ou **50 €**, ou écris le **Montant**.',
            faire: async (page) => {
                await page.locator('[data-test=bouton-recharger-qr]').click();
                await page.locator('[data-test=preparer]').waitFor();
                await page.getByRole('button', { name: '20,00 €' }).click();
                await page.waitForFunction(() => document.querySelector('[data-test=montant]')?.value?.startsWith('20'));
            },
            montrer: ['[data-test=client]', '[data-test=montant]'],
            hauteur: 430,
        },
        {
            titre: 'Affiche le QR code',
            texte: 'Touche **Afficher le QR code** et tourne ton écran vers le client.',
            montrer: '[data-test=afficher]',
            hauteur: 430,
        },
        {
            titre: 'Le client scanne et paie',
            texte: 'Il vise le QR code avec l’appareil photo de son téléphone et paie par carte. Toi, tu attends : l’écran se met à jour tout seul.',
            astuce: 'Il change d’avis ? **Annuler**.',
            faire: async (page) => {
                await montrerLePaiement(page, PAIEMENT_EN_ATTENTE);
                await page.locator('[data-test=qr]').waitFor();
            },
            montrer: '[data-test=qr] [role=img]',
            hauteur: 490,
        },
        {
            titre: 'C’est payé',
            texte: 'Le message vert **Payé** s’affiche : son compte est crédité. Touche **Retour à la caisse** pour le servir.',
            faire: async (page) => {
                await montrerLePaiement(page, PAIEMENT_PAYE);
                await page.locator('[data-test=paye]').waitFor();
            },
            montrer: '[data-test=paye]',
            hauteur: 430,
        },
    ],
    aRetenir: [
        'Tu ne touches pas d’argent : le client paie par carte sur HelloAsso, et le site crédite son compte Asso tout seul.',
        'Seulement dans les bars du **compte Asso**, en mode service. Pas sur le PC du bar.',
        'Si tu annules et que le client a quand même payé, son compte est crédité automatiquement un peu plus tard.',
    ],
    siCaCoince: [
        'Pas de bouton QR code dans la caisse : le QR code n’est pas ouvert pour ce bar. Un admin l’ouvre dans les Réglages.',
        '« HelloAsso ne répond pas pour l’instant » : réessaie dans un moment, ou envoie le client recharger auprès d’un harpag’s.',
        '« Le montant doit être entre… » : respecte le minimum et le maximum écrits sous le champ.',
    ],
};
