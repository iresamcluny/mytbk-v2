/*
 * « Ma Biaude » (écran Livewire\Biaude\Configurateur).
 *
 * Ici, seulement la page : les bulles, les champs, les apparences enregistrées.
 * Le reste est dans resources/js/biaude/ : tissus.js, habits.js, blasons.js
 * rubans.js, drapeaux.js (dessin), geometrie.js, coutures.js, galons.js, patchs.js (pièces cousues), scene.js (3D
 * et gestes), zones.js, matieres.js, patron.js (manche dépliée), serveur.js, polices.js,
 * et les page-….js : les morceaux de cette page (bulles, partage, historique…).
 * mannequin.js et abbaye.js : le mode Admirer.
 * La 3D pèse lourd : elle n'est téléchargée qu'à l'ouverture de cette page.
 */
import { aUnBlason, lireLeBlason } from './biaude/blasons';
import * as habits from './biaude/habits';
import { pageAdmirer } from './biaude/page-admirer';
import { pageDepart } from './biaude/page-depart';
import { pageGalons } from './biaude/page-galons';
import { pageHistorique } from './biaude/page-historique';
import { manchesGrises, pageManches } from './biaude/page-manches';
import { pageOnglets } from './biaude/page-onglets';
import { pagePartage } from './biaude/page-partage';
import { pagePatchs } from './biaude/page-patchs';
import { pagePhoto } from './biaude/page-photo';
import { pageRaccourcis } from './biaude/page-raccourcis';
import { pageZagrisoscope } from './biaude/page-zagrisoscope';
import { pageZones, zonesGrises } from './biaude/page-zones';
import * as local from './biaude/sauvegardes';
import * as serveur from './biaude/serveur';
import * as tissus from './biaude/tissus';

const COTES = ['gauche', 'droit'];
const POCHES = { haut_gauche: 'haut gauche', haut_droite: 'haut droite', bas_gauche: 'bas gauche', bas_droite: 'bas droite' };

/** Les pièces du dos : leur image peut avoir un exemple sur le serveur. */
const PIECES_DU_DOS = ['zados', 'col', 'rallonge'];
const PIECES_AVEC_EXEMPLE = [...PIECES_DU_DOS, 'poche_bas_gauche', 'poche_bas_droite'];
const PIECES_EN_IMAGE = [
    ...PIECES_DU_DOS,
    ...COTES.map((c) => `fanal_${c}`),
    ...Object.keys(POCHES).map((p) => `poche_${p}`),
    ...Object.keys(tissus.TAILLES).filter((nom) => nom.startsWith('zone_')),
];

const TITRES = {
    moutarde: 'Moutarde',
    zados: 'Zados',
    gris: 'Remplir le gris',
    col: 'Col de prom’s',
    rallonge: 'Rallonge',
    fanaux: 'Fanals',
    bande: 'Bande',
    manches: 'Manches',
    poches: 'Poches',
    galons: 'Galons',
    patchs: 'Patchs et pins',
    sauvegardes: 'Apparences',
};

/** Sur la biaude, on survole et on choisit une pièce précise. */
const NOMS_DES_PIECES = {
    fanal_gauche: 'Fanal gauche',
    fanal_droit: 'Fanal droit',
    manche_gauche: 'Manche gauche',
    manche_droite: 'Manche droite',
    revers: 'Bande',
    ...Object.fromEntries(Object.entries(POCHES).map(([cle, nom]) => [`poche_${cle}`, `Poche ${nom}`])),
};

const fanauxDeDepart = (portes) => ({
    portes,
    bouts: false,
    gauche: { taille: 60, position: 0, rotation: 0 },
    droit: { taille: 60, position: 0, rotation: 0 },
});
const pochesDeDepart = () => ({
    droite: false,
    blason: 'bande', // « comme ma bande »
    cadrages: Object.fromEntries(Object.keys(POCHES).map((poche) => [poche, 'remplir'])),
});

/** L'image d'exemple déposée sur le serveur : on enregistre ce mot plutôt que l'image. */
const EXEMPLE = 'exemple';

/** Le temps que la bulle s'en aille (animation biaude-part), en millisecondes. */
const DUREE_DU_DEPART = 180;

/** L'air entre la biaude et les bords ou les boutons, en pixels. */
const AIR = 12;

function sansMouvement() {
    const choix = document.documentElement.dataset.mouvement;
    return choix === 'reduit' || (choix !== 'normal' && window.matchMedia('(prefers-reduced-motion: reduce)').matches);
}

/** Comme lireImage, mais une image introuvable donne null : le reste de l'apparence s'ouvre quand même. */
async function lireSiPossible(source) {
    try {
        if (source?.image) return source.image; // déjà lue (annuler, rétablir)
        return source ? await lireImage(source) : null;
    } catch {
        return null;
    }
}

/** Lit une image (adresse ou fichier). Échoue si ce n'en est pas une. */
async function lireImage(source) {
    const adresse = typeof source === 'string' ? source : URL.createObjectURL(source);
    try {
        const image = new Image();
        image.src = adresse;
        await image.decode();
        return image;
    } finally {
        if (typeof source !== 'string') URL.revokeObjectURL(adresse);
    }
}

/** Un canvas ou une image en fichier, à envoyer au serveur. */
function enFichier(image) {
    const canvas = image instanceof HTMLCanvasElement ? image : tissus.alleger(image, 2048);
    return new Promise((fini) => canvas.toBlob(fini, 'image/webp', 0.9));
}

// Ce script n'est chargé que par sa page (@vite dans la vue). Arrivé par
// wire:navigate, Alpine tourne déjà : « alpine:init » ne repassera pas.
const inscrire = () => {
    window.Alpine.data('biaude', ({ pg, buque, fams, proms, fichiers, bandes, blasons, zones, galons, limites, exemple = null, apparences: adressesApparences, partages, aVoir = null }) => {
        // Hors de l'état d'Alpine : il n'a pas à surveiller la scène ni les images.
        let scene = null;
        let recalage = null; // surveille la taille des boutons et de la bulle
        let polices = null;
        const canvas = Object.fromEntries(Object.entries(tissus.TAILLES).map(([nom, taille]) => [nom, tissus.creerCanvas(taille)]));
        const images = {}; // pièce => image affichée, ou null
        const sources = {}; // pièce => EXEMPLE, fichier importé, adresse sur le compte, ou null
        const imagesDesManches = new Map();
        const imagesDesPatchs = new Map();
        const imagesDesGalons = new Map();
        const policesImportees = new Map(); // nom => fichier
        const mesuresDesManches = {};
        const ecus = {}; // bande => dessin de son blason, une fois prêt
        let glisse = null;
        let depart = null; // la bulle est en train de se fermer
        const enAttente = []; // patchs venus d'une photo, à poser un par un

        const page = {
            vues: [],
            chargement: 'Chargement de la biaude…',
            erreur: false,
            lecture: aVoir !== null, // la biaude d'un autre : on regarde, sans modifier
            vueChoisie: null,
            bulle: null,
            bulleSEnVa: false,
            etiquette: { texte: '', x: 0, y: 0 },

            moutarde: { buque, fams, policeBuque: 'Smokum', policeFams: 'Fugaz One', tailleBuque: 100, tailleFams: 100 },
            policesBuque: ['Smokum', 'Rye', 'Sancreek'],
            policesFams: ['Fugaz One', 'Kaushan Script', 'Sigmar One'],
            cadrage: 'remplir',
            portees: Object.fromEntries(PIECES_EN_IMAGE.map((piece) => [piece, false])),
            fanaux: fanauxDeDepart(true),
            fanal: 'gauche', // celui qu'on règle
            bande: '',
            poches: pochesDeDepart(),
            poche: 'bas_gauche', // celle qu'on règle
            message: '',

            nom: '',
            enregistrement: false,
            apparences: [],
            aReprendre: 0,
            aConfirmer: null,
            aReinitialiser: false,

            get titre() {
                return TITRES[this.bulle] ?? '';
            },

            async init() {
                this.mesurerLeDessus();
                this.$watch('moutarde', () => this.dessinerMoutarde());
                this.$watch('cadrage', () => this.dessiner('zados'));
                this.$watch('fanaux', () => this.dessinerLesFanaux());
                this.$watch('fanal', () => this.dessinerLesFanaux());
                this.$watch('bande', () => this.dessinerLaBande());
                this.$watch('poches', () => this.dessinerLesPoches());
                this.$watch('poche', () => this.dessinerLesPoches());
                this.$watch('manches', () => this.dessinerLesManches());
                this.$watch('manche', () => this.dessinerLePatron());
                this.$watch('posee', () => this.dessinerLePatron());
                this.$watch('luminosite', () => this.dessinerLaRoue());
                if (!this.lecture) this.dessinerLaRoue();

                try {
                    const [moteur, modulePolices] = await Promise.all([import('./biaude/scene'), import('./biaude/polices')]);
                    if (!this.$root.isConnected) return; // déjà parti sur une autre page
                    polices = modulePolices;
                    this.vues = moteur.VUES;
                    scene = moteur.creerScene(this.$refs.scene, canvas, {
                        sansMouvement,
                        surSurvol: (piece, position) => {
                            this.etiquette = piece ? { texte: `${this.nomDeLaPiece(piece)} : cliquer pour modifier`, ...position } : { texte: '', x: 0, y: 0 };
                        },
                        surChoix: (piece, hauteur) => this.choisirSurLaBiaude(piece, hauteur),
                        surPose: (id) => {
                            this.patchPose(id);
                            this.poserLePatchSuivant();
                        },
                        surPrise: (id) => this.choisirLePatch(id),
                    });
                    // Un bouton de plus, une bulle qui s'ouvre, un texte agrandi : la biaude se recale.
                    recalage = new ResizeObserver(() => this.faireDeLaPlace());
                    for (const bloc of [this.$refs.entete, this.$refs.bas, this.$refs.bulle]) if (bloc) recalage.observe(bloc);
                    document.fonts.ready.then(() => this.mesurerLeDessus());

                    this.dessinerLesZones();
                    const [formes] = await Promise.all([
                        scene.charger(fichiers.modele, (octets) => {
                            this.chargement = `Chargement de la biaude… ${(octets / 1048576).toFixed(1).replace('.', ',')} Mo`;
                        }),
                        this.chargerLesPolices(),
                        ...(this.lecture ? [] : PIECES_AVEC_EXEMPLE.map((piece) => this.chargerLExemple(piece))),
                    ]);
                    if (!scene) return;
                    // Les poches, les manches et les zones prennent la forme du modèle, puis on les dessine.
                    for (const [piece, forme] of Object.entries(formes.proportions)) tissus.donnerSaForme(canvas[piece], forme);
                    Object.assign(mesuresDesManches, formes.manches);
                    this.dessinerLesZones();
                    this.dessinerLesFanaux();
                    this.dessinerLaBande();
                    this.dessinerLesManches();
                    if (this.lecture) await this.montrerCelleDUnAutre();
                    else await this.ouvrirAuDepart();
                    this.chargement = '';
                } catch (e) {
                    console.error(e);
                    this.erreur = true;
                    this.chargement = 'La biaude ne s’affiche pas. Recharge la page, ou essaie un autre navigateur.';
                }
                if (this.lecture || this.erreur) return;
                if (partages.inspiration) await this.sInspirer(partages.inspiration);
                else if (!this.apparences.length && this.premiereVisite()) this.ouvrirLaFenetre('depart');
                this.noter();
            },

            /** Sa dernière apparence enregistrée ; sinon, ou si elle ne se lit plus, la biaude d'exemple. */
            async ouvrirAuDepart() {
                await this.relireLesApparences();
                const derniere = this.apparences[0];
                if (!derniere || !(await this.charger(derniere.id))) await this.remettreCelleDExemple();
            },

            async remettreCelleDExemple() {
                const { moutarde, cadrage, options, pieces } = exemple;
                await this.remettre({ reglages: { moutarde, cadrage, options }, pieces });
                this.nom = '';
            },

            /** Repart de la biaude d'exemple ; « Annuler » rend celle d'avant. */
            async commencerUneNouvelle() {
                this.noter();
                await this.remettreCelleDExemple();
                this.noter();
                this.message = 'Nouvelle biaude : voici un exemple, tout se change. « Annuler » rend la précédente.';
            },

            async montrerCelleDUnAutre() {
                const { moutarde, cadrage, options, pieces } = await serveur.lireLePartage(aVoir);
                await this.remettre({ reglages: { moutarde, cadrage, options }, pieces });
                await this.changerDeMode(true);
            },

            destroy() {
                this.quitterLaPage();
                this.oublierLHistorique();
                scene?.detruire();
                scene = null;
                recalage?.disconnect();
            },

            /* ---------------- Dessin ---------------- */

            async chargerLesPolices() {
                await this.policeDuServeur('Bronco', fichiers['police-buque'], this.policesBuque, 'policeBuque');
                await this.policeDuServeur('Forte', fichiers['police-fams'], this.policesFams, 'policeFams');
                await this.dessinerMoutarde();
            },

            async policeDuServeur(nom, adresse, liste, champ) {
                if (!adresse) return;
                try {
                    await polices.ajouterPolice(nom, adresse);
                    liste.unshift(nom);
                    this.choisirLaPolice(champ, nom);
                } catch (e) {
                    console.warn(`Police ${nom} illisible`, e); // les polices libres suffisent
                }
            },

            /** La liste déroulante du site ne voit pas un changement fait en JavaScript : on la prévient. */
            choisirLaPolice(champ, nom) {
                this.moutarde[champ] = nom;
                this.relireLesListes();
            },

            relireLesListes() {
                this.$nextTick(() => window.dispatchEvent(new CustomEvent('listes-relire')));
            },

            async chargerLExemple(piece) {
                if (!this.aUnExemple(piece)) {
                    this.poserImage(piece, null, null);
                    return;
                }
                try {
                    this.poserImage(piece, await lireImage(this.adresseDeLExemple(piece)), EXEMPLE);
                } catch {
                    this.poserImage(piece, null, null);
                }
            },

            async dessinerMoutarde() {
                const m = { ...this.moutarde };
                await Promise.all([
                    document.fonts.load(`60px "${m.policeBuque}"`, m.buque || 'A'),
                    document.fonts.load(`60px "${m.policeFams}"`, m.fams || '0'),
                ]).catch(() => {}); // une police qui manque est remplacée par celle du navigateur
                tissus.dessinerMoutarde(canvas.moutarde, this.moutarde);
                this.montrer('moutarde', Boolean(m.buque.trim() || m.fams.trim()));
            },

            poserImage(piece, image, source) {
                images[piece] = image;
                sources[piece] = source;
                this.portees[piece] = image !== null;
                this.dessiner(piece);
            },

            dessiner(piece) {
                if (piece.startsWith('fanal_')) return this.dessinerLesFanaux();
                if (piece.startsWith('poche_')) return this.dessinerLesPoches();
                if (piece.startsWith('zone_')) return this.dessinerLaZone(piece.replace('zone_', ''));

                if (piece === 'zados') tissus.dessinerZados(canvas.zados, images.zados, this.cadrage);
                // Le col est fin : on retire 7 % en haut et en bas, sinon le bord de l'image se voit.
                if (piece === 'col') tissus.dessinerBande(canvas.col, images.col, 0.07);
                if (piece === 'rallonge') tissus.dessinerBande(canvas.rallonge, images.rallonge);
                this.montrer(piece, Boolean(images[piece]));
            },

            montrer(piece, portee) {
                scene?.actualiser(piece, portee);
                tissus.copierDansLApercu(canvas[piece], this.$refs[`apercu_${piece}`], piece === 'moutarde' ? 1 : 4);
            },

            dessinerLesFanaux() {
                for (const cote of COTES) {
                    const nom = `fanal_${cote}`;
                    habits.dessinerFanal(canvas[nom], images[nom], this.fanaux[cote]);
                    scene?.actualiser(nom, this.fanaux.portes);
                }
                tissus.copierDansLApercu(canvas[`fanal_${this.fanal}`], this.$refs.apercu_fanal);
                scene?.actualiser('bouts', !!this.fanaux.bouts);
            },

            dessinerLaBande() {
                ['revers_gauche', 'revers_droit'].forEach((nom, cote) => {
                    habits.dessinerRevers(canvas[nom], bandes[this.bande], cote);
                    scene?.actualiser(nom, Boolean(this.bande));
                });
                this.dessinerLesPoches(); // le blason suit la bande
            },

            /** Les poches, avec le blason sur celle du haut à gauche. */
            dessinerLesPoches() {
                for (const poche of Object.keys(POCHES)) {
                    const nom = `poche_${poche}`;
                    const blason = poche === 'haut_gauche' ? this.blason : '';
                    scene?.actualiser(nom, habits.dessinerPoche(canvas[nom], images[nom], this.poches.cadrages[poche], Boolean(blason), ecus[blason]));
                }
                this.preparerLeBlason(this.blason);
                scene?.actualiser('poche_droite', this.poches.droite);
                tissus.copierDansLApercu(canvas[`poche_${this.poche}`], this.$refs.apercu_poche);
            },

            /** Le dessin d'un blason se télécharge au premier besoin ; la poche est redessinée quand il arrive. */
            async preparerLeBlason(bande) {
                if (!aUnBlason(bande) || bande in ecus) return;
                ecus[bande] = null;
                try {
                    ecus[bande] = await lireLeBlason(bande);
                    this.dessinerLesPoches();
                } catch (e) {
                    console.warn(`Blason ${bande} illisible`, e); // la poche reste noire
                }
            },

            /** La bande dont la poche porte le blason, ou vide. */
            get blason() {
                return this.poches.blason === 'bande' ? this.bande : this.poches.blason;
            },

            get messageDuBlason() {
                if (!this.blason) return 'Pas de blason : la poche reste grise.';
                if (!aUnBlason(this.blason)) return `Poche noire. Pas encore de blason pour les ${bandes[this.blason].nom} : importe son image si tu l’as.`;
                return `Poche noire, blason ${blasons[this.blason]?.nom ?? 'de Paris'}.`;
            },

            /** L'auteur et la licence du blason porté, avec la page d'où il vient ; null pour celui de Paris, dessiné ici. */
            get creditDuBlason() {
                return blasons[this.blason] ?? null;
            },

            dessinerLesZones() {
                for (const zone of Object.keys(zones)) this.dessinerLaZone(zone);
            },

            dessinerLaZone(zone) {
                const nom = `zone_${zone}`;
                scene?.actualiser(nom, habits.dessinerZone(canvas[nom], images[nom], this.zones[zone]));
                if (zone === this.zone) tissus.copierDansLApercu(canvas[nom], this.$refs.apercu_zone, 2);
            },

            dessinerLesManches() {
                for (const cote of ['gauche', 'droite']) {
                    const { coupes, tranches, posees } = this.manches[cote];
                    const remplies = tranches.map(({ couleur, image }) => ({ couleur, image: imagesDesManches.get(image) }));
                    const avecImage = posees.map((p) => ({ ...p, image: imagesDesManches.get(p.image) }));
                    scene?.actualiser(`manche_${cote}`, habits.dessinerManche(canvas[`manche_${cote}`], coupes, remplies, avecImage));
                }
                this.dessinerLePatron();
            },

            /* ---------------- Bulles ---------------- */

            nomDeLaPiece(piece) {
                return TITRES[piece] ?? NOMS_DES_PIECES[piece] ?? zones[piece.replace('zone_', '')] ?? (piece.startsWith('galon_') ? this.nomDuGalon(piece) : this.nomDuPatch(piece));
            },

            /** Un clic sur la biaude ouvre la bulle de la pièce touchée, et de celle-là seulement. */
            choisirSurLaBiaude(piece, hauteur) {
                const [genre, ...cote] = piece.split('_');
                let bulle = piece;
                if (genre === 'fanal') {
                    this.fanal = cote[0];
                    bulle = 'fanaux';
                } else if (genre === 'poche') {
                    this.poche = cote.join('_');
                    bulle = 'poches';
                } else if (genre === 'manche') {
                    this.choisirSurLaManche(cote[0], hauteur);
                    bulle = 'manches';
                } else if (genre === 'zone') {
                    this.zone = cote.join('_');
                    this.dessinerLaZone(this.zone);
                    bulle = 'gris';
                } else if (genre === 'revers') {
                    bulle = 'bande';
                } else if (genre === 'galon') {
                    this.choisirLeGalon(piece);
                    bulle = 'galons';
                } else if (genre === 'decalque') {
                    this.choisirLePatch(piece);
                    bulle = 'patchs';
                }
                const ouverte = this.bulle === bulle && !this.bulleSEnVa;
                if (ouverte && bulle === 'patchs') return;
                if (ouverte) this.regarderLaBulle();
                else this.ouvrir(bulle, bulle !== 'patchs'); // un patch touché : la vue ne bouge pas
            },

            ouvrir(nom, approcher = true) {
                if (this.bulle === nom && !this.bulleSEnVa) {
                    this.fermer();
                    return;
                }
                clearTimeout(depart);
                this.bulleSEnVa = false;
                this.depliee = false;
                this.arbre = null;
                if (this.aPoser) this.renoncerAPoser();
                this.bulle = nom;
                if (nom === 'patchs') this.dessinerLaBibliotheque();
                this.message = '';
                this.aConfirmer = null;
                if (approcher) this.regarderLaBulle();
                this.$nextTick(() => this.faireDeLaPlace());
            },

            /** Échap : d'abord fermer la fenêtre, renoncer à poser un patch, ou replier la manche ; sinon fermer la bulle. */
            echapper() {
                if (this.fenetre) this.fermerLaFenetre();
                else if (this.aPoser) this.renoncerAPoser();
                else if (this.depliee) this.replier();
                else this.fermer();
            },

            fermer() {
                if (!this.bulle || this.bulleSEnVa) return;
                if (this.aPoser) this.renoncerAPoser();
                const nom = this.bulle;
                this.depliee = false;
                this.bulleSEnVa = true;
                depart = setTimeout(
                    () => {
                        this.bulle = null;
                        this.bulleSEnVa = false;
                    },
                    sansMouvement() ? 0 : DUREE_DU_DEPART,
                );
                scene?.voirEnEntier();
                this.$root.querySelector(`[data-piece="${nom}"]`)?.focus({ preventScroll: true });
            },

            /** La biaude tourne et s'approche de ce qu'on règle. Pour poser un patch, il faut la voir en entier. */
            regarderLaBulle() {
                const piece = { fanaux: `fanal_${this.fanal}`, poches: `poche_${this.poche}`, manches: `manche_${this.manche}`, bande: 'revers', gris: `zone_${this.zone}`, galons: this.galonChoisi }[this.bulle];
                if (['patchs', 'sauvegardes'].includes(this.bulle)) scene?.voirEnEntier();
                else if (this.bulle === 'galons' && !piece) scene?.voirEnEntier(); // pas encore de galon
                else scene?.regarder(piece ?? this.bulle);
            },

            choisirLeFanal(cote) {
                this.fanal = cote;
                this.regarderLaBulle();
            },

            copierLeFanal() {
                const autre = this.fanal === 'gauche' ? 'droit' : 'gauche';
                this.fanaux[autre] = { ...this.fanaux[this.fanal] };
                this.poserImage(`fanal_${autre}`, images[`fanal_${this.fanal}`] ?? null, sources[`fanal_${this.fanal}`] ?? null);
                this.message = 'Les deux fanals sont pareils.';
            },

            choisirLaPoche(poche) {
                this.poche = poche;
                this.regarderLaBulle();
            },

            choisirLaVue(vue) {
                this.vueChoisie = vue.nom;
                scene?.allerALaVue(vue);
            },

            /** Rien ne cache la biaude : elle se cale entre les boutons, et à côté de la bulle (au-dessus sur téléphone). */
            faireDeLaPlace() {
                const { scene: toile, entete, bas, bulle } = this.$refs;
                if (!toile || !entete || !bas) return;
                const [aGauche, aDroite] = ['.biaude-element', '.biaude-liste-actions'].map((bord) => this.$root.querySelector(bord));
                const bulleACote = this.bulle && !this.bulleSEnVa && !this.depliee && getComputedStyle(bulle).position === 'absolute';
                const surPC = matchMedia('(min-width: 1024px)').matches;
                const large = (bloc) => (bloc?.offsetWidth ? bloc.offsetWidth + 2 * AIR : AIR);
                scene?.laisserLibre({
                    haut: matchMedia('(max-height: 480px) and (orientation: landscape)').matches ? AIR : entete.offsetHeight, // couché : le milieu est libre
                    bas: this.depliee ? toile.clientHeight * 0.56 : bas.offsetHeight,
                    gauche: large(surPC ? aGauche : null),
                    droite: large(bulleACote ? bulle : surPC ? aDroite : null),
                });
            },

            /** Déplacer la bulle par son en-tête (PC seulement : sur téléphone elle est fixée en bas). */
            prendre(e) {
                const bulle = this.$refs.bulle;
                if (e.target.closest('button') || getComputedStyle(bulle).position !== 'absolute') return;
                glisse = { x: e.clientX - bulle.offsetLeft, y: e.clientY - bulle.offsetTop };
                e.currentTarget.setPointerCapture(e.pointerId);
            },

            deplacer(e) {
                if (!glisse) return;
                const bulle = this.$refs.bulle;
                const cadre = bulle.offsetParent;
                const borner = (valeur, maxi) => Math.max(0, Math.min(valeur, maxi));
                bulle.style.left = `${borner(e.clientX - glisse.x, cadre.clientWidth - bulle.offsetWidth)}px`;
                bulle.style.top = `${borner(e.clientY - glisse.y, cadre.clientHeight - bulle.offsetHeight)}px`;
                bulle.style.right = 'auto';
            },

            lacher() {
                glisse = null;
            },

            /** Ce qui est au-dessus de la page sur téléphone (en-tête, bandeau du site de test) : la scène prend le reste. */
            mesurerLeDessus() {
                if (this.$root) this.$root.style.setProperty('--biaude-dessus', `${this.$root.getBoundingClientRect().top + window.scrollY}px`);
            },

            /** La fenêtre a changé de taille : la bulle reprend sa place. */
            replacer() {
                this.mesurerLeDessus();
                for (const bord of ['left', 'top', 'right']) this.$refs.bulle?.style.removeProperty(bord);
                this.faireDeLaPlace();
            },

            /* ---------------- Importer ---------------- */

            async importerImage(piece, e) {
                const fichier = e.target.files[0];
                if (!fichier) return;
                try {
                    const image = await lireImage(fichier);
                    if (PIECES_DU_DOS.includes(piece)) this.poserImage(piece, image, fichier);
                    else this.poserImage(piece, tissus.alleger(image), null);
                    if (piece === 'poche_haut_droite') this.poches.droite = true;
                    if (piece.startsWith('zone_')) this.zones[this.zone].couleur = null;
                    this.message = `Image « ${fichier.name} » posée.`;
                } catch {
                    this.message = 'Cette image ne se lit pas. Essaie un PNG ou un JPG.';
                }
                e.target.value = ''; // pour pouvoir reprendre le même fichier
            },

            retirer(piece) {
                this.poserImage(piece, null, null);
                this.message = this.aUnExemple(piece) ? 'Retiré. Tu peux remettre l’exemple.' : 'Retiré.';
            },

            async remettreLExemple(piece) {
                await this.chargerLExemple(piece);
                this.message = 'Exemple remis.';
            },

            adresseDeLExemple(piece) {
                return fichiers[piece.replaceAll('_', '-')];
            },

            get couleursDeLaBande() {
                return bandes[this.bande]?.couleurs ?? [];
            },

            aUnExemple(piece) {
                return PIECES_AVEC_EXEMPLE.includes(piece) && Boolean(this.adresseDeLExemple(piece));
            },

            pivoterLeZados() {
                if (images.zados) this.poserImage('zados', tissus.pivoter(images.zados), null);
            },

            async importerPolice(champ, e) {
                const fichier = e.target.files[0];
                if (!fichier) return;
                const nom = fichier.name.replace(/\.[^.]+$/, '').slice(0, 40) || 'Police';
                try {
                    await polices.ajouterPolice(nom, fichier);
                    policesImportees.set(nom, fichier);
                    this.proposerLaPolice(champ, nom);
                    this.message = `Police « ${nom} » choisie.`;
                } catch {
                    this.message = 'Ce fichier n’est pas une police lisible (.ttf, .otf, .woff ou .woff2).';
                }
                e.target.value = '';
            },

            proposerLaPolice(champ, nom) {
                const liste = champ === 'policeBuque' ? this.policesBuque : this.policesFams;
                if (!liste.includes(nom)) liste.push(nom);
                this.$nextTick(() => this.choisirLaPolice(champ, nom));
            },

            /* ---------------- Apparences enregistrées ---------------- */

            async relireLesApparences() {
                try {
                    const lisible = ({ date, ...reste }) => ({ ...reste, date: new Date(date).toLocaleString('fr-FR', { dateStyle: 'short', timeStyle: 'short' }) });
                    this.apparences = (await serveur.lister(adressesApparences)).map(lisible);
                    this.liens = (await serveur.listerLesLiens(partages)).map(lisible);
                } catch {
                    this.message = 'Tes apparences ne se chargent pas. Recharge la page.';
                }
                await this.compterCellesDeCetAppareil();
            },

            /** Les apparences d'avant (gardées dans ce navigateur seulement) : on propose de les reprendre sur le compte. */
            async compterCellesDeCetAppareil() {
                try {
                    this.aReprendre = (await local.lister(pg)).length;
                } catch {
                    this.aReprendre = 0;
                }
            },

            async reprendre() {
                this.enregistrement = true;
                let reprises = 0;
                let echecs = 0;
                try {
                    for (const { nom, apparence } of await local.lister(pg)) {
                        try {
                            const pieces = {};
                            for (const piece of PIECES_EN_IMAGE) pieces[piece] = apparence.pieces[piece] ?? null;
                            await serveur.enregistrer(adressesApparences, nom, apparence, pieces);
                            await local.supprimer(pg, nom);
                            reprises++;
                        } catch (e) {
                            echecs++;
                            console.warn(`Apparence « ${nom} » non reprise`, e);
                        }
                    }
                } finally {
                    this.enregistrement = false;
                }
                await this.relireLesApparences();
                this.message = `${reprises} apparence(s) reprise(s) sur ton compte` + (echecs ? `, ${echecs} n’ont pas pu l’être (elles restent sur cet appareil).` : '.');
            },

            async enregistrer() {
                const nom = this.nom.trim();
                if (!nom) {
                    this.message = 'Donne un nom à cette apparence.';
                    return;
                }
                this.enregistrement = true;
                try {
                    await this.envoyer((reglages, pieces) => serveur.enregistrer(adressesApparences, nom, reglages, pieces));
                    await this.relireLesApparences();
                    this.message = `« ${nom} » est enregistrée sur ton compte.`;
                } catch (e) {
                    this.message = this.expliquer(e);
                }
                this.enregistrement = false;
            },

            /** Décrit la biaude et l'envoie (`envoi`), si elle n'a pas trop d'images. `enPlus` : d'autres images à joindre. */
            async envoyer(envoi, enPlus = {}) {
                const { reglages, pieces } = await this.decrire();
                Object.assign(pieces, enPlus);
                const aEnvoyer = Object.values(pieces).filter((p) => p instanceof Blob).length;
                if (aEnvoyer > limites.images) {
                    const trop = new Error(`Trop d’images dans cette biaude (${aEnvoyer}) : ${limites.images} au plus. Retire un patch, ou une image de galon, de zone ou de manche.`);
                    trop.statut = 422;
                    throw trop;
                }

                return envoi(reglages, pieces);
            },

            expliquer(e) {
                if (e?.statut === 422) return e.message;
                if (e?.statut === 413) return 'Les images sont trop lourdes pour l’envoi. Retire-en quelques-unes et réessaie.';

                return 'L’envoi a échoué. Réessaie.';
            },

            /**
             * La biaude affichée : ses réglages, et l'image de chaque pièce en mémoire
             * ({ image, source }) ou null. Sert à enregistrer, à annuler et à la fiche.
             */
            relever() {
                const pieces = {};
                for (const piece of PIECES_EN_IMAGE) pieces[piece] = images[piece] ? { image: images[piece], source: sources[piece] } : null;

                const manches = { liees: this.manches.liees };
                for (const cote of ['gauche', 'droite']) {
                    // Liées, elles sont pareilles : on ne garde que la gauche.
                    const { coupes, tranches, posees } = this.manches.liees && cote === 'droite' ? { coupes: [], tranches: [], posees: [] } : this.manches[cote];
                    tranches.forEach(({ image }, i) => {
                        if (image) pieces[`manche_${cote}_${i}`] = { image: imagesDesManches.get(image), source: null };
                    });
                    posees.forEach(({ image }, i) => {
                        pieces[`manche_${cote}_posee_${i}`] = { image: imagesDesManches.get(image), source: null };
                    });
                    manches[cote] = {
                        coupes: [...coupes],
                        tranches: tranches.map((t) => (t.image ? 'image' : (t.couleur ?? null))),
                        posees: posees.map(({ bras, tour, taille, rotation }) => ({ bras, tour, taille, rotation })),
                    };
                }

                const galons = this.galons.map(({ id, place, cote, hauteur, style, drapeau, couleur, largeur }, i) => {
                    if (style === 'image' && imagesDesGalons.has(id)) pieces[`galon_${i}`] = { image: imagesDesGalons.get(id), source: null };
                    return { place, cote, hauteur, style, drapeau, couleur, largeur };
                });

                const patchs = [];
                for (const { id, genre, taille, rotation } of this.patchs) {
                    const endroit = id === this.aPoser ? null : scene.patchs.endroit(id);
                    if (!endroit) continue;
                    pieces[`patch_${patchs.length}`] = { image: imagesDesPatchs.get(id), source: null };
                    patchs.push({ genre, taille, rotation, ...endroit });
                }

                const { buque, fams, policeBuque, policeFams, tailleBuque, tailleFams } = this.moutarde;
                const options = { fanaux: this.fanaux, bande: this.bande, poches: this.poches, zones: this.zones, manches, galons, patchs };
                return {
                    reglages: {
                        moutarde: { buque, fams, policeBuque, policeFams, tailleBuque, tailleFams },
                        cadrage: this.cadrage,
                        options: JSON.parse(JSON.stringify(options)), // une copie, détachée d'Alpine
                    },
                    pieces,
                };
            },

            /** Pour l'envoi au serveur : chaque image devient un fichier (les polices importées restent ici). */
            async decrire() {
                const { reglages, pieces } = this.relever();
                for (const [piece, contenu] of Object.entries(pieces)) {
                    if (!contenu) continue;
                    const { image, source } = contenu;
                    if (source === EXEMPLE) pieces[piece] = EXEMPLE;
                    // Une image pivotée ou réduite n'a plus de fichier : on envoie ce qui est affiché.
                    else if (!source) pieces[piece] = await enFichier(image);
                    // Une image rechargée depuis le compte : on la relit à son adresse.
                    else if (typeof source === 'string') pieces[piece] = await (await fetch(source, { credentials: 'same-origin' })).blob();
                    else pieces[piece] = source;
                }

                return { reglages, pieces };
            },

            async charger(id) {
                try {
                    const { nom, moutarde, cadrage, options, pieces } = await serveur.lire(adressesApparences, id);
                    await this.remettre({ reglages: { moutarde, cadrage, options }, pieces });
                    this.nom = nom;
                    this.message = `« ${nom} » est affichée.`;

                    return true;
                } catch (e) {
                    console.error(e);
                    this.message = 'Cette apparence ne se lit plus.';

                    return false;
                }
            },

            /** Affiche cette biaude. Une pièce est EXEMPLE, l'adresse d'une image, ou une image déjà lue ({ image, source }). */
            async remettre({ reglages: { moutarde, cadrage, options }, pieces }) {
                this.cadrage = cadrage;
                for (const piece of PIECES_EN_IMAGE) {
                    const source = pieces[piece] ?? null;
                    if (source === EXEMPLE) await this.chargerLExemple(piece);
                    else {
                        const image = await lireSiPossible(source);
                        this.poserImage(piece, image, image ? (source.image ? source.source : source) : null);
                    }
                }
                // Une police importée sur un autre appareil n'est pas là : la police libre par défaut la remplace.
                const connue = (police, liste) => (liste.includes(police) ? police : liste[0]);
                Object.assign(this.moutarde, moutarde, {
                    policeBuque: connue(moutarde.policeBuque, this.policesBuque),
                    policeFams: connue(moutarde.policeFams, this.policesFams),
                });
                await this.remettreLesOptions(options && structuredClone(options), pieces);
                this.relireLesListes();
            },

            /** Fanals, bande, poches, zones, manches, galons et patchs. Une apparence d'avant ces options (null) n'en porte pas. */
            async remettreLesOptions(options, pieces) {
                this.enleverTousLesPatchs();
                this.enleverTousLesGalons();
                this.fanaux = options?.fanaux ?? fanauxDeDepart(false);
                this.bande = options?.bande ?? '';
                this.poches = options?.poches ?? pochesDeDepart();
                this.zones = options?.zones ?? zonesGrises(Object.keys(zones));
                this.dessinerLesZones();

                const manches = manchesGrises();
                imagesDesManches.clear();
                for (const cote of options ? ['gauche', 'droite'] : []) {
                    const { coupes, tranches, posees = [] } = options.manches[cote]; // pas d'images posées dans une apparence d'avant
                    manches[cote] = { coupes, tranches: [], posees: [] };
                    for (const [i, contenu] of tranches.entries()) {
                        const adresse = contenu === 'image' ? pieces[`manche_${cote}_${i}`] : null;
                        const image = await lireSiPossible(adresse);
                        if (image) manches[cote].tranches.push(this.garderImageDeManche(image));
                        else manches[cote].tranches.push(contenu?.startsWith('#') ? { couleur: contenu } : {});
                    }
                    for (const [i, endroit] of posees.entries()) {
                        const image = await lireSiPossible(pieces[`manche_${cote}_posee_${i}`]);
                        if (image) manches[cote].posees.push({ ...endroit, image: this.garderImageDeManche(image).image });
                    }
                }
                manches.liees = options?.manches.liees ?? true;
                if (manches.liees) manches.droite = structuredClone(manches.gauche);
                this.manches = manches;
                this.manche = 'gauche';
                this.tranche = 0;
                this.posee = null;

                for (const [i, reglages] of (options?.galons ?? []).entries()) {
                    this.ajouterUnGalon(reglages, await lireSiPossible(pieces[`galon_${i}`]));
                }
                this.choisirLeGalon(this.galons[0]?.id ?? null);

                // Les patchs se collent sur ce qui est porté : on attend que le reste soit en place.
                await this.$nextTick();
                for (const [i, { genre, taille, rotation, point, normale }] of (options?.patchs ?? []).entries()) {
                    const image = await lireSiPossible(pieces[`patch_${i}`]);
                    if (!image) continue; // image introuvable : ce patch manque, les autres restent
                    const id = this.ajouterUnPatch(image, { genre, taille, rotation });
                    if (id) scene.patchs.placer(id, { point, normale });
                }
                this.choisirLePatch(this.patchs[0]?.id ?? null);
            },

            /** La biaude toute grise, sans rien dessus. Deux appuis ; les apparences enregistrées restent. */
            async reinitialiser() {
                if (!this.aReinitialiser) {
                    this.aReinitialiser = true;
                    return;
                }
                this.aReinitialiser = false;
                this.fermer();
                Object.assign(this.moutarde, { buque: '', fams: '', tailleBuque: 100, tailleFams: 100 });
                this.cadrage = 'remplir';
                for (const piece of PIECES_EN_IMAGE) this.poserImage(piece, null, null);
                await this.remettreLesOptions(null, {});
                this.relireLesListes();
                this.nom = '';
            },

            /** Deux appuis : le premier demande de confirmer. */
            async supprimer(id, nom) {
                if (this.aConfirmer !== id) {
                    this.aConfirmer = id;
                    return;
                }
                this.aConfirmer = null;
                try {
                    await serveur.supprimer(adressesApparences, id);
                    await this.relireLesApparences();
                    this.message = `« ${nom} » est supprimée.`;
                } catch {
                    this.message = 'La suppression a échoué. Réessaie.';
                }
            },
        };

        // Les bulles les plus longues ont leur fichier ; defineProperties garde leurs « get ».
        const bulles = [
            pageManches(imagesDesManches, canvas, mesuresDesManches, limites, lireImage),
            pageZones(() => scene, images, zones),
            pageGalons(() => scene, imagesDesGalons, galons, limites, lireImage),
            pagePatchs(() => scene, imagesDesPatchs, limites, lireImage, fichiers['icone-fanal']),
            pageAdmirer(() => scene),
            pagePartage(() => scene, partages, { bandes, zones, places: galons.places, styles: galons.styles, drapeaux: galons.drapeaux, proms }),
            pageZagrisoscope(() => scene, partages),
            pageHistorique(() => scene !== null && !page.lecture),
            pageDepart(pg, { buque, fams }),
            pagePhoto(() => scene, lireImage, enAttente),
            pageOnglets(() => scene),
            pageRaccourcis(),
        ];
        for (const bulle of bulles) {
            Object.defineProperties(page, Object.getOwnPropertyDescriptors(bulle));
        }

        return page;
    });
};

if (window.Alpine) {
    inscrire();
} else {
    document.addEventListener('alpine:init', inscrire);
}
