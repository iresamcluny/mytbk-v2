/*
 * Listes repliables (consos, réglages, permissions) : tout se passe dans le
 * navigateur, sans aller-retour avec le serveur.
 *
 * Le parent porte x-data="repliables" ; chaque section est un <x-repli>
 * (resources/views/components/repli.blade.php) qui s'enregistre avec sa clé.
 * La recherche (variable q) déplie tout le temps qu'elle est remplie : on voit
 * les résultats sans avoir à ouvrir les sections. L'état se perd en quittant
 * la page : c'est voulu, une page s'ouvre toujours dans son état par défaut.
 */

/** Minuscules sans accents : « Bière » correspond à « biere ». */
function normaliser(texte) {
    return String(texte ?? '')
        .normalize('NFD')
        .replace(/[̀-ͯ]/g, '')
        .toLowerCase();
}

/** Ce que partagent toutes les listes repliables (voir plus bas pour les ajouts). */
function repliablesDeBase() {
    return {
        q: '',
        // clé de la section => ouverte ?
        etat: {},

        enregistrer(cle, ferme) {
            if (!(cle in this.etat)) this.etat[cle] = !ferme;
        },

        estOuvert(cle) {
            return this.q !== '' || this.etat[cle] !== false;
        },

        basculer(cle) {
            this.etat[cle] = !this.estOuvert(cle);
        },

        toutReplier() {
            Object.keys(this.etat).forEach((cle) => (this.etat[cle] = false));
        },

        toutDeplier() {
            Object.keys(this.etat).forEach((cle) => (this.etat[cle] = true));
        },

        toutEstReplie() {
            const cles = Object.keys(this.etat);
            return cles.length > 0 && cles.every((cle) => this.etat[cle] === false);
        },

        /** Le texte contient tous les mots cherchés (dans n'importe quel ordre). */
        correspond(texte) {
            if (this.q === '') return true;
            const cherche = normaliser(texte);
            return normaliser(this.q)
                .split(/\s+/)
                .filter(Boolean)
                .every((mot) => cherche.includes(mot));
        },

        /** Au moins un des textes correspond (pour cacher une section vide). */
        aUneCorrespondance(textes) {
            return this.q === '' || textes.some((texte) => this.correspond(texte));
        },
    };
}

document.addEventListener('alpine:init', () => {
    window.Alpine.data('repliables', repliablesDeBase);

    /*
     * Cases à cocher d'une propriété Livewire (tableau de codes), rangées par
     * section : compteur « 2 / 5 » et case « Tout » par section.
     * Utilisation : x-data="permissionsParSection('permissionsNiveau')".
     */
    window.Alpine.data('permissionsParSection', (modele) => ({
        ...repliablesDeBase(),

        choix() {
            return this.$wire[modele] ?? [];
        },

        nbCoches(codes) {
            const choisis = this.choix();
            return codes.filter((code) => choisis.includes(code)).length;
        },

        toutCoche(codes) {
            return codes.length > 0 && this.nbCoches(codes) === codes.length;
        },

        partiel(codes) {
            const n = this.nbCoches(codes);
            return n > 0 && n < codes.length;
        },

        basculerSection(codes, coche) {
            const autres = this.choix().filter((code) => !codes.includes(code));
            this.$wire[modele] = coche ? [...autres, ...codes] : autres;
        },
    }));
});
