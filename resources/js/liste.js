/*
 * Liste déroulante du site (remplace le menu natif des <select>).
 *
 * Vue : resources/views/flux/select/variants/default.blade.php, donc tout
 * <flux:select>. Le vrai <select> reste la seule source de vérité : on lit ses
 * options, et choisir une ligne change sa valeur puis envoie « change », comme
 * si la personne avait utilisé le menu natif (wire:model et wire:change
 * n'y voient que du feu).
 *
 * Clavier, comme une liste native : flèches, Début/Fin, Entrée ou Espace pour
 * choisir, Échap pour fermer, une lettre pour sauter à la ligne qui commence
 * ainsi. La liste s'ouvre sous le bouton, ou au-dessus s'il n'y a pas la place.
 */

/** Minuscules sans accents : « é » trouve « Été ». */
function normaliser(texte) {
    return String(texte ?? '')
        .normalize('NFD')
        .replace(/[̀-ͯ]/g, '')
        .toLowerCase();
}

const MARGE = 8; // px gardés entre la liste et le bord de l'écran
const HAUTEUR_MAX = 320; // px : au-delà, la liste défile

document.addEventListener('alpine:init', () => {
    window.Alpine.data('liste', () => ({
        ouvert: false,
        enHaut: false,
        options: [],
        indice: -1, // ligne choisie
        actif: -1, // ligne en surbrillance (clavier ou souris)
        desactive: false,
        invalide: false,
        vide: false,
        frappe: '',
        minuteurFrappe: null,
        observateur: null,
        ecouteurs: null,

        init() {
            const natif = this.$refs.natif;

            this.lire();
            // wire:model pose la valeur juste après nous : on relit une fois la page prête.
            this.$nextTick(() => this.lire());

            // Le serveur a changé les options, ou grisé le champ.
            this.observateur = new MutationObserver(() => this.lire());
            this.observateur.observe(natif, { childList: true, subtree: true, attributes: true, characterData: true });

            natif.addEventListener('change', () => this.lire());
            // Un clic sur le libellé du champ vise le <select> : on renvoie vers le bouton.
            natif.addEventListener('focus', () => this.$refs.bouton.focus());

            const libelle = this.$root.closest('[data-flux-field]')?.querySelector('[data-flux-label]');
            if (libelle) {
                libelle.id ||= this.$id('liste-libelle');
                this.$refs.bouton.setAttribute('aria-labelledby', libelle.id);
            } else if (natif.getAttribute('aria-label')) {
                this.$refs.bouton.setAttribute('aria-label', natif.getAttribute('aria-label'));
            }

            // À partir d'ici la liste remplace le menu natif (voir app.css).
            this.$root.setAttribute('data-prete', '');
        },

        destroy() {
            this.observateur?.disconnect();
            this.fermer();
        },

        /** Recopie l'état du <select> : options, ligne choisie, grisé, en erreur. */
        lire() {
            const natif = this.$refs.natif;
            if (!natif) return;

            this.options = [...natif.options].map((o, i) => ({
                i,
                texte: o.textContent.trim(),
                inactif: o.disabled,
            }));
            this.indice = natif.selectedIndex;
            this.vide = natif.selectedOptions[0]?.classList.contains('placeholder') ?? false;
            this.desactive = natif.disabled;
            this.invalide = natif.hasAttribute('data-invalid');
            if (this.desactive) this.fermer();
        },

        get libelle() {
            return this.options[this.indice]?.texte ?? '';
        },

        basculer() {
            this.ouvert ? this.fermer() : this.ouvrir();
        },

        ouvrir() {
            if (this.ouvert || this.desactive) return;
            this.lire();
            if (this.options.length === 0) return;

            this.actif = this.indice >= 0 ? this.indice : this.voisin(-1, 1);
            this.ouvert = true;

            const panneau = this.$refs.panneau;
            // Au-dessus de tout (jamais coupée par un tableau qui défile).
            if (panneau.showPopover && !panneau.matches(':popover-open')) panneau.showPopover();

            this.$nextTick(() => {
                this.placer();
                this.montrerActif();
            });

            const dehors = (e) => {
                if (!this.$root.contains(e.target)) this.fermer();
            };
            const replacer = (e) => {
                // La liste elle-même défile : rien à faire.
                if (e.target === panneau) return;
                this.placer();
            };
            document.addEventListener('pointerdown', dehors, true);
            window.addEventListener('scroll', replacer, true);
            window.addEventListener('resize', replacer);
            this.ecouteurs = () => {
                document.removeEventListener('pointerdown', dehors, true);
                window.removeEventListener('scroll', replacer, true);
                window.removeEventListener('resize', replacer);
            };
        },

        fermer() {
            if (!this.ouvert) return;
            this.ouvert = false;
            this.ecouteurs?.();
            this.ecouteurs = null;
            const panneau = this.$refs.panneau;
            if (panneau?.hidePopover && panneau.matches(':popover-open')) panneau.hidePopover();
        },

        /** Sous le bouton, ou au-dessus quand le bas de l'écran est trop près. */
        placer() {
            const bouton = this.$refs.bouton.getBoundingClientRect();
            const panneau = this.$refs.panneau;

            // Le bouton est sorti de l'écran (on a fait défiler la page) : on ferme.
            if (bouton.bottom < 0 || bouton.top > window.innerHeight) {
                this.fermer();
                return;
            }

            const dessous = window.innerHeight - bouton.bottom - MARGE;
            const dessus = bouton.top - MARGE;
            const voulue = Math.min(panneau.scrollHeight + 2, HAUTEUR_MAX);
            this.enHaut = dessous < voulue && dessus > dessous;

            const hauteur = Math.max(96, Math.min(voulue, (this.enHaut ? dessus : dessous) - 4));
            const largeur = Math.min(Math.max(bouton.width, panneau.scrollWidth), window.innerWidth - 2 * MARGE);
            const gauche = Math.max(MARGE, Math.min(bouton.left, window.innerWidth - largeur - MARGE));

            panneau.style.maxHeight = `${hauteur}px`;
            panneau.style.minWidth = `${Math.min(bouton.width, window.innerWidth - 2 * MARGE)}px`;
            panneau.style.left = `${gauche}px`;
            panneau.style.top = this.enHaut ? 'auto' : `${bouton.bottom + 4}px`;
            panneau.style.bottom = this.enHaut ? `${window.innerHeight - bouton.top + 4}px` : 'auto';
        },

        montrerActif() {
            this.$refs.panneau.querySelector('[data-actif="true"]')?.scrollIntoView({ block: 'nearest' });
        },

        survoler(i) {
            if (!this.options[i]?.inactif) this.actif = i;
        },

        /** Prochaine ligne utilisable à partir de `depuis`, dans le sens donné (-1 si aucune). */
        voisin(depuis, sens) {
            for (let i = depuis + sens; i >= 0 && i < this.options.length; i += sens) {
                if (!this.options[i].inactif) return i;
            }
            return -1;
        },

        aller(i) {
            if (i < 0) return;
            if (this.ouvert) {
                this.actif = i;
                this.$nextTick(() => this.montrerActif());
            } else {
                // Liste fermée : les flèches changent la valeur, comme un menu natif.
                this.choisir(i);
            }
        },

        choisir(i) {
            const natif = this.$refs.natif;
            const option = this.options[i];
            if (!option || option.inactif) return;

            this.fermer();
            if (natif.selectedIndex === i) return;

            natif.selectedIndex = i;
            this.indice = i;
            this.vide = false;
            // Livewire (wire:model, wire:change) écoute ces deux évènements.
            natif.dispatchEvent(new Event('input', { bubbles: true }));
            natif.dispatchEvent(new Event('change', { bubbles: true }));
        },

        touche(e) {
            if (this.desactive || e.ctrlKey || e.metaKey || e.altKey) return;
            const courant = this.ouvert ? this.actif : this.indice;

            switch (e.key) {
                case 'ArrowDown':
                case 'ArrowUp': {
                    e.preventDefault();
                    if (!this.ouvert && this.indice < 0) {
                        this.ouvrir();
                        return;
                    }
                    this.aller(this.voisin(courant, e.key === 'ArrowDown' ? 1 : -1));
                    return;
                }
                case 'Home':
                    e.preventDefault();
                    this.aller(this.voisin(-1, 1));
                    return;
                case 'End':
                    e.preventDefault();
                    this.aller(this.voisin(this.options.length, -1));
                    return;
                case 'Enter':
                case ' ':
                    // Espace pendant une frappe (« compte a… ») fait partie du mot cherché.
                    if (e.key === ' ' && this.frappe !== '') break;
                    e.preventDefault();
                    this.ouvert ? this.choisir(this.actif) : this.ouvrir();
                    return;
                case 'Escape':
                    if (this.ouvert) {
                        e.preventDefault();
                        e.stopPropagation();
                        this.fermer();
                    }
                    return;
                case 'Tab':
                    this.fermer();
                    return;
            }

            // Une lettre ou un chiffre : sauter à la ligne qui commence ainsi.
            if (e.key.length === 1) {
                e.preventDefault();
                this.chercher(e.key);
            }
        },

        chercher(caractere) {
            clearTimeout(this.minuteurFrappe);
            this.frappe += normaliser(caractere);
            this.minuteurFrappe = setTimeout(() => (this.frappe = ''), 700);

            const courant = this.ouvert ? this.actif : this.indice;
            // La même lettre répétée (« c », « c ») passe d'une ligne en « c » à la suivante.
            const repetee = [...this.frappe].every((c) => c === this.frappe[0]);
            const cherche = repetee ? this.frappe[0] : this.frappe;
            const convient = (o) => !o.inactif && normaliser(o.texte).startsWith(cherche);
            // Un mot en cours de frappe peut rester sur la ligne courante ; une lettre seule avance.
            const depart = Math.max(repetee ? courant + 1 : courant, 0);
            const trouve = this.options.slice(depart).find(convient) ?? this.options.find(convient);
            if (trouve) this.aller(trouve.i);
        },
    }));
});

/*
 * Après chaque réponse du serveur, wire:model peut avoir changé la valeur d'un
 * <select> sans prévenir (aucun évènement) : toutes les listes se relisent.
 */
document.addEventListener('livewire:init', () => {
    const relire = () => requestAnimationFrame(() => window.dispatchEvent(new CustomEvent('listes-relire')));
    window.Livewire.hook('commit', ({ succeed }) => succeed(() => queueMicrotask(relire)));
    document.addEventListener('livewire:navigated', relire);
});
