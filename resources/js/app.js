import "./caisse";
import "./scan";
import "./repli";
import "./sauvegarde";
import "./copier";
import "./annonces";
import "./liste";
import "./appli";
import "./usage";
import "./pannes";
import "./montrer";
import "./soixante-et-onze";
import "./fams-156";

/*
 * Glissements du doigt sur téléphone (menu latéral).
 *
 * - Glisser vers la droite depuis la moitié gauche de l'écran : ouvre le menu.
 * - Glisser vers la gauche quand le menu est ouvert : le ferme.
 *
 * On ne réagit qu'à un geste franchement horizontal, pour ne pas gêner le
 * défilement de la page, et jamais dans un champ ou un tableau qui défile.
 * Le retour à la page précédente reste le geste natif du téléphone, ou le
 * bouton « retour » de l'en-tête. Un geste qui part du bord de l'écran est
 * celui du téléphone (retour, fermer le clavier sur Android) : on l'ignore.
 */

const DISTANCE_MINI = 60; // px parcourus à l'horizontale
const LARGEUR_MOBILE = 1024; // en dessous, le menu est replié (breakpoint lg)
const BORD = 24; // px depuis le bord : zone du geste retour du téléphone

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
    return cible.closest('input, textarea, select, [contenteditable], [data-sans-glissement], .overflow-x-auto, dialog, [popover]') !== null;
}

document.addEventListener(
    'touchstart',
    (e) => {
        const x = e.touches[0]?.clientX ?? 0;
        const auBord = x < BORD || x > window.innerWidth - BORD;
        if (window.innerWidth >= LARGEUR_MOBILE || e.touches.length !== 1 || auBord || zoneIgnoree(e.target)) {
            depart = null;
            return;
        }
        depart = { x: e.touches[0].clientX, y: e.touches[0].clientY };
    },
    { passive: true },
);

// Geste interrompu (par exemple repris par le téléphone) : on l'oublie.
document.addEventListener('touchcancel', () => (depart = null), { passive: true });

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

/*
 * Anti double envoi.
 *
 * Les boutons Livewire (wire:click, wire:submit) se grisent déjà pendant la
 * requête. Pour les formulaires classiques (mode service, déconnexion…), on
 * grise le bouton dès l'envoi : un deuxième clic ne part pas.
 */
let grises = [];
let minuteurDegrisage = null;

function degriser() {
    grises.forEach((b) => {
        b.disabled = false;
        b.removeAttribute('aria-busy');
    });
    grises = [];
}

document.addEventListener('submit', (e) => {
    const form = e.target;
    // Envoi déjà pris en main par la page (x-on:submit.prevent) : rien ne part, et griser le
    // bouton bloquerait la touche Entrée (deux codes scannés à la suite, le deuxième était perdu).
    if (e.defaultPrevented) {
        return;
    }
    if (!(form instanceof HTMLFormElement) || form.hasAttribute('wire:submit') || form.hasAttribute('data-sans-garde')) {
        return;
    }
    // Après l'envoi : désactiver avant ferait perdre la valeur d'un bouton nommé.
    setTimeout(() => {
        form.querySelectorAll('button[type=submit], button:not([type])').forEach((b) => {
            if (b.disabled) {
                return;
            }
            b.disabled = true;
            b.setAttribute('aria-busy', 'true');
            grises.push(b);
        });
    }, 0);
    // Téléchargement (Vcards) : la page reste là, le bouton doit resservir.
    clearTimeout(minuteurDegrisage);
    minuteurDegrisage = setTimeout(degriser, 4000);
});

// Page remise par le bouton « précédent » du navigateur : ses boutons resservent.
window.addEventListener('pageshow', (e) => e.persisted && degriser());

/*
 * Menu : le lien touché devient « la page courante » tout de suite, sans
 * attendre que la nouvelle page arrive. On voit qu'on a cliqué, même si la
 * page met une demi-seconde à charger (la barre en dégradé le montre aussi).
 */
document.addEventListener('click', (e) => {
    if (e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) {
        return;
    }
    const lien = e.target.closest('[data-flux-sidebar] a[data-flux-navlist-item]');
    if (!lien) {
        return;
    }
    lien.closest('[data-flux-sidebar]')
        .querySelectorAll('[data-flux-navlist-item][data-current]')
        .forEach((l) => l.removeAttribute('data-current'));
    lien.setAttribute('data-current', '');
});
