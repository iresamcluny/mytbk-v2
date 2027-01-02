// La fam's 156 s'écrit avec la police Kremlin (classe « fams-156 » d'app.css).
// Même règle que App\Domaines\Annuaire\Fams156::phrase, pour les noms écrits
// par le navigateur (caisse hors ligne) : x-nom-pg="texte" remplace x-text.
// Le texte est posé en nœuds de texte : aucun HTML venu d'un nom ne passe.
const DANS_UNE_PHRASE = /(?<![\p{L}\p{N}])((?:\d+ ?- ?)*)156(?=(?: ?- ?\d+)* \p{L}{1,4}\d{2,3}(?!\d))/gu;

export function morceaux(texte) {
    const liste = [];
    let place = 0;
    for (const trouve of texte.matchAll(DANS_UNE_PHRASE)) {
        const debut = trouve.index + trouve[1].length;
        liste.push([texte.slice(place, debut), false], ['156', true]);
        place = debut + 3;
    }
    liste.push([texte.slice(place), false]);
    return liste.filter(([morceau]) => morceau !== '');
}

document.addEventListener('alpine:init', () => {
    window.Alpine.directive('nom-pg', (element, { expression }, { effect, evaluateLater }) => {
        const lire = evaluateLater(expression);
        effect(() =>
            lire((texte) => {
                element.replaceChildren(
                    ...morceaux(String(texte ?? '')).map(([morceau, fams]) => {
                        if (!fams) return document.createTextNode(morceau);
                        const span = document.createElement('span');
                        span.className = 'fams-156';
                        span.textContent = morceau;
                        return span;
                    }),
                );
            }),
        );
    });
});
