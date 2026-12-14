/*
 * Mesure d'usage anonyme : on compte les clics sur les liens du menu et sur
 * tout élément marqué data-stat="une-cle". Rien d'autre n'est envoyé (ni
 * personne, ni texte) ; voir App\Domaines\Usage\Usage.
 */

function cle(element) {
    const marque = element.closest('[data-stat]');
    if (marque) {
        return marque.dataset.stat;
    }
    const lien = element.closest('[data-flux-sidebar] a[href]');
    if (lien) {
        // Chemin sans les numéros : « menu:/service/stock » (jamais d'identifiant de personne).
        const chemin = new URL(lien.href, location.origin).pathname.replace(/\/[0-9a-f-]*\d[0-9a-f-]*(?=\/|$)/g, '/n');
        return 'menu:' + chemin.toLowerCase();
    }
    return null;
}

document.addEventListener('click', (evenement) => {
    if (!(evenement.target instanceof Element)) {
        return;
    }
    const valeur = cle(evenement.target);
    const jeton = document.querySelector('meta[name="csrf-token"]')?.content;
    if (!valeur || !jeton) {
        return;
    }
    const donnees = new FormData();
    donnees.append('_token', jeton);
    donnees.append('cles[]', valeur);
    navigator.sendBeacon?.('/usage/clic', donnees);
});
