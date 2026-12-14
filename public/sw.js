/*
 * Service worker de MyTBK (appli installable).
 *
 * Volontairement minimal : il ne garde en cache QUE la page « Pas de réseau ».
 * Aucune page du site, aucun solde, aucun buquage n'est mis en cache : tout
 * vient toujours du serveur. Sans réseau, on affiche la page « Pas de réseau »
 * au lieu de l'erreur du navigateur.
 *
 * Il affiche aussi les notifications poussées (NotificationsPush côté serveur)
 * et ouvre la bonne page de MyTBK quand on touche la notification.
 *
 * Changer ce fichier ? Monter VERSION : les anciens caches sont effacés.
 */
const VERSION = 'mytbk-2';
const PAGE_HORS_LIGNE = '/hors-ligne.html';

self.addEventListener('install', (e) => {
    e.waitUntil(caches.open(VERSION).then((cache) => cache.add(new Request(PAGE_HORS_LIGNE, { cache: 'reload' }))));
    self.skipWaiting();
});

self.addEventListener('activate', (e) => {
    e.waitUntil(
        caches
            .keys()
            .then((noms) => Promise.all(noms.filter((nom) => nom !== VERSION).map((nom) => caches.delete(nom))))
            .then(() => self.clients.claim()),
    );
});

// Seules les ouvertures de page sont concernées, et seulement si le réseau ne répond pas.
self.addEventListener('fetch', (e) => {
    if (e.request.mode !== 'navigate') {
        return;
    }
    e.respondWith(fetch(e.request).catch(() => caches.match(PAGE_HORS_LIGNE)));
});

// Notification poussée : titre, texte et lien préparés par NotificationsPush::message().
self.addEventListener('push', (e) => {
    let message = {};
    try {
        message = e.data ? e.data.json() : {};
    } catch {
        message = { body: e.data ? e.data.text() : '' };
    }
    e.waitUntil(
        self.registration.showNotification(message.title || 'MyTBK', {
            body: message.body || '',
            icon: message.icon || '/icones/icone-192.png',
            lang: 'fr',
            data: message.data || {},
        }),
    );
});

// Toucher la notification ouvre sa page, seulement si elle est sur MyTBK.
self.addEventListener('notificationclick', (e) => {
    e.notification.close();
    const adresse = new URL((e.notification.data && e.notification.data.url) || '/accueil', self.location.origin);
    if (adresse.origin !== self.location.origin) {
        return;
    }
    e.waitUntil(
        self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then((fenetres) => {
            const fenetre = fenetres.find((f) => 'focus' in f);
            if (fenetre) {
                return fenetre.focus().then((f) => (f && 'navigate' in f ? f.navigate(adresse.href) : f));
            }
            return self.clients.openWindow(adresse.href);
        }).catch(() => self.clients.openWindow(adresse.href)),
    );
});
