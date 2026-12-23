/*
 * « Ma biaude en 3D » (écran Livewire\Biaude\Configurateur).
 *
 * Ici, seulement la page : les bulles, les champs, les apparences enregistrées.
 * Le reste est dans resources/js/biaude/ : tissus.js (dessin), geometrie.js
 * (pièces cousues), scene.js (3D et gestes), sauvegardes.js, polices.js.
 * La 3D pèse lourd : elle n'est téléchargée qu'à l'ouverture de cette page.
 */
import * as local from './biaude/sauvegardes';
import * as serveur from './biaude/serveur';
import * as tissus from './biaude/tissus';

const PIECES = ['moutarde', 'zados', 'col', 'rallonge'];
const PIECES_EN_IMAGE = ['zados', 'col', 'rallonge'];
const TITRES = { moutarde: 'Moutarde', zados: 'Zados', col: 'Col de prom’s', rallonge: 'Rallonge', sauvegardes: 'Apparences' };

/** L'image d'exemple déposée sur le serveur : on enregistre ce mot plutôt que l'image. */
const EXEMPLE = 'exemple';

function sansMouvement() {
    const choix = document.documentElement.dataset.mouvement;
    return choix === 'reduit' || (choix !== 'normal' && window.matchMedia('(prefers-reduced-motion: reduce)').matches);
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

document.addEventListener('alpine:init', () => {
    window.Alpine.data('biaude', ({ pg, buque, fams, fichiers, apparences: adressesApparences }) => {
        // Hors de l'état d'Alpine : il n'a pas à surveiller la scène ni les images.
        let scene = null;
        let polices = null;
        const canvas = Object.fromEntries(PIECES.map((nom) => [nom, tissus.creerCanvas(tissus.TAILLES[nom])]));
        const images = {}; // zados, col, rallonge => image affichée, ou null
        const sources = {}; // zados, col, rallonge => EXEMPLE, fichier importé, ou null
        const policesImportees = new Map(); // nom => fichier
        let glisse = null;

        return {
            vues: [],
            chargement: 'Chargement de la biaude…',
            erreur: false,
            rendu: false,
            bulle: null,
            etiquette: { texte: '', x: 0, y: 0 },

            moutarde: { buque, fams, policeBuque: 'Smokum', policeFams: 'Fugaz One', tailleBuque: 100, tailleFams: 100 },
            policesBuque: ['Smokum', 'Rye', 'Sancreek'],
            policesFams: ['Fugaz One', 'Kaushan Script', 'Sigmar One'],
            cadrage: 'remplir',
            portees: { zados: false, col: false, rallonge: false },
            message: '',

            nom: '',
            enregistrement: false,
            apparences: [],
            aReprendre: 0,
            aConfirmer: null,

            get titre() {
                return TITRES[this.bulle] ?? '';
            },

            async init() {
                this.mesurerLeDessus();
                this.$watch('moutarde', () => this.dessinerMoutarde());
                this.$watch('cadrage', () => this.dessiner('zados'));

                try {
                    const [moteur, modulePolices] = await Promise.all([import('./biaude/scene'), import('./biaude/polices')]);
                    if (!this.$root.isConnected) return; // déjà parti sur une autre page
                    polices = modulePolices;
                    this.vues = moteur.VUES;
                    scene = moteur.creerScene(this.$refs.scene, canvas, {
                        sansMouvement,
                        surSurvol: (piece, position) => {
                            this.etiquette = piece ? { texte: `${TITRES[piece]} : cliquer pour modifier`, ...position } : { texte: '', x: 0, y: 0 };
                        },
                        surChoix: (piece) => this.ouvrir(piece),
                    });

                    await Promise.all([
                        scene.charger(fichiers.modele, (octets) => {
                            this.chargement = `Chargement de la biaude… ${(octets / 1048576).toFixed(1).replace('.', ',')} Mo`;
                        }),
                        this.chargerLesPolices(),
                        ...PIECES_EN_IMAGE.map((piece) => this.chargerLExemple(piece)),
                    ]);
                    this.chargement = '';
                } catch (e) {
                    console.error(e);
                    this.erreur = true;
                    this.chargement = 'La biaude ne s’affiche pas. Recharge la page, ou essaie un autre navigateur.';
                }
                await this.relireLesApparences();
            },

            destroy() {
                scene?.detruire();
                scene = null;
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
                if (!fichiers[piece]) {
                    this.poserImage(piece, null, null);
                    return;
                }
                try {
                    this.poserImage(piece, await lireImage(fichiers[piece]), EXEMPLE);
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
                this.montrer('moutarde', true);
            },

            poserImage(piece, image, source) {
                images[piece] = image;
                sources[piece] = source;
                this.portees[piece] = image !== null;
                this.dessiner(piece);
            },

            dessiner(piece) {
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

            /* ---------------- Bulles ---------------- */

            ouvrir(nom) {
                if (this.bulle === nom) {
                    this.fermer();
                    return;
                }
                this.bulle = nom;
                this.message = '';
                this.aConfirmer = null;
                if (['moutarde', 'zados', 'rallonge'].includes(nom)) this.voirLeDos();
                this.$nextTick(() => this.faireDeLaPlace());
            },

            fermer() {
                if (!this.bulle) return;
                const nom = this.bulle;
                this.bulle = null;
                scene?.decaler(0, 0, 1);
                this.$root.querySelector(`[data-piece="${nom}"]`)?.focus({ preventScroll: true });
            },

            voirLeDos() {
                scene?.allerALaVue(this.vues.find((vue) => vue.nom === 'Dos'));
            },

            choisirLaVue(vue) {
                scene?.allerALaVue(vue);
            },

            changerDeMode(rendu) {
                this.rendu = rendu;
                if (rendu) this.fermer();
                scene?.permettreLaSelection(!rendu);
            },

            /** La bulle ne cache pas la biaude : à droite sur PC, en bas sur téléphone, la vue se décale d'autant. */
            faireDeLaPlace() {
                if (!this.bulle) return;
                const bulle = this.$refs.bulle;
                if (getComputedStyle(bulle).position === 'absolute') scene?.decaler((bulle.offsetWidth + 24) / 2, 0, 1);
                else scene?.decaler(0, this.$refs.scene.clientHeight * 0.25, 1.8);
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
                this.$root.style.setProperty('--biaude-dessus', `${this.$root.getBoundingClientRect().top + window.scrollY}px`);
            },

            /** La fenêtre a changé de taille : la bulle reprend sa place. */
            replacer() {
                this.mesurerLeDessus();
                for (const bord of ['left', 'top', 'right']) this.$refs.bulle.style.removeProperty(bord);
                this.faireDeLaPlace();
            },

            /* ---------------- Importer ---------------- */

            async importerImage(piece, e) {
                const fichier = e.target.files[0];
                if (!fichier) return;
                try {
                    this.poserImage(piece, await lireImage(fichier), fichier);
                    this.message = `Image « ${fichier.name} » posée.`;
                } catch {
                    this.message = 'Cette image ne se lit pas. Essaie un PNG ou un JPG.';
                }
                e.target.value = ''; // pour pouvoir reprendre le même fichier
            },

            retirer(piece) {
                this.poserImage(piece, null, null);
                this.message = fichiers[piece] ? 'Retiré. Tu peux remettre l’exemple.' : 'Retiré.';
            },

            async remettreLExemple(piece) {
                await this.chargerLExemple(piece);
                this.message = 'Exemple remis.';
            },

            aUnExemple(piece) {
                return Boolean(fichiers[piece]);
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
                    this.apparences = (await serveur.lister(adressesApparences)).map(({ id, nom, date }) => ({
                        id,
                        nom,
                        date: new Date(date).toLocaleString('fr-FR', { dateStyle: 'short', timeStyle: 'short' }),
                    }));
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
                    const { reglages, pieces } = await this.decrire();
                    await serveur.enregistrer(adressesApparences, nom, reglages, pieces);
                    await this.relireLesApparences();
                    this.message = `« ${nom} » est enregistrée sur ton compte.`;
                } catch (e) {
                    this.message = e?.statut === 422 ? e.message : 'L’enregistrement a échoué. Réessaie.';
                }
                this.enregistrement = false;
            },

            /** Tout ce qu'il faut pour retrouver la biaude affichée (les polices importées restent ici). */
            async decrire() {
                const pieces = {};
                for (const piece of PIECES_EN_IMAGE) {
                    const source = sources[piece];
                    if (!images[piece]) pieces[piece] = null;
                    else if (source === EXEMPLE) pieces[piece] = EXEMPLE;
                    // Une image pivotée n'a plus de fichier : on envoie ce qui est affiché.
                    else if (!source) pieces[piece] = await new Promise((fini) => images[piece].toBlob(fini, 'image/png'));
                    // Une image rechargée depuis le compte : on la relit à son adresse.
                    else if (typeof source === 'string') pieces[piece] = await (await fetch(source, { credentials: 'same-origin' })).blob();
                    else pieces[piece] = source;
                }
                const { buque, fams, policeBuque, policeFams, tailleBuque, tailleFams } = this.moutarde;

                return { reglages: { moutarde: { buque, fams, policeBuque, policeFams, tailleBuque, tailleFams }, cadrage: this.cadrage }, pieces };
            },

            async charger(id) {
                try {
                    const apparence = await serveur.lire(adressesApparences, id);

                    this.cadrage = apparence.cadrage;
                    for (const piece of PIECES_EN_IMAGE) {
                        const source = apparence.pieces[piece];
                        if (source === EXEMPLE) await this.chargerLExemple(piece);
                        else this.poserImage(piece, source ? await lireImage(source) : null, source);
                    }
                    // Une police importée sur un autre appareil n'est pas là : la police libre par défaut la remplace.
                    const moutarde = { ...apparence.moutarde };
                    if (!this.policesBuque.includes(moutarde.policeBuque)) moutarde.policeBuque = this.policesBuque[0];
                    if (!this.policesFams.includes(moutarde.policeFams)) moutarde.policeFams = this.policesFams[0];
                    Object.assign(this.moutarde, moutarde);
                    this.relireLesListes();
                    this.nom = apparence.nom;
                    this.message = `« ${apparence.nom} » est affichée.`;
                } catch (e) {
                    console.error(e);
                    this.message = 'Cette apparence ne se lit plus.';
                }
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
    });
});
