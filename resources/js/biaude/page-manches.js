/*
 * La bulle « Manches » : chaque manche se découpe en tranches, de l'épaule au
 * poignet ; une tranche a une couleur, une image, ou garde le tissu gris. Sur la
 * manche dépliée (patron.js), on pose des images où l'on veut.
 * Ces fonctions s'ajoutent à la page (biaude.js), qui redessine dès que
 * `manches` change.
 */
import { dessinerLePatron, tracerLePatron } from './patron';
import { couleurDeLaRoue, dessinerLaRoue } from './roue';
import { alleger } from './tissus';

/** Une tranche ne descend pas sous 3 % de la manche, et se découpe à partir de 8 %. */
const TRANCHE_MINI = 0.03;
const TRANCHE_A_DECOUPER = 0.08;

/** Largeur d'une image qu'on vient de poser, en % de la longueur de la manche. */
const TAILLE_DE_DEPART = 25;

export const mancheGrise = () => ({ coupes: [], tranches: [{}], posees: [] });

export const manchesGrises = () => ({ liees: true, gauche: mancheGrise(), droite: mancheGrise() });

const copier = ({ coupes, tranches, posees }) => ({ coupes: [...coupes], tranches: tranches.map((t) => ({ ...t })), posees: posees.map((p) => ({ ...p })) });

/**
 * @param {Map<string, HTMLCanvasElement>} imagesDesManches identifiant => image d'une tranche, ou posée
 * @param {Object<string, HTMLCanvasElement>} canvas le dessin de chaque pièce
 * @param {Object<string, object>} mesures gauche et droite : longueur et tours de la manche, une fois le modèle chargé
 */
export function pageManches(imagesDesManches, canvas, mesures, limites, lireImage) {
    let glisse = null; // l'image posée qu'on fait glisser

    return {
        manches: manchesGrises(),
        manche: 'gauche', // celle qu'on règle (les deux si elles sont liées)
        tranche: 0,
        couleur: '#c62a2f',
        luminosite: 100,
        depliee: false,
        posee: null, // rang de l'image choisie sur la manche dépliée

        choisirLaManche(cote) {
            if (cote === 'deux') {
                const autre = this.manche === 'gauche' ? 'droite' : 'gauche';
                this.manches[autre] = copier(this.manches[this.manche]);
                this.manches.liees = true;
            } else {
                this.manches.liees = false;
                this.manche = cote;
            }
            this.tranche = 0;
            this.posee = null;
            this.regarderLaBulle();
        },

        /** Choix d'une manche sur la biaude ; `hauteur` (0 à 1) dit quelle tranche, si on la connaît. */
        choisirSurLaManche(cote, hauteur) {
            this.manches.liees = false;
            this.manche = cote;
            this.posee = null;
            const { coupes } = this.manches[cote];
            this.tranche = hauteur === null ? 0 : coupes.filter((c) => c < hauteur).length;
        },

        /** Change la manche choisie, et l'autre avec si elles sont liées. */
        changerLaManche(changer) {
            const manche = copier(this.manches[this.manche]);
            changer(manche);
            this.manches[this.manche] = manche;
            if (this.manches.liees) this.manches[this.manche === 'gauche' ? 'droite' : 'gauche'] = copier(manche);
            this.tranche = Math.min(this.tranche, manche.tranches.length - 1);
        },

        /** Part de la manche prise par une tranche, en %. */
        part(i) {
            const bords = [0, ...this.manches[this.manche].coupes, 1];
            return Math.round(((bords[i + 1] ?? 1) - bords[i]) * 100);
        },

        fondDeLaTranche(t) {
            return t.apercu ? { backgroundImage: `url(${t.apercu})` } : { background: t.couleur ?? '' };
        },

        get resumeDeLaTranche() {
            const { tranches } = this.manches[this.manche];
            const t = tranches[this.tranche] ?? {};
            const contenu = t.image ? 'image' : t.couleur ? 'couleur' : 'tissu gris';
            return `Tranche ${this.tranche + 1} sur ${tranches.length} (${this.part(this.tranche)} %) : ${contenu}.`;
        },

        decouper() {
            const { coupes, tranches } = this.manches[this.manche];
            const bords = [0, ...coupes, 1];
            const [haut, bas] = [bords[this.tranche], bords[this.tranche + 1]];
            if (tranches.length >= limites.tranches) {
                this.message = `${limites.tranches} tranches au plus par manche.`;
                return;
            }
            if (bas - haut < TRANCHE_A_DECOUPER) {
                this.message = 'Cette tranche est trop petite pour être découpée.';
                return;
            }
            const i = this.tranche;
            this.changerLaManche((manche) => {
                manche.coupes.splice(i, 0, (haut + bas) / 2);
                manche.tranches.splice(i + 1, 0, { ...manche.tranches[i] });
            });
            this.tranche = i + 1;
            this.message = 'Tranche découpée. Glisse le trait blanc pour régler sa taille.';
        },

        /** La tranche choisie prend la place de sa voisine. */
        recoudre() {
            const i = this.tranche;
            this.changerLaManche((manche) => {
                const coupe = Math.min(i, manche.coupes.length - 1);
                manche.coupes.splice(coupe, 1);
                manche.tranches.splice(coupe === i ? i + 1 : i - 1, 1);
            });
            this.tranche = Math.min(i, this.manches[this.manche].tranches.length - 1);
        },

        deplacerLaCoupe(i, valeur) {
            this.changerLaManche(({ coupes }) => {
                const mini = (coupes[i - 1] ?? 0) + TRANCHE_MINI;
                const maxi = (coupes[i + 1] ?? 1) - TRANCHE_MINI;
                coupes[i] = Math.min(maxi, Math.max(mini, valeur));
            });
        },

        glisserLaCoupe(i, e) {
            if (!e.currentTarget.hasPointerCapture(e.pointerId)) return;
            const barre = this.$refs.barre_manche.getBoundingClientRect();
            this.deplacerLaCoupe(i, (e.clientX - barre.left) / barre.width);
        },

        remplirLaTranche(contenu) {
            this.changerLaManche(({ tranches }) => (tranches[this.tranche] = contenu));
        },

        colorer(couleur) {
            this.couleur = couleur;
            this.remplirLaTranche({ couleur });
        },

        dessinerLaRoue() {
            dessinerLaRoue(this.$refs.roue, this.luminosite);
        },

        colorerDepuisLaRoue(e) {
            if (e.type === 'pointerdown') e.currentTarget.setPointerCapture(e.pointerId);
            else if (!e.currentTarget.hasPointerCapture(e.pointerId)) return;
            const roue = e.currentTarget.getBoundingClientRect();
            const x = ((e.clientX - roue.left) / roue.width) * 2 - 1;
            const y = ((e.clientY - roue.top) / roue.height) * 2 - 1;
            this.colorer(couleurDeLaRoue(x, y, this.luminosite));
        },

        async importerPourLaTranche(e) {
            const fichier = e.target.files[0];
            if (!fichier) return;
            try {
                this.remplirLaTranche(this.garderImageDeManche(await lireImage(fichier)));
                this.message = `Image « ${fichier.name} » posée.`;
            } catch {
                this.message = 'Cette image ne se lit pas. Essaie un PNG ou un JPG.';
            }
            e.target.value = '';
        },

        /** Garde l'image à part (Alpine n'a pas à la surveiller) et rend la tranche qui la porte. */
        garderImageDeManche(image) {
            const id = crypto.randomUUID();
            const reduite = alleger(image);
            imagesDesManches.set(id, reduite);
            return { image: id, apercu: alleger(reduite, 160).toDataURL() };
        },

        griserLesManches() {
            this.tranche = 0;
            this.posee = null;
            this.changerLaManche((manche) => Object.assign(manche, mancheGrise()));
            this.message = 'Tissu gris remis.';
        },

        /* ---------------- Manche dépliée ---------------- */

        /** La manche dépliée prend le bas de l'écran ; la biaude remonte au-dessus. */
        deplier() {
            this.depliee = true;
            this.message = '';
            this.regarderLaBulle();
            this.$nextTick(() => {
                this.faireDeLaPlace();
                this.dessinerLePatron();
            });
        },

        replier() {
            this.depliee = false;
            this.message = '';
            this.$nextTick(() => this.faireDeLaPlace());
        },

        get nomDeLaManche() {
            return this.manches.liees ? 'les deux manches' : `manche ${this.manche}`;
        },

        get imagePosee() {
            return this.manches[this.manche].posees[this.posee] ?? null;
        },

        dessinerLePatron() {
            if (!this.depliee || !mesures[this.manche]) return;
            const { tranches, posees } = this.manches[this.manche];
            const grise = !posees.length && !tranches.some((t) => t.couleur || t.image);
            const image = this.imagePosee && imagesDesManches.get(this.imagePosee.image);
            const choisie = image ? { ...this.imagePosee, proportion: image.height / image.width } : null;
            dessinerLePatron(this.$refs.patron, grise ? null : canvas[`manche_${this.manche}`], mesures[this.manche], this.manche, choisie);
        },

        async importerSurLaManche(e) {
            const fichier = e.target.files[0];
            if (!fichier) return;
            if (this.manches[this.manche].posees.length >= limites.posees) {
                this.message = `${limites.posees} images posées au plus par manche : retires-en une.`;
            } else {
                try {
                    const { image } = this.garderImageDeManche(await lireImage(fichier));
                    // Au milieu de la tranche choisie, sur le dessus du bras.
                    const bords = [0, ...this.manches[this.manche].coupes, 1];
                    const bras = (bords[this.tranche] + bords[this.tranche + 1]) / 2;
                    this.changerLaManche(({ posees }) => posees.push({ image, bras, tour: 0.5, taille: TAILLE_DE_DEPART, rotation: 0 }));
                    this.posee = this.manches[this.manche].posees.length - 1;
                    this.message = 'Image posée : fais-la glisser où tu veux.';
                } catch {
                    this.message = 'Cette image ne se lit pas. Essaie un PNG ou un JPG.';
                }
            }
            e.target.value = '';
        },

        reglerLImagePosee(changements) {
            if (this.imagePosee) this.changerLaManche(({ posees }) => Object.assign(posees[this.posee], changements));
        },

        retirerLImagePosee() {
            const rang = this.posee;
            this.posee = null;
            this.changerLaManche(({ posees }) => posees.splice(rang, 1));
            this.message = 'Retirée.';
        },

        /** Où l'on pointe sur la manche dépliée : [autour du bras, le long du bras]. */
        endroitDuPatron(e) {
            const toile = this.$refs.patron;
            const cadre = toile.getBoundingClientRect();
            const [x, y] = [(e.clientX - cadre.left) / cadre.width, (e.clientY - cadre.top) / cadre.height];

            return tracerLePatron(mesures[this.manche], toile.width, toile.height).depuis(x * toile.width, y * toile.height);
        },

        prendreLImagePosee(e) {
            const [tour, bras] = this.endroitDuPatron(e);
            const { width: largeur, height: hauteur } = canvas[`manche_${this.manche}`];
            const touchee = this.manches[this.manche].posees.findLastIndex((p) => {
                const image = imagesDesManches.get(p.image);
                const l = (p.taille / 100) * hauteur;
                const ecart = tour - p.tour;
                const [x, y] = [(ecart - Math.round(ecart)) * largeur, (bras - p.bras) * hauteur];
                const angle = (-p.rotation * Math.PI) / 180;
                const [ici, la] = [x * Math.cos(angle) - y * Math.sin(angle), x * Math.sin(angle) + y * Math.cos(angle)];
                return Math.abs(ici) < l / 2 + 6 && Math.abs(la) < (l * image.height) / image.width / 2 + 6;
            });
            this.posee = touchee === -1 ? null : touchee;
            if (!this.imagePosee) return;
            glisse = { tour: tour - this.imagePosee.tour, bras: bras - this.imagePosee.bras };
            e.currentTarget.setPointerCapture(e.pointerId);
        },

        glisserLImagePosee(e) {
            if (!glisse || !e.currentTarget.hasPointerCapture(e.pointerId)) return;
            const [tour, bras] = this.endroitDuPatron(e);
            this.reglerLImagePosee({ tour: (tour - glisse.tour + 1) % 1, bras: Math.min(1, Math.max(0, bras - glisse.bras)) });
        },

        /** Au clavier : les flèches déplacent l'image choisie. */
        pousserLImagePosee(tour, bras) {
            const p = this.imagePosee;
            if (p) this.reglerLImagePosee({ tour: (p.tour + tour + 1) % 1, bras: Math.min(1, Math.max(0, p.bras + bras)) });
        },
    };
}
