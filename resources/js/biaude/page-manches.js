/*
 * La bulle « Manches » : chaque manche se découpe en tranches, de l'épaule au
 * poignet ; une tranche a une couleur, une image, ou garde le tissu gris.
 * Ces fonctions s'ajoutent à la page (biaude.js), qui redessine dès que
 * `manches` change.
 */
import { couleurDeLaRoue, dessinerLaRoue } from './roue';
import { alleger } from './tissus';

/** Une tranche ne descend pas sous 3 % de la manche, et se découpe à partir de 8 %. */
const TRANCHE_MINI = 0.03;
const TRANCHE_A_DECOUPER = 0.08;

export const mancheGrise = () => ({ coupes: [], tranches: [{}] });

export const manchesGrises = () => ({ liees: true, gauche: mancheGrise(), droite: mancheGrise() });

const copier = ({ coupes, tranches }) => ({ coupes: [...coupes], tranches: tranches.map((t) => ({ ...t })) });

/** @param {Map<string, HTMLCanvasElement>} imagesDesManches identifiant => image d'une tranche */
export function pageManches(imagesDesManches, limites, lireImage) {
    return {
        manches: manchesGrises(),
        manche: 'gauche', // celle qu'on règle (les deux si elles sont liées)
        tranche: 0,
        couleur: '#c62a2f',
        luminosite: 100,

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
            this.regarderLaBulle();
        },

        /** Choix d'une manche sur la biaude ; `hauteur` (0 à 1) dit quelle tranche, si on la connaît. */
        choisirSurLaManche(cote, hauteur) {
            this.manches.liees = false;
            this.manche = cote;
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
            this.changerLaManche((manche) => Object.assign(manche, mancheGrise()));
            this.message = 'Tissu gris remis.';
        },
    };
}
