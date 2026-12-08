import "./caisse";
import "./scan";

/*
 * Glissements du doigt sur téléphone (menu latéral).
 *
 * - Glisser vers la droite depuis la moitié gauche de l'écran : ouvre le menu.
 * - Glisser vers la gauche quand le menu est ouvert : le ferme.
 *
 * On ne réagit qu'à un geste franchement horizontal, pour ne pas gêner le
 * défilement de la page, et jamais dans un champ ou un tableau qui défile.
 * Le retour à la page précédente reste le geste natif du téléphone, ou le
 * bouton « retour » de l'en-tête.
 */

const DISTANCE_MINI = 60; // px parcourus à l'horizontale
const LARGEUR_MOBILE = 1024; // en dessous, le menu est replié (breakpoint lg)

let depart = null;

function menu() {
    return document.querySelector('[data-flux-sidebar]');
}

function menuOuvert() {
    const m = menu();
    return m !== null && !m.hasAttribute('data-flux-sidebar-collapsed-mobile');
}

function basculerMenu() {
    document.body.dispatchEvent(new CustomEvent('flux-sidebar-toggle', { bubbles: true }));
}

function zoneIgnoree(cible) {
    return cible.closest('input, textarea, select, [contenteditable], [data-sans-glissement], .overflow-x-auto') !== null;
}

document.addEventListener(
    'touchstart',
    (e) => {
        if (window.innerWidth >= LARGEUR_MOBILE || e.touches.length !== 1 || zoneIgnoree(e.target)) {
            depart = null;
            return;
        }
        depart = { x: e.touches[0].clientX, y: e.touches[0].clientY };
    },
    { passive: true },
);

document.addEventListener(
    'touchend',
    (e) => {
        if (depart === null || menu() === null) {
            return;
        }
        const dx = e.changedTouches[0].clientX - depart.x;
        const dy = e.changedTouches[0].clientY - depart.y;
        const xDepart = depart.x;
        depart = null;

        // Geste horizontal net : au moins 60 px, et deux fois plus qu'en vertical.
        if (Math.abs(dx) < DISTANCE_MINI || Math.abs(dx) < 2 * Math.abs(dy)) {
            return;
        }

        if (dx > 0 && !menuOuvert() && xDepart < window.innerWidth / 2) {
            basculerMenu();
        } else if (dx < 0 && menuOuvert()) {
            basculerMenu();
        }
    },
    { passive: true },
);
