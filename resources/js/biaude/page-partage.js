/*
 * Montrer sa biaude : une image à envoyer (ou un fond d'écran), un lien, une
 * vidéo 360° et la fiche de fabrication en PDF. Tout est fait dans le
 * navigateur, sauf le lien (une copie figée, enregistrée sur le compte).
 */
import { enModeSombre, enregistrerLeFichier, nomDeFichier, peindreLeBandeau, peindreLeCiel } from './decor-image';
import * as serveur from './serveur';
import { creerCanvas } from './tissus';

const FORMATS = { image: [1080, 1350], fond: [1080, 2340] };

/** @param {() => ?object} laScene  @param {object} adresses partager, zagrisoscope… */
export function pagePartage(laScene, adresses, noms) {
    let image = null; // le PNG affiché
    let video = null; // { video, extension }
    let arret = null; // pour arrêter la vidéo en cours

    return {
        fenetre: null, // partage, video, menu, depart, photo, raccourcis, avis
        avis: '',
        partage: { pose: 'trois_quarts', format: 'image', apercu: '', message: '' },
        lien: '',
        liens: [], // ceux déjà créés
        qr: null,
        film: { part: 0, adresse: '', message: '' },
        ficheEnCours: false,

        ouvrirLaFenetre(nom) {
            this.fenetre = nom;
            this.$nextTick(() => this.$refs.fenetre.querySelector(`[data-fenetre="${nom}"] [autofocus], [data-fenetre="${nom}"] button`)?.focus({ preventScroll: true }));
        },

        fermerLaFenetre() {
            arret?.abort();
            this.fenetre = null;
        },

        prevenir(texte) {
            this.avis = texte;
            this.ouvrirLaFenetre('avis');
        },

        /** Ce qui s'écrit sous une image. */
        get identite() {
            return { buque: this.moutarde.buque.trim(), fams: this.moutarde.fams.trim(), bande: noms.bandes[this.bande]?.nom ?? '', proms: noms.proms };
        },

        /* ---------------- L'image ---------------- */

        ouvrirLePartage() {
            this.partage.message = '';
            this.lien = '';
            this.ouvrirLaFenetre('partage');
            this.preparerLImage();
        },

        choisirLImage(reglage) {
            Object.assign(this.partage, reglage);
            this.preparerLImage();
        },

        async preparerLImage() {
            const { pose, format } = this.partage;
            const [largeur, hauteur] = FORMATS[format];
            const canvas = creerCanvas([largeur, hauteur]);
            const dessin = canvas.getContext('2d');
            peindreLeCiel(dessin, largeur, hauteur, format === 'image', enModeSombre());
            laScene().photographier({ largeur, hauteur, pose, enHauteur: format === 'fond' }, (biaude) => dessin.drawImage(biaude, 0, 0));
            if (format === 'image') peindreLeBandeau(dessin, largeur, hauteur, this.identite);
            image = await new Promise((fini) => canvas.toBlob(fini, 'image/png'));
            URL.revokeObjectURL(this.partage.apercu);
            this.partage.apercu = URL.createObjectURL(image);
        },

        enregistrerLImage() {
            enregistrerLeFichier(`${nomDeFichier(this.partage.format === 'fond' ? 'fond-biaude' : 'ma-biaude', this.moutarde.buque)}.png`, image);
            this.partage.message = 'Image enregistrée.';
        },

        async copierLImage() {
            try {
                await navigator.clipboard.write([new ClipboardItem({ 'image/png': image })]);
                this.partage.message = 'Image copiée : colle-la dans ta conversation.';
            } catch {
                this.partage.message = 'Ce navigateur ne copie pas les images : enregistre-la plutôt.';
            }
        },

        /** Le partage du téléphone (messagerie, réseaux…), s'il existe. */
        get saitEnvoyer() {
            return Boolean(navigator.canShare?.({ files: [new File([], 'ma-biaude.png', { type: 'image/png' })] }));
        },

        envoyerLImage() {
            return navigator.share({ files: [new File([image], 'ma-biaude.png', { type: 'image/png' })] }).catch(() => {}); // renoncer n'est pas une erreur
        },

        /* ---------------- Le lien ---------------- */

        async creerLeLien() {
            this.partage.message = 'Création du lien…';
            try {
                const { adresse, qr } = await this.envoyer((reglages, pieces) => serveur.partager(adresses.liens, reglages, pieces));
                this.lien = adresse;
                this.qr = qr;
                this.partage.message = 'Lien prêt. Les PG connectés au site voient ta biaude en 3D, telle qu’elle est maintenant.';
                await this.relireLesApparences();
            } catch (e) {
                this.partage.message = this.expliquer(e);
            }
        },

        async supprimerLeLien(id) {
            try {
                await serveur.retirer(adresses.unLien.replace('__ID__', id));
                this.liens = this.liens.filter((l) => l.id !== id);
                this.message = 'Lien supprimé : son adresse ne marche plus.';
            } catch {
                this.message = 'La suppression a échoué. Réessaie.';
            }
        },

        async copierLeLien(adresse = this.lien) {
            try {
                await navigator.clipboard.writeText(adresse);
                this.partage.message = this.message = 'Lien copié.';
            } catch {
                this.partage.message = this.message = 'Copie impossible : sélectionne le lien et copie-le.';
            }
        },

        /* ---------------- La vidéo ---------------- */

        async ouvrirLaVideo() {
            const { filmer, saitFilmer } = await import('./film');
            if (!saitFilmer()) {
                this.prevenir('Ce navigateur ne sait pas enregistrer de vidéo. Essaie avec Chrome, Firefox ou Safari à jour.');
                return;
            }
            video = null;
            URL.revokeObjectURL(this.film.adresse);
            Object.assign(this.film, { part: 0, adresse: '', message: 'Enregistrement… (6 secondes)' });
            this.ouvrirLaFenetre('video');
            arret = new AbortController();
            try {
                video = await filmer(laScene(), this.identite, (part) => (this.film.part = part), arret.signal);
                if (!video) return;
                this.film.adresse = URL.createObjectURL(video.video);
                this.film.message = `Vidéo prête (${(video.video.size / 1048576).toFixed(1).replace('.', ',')} Mo).`;
            } catch (e) {
                console.error(e);
                this.film.message = 'La vidéo n’a pas pu être enregistrée. Réessaie, ou essaie un autre navigateur.';
            }
        },

        enregistrerLaVideo() {
            enregistrerLeFichier(`${nomDeFichier('ma-biaude-360', this.moutarde.buque)}.${video.extension}`, video.video);
        },

        /* ---------------- La fiche ---------------- */

        async telechargerLaFiche() {
            this.fenetre = null;
            this.ficheEnCours = true;
            try {
                const { faireLaFiche } = await import('./fiche');
                const nomsDeLaFiche = { ...noms, pieces: (piece) => this.nomDeLImage(piece) };
                const fiche = await faireLaFiche(laScene(), this.relever(), nomsDeLaFiche, this.identite, this.qr);
                enregistrerLeFichier(`${nomDeFichier('fiche-biaude', this.moutarde.buque)}.pdf`, fiche);
            } catch (e) {
                console.error(e);
                this.prevenir('La fiche n’a pas pu être faite. Réessaie.');
            }
            this.ficheEnCours = false;
        },

        /** Le titre d'une image dans la fiche. */
        nomDeLImage(piece) {
            const [genre, cote, suite, rang] = piece.split('_');
            if (genre === 'patch') return this.nomDuPatch(this.patchs[Number(cote)]?.id);
            if (genre === 'galon') return this.nomDuGalon(this.galons[Number(cote)]?.id);
            if (genre === 'manche') return `Manche ${cote}, image ${Number(rang ?? suite) + 1}`;

            return this.nomDeLaPiece(piece);
        },

        quitterLaPage() {
            arret?.abort();
            this.quitterLaRealite();
        },
    };
}
