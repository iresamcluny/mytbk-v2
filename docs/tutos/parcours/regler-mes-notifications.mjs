/**
 * Notifications : choisir ce qu'on reçoit, et le recevoir aussi par mail.
 * Le bouton « Recevoir les notifications sur cet appareil » (push) n'existe
 * que si le serveur a ses clés VAPID : il n'est pas sur le site de démo, donc
 * il est seulement cité dans « Les petits plus ».
 */
const BLOC = '[data-test=notifications]';

export default {
    cle: 'regler-mes-notifications',
    titre: 'Régler mes notifications',
    resume: 'Choisir ce que MyTBK te signale, et le recevoir aussi par mail ou sur ton téléphone.',
    famille: 'pg',
    ordre: 120,
    pour: 'tous les PG',
    chemin: 'tes initiales › Mon compte › Notifications',
    compte: 'tresorier.asso@example.test',
    etapes: [
        {
            titre: 'Ouvre Mon compte',
            texte: 'Touche tes **initiales** en haut à droite, puis **Mon compte**. Descends jusqu’à **Notifications**.',
            aller: '/settings/compte',
            montrer: BLOC + ' [data-flux-heading]',
            hauteur: 430,
        },
        {
            titre: 'Coche ce que tu veux',
            texte: 'Sous **Ce que je veux recevoir**, décoche ce qui ne t’intéresse pas, par exemple **Amphis**.',
            faire: async (page) => {
                await page.locator('[data-test=notification-amphi]').click();
            },
            montrer: '[data-test=notification-amphi] >> xpath=..',
            hauteur: 430,
        },
        {
            titre: 'Ajoute le mail',
            texte: 'Coche **Me les envoyer aussi par mail** pour les recevoir aussi dans ta boîte.',
            faire: async (page) => {
                await page.locator('[data-test=notifications-mail]').click();
            },
            montrer: '[data-flux-field]:has([data-test=notifications-mail])',
            hauteur: 430,
        },
        {
            titre: 'Enregistre',
            texte: 'Touche **Enregistrer**. Une coche verte confirme.',
            faire: async (page, { calme }) => {
                await page.locator('[data-test=enregistrer-notifications]').click();
                await page.locator(BLOC + ' .sauvegarde-ok').waitFor();
            },
            montrer: BLOC + ' .sauvegarde',
            hauteur: 430,
        },
    ],
    details: [
        {
            titre: 'Où les lire',
            texte: 'En haut de l’**accueil**, dans le cadre **Notifications**. **Compris** en range une, **Tout marquer comme lu** les range toutes.',
        },
        {
            titre: 'Sur ton téléphone',
            texte: 'Quand le site le propose, **Recevoir les notifications sur cet appareil** les fait sonner comme un message. Sur iPhone, installe d’abord l’appli MyTBK (tuto « Installer l’appli »).',
        },
        {
            titre: 'Une famille à la fois',
            texte: 'Sous chaque case, une ligne dit ce qu’elle contient (ex. **Recharges** : ton compte a été rechargé).',
        },
    ],
    aRetenir: [
        'Les mails de sécurité (changement d’adresse, mot de passe oublié) partent toujours, même tout décoché.',
        'Le mail part à ton adresse de **Mon compte** : garde-la à jour.',
    ],
    siCaCoince: [
        'Aucun mail ne vient : regarde tes spams, puis vérifie la case **Me les envoyer aussi par mail**.',
        'Sur le téléphone, **Les notifications de MyTBK sont bloquées** : autorise-les dans les réglages du téléphone, puis reviens ici.',
    ],
};
