/*
 * Quand une action n'aboutit pas : le dire en français, sans bloquer la page.
 *
 * - Page restée ouverte trop longtemps (419) : Livewire demande en anglais s'il
 *   faut recharger. On pose la question en français ; dire non laisse le temps
 *   de copier ce qu'on était en train d'écrire.
 * - Réseau coupé, site en mise à jour (502, 503, 504) ou trop de demandes
 *   (429) : sans message, le bouton semble ne rien faire. Un bandeau l'explique
 *   et disparaît dès que le site répond.
 *
 * L'écran caisse a ses propres règles (mode hors ligne, voir caisse.js).
 */
const enCaisse = () => document.querySelector('[data-test="ecran-caisse"]') !== null;

const BANDEAU = 'bandeau-incident';

function prevenir(texte) {
    let bandeau = document.getElementById(BANDEAU);
    if (!bandeau) {
        bandeau = document.createElement('p');
        bandeau.id = BANDEAU;
        bandeau.className = 'bandeau-incident';
        bandeau.setAttribute('role', 'alert');
        document.body.append(bandeau);
    }
    bandeau.textContent = texte;
}

const effacer = () => document.getElementById(BANDEAU)?.remove();

const PAS_DE_RESEAU = 'MyTBK ne répond pas. Vérifie ta connexion, puis réessaie.';
const EN_PAUSE = 'MyTBK est en cours de mise à jour. Réessaie dans une minute.';
const TROP_VITE = 'Trop de demandes d’un coup. Attends une minute, puis réessaie.';

let dejaDemande = false;

document.addEventListener('livewire:init', () => {
    window.Livewire.interceptRequest(({ onError, onFailure, onResponse }) => {
        onResponse(({ response }) => response.ok && effacer());
        onFailure(({ error }) => {
            if (!enCaisse() && error?.name !== 'AbortError') prevenir(PAS_DE_RESEAU);
        });
        onError(({ response, preventDefault }) => {
            if (enCaisse()) return;
            if (response.status === 419) {
                preventDefault();
                if (dejaDemande) return;
                dejaDemande = true;
                if (window.confirm('Cette page est restée ouverte trop longtemps : ta dernière action n’a pas été prise en compte.\nRecharger la page ?')) {
                    window.location.reload();
                } else {
                    dejaDemande = false;
                }
            } else if ([502, 503, 504].includes(response.status)) {
                preventDefault();
                prevenir(EN_PAUSE);
            } else if (response.status === 429) {
                preventDefault();
                prevenir(TROP_VITE);
            }
        });
    });
});

// Un lien du site touché sans réseau : la page ne change pas, on dit pourquoi.
document.addEventListener('livewire:navigate', () => {
    if (!navigator.onLine && !enCaisse()) prevenir(PAS_DE_RESEAU);
});
window.addEventListener('online', effacer);
