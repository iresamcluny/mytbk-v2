/*
 * Quand une page ne répond plus : un bandeau en français, en bas de l'écran.
 *
 * Sans ce fichier, Livewire affiche une question en anglais (« This page has
 * expired »), une page d'erreur dans un cadre, ou rien du tout si le réseau est
 * coupé : on croit que le bouton est cassé, ou que l'envoi est passé.
 *
 * - Réseau coupé, session expirée, site en mise à jour, erreur : bandeau.
 * - Bouton « précédent » : Livewire remet la page telle qu'on l'a quittée, donc
 *   un ancien solde ; on demande la version à jour.
 *
 * La caisse gère ses coupures elle-même (caisse.js, horsligne.js).
 * Hors production, une erreur 500 garde la fenêtre détaillée de Livewire.
 */
const EN_CAISSE = '[data-test="ecran-caisse"]';

const RESEAU = 'Pas de réseau. Ta dernière action n’est peut-être pas passée : vérifie avant de la refaire.';
const EXPIREE = 'Cette page est restée ouverte trop longtemps. Recharge-la pour continuer.';
const MESSAGES = {
    404: 'Cet élément n’existe plus. Recharge la page.',
    419: EXPIREE,
    429: 'Trop d’essais d’un coup. Attends une minute, puis recommence.',
    502: 'MyTBK se met à jour. Réessaie dans une minute.',
    503: 'MyTBK se met à jour. Réessaie dans une minute.',
};
const SOUCI = 'MyTBK a eu un souci. Recharge la page ; si ça recommence, préviens iresam.';

let bandeau = null;
let coupures = 0; // rafraîchissements automatiques ratés de suite
let departLe = 0; // la page se ferme : ses demandes interrompues ne sont pas des pannes
let retour = false; // page remise par le bouton « précédent »
let relueLe = 0; // dernière relecture demandée pour cette raison

function cacher() {
    bandeau?.remove();
    bandeau = null;
}

function montrer(message, reseau = false) {
    cacher();
    bandeau = document.createElement('div');
    bandeau.className = 'bandeau-panne';
    bandeau.dataset.test = 'bandeau-panne';
    bandeau.dataset.reseau = reseau ? '1' : '';
    bandeau.setAttribute('role', 'alert');

    const texte = document.createElement('p');
    texte.textContent = message;
    bandeau.append(texte);

    const bouton = (libelle, action) => {
        const b = document.createElement('button');
        b.type = 'button';
        b.textContent = libelle;
        b.addEventListener('click', action);
        bandeau.append(b);
    };
    // Sans réseau, recharger ferait perdre la page et ce qu'on y a tapé.
    if (!reseau) bouton('Recharger', () => window.location.reload());
    bouton('Fermer', cacher);

    document.body.append(bandeau);
    // Devant une fenêtre ouverte (navigateurs récents) ; sinon, le z-index suffit.
    if (bandeau.showPopover) {
        bandeau.popover = 'manual';
        bandeau.showPopover();
    }
}

/** La demande ne vient que d'un rafraîchissement automatique (wire:poll). */
function automatique(request) {
    const actions = [...request.messages].flatMap((m) => [...m.actions]);
    return actions.length > 0 && actions.every((a) => a.metadata?.type === 'poll');
}

/** Le motif écrit par le site dans sa page 403 (« Tu n'es plus en mode service… »). */
function motifDuRefus(html) {
    const motif = new DOMParser().parseFromString(html ?? '', 'text/html').querySelector('[data-test="motif-refus"]');
    return motif?.textContent.trim() || 'Tu n’as pas le droit de faire ça.';
}

function relire() {
    // La caisse et la Biaude gardent ce qui est en cours.
    if (document.querySelector(`${EN_CAISSE}, [x-data^="biaude"]`)) return;
    relueLe = Date.now();
    window.Livewire.all().forEach((composant) => composant.$wire.$refresh());
}

window.addEventListener('beforeunload', () => (departLe = Date.now()));

// Page gardée en mémoire par le navigateur (bouton « précédent », souvent sur iPhone).
window.addEventListener('pageshow', (e) => {
    if (e.persisted && window.Livewire) relire();
});

window.addEventListener('online', () => bandeau?.dataset.reseau && cacher());

document.addEventListener('livewire:init', () => {
    window.Livewire.interceptRequest(({ request, onError, onFailure, onSuccess }) => {
        const poll = automatique(request);
        const relecture = Date.now() - relueLe < 1000;

        onSuccess(() => {
            coupures = 0;
            if (bandeau?.dataset.reseau) cacher();
        });

        onFailure(() => {
            if (document.querySelector(EN_CAISSE) || document.hidden || Date.now() - departLe < 3000) return;
            // Un rafraîchissement automatique raté une fois n'inquiète personne.
            if (poll && ++coupures < 2) return;
            montrer(RESEAU, true);
        });

        onError(({ response, body, preventDefault }) => {
            if (document.querySelector(EN_CAISSE)) return;
            if (response.status >= 500 && document.querySelector('meta[name="mytbk-debug"]')) return;
            preventDefault();
            // Personne n'est en train de taper : écran public resté allumé, page remise par « précédent ».
            if (response.status === 419 && (poll || relecture)) {
                window.location.reload();
                return;
            }
            montrer(response.status === 403 ? motifDuRefus(body) : (MESSAGES[response.status] ?? SOUCI));
        });
    });

    document.addEventListener('livewire:navigate', (e) => {
        retour = Boolean(e.detail.history && e.detail.cached);
        // Un lien touché sans réseau : la page ne change pas, on dit pourquoi.
        if (!navigator.onLine && !document.querySelector(EN_CAISSE)) montrer(RESEAU, true);
    });
    document.addEventListener('livewire:navigating', cacher);
    document.addEventListener('livewire:navigated', () => {
        if (retour) relire();
        retour = false;
    });
});
