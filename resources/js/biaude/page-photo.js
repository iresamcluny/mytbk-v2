/*
 * « Depuis une photo » : le PG photographie sa vraie biaude, place les quatre
 * coins de chaque élément, et l'outil les pose sur la biaude en 3D.
 * Les photos ne quittent pas l'appareil et ne sont jamais enregistrées : seuls
 * les morceaux de tissu choisis vont sur la biaude (docs/rgpd.md).
 */
import { retirerLeFond } from './detourage';
import { couleurDuTissu, milieuxDesBords, plaquer, redresser } from './redressement';
import { borner } from './tissu-porte';
import { alleger, creerCanvas } from './tissus';

const PHOTOS_MAX = 4;
const COTE_MAX = 2400;

const cadre = (x, y, l, h) => [[x, y], [x + l, y], [x + l, y + h], [x, y + h]];

/**
 * Ce qu'on sait reprendre. `piece` : où va l'image ; `taille` du tissu remis à
 * plat ; `coins` proposés au départ ; `bombe` : on règle aussi le milieu des
 * bords ; `uni` : une couleur plutôt qu'une image.
 */
const ELEMENTS = {
    zados: { nom: 'Zados', piece: 'zados', taille: [840, 1474], bombe: true, coins: cadre(0.3, 0.24, 0.4, 0.36) },
    rallonge_dos: { nom: 'Rallonge, dos', taille: [1066, 684], bombe: true, coins: cadre(0.27, 0.62, 0.46, 0.28) },
    rallonge_gauche: { nom: 'Rallonge, devant gauche (cœur)', taille: [492, 684], bombe: true, coins: cadre(0.55, 0.62, 0.2, 0.3) },
    rallonge_droite: { nom: 'Rallonge, devant droit', taille: [492, 684], bombe: true, coins: cadre(0.25, 0.62, 0.2, 0.3) },
    col: { nom: 'Col de prom’s', piece: 'col', taille: [1024, 118], bombe: true, coins: cadre(0.42, 0.12, 0.16, 0.03) },
    poche_haut_gauche: { nom: 'Poche haut gauche (cœur)', piece: 'poche_haut_gauche', taille: [512, 614], coins: cadre(0.55, 0.3, 0.14, 0.1) },
    poche_haut_droite: { nom: 'Poche haut droite', piece: 'poche_haut_droite', taille: [512, 614], coins: cadre(0.31, 0.3, 0.14, 0.1) },
    poche_bas_gauche: { nom: 'Poche bas gauche', piece: 'poche_bas_gauche', taille: [512, 614], coins: cadre(0.58, 0.45, 0.14, 0.12) },
    poche_bas_droite: { nom: 'Poche bas droite', piece: 'poche_bas_droite', taille: [512, 614], coins: cadre(0.28, 0.45, 0.14, 0.12) },
    fanal_gauche: { nom: 'Motif du fanal gauche', piece: 'fanal_gauche', detoure: true, coins: cadre(0.2, 0.22, 0.1, 0.08) },
    fanal_droit: { nom: 'Motif du fanal droit', piece: 'fanal_droit', detoure: true, coins: cadre(0.7, 0.22, 0.1, 0.08) },
    manche_gauche: { nom: 'Couleur de la manche gauche', uni: true, taille: [64, 64], coins: cadre(0.75, 0.34, 0.06, 0.06) },
    manche_droite: { nom: 'Couleur de la manche droite', uni: true, taille: [64, 64], coins: cadre(0.19, 0.34, 0.06, 0.06) },
    patch: { nom: 'Patch ou pin', detoure: true, plusieurs: true, coins: cadre(0.45, 0.35, 0.1, 0.07) },
};

/** Largeur d'une image dont on ne connaît pas la forme (motif, patch). */
const LARGEUR_LIBRE = 420;

/** Un point s'attrape à moins de cette distance, en pixels d'écran. */
const PRISE = 32;

export function pagePhoto(laScene, lireImage, posees) {
    let photos = []; // canvas
    let tenu = null; // le point (ou l'élément entier) qu'on déplace
    let vue = null; // zoom sur l'élément

    const points = (e) => [...e.coins, ...(e.milieux ?? [])];
    const nettoyer = (e) => JSON.parse(JSON.stringify(e)); // sans l'enveloppe d'Alpine

    /** La taille à plat : celle du tissu, ou la forme vue sur la photo. */
    const tailleDe = ({ genre, photo, coins }) => {
        if (ELEMENTS[genre].taille) return ELEMENTS[genre].taille;
        const { width: l, height: h } = photos[photo];
        const longueur = (a, b) => Math.hypot((a[0] - b[0]) * l, (a[1] - b[1]) * h);
        const [a, b, c, d] = coins;
        const forme = (longueur(a, d) + longueur(b, c)) / Math.max(1, longueur(a, b) + longueur(d, c));

        return [LARGEUR_LIBRE, Math.round(borner(LARGEUR_LIBRE * forme, 60, 1200))];
    };
    const decouper = (e) => redresser(photos[e.photo], e.coins, e.milieux, ...tailleDe(e));

    return {
        elementsDePhoto: Object.entries(ELEMENTS).map(([cle, { nom }]) => ({ cle, nom })),
        photosPrises: [], // aperçus
        morceaux: [], // { id, genre, photo, coins, milieux, apercu, couleur }
        reglage: null, // celui dont on place les coins
        messagePhoto: '',

        ouvrirLesPhotos() {
            this.messagePhoto = '';
            this.ouvrirLaFenetre('photo');
        },

        async prendreLesPhotos(e) {
            if (!e.target.files.length) return; // champ vidé
            for (const fichier of [...e.target.files].slice(0, PHOTOS_MAX - photos.length)) {
                try {
                    const photo = alleger(await lireImage(fichier), COTE_MAX);
                    photos.push(photo);
                    this.photosPrises.push(alleger(photo, 240).toDataURL('image/jpeg'));
                    this.messagePhoto = '';
                } catch {
                    this.messagePhoto = 'Cette photo ne se lit pas ici (format HEIC ?). Essaie un JPG, ou une capture d’écran.';
                }
            }
            e.target.value = '';
        },

        get photosPleines() {
            return this.photosPrises.length >= PHOTOS_MAX;
        },

        /** Ce qu'on peut encore ajouter : une seule fois chaque élément, sauf les patchs. */
        get elementsRestants() {
            return this.elementsDePhoto.filter(({ cle }) => ELEMENTS[cle].plusieurs || !this.morceaux.some(({ genre }) => genre === cle));
        },

        nomDuMorceau: ({ genre }) => ELEMENTS[genre].nom,

        ajouterUnMorceau(genre) {
            if (!genre) return;
            const coins = structuredClone(ELEMENTS[genre].coins);
            this.reglerLeMorceau({ id: crypto.randomUUID(), genre, photo: 0, coins, milieux: ELEMENTS[genre].bombe ? milieuxDesBords(coins) : null });
        },

        reglerLeMorceau(morceau) {
            this.reglage = nettoyer(morceau);
            this.$nextTick(() => {
                this.cadrerLaPhoto();
                this.$refs.photo.focus({ preventScroll: true });
            });
        },

        changerDePhoto(i) {
            this.reglage.photo = i;
            this.cadrerLaPhoto();
        },

        validerLeMorceau() {
            const morceau = nettoyer(this.reglage);
            const tissu = decouper(morceau);
            if (ELEMENTS[morceau.genre].uni) morceau.couleur = couleurDuTissu(tissu);
            else morceau.apercu = alleger(tissu, 160).toDataURL('image/jpeg');
            const i = this.morceaux.findIndex(({ id }) => id === morceau.id);
            if (i < 0) this.morceaux.push(morceau);
            else this.morceaux[i] = morceau;
            this.reglage = null;
        },

        retirerLeMorceau(id) {
            this.morceaux = this.morceaux.filter((m) => m.id !== id);
        },

        /* ---------------- Placer les coins ---------------- */

        cadrerLaPhoto() {
            const canvas = this.$refs.photo;
            if (!this.reglage || !canvas.clientWidth) return;
            const photo = photos[this.reglage.photo];
            const finesse = Math.min(2, window.devicePixelRatio);
            canvas.width = canvas.clientWidth * finesse;
            canvas.height = canvas.clientHeight * finesse;
            const xs = points(this.reglage).map((p) => p[0] * photo.width);
            const ys = points(this.reglage).map((p) => p[1] * photo.height);
            const [x0, x1, y0, y1] = [Math.min(...xs), Math.max(...xs), Math.min(...ys), Math.max(...ys)];
            const zoom = Math.min(canvas.width / Math.max((x1 - x0) * 1.7, photo.width * 0.18), canvas.height / Math.max((y1 - y0) * 1.5, photo.width * 0.18));
            vue = { zoom, x: canvas.width / 2 - ((x0 + x1) / 2) * zoom, y: canvas.height / 2 - ((y0 + y1) / 2) * zoom, finesse, photo };
            this.dessinerLaPhoto();
        },

        dessinerLaPhoto() {
            const canvas = this.$refs.photo;
            const dessin = canvas.getContext('2d');
            const { photo, zoom, finesse } = vue;
            const aLEcran = ([x, y]) => [x * photo.width * zoom + vue.x, y * photo.height * zoom + vue.y];
            const style = getComputedStyle(this.$root);
            const [or, nuit] = [style.getPropertyValue('--biaude-moutarde'), style.getPropertyValue('--biaude-noir')];

            dessin.fillStyle = nuit;
            dessin.fillRect(0, 0, canvas.width, canvas.height);
            dessin.drawImage(photo, vue.x, vue.y, photo.width * zoom, photo.height * zoom);

            const { coins, milieux } = this.reglage;
            const placer = plaquer(coins, milieux);
            const pas = Array.from({ length: 17 }, (_, i) => i / 16);
            const contour = [...pas.map((i) => placer(i, 0)), ...pas.map((i) => placer(1, i)), ...pas.map((i) => placer(1 - i, 1)), ...pas.map((i) => placer(0, 1 - i))];
            const tracer = () => contour.forEach((p) => dessin.lineTo(...aLEcran(p)));
            dessin.beginPath();
            tracer();
            dessin.closePath();
            dessin.lineWidth = 2.5 * finesse;
            dessin.strokeStyle = or;
            dessin.stroke();
            points(this.reglage).forEach((p, i) => {
                dessin.beginPath();
                dessin.arc(...aLEcran(p), (i > 3 ? 7 : 10) * finesse, 0, 7);
                dessin.fillStyle = or;
                dessin.fill();
                dessin.lineWidth = 2 * finesse;
                dessin.strokeStyle = nuit;
                dessin.stroke();
            });
            if (tenu?.point >= 0) this.dessinerLaLoupe(dessin, points(this.reglage)[tenu.point], aLEcran, or);
        },

        /** Le doigt cache le point qu'il tient : on le montre en grand, dans l'autre coin. */
        dessinerLaLoupe(dessin, point, aLEcran, or) {
            const { photo, zoom, finesse } = vue;
            const r = 62 * finesse;
            const aGauche = aLEcran(point)[0] > dessin.canvas.width / 2;
            const [x, y] = [aGauche ? r + 8 * finesse : dessin.canvas.width - r - 8 * finesse, r + 8 * finesse];
            const z = zoom * 2.4;
            dessin.save();
            dessin.beginPath();
            dessin.arc(x, y, r, 0, 7);
            dessin.clip();
            dessin.drawImage(photo, x - point[0] * photo.width * z, y - point[1] * photo.height * z, photo.width * z, photo.height * z);
            dessin.strokeStyle = or;
            dessin.lineWidth = 1.5 * finesse;
            dessin.strokeRect(x - r, y, r * 2, 0);
            dessin.strokeRect(x, y - r, 0, r * 2);
            dessin.restore();
        },

        /** Un appui près d'un point le prend ; ailleurs, on déplace tout l'élément. */
        prendreUnCoin(e) {
            const bord = this.$refs.photo.getBoundingClientRect();
            const { photo, zoom, finesse } = vue;
            const distances = points(this.reglage).map(([px, py]) =>
                Math.hypot((px * photo.width * zoom + vue.x) / finesse - (e.clientX - bord.left), (py * photo.height * zoom + vue.y) / finesse - (e.clientY - bord.top)),
            );
            const plusProche = Math.min(...distances);
            tenu = { point: plusProche < PRISE ? distances.indexOf(plusProche) : -1, x: e.clientX, y: e.clientY };
            this.$refs.photo.setPointerCapture(e.pointerId);
            this.dessinerLaPhoto();
        },

        glisserUnCoin(e) {
            if (!tenu) return;
            this.bougerUnCoin(e.clientX - tenu.x, e.clientY - tenu.y);
            Object.assign(tenu, { x: e.clientX, y: e.clientY });
        },

        /** En pixels d'écran. */
        bougerUnCoin(dx, dy) {
            const { photo, zoom, finesse } = vue;
            const [x, y] = [(dx * finesse) / zoom / photo.width, (dy * finesse) / zoom / photo.height];
            const deplacer = (p, part = 1) => [borner(p[0] + x * part, 0, 1), borner(p[1] + y * part, 0, 1)];
            const { reglage } = this;
            const i = tenu?.point ?? -1;
            if (i < 0) {
                reglage.coins = reglage.coins.map((p) => deplacer(p));
                reglage.milieux = reglage.milieux?.map((p) => deplacer(p)) ?? null;
            } else if (i > 3) {
                reglage.milieux[i - 4] = deplacer(reglage.milieux[i - 4]);
            } else {
                reglage.coins[i] = deplacer(reglage.coins[i]);
                const bord = i < 2 ? 0 : 1; // le milieu du bord suit son coin, de moitié
                if (reglage.milieux) reglage.milieux[bord] = deplacer(reglage.milieux[bord], 0.5);
            }
            this.dessinerLaPhoto();
        },

        lacherUnCoin() {
            if (!tenu) return;
            tenu = null;
            this.dessinerLaPhoto();
        },

        /* ---------------- Remplir la biaude ---------------- */

        async remplirDepuisLesPhotos() {
            this.messagePhoto = 'Remplissage…';
            await new Promise((fini) => setTimeout(fini, 30)); // le message d'abord : le calcul occupe le navigateur
            this.noter(); // « Annuler » revient ici
            if (this.rendu) await this.changerDeMode(false);
            const parGenre = Object.fromEntries(this.morceaux.map((m) => [m.genre, nettoyer(m)]));

            for (const [genre, morceau] of Object.entries(parGenre)) {
                const { piece, detoure } = ELEMENTS[genre];
                if (!piece) continue;
                const tissu = decouper(morceau);
                this.poserImage(piece, (detoure && retirerLeFond(tissu)) || tissu, null);
                if (piece.startsWith('poche_')) this.poches.cadrages[genre.slice(6)] = 'etirer';
            }
            if (parGenre.zados) this.cadrage = 'etirer';
            if (parGenre.poche_haut_gauche) this.poches.blason = '';
            if (parGenre.poche_haut_droite) this.poches.droite = true;
            if (parGenre.fanal_gauche || parGenre.fanal_droit) this.fanaux.portes = true;
            if (Object.keys(parGenre).some((g) => g.startsWith('rallonge_'))) this.poserImage('rallonge', assemblerLaRallonge(parGenre, decouper), null);
            for (const cote of ['gauche', 'droite']) {
                const morceau = parGenre[`manche_${cote}`];
                if (!morceau) continue;
                this.manches.liees = false;
                this.manches[cote] = { coupes: [], tranches: [{ couleur: morceau.couleur }], posees: [] };
            }

            // Les patchs se posent un par un : on les tend au PG l'un après l'autre.
            const patchs = this.morceaux.filter(({ genre }) => genre === 'patch').map((m) => decouper(nettoyer(m)));
            posees.push(...patchs.map((p) => retirerLeFond(p) ?? p));
            this.oublierLesPhotos();
            this.fermerLaFenetre();
            if (parGenre.zados || parGenre.rallonge_dos) laScene()?.regarder('zados');
            this.poserLePatchSuivant();
            this.noterBientot();
        },

        /** Un patch venu d'une photo attend d'être posé : c'est son tour. */
        poserLePatchSuivant() {
            const image = posees.shift();
            if (!image) return;
            if (this.bulle !== 'patchs') this.ouvrir('patchs');
            this.poserUnNouveau(image, 'patch');
        },

        oublierLesPhotos() {
            photos = [];
            this.photosPrises = [];
            this.morceaux = [];
            this.reglage = null;
            this.messagePhoto = '';
        },
    };
}

/** La rallonge fait le tour : devant gauche, dos, devant droit. Un pan absent prolonge le bord de son voisin. */
function assemblerLaRallonge({ rallonge_dos: dos, rallonge_gauche: gauche, rallonge_droite: droite }, decouper) {
    const [l, h] = [2048, 684];
    const pan = Math.round(l * 0.24);
    const canvas = creerCanvas([l, h]);
    const dessin = canvas.getContext('2d');
    const [milieu, a, b] = [dos, gauche, droite].map((m) => m && decouper(m));
    const prolonger = (voisin, parLaDroite, x, largeur) => dessin.drawImage(voisin, parLaDroite ? voisin.width - 14 : 4, 0, 10, voisin.height, x, 0, largeur, h);

    if (milieu) dessin.drawImage(milieu, pan, 0, l - 2 * pan, h);
    else prolonger(a ?? b, Boolean(a), pan, l - 2 * pan);
    if (a) dessin.drawImage(a, 0, 0, pan, h);
    else prolonger(milieu ?? b, false, 0, pan);
    if (b) dessin.drawImage(b, l - pan, 0, pan, h);
    else prolonger(milieu ?? a, true, l - pan, pan);

    return canvas;
}
