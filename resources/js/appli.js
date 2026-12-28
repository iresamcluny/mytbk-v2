/*
 * Appli installable (Android, iPhone, Windows).
 *
 * - Enregistre le service worker (public/sw.js) : il ne sert qu'à afficher
 *   « Pas de réseau » quand le serveur ne répond pas. Rien n'est mis en cache.
 * - Abonne l'appareil aux notifications poussées (composant notificationsPush
 *   de Mon compte ; côté serveur : App\Domaines\Notifications\NotificationsPush).
 * - Garde la proposition d'installation du navigateur (Android, Windows) pour
 *   le bouton « Installer l'appli » de Mon compte (composant installer-appli).
 * - Dans l'appli installée, il n'y a plus de barre du navigateur, donc plus de
 *   « tirer pour actualiser » : on le refait ici, sur toutes les pages, sauf la
 *   caisse (un panier en cours serait perdu), les fenêtres ouvertes (une saisie serait
 *   perdue) et ce qui porte data-sans-rafraichir.
 */

if ('serviceWorker' in navigator) {
    window.addEventListener('load', () => navigator.serviceWorker.register('/sw.js').catch(() => {}));
}

let propositionInstallation = null;

window.addEventListener('beforeinstallprompt', (e) => {
    e.preventDefault();
    propositionInstallation = e;
    window.dispatchEvent(new CustomEvent('mytbk:installable'));
});

window.addEventListener('appinstalled', () => {
    propositionInstallation = null;
    window.dispatchEvent(new CustomEvent('mytbk:installee'));
});

export function estInstallee() {
    return window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone === true;
}

function estIphone() {
    // Les iPad récents se présentent comme un Mac : on les reconnaît à l'écran tactile.
    return /iPhone|iPad|iPod/.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
}

document.addEventListener('alpine:init', () => {
    window.Alpine.data('installerAppli', () => ({
        // installee | bouton | iphone | autre
        etat: 'autre',

        init() {
            this.calculer();
            window.addEventListener('mytbk:installable', () => this.calculer());
            window.addEventListener('mytbk:installee', () => (this.etat = 'installee'));
        },

        calculer() {
            if (estInstallee()) {
                this.etat = 'installee';
            } else if (propositionInstallation !== null) {
                this.etat = 'bouton';
            } else if (estIphone()) {
                this.etat = 'iphone';
            } else {
                this.etat = 'autre';
            }
        },

        async installer() {
            if (propositionInstallation === null) {
                return;
            }
            propositionInstallation.prompt();
            const { outcome } = await propositionInstallation.userChoice;
            propositionInstallation = null;
            this.etat = outcome === 'accepted' ? 'installee' : 'autre';
        },
    }));
});

/* ---------- Notifications poussées (Mon compte) ---------- */

// La clé VAPID arrive en base64 « URL » ; le navigateur la veut en octets.
function octets(base64) {
    const propre = (base64 + '='.repeat((4 - (base64.length % 4)) % 4)).replace(/-/g, '+').replace(/_/g, '/');
    return Uint8Array.from(atob(propre), (c) => c.charCodeAt(0));
}

document.addEventListener('alpine:init', () => {
    window.Alpine.data('notificationsPush', (clePublique) => ({
        // chargement | inactif | actif | installer | refuse | indisponible
        etat: 'chargement',
        occupe: false,
        erreur: null,

        async init() {
            if (!('serviceWorker' in navigator) || !('PushManager' in window) || !('Notification' in window)) {
                // Sur iPhone, le push n'existe que dans l'appli installée.
                this.etat = estIphone() && !estInstallee() ? 'installer' : 'indisponible';
                return;
            }
            if (Notification.permission === 'denied') {
                this.etat = 'refuse';
                return;
            }
            const inscription = await navigator.serviceWorker.getRegistration();
            const abonnement = inscription ? await inscription.pushManager.getSubscription() : null;
            if (abonnement && Notification.permission === 'granted') {
                // Le serveur a pu l'oublier (abonnement expiré puis renouvelé) : on le lui redonne.
                this.$wire.abonnerPush(abonnement.toJSON());
                this.etat = 'actif';
            } else {
                this.etat = 'inactif';
            }
        },

        async activer() {
            this.occupe = true;
            this.erreur = null;
            try {
                // La demande doit partir d'un appui (obligatoire sur iPhone).
                const permission = await Notification.requestPermission();
                if (permission !== 'granted') {
                    this.etat = permission === 'denied' ? 'refuse' : 'inactif';
                    return;
                }
                const inscription = await navigator.serviceWorker.ready;
                const abonnement =
                    (await inscription.pushManager.getSubscription()) ??
                    (await inscription.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: octets(clePublique) }));
                if (await this.$wire.abonnerPush(abonnement.toJSON())) {
                    this.etat = 'actif';
                } else {
                    this.erreur = this.$wire.erreurPush ?? 'Impossible d’activer les notifications.';
                    await abonnement.unsubscribe();
                }
            } catch (e) {
                this.erreur = 'Impossible d’activer les notifications sur cet appareil.';
            } finally {
                this.occupe = false;
            }
        },

        async desactiver() {
            this.occupe = true;
            this.erreur = null;
            try {
                const inscription = await navigator.serviceWorker.getRegistration();
                const abonnement = inscription ? await inscription.pushManager.getSubscription() : null;
                if (abonnement) {
                    await this.$wire.desabonnerPush(abonnement.endpoint);
                    await abonnement.unsubscribe();
                }
                this.etat = 'inactif';
            } catch (e) {
                this.erreur = 'Impossible de couper les notifications sur cet appareil.';
            } finally {
                this.occupe = false;
            }
        },
    }));
});

/* ---------- Tirer pour actualiser (appli installée seulement) ---------- */

const SEUIL = 80; // px tirés vers le bas pour actualiser

let depart = null;
let indicateur = null;

function defilementAuDessus(cible) {
    // Un bloc qui défile (liste, panneau) et qui n'est pas tout en haut : c'est lui qu'on fait défiler.
    for (let el = cible; el && el !== document.body; el = el.parentElement) {
        if (el.scrollTop > 0) {
            return true;
        }
    }
    return window.scrollY > 0;
}

function rafraichissementInterdit(cible) {
    return (
        document.querySelector('[data-sans-rafraichir], [x-data^="caisse"]') !== null ||
        cible.closest('input, textarea, select, [contenteditable], [data-flux-sidebar], dialog, [popover], [wire\\:sort\\:handle]') !== null
    );
}

function montrer(distance) {
    if (indicateur === null) {
        indicateur = document.createElement('div');
        indicateur.className = 'rafraichir-indicateur';
        indicateur.setAttribute('aria-hidden', 'true');
        document.body.appendChild(indicateur);
    }
    const pret = distance >= SEUIL;
    indicateur.textContent = pret ? 'Relâche pour actualiser' : 'Tire pour actualiser';
    indicateur.dataset.pret = pret ? 'true' : 'false';
    indicateur.style.setProperty('--tirage', Math.min(distance, SEUIL * 1.5) + 'px');
}

function cacher() {
    indicateur?.remove();
    indicateur = null;
}

document.addEventListener(
    'touchstart',
    (e) => {
        depart = null;
        if (!estInstallee() || e.touches.length !== 1 || defilementAuDessus(e.target) || rafraichissementInterdit(e.target)) {
            return;
        }
        depart = { x: e.touches[0].clientX, y: e.touches[0].clientY };
    },
    { passive: true },
);

document.addEventListener(
    'touchmove',
    (e) => {
        if (depart === null) {
            return;
        }
        const dy = e.touches[0].clientY - depart.y;
        const dx = e.touches[0].clientX - depart.x;
        // Geste franchement vertical vers le bas, sinon on laisse faire (menu, défilement).
        if (dy <= 0 || Math.abs(dx) > dy) {
            cacher();
            return;
        }
        montrer(dy);
    },
    { passive: true },
);

document.addEventListener('touchcancel', () => {
    depart = null;
    cacher();
});

document.addEventListener('touchend', (e) => {
    if (depart === null) {
        return;
    }
    const dy = e.changedTouches[0].clientY - depart.y;
    const dx = e.changedTouches[0].clientX - depart.x;
    depart = null;
    if (dy >= SEUIL && Math.abs(dx) < dy) {
        indicateur && (indicateur.textContent = 'Actualisation…');
        window.location.reload();
        return;
    }
    cacher();
});
