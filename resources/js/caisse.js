/*
 * Écran caisse (§ 7.1) : le panier et le clavier, dans le navigateur.
 *
 * Pourquoi ici et pas en PHP : chaque appui sur une tuile doit être
 * instantané, sans aller-retour avec le serveur. Le serveur ne fait confiance
 * à rien de ce qui vient d'ici : il relit les consos, les prix et les droits
 * au moment de buquer (App\Livewire\Caisse\EcranDeBuquage).
 *
 * Le parcours au clavier :
 *   buque ou fam's → Entrée → F1…F12 (ou lettres + Entrée) → Entrée → PIN.
 *   « 12 » puis une tuile : 12 fois la conso.   + / − : la dernière ligne.
 *   Échap : efface la recherche, puis vide le panier, puis retire le client.
 *   Ctrl+Z : rétablit le panier après « Vider », un ✕ ou « Comme d'habitude ».
 *
 * Réseau coupé : la caisse continue avec horsligne.js, mêlé à ce composant.
 */

import { COUPURE, modeHorsLigne } from './horsligne';

/** Accesseurs compris (un « ... » les figerait à leur valeur du moment). */
function meler(composant, ...ajouts) {
    for (const ajout of ajouts) Object.defineProperties(composant, Object.getOwnPropertyDescriptors(ajout));
    return composant;
}

/** Identifiant unique d'une opération (anti double envoi, § 7.6). */
function nouvelIdentifiant() {
    if (window.crypto?.randomUUID) {
        return window.crypto.randomUUID();
    }
    // Navigateur sans randomUUID (page servie en http) : UUID v4 à la main.
    const octets = window.crypto.getRandomValues(new Uint8Array(16));
    octets[6] = (octets[6] & 0x0f) | 0x40;
    octets[8] = (octets[8] & 0x3f) | 0x80;
    const hex = [...octets].map((o) => o.toString(16).padStart(2, '0')).join('');
    return `${hex.slice(0, 8)}-${hex.slice(8, 12)}-${hex.slice(12, 16)}-${hex.slice(16, 20)}-${hex.slice(20)}`;
}

/** 1250 → « 12,50 € », -450 → « −4,50 € » (comme Montant::formater en PHP). */
export function formaterMontant(centimes) {
    const signe = centimes < 0 ? '−' : '';
    const absolu = Math.abs(centimes);
    const euros = Math.floor(absolu / 100).toLocaleString('fr-FR');
    return `${signe}${euros},${String(absolu % 100).padStart(2, '0')} €`;
}

function normaliser(texte) {
    return texte.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().trim();
}

/*
 * Le panier en cours, gardé hors du composant. Quand une conso ou un prix change
 * pendant le service, la page reçoit la nouvelle carte et le composant repart de
 * zéro : sans cette mémoire, le panier du serveur disparaissait sans un mot.
 */
const memoire = { bar: null, panier: [], total: 0, uuid: null, precedent: null };

// Quitter la page abandonne le panier, comme avant : il ne revient pas plus tard, pour un autre client.
document.addEventListener('livewire:navigating', () => (memoire.bar = null));

document.addEventListener('alpine:init', () => {
    window.Alpine.data('caisse', ({ bar = null, produits, pinRequis, decouvert, longueurPin, repro = {}, horsLigne = null }) => meler({
        nouvelIdentifiant,

        produits: Object.fromEntries(produits.map((p) => [p.id, p])),
        ordre: produits.map((p) => p.id),
        pinRequis,
        longueurPin,
        decouvert,

        // Repro rapide : format × couleur × recto/verso, puis quantité (domaine Repro).
        repro,
        reproChoix: { format: 'a4', couleur: 'nb', faces: 'recto', qte: 1 },

        groupe: 'tout',
        sousGroupe: null,
        filtre: '',
        panier: [],
        multiplicateur: '',
        // Le total du panier a bougé tout seul (prix changé, conso retirée) : le panier le dit.
        carteChangee: false,
        uuid: nouvelIdentifiant(),
        envoi: false,
        surligne: 0,
        panierOuvert: false,
        // Glisser au pouce : la feuille du panier se ferme vers le bas, la barre du bas l'ouvre vers le haut.
        departGlisse: null,
        debutGlisse(e) {
            this.departGlisse = e.touches[0].clientY;
        },
        finGlisse(e, ouvrir) {
            if (this.departGlisse === null) return;
            const dy = e.changedTouches[0].clientY - this.departGlisse;
            this.departGlisse = null;
            if (ouvrir && dy < -30) this.panierOuvert = true;
            if (!ouvrir && dy > 30) this.panierOuvert = false;
        },
        // Le champ de recherche du client a la main (clavier ouvert sur téléphone).
        rechercheOuverte: false,
        /** La liste des noms : fermée par un appui à côté, rouverte en revenant au champ. */
        listeOuverte: true,
        refusRecent: null,

        // PIN (PC du bar)
        pinOuvert: false,
        percussionOuverte: false,
        futVide: null,
        futVideSuivant: false,
        pinEnAttente: null,
        pin: '',
        pinPour: 'buquage',
        secoue: false,

        /** Rejoue une courte animation CSS sur un élément (pas à son premier affichage). */
        rejouer(element, classe) {
            if (!element._vu) {
                element._vu = true;
                return;
            }
            element.classList.remove(classe);
            void element.offsetWidth;
            element.classList.add(classe);
        },

        // Le panier d'avant le dernier « Vider », ✕ ou « Comme d'habitude »
        precedent: null,
        minuteurPrecedent: null,
        minuteurSimulation: null,

        // Annulation encadrée
        aAnnuler: null,
        motif: '',

        // Bouton « Annuler » des premières secondes
        finAnnulation: 0,
        maintenant: Date.now(),
        minuteur: null,

        init() {
            // Android : fermer le clavier par le geste retour laisse le champ
            // actif. On le quitte quand le clavier se ferme (la fenêtre
            // regagne nettement de la hauteur), pour rendre la main à la page.
            let hauteurAvant = window.visualViewport?.height ?? window.innerHeight;
            const surRedimensionnement = () => {
                const hauteur = window.visualViewport?.height ?? window.innerHeight;
                const clavierFerme = hauteur - hauteurAvant > 120;
                hauteurAvant = hauteur;
                const champ = document.activeElement;
                if (clavierFerme && !window.matchMedia('(pointer: fine)').matches && champ?.matches?.('input, textarea') && this.$el.contains(champ)) {
                    champ.blur();
                }
            };
            window.visualViewport?.addEventListener('resize', surRedimensionnement);
            this.reprendreLePanier(bar);
            this.$watch('$wire.dernier', (dernier) => {
                if (!dernier) {
                    this.finAnnulation = 0;
                    return;
                }
                this.finAnnulation = Date.now() + dernier.secondes * 1000;
                clearInterval(this.minuteur);
                this.minuteur = setInterval(() => {
                    this.maintenant = Date.now();
                    if (this.maintenant >= this.finAnnulation) {
                        clearInterval(this.minuteur);
                    }
                }, 100);
            });
            // L'alcoolémie « si servi » suit le panier et le client (§ 2.7).
            this.$watch('panier', () => {
                Object.assign(memoire, { panier: this.panier.map((l) => ({ ...l })), total: this.total });
                if (this.panier.length === 0) this.carteChangee = false;
                this.simuler();
            });
            this.$watch('uuid', (uuid) => (memoire.uuid = uuid));
            this.$watch('precedent', (precedent) => (memoire.precedent = precedent?.map((l) => ({ ...l })) ?? null));
            this.$watch(() => this.$wire.client?.id ?? null, () => {
                // Le champ de recherche disparaît (avec son focus) quand un client est choisi :
                // son « blur » ne part pas, la barre du panier resterait cachée.
                this.rechercheOuverte = false;
                this.simuler();
            });
            this.$nextTick(() => this.focusRecherche());
            this.demarrerHorsLigne();
        },

        /**
         * La carte a changé pendant qu'un panier était ouvert : on le reprend avec les
         * consos encore en vente, aux nouveaux prix, et on prévient si le total a bougé.
         */
        reprendreLePanier(bar) {
            if (memoire.bar === bar && memoire.panier.length > 0) {
                const avant = memoire.total;
                this.panier = memoire.panier.filter((l) => this.produits[l.id]).map((l) => ({ ...l }));
                this.uuid = memoire.uuid ?? this.uuid;
                this.carteChangee = this.total !== avant;
            }
            // Un panier vidé juste avant reste à « Rétablir ».
            if (memoire.bar === bar && memoire.precedent) {
                this.precedent = memoire.precedent.filter((l) => this.produits[l.id]);
                this.minuteurPrecedent = setTimeout(() => (this.precedent = null), 15000);
            }
            Object.assign(memoire, { bar, panier: this.panier.map((l) => ({ ...l })), total: this.total, uuid: this.uuid });
        },

        // --- Lecture ---------------------------------------------------------

        get client() {
            if (this.horsLigne) {
                return this.clientLocalId === null ? null : this.ficheLocale(this.clientLocalId);
            }
            return this.$wire.client;
        },

        get lignes() {
            return this.panier.map((l) => ({ ...l, produit: this.produits[l.id] }));
        },

        get nombreArticles() {
            return this.panier.reduce((n, l) => n + l.qte, 0);
        },

        get total() {
            return this.panier.reduce((t, l) => t + l.qte * this.produits[l.id].prix, 0);
        },

        get soldeApres() {
            return this.client ? this.client.solde - this.total : null;
        },

        get soldeInsuffisant() {
            return this.soldeApres !== null && this.soldeApres < -this.decouvert;
        },

        get annulationPossible() {
            return this.finAnnulation > this.maintenant;
        },

        /** Part restante du délai d'annulation, de 1 à 0 (pour l'anneau). */
        get resteAnnulation() {
            const duree = (this.$wire.dernier?.secondes ?? 10) * 1000;
            return Math.max(0, (this.finAnnulation - this.maintenant) / duree);
        },

        montant(centimes) {
            return formaterMontant(centimes);
        },

        quantite(id) {
            return this.panier.filter((l) => l.id === id).reduce((n, l) => n + l.qte, 0);
        },

        refuse(id) {
            return this.client !== null && !this.client.avecAlcool && this.produits[id].alcool;
        },

        visible(id) {
            const p = this.produits[id];
            if (this.filtre !== '') {
                return p.mots.includes(normaliser(this.filtre));
            }
            if (this.groupe === 'favoris') {
                return p.favori;
            }
            if (this.groupe === 'tout') {
                return true;
            }
            return p.groupes.includes(this.sousGroupe ?? this.groupe);
        },

        // --- Panier ------------------------------------------------------------

        /** La ligne de la grille Repro choisie (null si elle n'est pas vendue). */
        reproLigne() {
            const c = this.reproChoix;
            return this.repro[`${c.format}-${c.couleur}-${c.faces}`] ?? null;
        },

        reproTotal() {
            return (this.reproLigne()?.prix ?? 0) * this.reproChoix.qte;
        },

        reproQte(delta) {
            this.reproChoix.qte = Math.min(999, Math.max(1, this.reproChoix.qte + delta));
        },

        /** Ajoute la quantité choisie (feuilles) ou une option (une pièce) au panier. */
        reproAjouter(cle = null) {
            const ligne = cle ? this.repro[cle] : this.reproLigne();
            if (!ligne || !this.produits[ligne.id]) return;
            const qte = cle ? 1 : this.reproChoix.qte;
            const existante = this.panier.find((l) => l.id === ligne.id);
            if (existante) {
                existante.qte += qte;
            } else {
                this.panier.push({ id: ligne.id, qte });
            }
            if (!cle) this.reproChoix.qte = 1;
            navigator.vibrate?.(8);
        },

        ajouter(id) {
            if (this.refuse(id)) {
                this.refusRecent = id;
                setTimeout(() => (this.refusRecent = null), 1600);
                return;
            }
            const qte = Math.max(1, parseInt(this.multiplicateur || '1', 10));
            this.multiplicateur = '';
            const ligne = this.panier.find((l) => l.id === id);
            if (ligne) {
                ligne.qte += qte;
            } else {
                this.panier.push({ id, qte });
            }
            navigator.vibrate?.(8);
        },

        plus(index) {
            this.panier[index].qte++;
        },

        fixerQuantite(index, saisie) {
            if (!this.panier[index]) return;
            const n = parseInt(String(saisie).replace(/\D/g, ''), 10);
            if (!Number.isFinite(n) || n < 1) {
                if (n === 0) this.retirer(index);
                return;
            }
            this.panier[index].qte = Math.min(999, n);
        },

        moins(index) {
            if (this.panier[index].qte > 1) {
                this.panier[index].qte--;
            } else {
                this.retirer(index);
            }
        },

        retirer(index) {
            this.memoriser();
            this.panier.splice(index, 1);
        },

        vider() {
            this.memoriser();
            this.panier = [];
            this.multiplicateur = '';
            this.panierOuvert = false;
        },

        commeDHabitude() {
            this.memoriser();
            this.panier = (this.client?.habitude ?? []).map((l) => ({ ...l }));
        },

        /** Garde le panier actuel pendant 15 s, pour « Rétablir ». */
        memoriser() {
            if (this.panier.length === 0) return;
            this.precedent = this.panier.map((l) => ({ ...l }));
            clearTimeout(this.minuteurPrecedent);
            this.minuteurPrecedent = setTimeout(() => (this.precedent = null), 15000);
        },

        retablir() {
            if (!this.precedent) return;
            this.panier = this.precedent;
            this.precedent = null;
            clearTimeout(this.minuteurPrecedent);
        },

        // --- Client ------------------------------------------------------------

        async choisir(id) {
            await this.$wire.choisirClient(id);
            this.surligne = 0;
            this.fermerClavier();
            this.$nextTick(() => this.focusFiltre());
        },

        async choisirDepuisRecherche() {
            await this.$wire.choisirParRecherche(this.$refs.recherche.value, this.surligne);
            this.surligne = 0;
            if (this.client) this.fermerClavier();
            this.$nextTick(() => (this.client ? this.focusFiltre() : this.focusRecherche()));
        },

        async retirerClient() {
            if (this.horsLigne) {
                this.clientLocalId = null;
                return;
            }
            await this.$wire.retirerClient();
            this.$nextTick(() => this.focusRecherche());
        },

        // --- Buquer --------------------------------------------------------------

        valider() {
            if (this.envoi || this.panier.length === 0) {
                return;
            }
            if (this.horsLigne) {
                this.buquerHorsLigne();
                return;
            }
            if (!this.client) {
                // « Client ? » : on remonte à la recherche et on ouvre le clavier,
                // aussi sur téléphone (le geste du doigt l'autorise ici).
                this.ouvrirRecherche();
                this.$wire.set('message', { type: 'alerte', texte: 'Choisis d’abord le client.', id: nouvelIdentifiant() });
                return;
            }
            if (this.pinRequis) {
                this.ouvrirPin('buquage');
            } else {
                this.envoyer(null);
            }
        },

        /**
         * Lance une demande au serveur, caisse occupée pendant ce temps. Si le serveur répond
         * par une erreur, la caisse ne reste pas figée : elle le dit, et on peut réessayer
         * (le panier garde son identifiant, un buquage ne compte jamais deux fois).
         */
        async demander(action) {
            this.envoi = true;
            try {
                return await action();
            } catch {
                this.$wire.set('message', {
                    type: 'erreur',
                    texte: 'Le serveur a répondu par une erreur. Réessaie : un buquage ne sera jamais compté deux fois.',
                    id: nouvelIdentifiant(),
                });
                return 'erreur';
            } finally {
                this.envoi = false;
            }
        },

        async envoyer(pin, percussion = null) {
            const [client, total] = [this.client?.id, this.total];
            const resultat = await this.demander(() => this.appelOuCoupure(() => this.$wire.buquer(this.panier, this.uuid, pin, percussion)));

            if (resultat === COUPURE) {
                this.couper();
                this.fermerPin();
                await this.buquerHorsLigne({ incertaine: true });
                return;
            }

            if (resultat === 'percussion') {
                // Un fût n'est pas percuté et il en reste : on demande au serveur de valider.
                this.pinEnAttente = pin;
                this.fermerPin();
                this.percussionOuverte = true;
                return;
            }

            if (resultat === 'ok') {
                // La copie hors ligne suit, sans attendre qu'elle soit reprise.
                const compte = this.copie?.comptes.find((c) => c.i === client);
                if (compte) compte.s -= total;
                this.panier = [];
                this.multiplicateur = '';
                this.panierOuvert = false;
                this.precedent = null;
                this.uuid = nouvelIdentifiant();
                this.fermerPin();
                this.$nextTick(() => this.focusRecherche());
            } else if (resultat === 'pin') {
                this.erreurPin();
            } else {
                // La vente d'avant était passée : la suivante a son propre identifiant.
                if (resultat === 'deja') this.uuid = nouvelIdentifiant();
                this.fermerPin();
            }
        },

        /** Clic sur la jauge d'un fût : propose « fût vide » (et percuter le suivant). */
        demanderFutVide(id, nom, reserve) {
            this.futVide = { id, nom, reserve };
        },

        /** Confirme « fût vide » ; au PC du bar le serveur tape son PIN d'abord. */
        confirmerFutVide(percuterLeSuivant) {
            this.futVideSuivant = percuterLeSuivant;
            if (this.pinRequis) {
                this.ouvrirPin('fut');
            } else {
                this.envoyerFutVide(null);
            }
        },

        async envoyerFutVide(pin) {
            const resultat = await this.demander(() => this.$wire.declarerFutVide(this.futVide.id, this.futVideSuivant, pin));

            if (resultat === 'pin') {
                this.erreurPin();
                return;
            }
            this.fermerPin();
            this.futVide = null;
        },

        /** Réponse à la proposition de percussion : 'oui', 'non', ou null pour revenir au panier. */
        repondrePercussion(reponse) {
            this.percussionOuverte = false;
            const pin = this.pinEnAttente;
            this.pinEnAttente = null;
            if (reponse !== null) {
                this.envoyer(pin, reponse);
            }
        },

        // --- PIN -----------------------------------------------------------------

        ouvrirPin(pour) {
            this.pinPour = pour;
            this.pin = '';
            this.pinOuvert = true;
        },

        fermerPin() {
            this.pinOuvert = false;
            this.pin = '';
        },

        erreurPin() {
            this.pin = '';
            this.secoue = true;
            navigator.vibrate?.([30, 40, 30]);
            setTimeout(() => (this.secoue = false), 450);
        },

        chiffre(c) {
            if (this.envoi || this.pin.length >= this.longueurPin) {
                return;
            }
            this.pin += c;
            if (this.pin.length === this.longueurPin) {
                // Tous les chiffres suffisent : pas besoin d'appuyer sur Entrée.
                if (this.pinPour === 'buquage') {
                    this.envoyer(this.pin);
                } else if (this.pinPour === 'fut') {
                    this.envoyerFutVide(this.pin);
                } else if (this.pinPour === 'annulation') {
                    this.envoyerAnnulation(this.pin);
                } else {
                    this.envoyerZockage(this.pinPour, this.pin);
                }
            }
        },

        effacerChiffre() {
            this.pin = this.pin.slice(0, -1);
        },

        // --- Alcoolémie estimée et zockage (§ 2.7) -----------------------------------

        /** Demande au serveur le taux estimé avec le panier (au plus une fois par 250 ms). */
        simuler() {
            clearTimeout(this.minuteurSimulation);
            if (this.horsLigne) return;
            this.minuteurSimulation = setTimeout(() => {
                const avecAlcool = this.panier.some((l) => this.produits[l.id]?.alcool);
                const simule = this.client?.alcoolemie?.picSiServi != null;
                if (this.client && (avecAlcool || simule)) {
                    this.$wire.simulerPanier(this.panier);
                }
            }, 250);
        },

        zocker() {
            this.pinRequis ? this.ouvrirPin('zockage') : this.envoyerZockage('zockage', null);
        },

        finZockage() {
            this.pinRequis ? this.ouvrirPin('fin-zockage') : this.envoyerZockage('fin-zockage', null);
        },

        async envoyerZockage(pour, pin) {
            const resultat = await this.demander(() => (pour === 'zockage' ? this.$wire.zockerAlcool(pin) : this.$wire.annulerZockage(pin)));
            if (resultat === 'pin') {
                this.erreurPin();
                return;
            }
            this.fermerPin();
            if (resultat === 'ok' && pour === 'zockage') {
                // Plus d'alcool pour ce client : on le retire du panier.
                this.panier = this.panier.filter((l) => !this.produits[l.id].alcool);
            }
        },

        // --- Annulation encadrée -----------------------------------------------------

        choisirAAnnuler(id, texte) {
            this.aAnnuler = { id, texte };
            this.motif = '';
            this.$nextTick(() => this.$refs.motif?.focus());
        },

        confirmerAnnulation() {
            if (this.motif.trim() === '') {
                this.$refs.motif?.focus();
                this.secoue = true;
                setTimeout(() => (this.secoue = false), 450);
                return;
            }
            this.pinRequis ? this.ouvrirPin('annulation') : this.envoyerAnnulation(null);
        },

        async envoyerAnnulation(pin) {
            const resultat = await this.demander(() => this.$wire.annulerBuquage(this.aAnnuler.id, this.motif, pin));
            if (resultat === 'pin') {
                this.erreurPin();
                return;
            }
            this.fermerPin();
            if (resultat === 'ok') {
                this.aAnnuler = null;
                this.motif = '';
            }
        },

        // --- Clavier -------------------------------------------------------------------

        focusRecherche() {
            // Sur téléphone, on n'ouvre pas le clavier tout seul (à l'ouverture,
            // après un buquage) : on touche la recherche quand on en a besoin.
            if (window.matchMedia('(pointer: fine)').matches) {
                this.$refs.recherche?.focus();
            }
        },

        surTelephone() {
            return !window.matchMedia('(min-width: 1024px)').matches;
        },

        ouvrirRecherche() {
            const champ = this.$refs.recherche;
            if (!champ) return;
            champ.focus({ preventScroll: true });
            window.scrollTo({ top: 0, behavior: 'smooth' });
        },

        /** Téléphone : le client est choisi, on range le clavier. */
        fermerClavier() {
            const champ = document.activeElement;
            if (!window.matchMedia('(pointer: fine)').matches && champ?.matches?.('input, textarea') && this.$root.contains(champ)) {
                champ.blur();
            }
        },

        focusFiltre() {
            if (window.matchMedia('(pointer: fine)').matches) {
                this.$refs.filtre?.focus();
            }
        },

        echap() {
            if (this.futVide && !this.pinOuvert) return (this.futVide = null);
            if (this.secoursOuvert) return (this.secoursOuvert = false);
            if (this.percussionOuverte) return this.repondrePercussion(null);
            if (this.pinOuvert) return this.fermerPin();
            if (this.aAnnuler) return (this.aAnnuler = null);
            if (this.$wire.voirRecents && !this.horsLigne) return this.$wire.set('voirRecents', false);
            if (this.panierOuvert) return (this.panierOuvert = false);
            if (this.filtre !== '' || this.multiplicateur !== '') {
                this.filtre = '';
                this.multiplicateur = '';
                return;
            }
            if (this.panier.length > 0) return this.vider();
            if (this.client) return this.retirerClient();
            if (this.horsLigne) return (this.rechercheLocale = '');
            this.$wire.set('recherche', '');
            this.focusRecherche();
        },

        touche(e) {
            const k = e.key;

            if (this.pinOuvert) {
                if (/^\d$/.test(k)) this.chiffre(k);
                else if (k === 'Backspace') this.effacerChiffre();
                else if (k === 'Escape') this.fermerPin();
                else return;
                e.preventDefault();
                return;
            }

            if (k === 'Escape') {
                e.preventDefault();
                return this.echap();
            }

            // Dans un champ qui contient du texte, Ctrl+Z reste celui du champ. Le champ vide du filtre
            // (où le clavier se trouve dès qu'un client est choisi) ne doit pas bloquer « Rétablir ».
            const champRempli = e.target.matches('input, textarea') && e.target.value !== '';
            if ((e.ctrlKey || e.metaKey) && k.toLowerCase() === 'z' && this.precedent && !champRempli) {
                e.preventDefault();
                return this.retablir();
            }

            // F1 à F12 : la conso réglée sur cette touche (§ 8).
            if (/^F([1-9]|1[0-2])$/.test(k)) {
                e.preventDefault();
                const id = this.ordre.find((i) => this.produits[i].touche === k);
                if (id) this.ajouter(id);
                return;
            }

            if (e.ctrlKey || e.metaKey || e.altKey) return;

            const cible = e.target;
            if (cible === this.$refs.motif) {
                if (k === 'Enter') {
                    e.preventDefault();
                    this.confirmerAnnulation();
                }
                return;
            }

            // Sans réseau, la recherche du client a son propre champ (Entrée : le premier nom).
            if (this.horsLigne && cible === this.$refs.rechercheLocale) {
                if (k === 'Enter') {
                    e.preventDefault();
                    const premier = this.resultatsLocaux[0];
                    if (premier) this.choisirLocal(premier.id);
                }
                return;
            }

            const dansRecherche = cible === this.$refs.recherche;
            const dansFiltre = cible === this.$refs.filtre;
            const dansUnChamp = cible.matches('input, textarea, select');

            // Étape 1 : trouver le client.
            if (!this.client) {
                if (dansRecherche && (k === 'ArrowDown' || k === 'ArrowUp')) {
                    e.preventDefault();
                    const n = this.$root.querySelectorAll('[data-resultat]').length;
                    this.surligne = n === 0 ? 0 : (this.surligne + (k === 'ArrowDown' ? 1 : n - 1)) % n;
                    return;
                }
                if (k === 'Enter') {
                    e.preventDefault();
                    if (!this.horsLigne && this.$refs.recherche.value.trim() !== '') this.choisirDepuisRecherche();
                    else if (this.panier.length > 0) this.valider();
                    return;
                }
                if (!dansUnChamp && k.length === 1) this.focusRecherche();
                return;
            }

            // Étape 2 : le panier.
            if (k === 'Enter') {
                e.preventDefault();
                if (this.filtre !== '') {
                    const id = this.ordre.find((i) => this.visible(i) && !this.refuse(i));
                    if (id) this.ajouter(id);
                    this.filtre = '';
                } else {
                    this.valider();
                }
                return;
            }

            const filtreVide = !dansFiltre || this.filtre === '';
            if (/^\d$/.test(k) && (!dansUnChamp || (dansFiltre && filtreVide))) {
                e.preventDefault();
                this.multiplicateur = (this.multiplicateur + k).slice(0, 3);
                return;
            }
            if ((k === '+' || k === '-') && (!dansUnChamp || (dansFiltre && filtreVide)) && this.panier.length > 0) {
                e.preventDefault();
                k === '+' ? this.plus(this.panier.length - 1) : this.moins(this.panier.length - 1);
                return;
            }
            if (!dansUnChamp && k.length === 1) this.focusFiltre();
        },
    }, modeHorsLigne(horsLigne)));
});

/*
 * Écran caisse refusé par le serveur (403) : le PC a été retiré, ou le mode
 * service s'est arrêté après une période d'inactivité. Au lieu d'une fenêtre
 * d'erreur, on recharge la page : le site renvoie alors au bon endroit
 * (enregistrement du PC, ou mode PG avec un message).
 */
document.addEventListener('livewire:init', () => {
    window.Livewire.interceptRequest(({ onError, onFailure }) => {
        const enCaisse = () => document.querySelector('[data-test="ecran-caisse"]') !== null;
        const coupure = () => window.dispatchEvent(new CustomEvent('mytbk:reseau-coupe'));
        // La demande n'est pas arrivée : la caisse passe hors ligne.
        onFailure(() => enCaisse() && coupure());
        onError(({ response, preventDefault }) => {
            if (!enCaisse()) return;
            // 419 : la session a expiré (longue coupure). Les ventes gardées sont sur le disque.
            if (response.status === 403 || response.status === 419) {
                preventDefault();
                window.location.reload();
            } else if ([502, 503, 504].includes(response.status)) {
                preventDefault();
                coupure();
            } else if (response.status >= 500) {
                // Pas de fenêtre d'erreur par-dessus la caisse : elle affiche son propre message (voir demander()).
                preventDefault();
            }
        });
    });
});
