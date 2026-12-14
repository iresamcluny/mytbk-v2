/*
 * Service worker de MyTBK (appli installable).
 *
 * Volontairement minimal : il ne garde en cache QUE la page « Pas de réseau ».
 * Aucune page du site, aucun solde, aucun buquage n'est mis en cache : tout
 * vient toujours du serveur. Sans réseau, on affiche la page « Pas de réseau »
 * au lieu de l'erreur du navigateur.
 *
 * Changer ce fichier ? Monter VERSION : les anciens caches sont effacés.
 */
const VERSION = 'mytbk-1';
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
