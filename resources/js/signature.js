/*
 * « Signature gadz » (écran Livewire\Signature\Generateur, depuis Ressources).
 *
 * Tout se passe dans le navigateur : rien n'est envoyé au serveur. On dessine
 * la signature en SVG (prom's à gauche à la verticale, bande en haut, boquette
 * en bas, buque et fam's au milieu, boul'ss à droite, équerres dans les coins)
 * puis on l'exporte en SVG, PNG ou PDF. Les unités du dessin sont des mm.
 *
 * Sécurité : les textes sont échappés, les nombres bornés, les couleurs
 * contrôlées, et une image importée n'est jamais recopiée dans la page, elle
 * est seulement posée par <image href="data:…"> (un script qu'elle contiendrait
 * ne s'exécute pas).
 */
import { pdfDUneImage } from './signature/pdf';

const PX_PAR_MM = 12; // ≈ 300 dpi

const DEFAUTS = {
    buque: 'Buque',
    fams: "Fam’s",
    proms: "Prom’s",
    bande: 'Bande',
    boquette: 'Boquette',
    bouls: ["Boul'ss"],
    colonnes: 'auto',
    gauche: '',
    droite: '',
    orientationGauche: -90,
    orientationDroite: 90,
    tailleCotes: 10,
    sansBouls: false,
    promsEmpilees: false,
    policeBuque: 'clunsois',
    policeFams: 'clunsois',
    policeTextes: 'clunsois',
    tailleBuque: 18,
    tailleFams: 5,
    ecartFams: -1,
    tailleTextes: 5,
    largeur: 100,
    hauteur: 50,
    couleurTextes: '#000000',
    couleurEquerres: '#000000',
    couleurFond: '#ffffff',
    fondTransparent: true,
    equerres: true,
    tailleMotif: 60,
    opaciteMotif: 100,
};

/** Bornes des réglages chiffrés : [min, max]. */
const BORNES = {
    tailleCotes: [3, 24],
    tailleBuque: [8, 34],
    tailleFams: [3, 16],
    ecartFams: [-6, 10],
    tailleTextes: [3, 9],
    largeur: [60, 250],
    hauteur: [35, 150],
    tailleMotif: [10, 100],
    opaciteMotif: [10, 100],
};

const TEXTES = ['buque', 'fams', 'proms', 'bande', 'boquette', 'gauche', 'droite'];
const COULEURS = ['couleurTextes', 'couleurEquerres', 'couleurFond'];
const BOOLEENS = ['sansBouls', 'promsEmpilees', 'fondTransparent', 'equerres'];
const POLICES = ['policeBuque', 'policeFams', 'policeTextes'];
const ORIENTATIONS = [-90, 0, 90];
const ID_METADONNEES = 'signature-gadz-reglages';

const SYSTEME = [
    { id: 'serif', label: 'Serif (système)', css: 'serif' },
    { id: 'sans-serif', label: 'Sans-serif (système)', css: 'sans-serif' },
    { id: 'monospace', label: 'Monospace (système)', css: 'monospace' },
];

function borner(valeur, [min, max], repli) {
    const n = parseFloat(valeur);
    return Number.isNaN(n) ? repli : Math.min(max, Math.max(min, n));
}

function echapper(texte) {
    return String(texte)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&apos;');
}

function enBase64(tampon) {
    const octets = new Uint8Array(tampon);
    let texte = '';
    for (let i = 0; i < octets.length; i += 0x8000) {
        texte += String.fromCharCode.apply(null, octets.subarray(i, i + 0x8000));
    }
    return btoa(texte);
}

function lireEnAdresse(fichier) {
    return new Promise((resolve, reject) => {
        const lecteur = new FileReader();
        lecteur.onload = () => resolve(lecteur.result);
        lecteur.onerror = () => reject(lecteur.error);
        lecteur.readAsDataURL(fichier);
    });
}

function dimensionsDeLImage(adresse) {
    return new Promise((resolve, reject) => {
        const image = new Image();
        image.onload = () => resolve({ largeur: image.naturalWidth || 1, hauteur: image.naturalHeight || 1 });
        image.onerror = () => reject(new Error('image illisible'));
        image.src = adresse;
    });
}

const toile = document.createElement('canvas').getContext('2d');

/** Largeur d'un texte en mm. */
function largeurDuTexte(texte, famille, taille) {
    if (!texte) return 0;
    toile.font = `${taille * 10}px ${famille}`;
    return toile.measureText(texte).width / 10;
}

/** Les lettres d'un texte, avec la hauteur de leur ligne : une apostrophe prend peu de place. */
function lettresEmpilees(texte, taille) {
    return (texte.match(/\P{M}\p{M}*/gu) ?? []).map((signe) => ({
        signe,
        hauteur: /^['’‘`´ʼ]/u.test(signe) ? taille * 0.5 : taille * 1.05,
    }));
}

/** La pile de lettres, centrée sur `cy`, une lettre droite sous l'autre. */
function pileSvg(lettres, x, cy, style, texte) {
    let y = cy - lettres.reduce((somme, l) => somme + l.hauteur, 0) / 2;
    return lettres
        .map((l, i) => {
            const centre = y + l.hauteur / 2;
            y += l.hauteur;
            return texte(`proms-${i}`, x, centre, l.signe, style);
        })
        .join('');
}

/** Les équerres : deux traits en L emboîtés, dans un coin (haut gauche, puis retournés). */
function equerres(L, H, couleur, k) {
    const trait = `fill="none" stroke="${couleur}" stroke-width="0.8" stroke-linecap="round" stroke-linejoin="bevel"`;
    const coin = `<path ${trait} d="M6 18V10h4V6h8"/><path ${trait} d="M8 14V8h6"/>`;
    return `<g id="equerres">
      <g transform="scale(${k})">${coin}</g>
      <g transform="translate(${L} 0) scale(${-k} ${k})">${coin}</g>
      <g transform="translate(0 ${H}) scale(${k} ${-k})">${coin}</g>
      <g transform="translate(${L} ${H}) scale(${-k} ${-k})">${coin}</g>
    </g>`;
}

// Ce script n'est chargé que par sa page (@vite dans la vue). Arrivé par
// wire:navigate, Alpine tourne déjà : « alpine:init » ne repassera pas.
const inscrire = () => {
    window.Alpine.data('signature', (options) => ({
        r: { ...DEFAUTS, bouls: [...DEFAUTS.bouls], ...options.depart },
        polices: [...SYSTEME],
        tailles: null,
        logo: null, // { adresse, rapport }
        motif: null, // { adresse }
        svg: '',
        message: '',
        erreur: false,
        occupe: false,
        glisse: null,
        minuteur: null,

        async init() {
            this.polices = [
                ...options.polices.map((p) => ({ ...p, css: `'${p.id}'`, adresse: p.url })),
                ...SYSTEME,
            ];
            this.dessiner();
            for (const cle of Object.keys(DEFAUTS)) {
                if (cle !== 'bouls') this.$watch(`r.${cle}`, () => this.dessiner());
            }
            this.$watch('r.bouls', () => this.dessiner());
            this.$watch('r.gauche', (v) => { if (v.trim() !== '') this.r.sansBouls = true; });
            this.$watch('r.droite', (v) => { if (v.trim() !== '') this.r.sansBouls = true; });

            // Les polices du site se chargent à la demande : on redessine une fois prêtes.
            await Promise.all(options.polices.map((p) => this.chargerPolice(p.id, p.url)));
            this.dessiner();
        },

        // ---------- polices ----------
        async chargerPolice(id, source) {
            try {
                const contenu = typeof source === 'string' ? await (await fetch(source, { credentials: 'same-origin' })).arrayBuffer() : source;
                const face = new FontFace(id, contenu.slice(0));
                await face.load();
                document.fonts.add(face);
                const police = this.polices.find((p) => p.id === id);
                if (police) police.donnees = enBase64(contenu);
            } catch {
                /* la police reste celle du système */
            }
        },

        async ajouterPolice(evenement) {
            const fichier = evenement.target.files?.[0];
            if (!fichier) return;
            const extension = (fichier.name.split('.').pop() || '').toLowerCase();
            if (!['ttf', 'otf', 'woff', 'woff2'].includes(extension)) {
                return this.dire('Cette police n’est pas lisible (.ttf, .otf, .woff ou .woff2).', true);
            }
            const id = `perso-${this.polices.length}`;
            const nom = fichier.name.replace(/\.[^.]+$/, '').replace(/[^\p{L}\p{N} _-]/gu, '').slice(0, 40) || 'Police';
            try {
                const tampon = await fichier.arrayBuffer();
                this.polices.unshift({ id, label: `${nom} (ajoutée)`, css: `'${id}'`, format: { ttf: 'truetype', otf: 'opentype', woff: 'woff', woff2: 'woff2' }[extension], mime: `font/${extension}` });
                await this.chargerPolice(id, tampon);
                this.r.policeBuque = id;
                this.dire(`Police « ${nom} » ajoutée. Elle reste dans ton navigateur.`);
            } catch {
                this.polices.shift();
                this.dire('Cette police n’est pas lisible.', true);
            }
        },

        police(id) {
            return this.polices.find((p) => p.id === id) ?? this.polices[0];
        },

        // ---------- images ----------
        async choisirLogo(evenement) {
            const fichier = evenement.target.files?.[0];
            if (!fichier) return;
            try {
                const adresse = await this.adresseSure(fichier);
                const { largeur, hauteur } = await dimensionsDeLImage(adresse);
                this.logo = { adresse, rapport: largeur / hauteur };
                this.dessiner();
            } catch {
                this.dire('Cette image n’est pas lisible.', true);
            }
        },

        retirerLogo() {
            this.logo = null;
            this.dessiner();
        },

        /** Une image (PNG, JPEG, WebP ou SVG) en adresse « data: ». */
        async adresseSure(fichier) {
            if (fichier.size > 5 * 1024 * 1024) throw new Error('trop lourd');
            const adresse = await lireEnAdresse(fichier);
            if (!/^data:image\/(png|jpeg|webp|gif|svg\+xml);/.test(adresse)) throw new Error('type');
            return adresse;
        },

        async importer(evenement) {
            const fichier = evenement.target.files?.[0];
            if (!fichier) return;
            try {
                if (fichier.type === 'image/svg+xml' || fichier.name.toLowerCase().endsWith('.svg')) {
                    const texte = await fichier.text();
                    const reglages = this.reglagesDuSvg(texte);
                    if (reglages) {
                        this.appliquer(reglages);
                        return this.dire('Signature reprise.');
                    }
                }
                this.motif = { adresse: await this.adresseSure(fichier) };
                this.dessiner();
                this.dire('Motif ajouté derrière la signature.');
            } catch {
                this.dire('Ce fichier n’est pas lisible.', true);
            }
        },

        retirerMotif() {
            this.motif = null;
            this.dessiner();
        },

        /** Les réglages cachés dans un SVG fait par ce générateur, ou null. */
        reglagesDuSvg(texte) {
            const doc = new DOMParser().parseFromString(texte, 'image/svg+xml');
            const noeud = doc.getElementById(ID_METADONNEES);
            if (!noeud) return null;
            try {
                return JSON.parse(noeud.textContent);
            } catch {
                return null;
            }
        },

        /** Recopie des réglages venus d'un fichier : champ par champ, rien d'inconnu ne passe. */
        appliquer(source) {
            const r = { ...this.r };
            for (const cle of TEXTES) if (typeof source[cle] === 'string') r[cle] = source[cle].slice(0, 80);
            if (Array.isArray(source.bouls)) r.bouls = source.bouls.filter((b) => typeof b === 'string').slice(0, 60).map((b) => b.slice(0, 80));
            if (['auto', '1', '2', '3'].includes(String(source.colonnes))) r.colonnes = String(source.colonnes);
            for (const [cle, bornes] of Object.entries(BORNES)) if (cle in source) r[cle] = borner(source[cle], bornes, r[cle]);
            for (const cle of COULEURS) if (/^#[0-9a-f]{6}$/i.test(source[cle] ?? '')) r[cle] = source[cle];
            for (const cle of BOOLEENS) if (typeof source[cle] === 'boolean') r[cle] = source[cle];
            for (const cle of ['orientationGauche', 'orientationDroite']) if (ORIENTATIONS.includes(Number(source[cle]))) r[cle] = Number(source[cle]);
            for (const cle of POLICES) if (this.polices.some((p) => p.id === source[cle])) r[cle] = source[cle];
            this.r = r;
        },

        reinitialiser() {
            this.r = { ...DEFAUTS, bouls: [...DEFAUTS.bouls], ...options.depart };
            this.logo = null;
            this.motif = null;
            this.dessiner();
            this.dire('Réglages remis à zéro.');
        },

        // ---------- boul'ss ----------
        ajouterBouls() {
            this.r.bouls.push('');
            this.$nextTick(() => {
                const champs = this.$root.querySelectorAll('[data-bouls] input');
                champs[champs.length - 1]?.focus();
            });
        },

        retirerBouls(i) {
            this.r.bouls.splice(i, 1);
        },

        prendre(i) {
            this.glisse = i;
        },

        poser(i) {
            if (this.glisse === null || this.glisse === i) return;
            const [ligne] = this.r.bouls.splice(this.glisse, 1);
            this.r.bouls.splice(i, 0, ligne);
            this.glisse = null;
        },

        monter(i, sens) {
            const j = i + sens;
            if (j < 0 || j >= this.r.bouls.length) return;
            const [ligne] = this.r.bouls.splice(i, 1);
            this.r.bouls.splice(j, 0, ligne);
        },

        // ---------- dessin ----------
        dessiner() {
            this.svg = this.construire({ unite: '', fondOpaque: true });
        },

        /** Le SVG en texte. `unite` : « mm » pour l'export, « » pour l'aperçu qui s'adapte à la page. */
        construire({ unite = 'mm', largeurPx = null, hauteurPx = null, fondOpaque = false, avecPolices = false } = {}) {
            const r = this.r;
            const lignes = r.sansBouls ? [] : r.bouls.map((b) => b.trim()).filter(Boolean);
            const interligne = r.tailleTextes * 1.25;
            const pt = (id) => this.police(id).css;

            // Les mesures : de quoi ne jamais superposer deux textes.
            const lBande = largeurDuTexte(r.bande, pt(r.policeTextes), r.tailleTextes);
            const lBoquette = largeurDuTexte(r.boquette, pt(r.policeTextes), r.tailleTextes);
            const lBuque = largeurDuTexte(r.buque, pt(r.policeBuque), r.tailleBuque);
            const avecFams = Boolean(this.logo) || r.fams.trim() !== '';
            const lFams = this.logo ? r.tailleFams * this.logo.rapport : largeurDuTexte(r.fams, pt(r.policeFams), r.tailleFams);
            // La prom's tournée, ou en lettres empilées (l'apostrophe a sa propre ligne, peu haute).
            const lettresProms = r.promsEmpilees ? lettresEmpilees(r.proms.trim(), r.tailleTextes) : [];
            const hauteurPile = lettresProms.reduce((somme, l) => somme + l.hauteur, 0);
            const epaisseurProms = !r.proms.trim() ? 0
                : r.promsEmpilees ? Math.max(...lettresProms.map((l) => largeurDuTexte(l.signe, pt(r.policeTextes), r.tailleTextes)), r.tailleTextes * 0.5)
                    : r.tailleTextes * 0.9;
            const aGauche = r.gauche.trim() !== '';
            const aDroite = r.droite.trim() !== '';
            const mesureCote = (texte, orientation) => {
                const l = largeurDuTexte(texte, pt(r.policeTextes), r.tailleCotes);
                const h = r.tailleCotes * 0.9;
                return orientation === 0 ? { epaisseur: l, longueur: h } : { epaisseur: h, longueur: l };
            };
            const cg = aGauche ? mesureCote(r.gauche, r.orientationGauche) : { epaisseur: 0, longueur: 0 };
            const cd = aDroite ? mesureCote(r.droite, r.orientationDroite) : { epaisseur: 0, longueur: 0 };

            // Les boul'ss en colonnes.
            const hauteurMax = Math.max(1, Math.floor((r.hauteur - 12) / interligne));
            let nbColonnes = lignes.length === 0 ? 0 : r.colonnes === 'auto'
                ? (lignes.length <= hauteurMax ? 1 : lignes.length <= hauteurMax * 2 ? 2 : 3)
                : Math.min(3, Number(r.colonnes) || 1);
            nbColonnes = Math.min(nbColonnes, lignes.length);
            const parColonne = nbColonnes ? Math.ceil(lignes.length / nbColonnes) : 0;
            const colonnes = [];
            for (let c = 0; c < nbColonnes; c++) {
                const tranche = lignes.slice(c * parColonne, (c + 1) * parColonne);
                if (tranche.length) colonnes.push({ lignes: tranche, largeur: Math.max(...tranche.map((t) => largeurDuTexte(t, pt(r.policeTextes), r.tailleTextes))) });
            }
            const largeurBouls = colonnes.reduce((s, c) => s + c.largeur, 0) + Math.max(0, colonnes.length - 1) * 3;

            const k = Math.min(1.5, Math.max(0.85, Math.min(r.largeur / 100, r.hauteur / 50)));
            // Un texte vertical doit tenir entre les équerres du haut et du bas.
            const longueurProms = !epaisseurProms ? 0 : r.promsEmpilees ? hauteurPile : largeurDuTexte(r.proms, pt(r.policeTextes), r.tailleTextes);
            const longueurVerticale = Math.max(
                longueurProms,
                aGauche && r.orientationGauche !== 0 ? cg.longueur : 0,
                aDroite && r.orientationDroite !== 0 ? cd.longueur : 0,
            );
            const voulueL = borner(r.largeur, BORNES.largeur, DEFAUTS.largeur);
            const voulueH = borner(r.hauteur, BORNES.hauteur, DEFAUTS.hauteur);
            // La place qu'il faut aux textes, qui peut dépasser les dimensions demandées.
            const hMini = Math.ceil(Math.max(voulueH, parColonne * interligne + 12, longueurVerticale ? longueurVerticale + 2 * 18 * k + 4 : 0));
            const marge = 18 * k + 2.5; // jusqu'où avancent les équerres

            const xProms = 6.5 * k;
            const xGauche = epaisseurProms
                ? Math.max(xProms + epaisseurProms / 2 + cg.epaisseur / 2 + 3, cg.epaisseur / 2 + 2.5)
                : Math.max(6.5 * k, cg.epaisseur / 2 + 2.5);
            const xDroite0 = Math.max(6.5 * k, cd.epaisseur / 2 + 2.5);
            const gaucheLibre = Math.max(marge, aGauche ? xGauche + cg.epaisseur / 2 + 4 : epaisseurProms ? xProms + epaisseurProms / 2 + 4 : 0);
            const droiteLibre = Math.max(marge, xDroite0 + cd.epaisseur / 2 + 4, colonnes.length ? largeurBouls + 12 * k + 4 : 0);

            const lMini = Math.ceil(Math.max(
                voulueL,
                lBande + 2 * marge,
                lBoquette + 2 * marge,
                Math.max(lBuque, lFams) + 2 * Math.max(gaucheLibre, droiteLibre),
            ));
            // Le dessin garde les proportions demandées : s'il est trop chargé, il est réduit, jamais déformé.
            const L = Math.max(lMini, (hMini * voulueL) / voulueH);
            const H = (L * voulueH) / voulueL;
            const reduction = Math.round((voulueL / L) * 100);

            const cx = L / 2;
            const cy = H / 2;
            const yBuque = avecFams ? cy - r.tailleFams * 0.55 : cy;
            const yFams = Math.min(yBuque + r.tailleBuque * 0.45 + r.tailleFams * 0.55 + 0.5 + (avecFams ? r.ecartFams : 0), H - 9.5);
            const xDroite = L - xDroite0;
            const xBouls = L - 12 * k - largeurBouls;

            const style = (police, taille) => `font-family:${this.police(police).css};font-size:${taille}px;fill:${r.couleurTextes}`;
            const texte = (id, x, y, contenu, st, ancre = 'middle', extra = '') =>
                `<text id="${id}" x="${x}" y="${y}" text-anchor="${ancre}" dominant-baseline="central"${extra} style="${st}">${echapper(contenu)}</text>`;
            const tourne = (angle, x, y) => (angle === 0 ? '' : ` transform="rotate(${angle} ${x} ${y})"`);

            let boulsSvg = '';
            let decalage = xBouls;
            colonnes.forEach((col, c) => {
                const y0 = cy - ((col.lignes.length - 1) * interligne) / 2;
                const tspans = col.lignes.map((t, i) => `<tspan x="${decalage}" y="${y0 + i * interligne}">${echapper(t)}</tspan>`).join('');
                boulsSvg += `<text id="bouls-${c}" x="${decalage}" y="${y0}" text-anchor="start" dominant-baseline="central" style="${style(r.policeTextes, r.tailleTextes)}">${tspans}</text>`;
                decalage += col.largeur + 3;
            });

            let famsSvg = '';
            if (this.logo) {
                const h = r.tailleFams;
                const l = h * this.logo.rapport;
                famsSvg = `<image id="logo-fams" x="${cx - l / 2}" y="${yFams - h / 2}" width="${l}" height="${h}" href="${this.logo.adresse}" preserveAspectRatio="xMidYMid meet"/>`;
            } else if (avecFams) {
                famsSvg = texte('fams', cx, yFams, r.fams, style(r.policeFams, r.tailleFams));
            }

            let motifSvg = '';
            if (this.motif) {
                const l = (L * r.tailleMotif) / 100;
                const h = (H * r.tailleMotif) / 100;
                motifSvg = `<image id="motif" x="${(L - l) / 2}" y="${(H - h) / 2}" width="${l}" height="${h}" href="${this.motif.adresse}" opacity="${(r.opaciteMotif / 100).toFixed(2)}" preserveAspectRatio="xMidYMid meet"/>`;
            }

            const fond = !r.fondTransparent || fondOpaque
                ? `<rect id="fond" x="0" y="0" width="${L}" height="${H}" fill="${r.fondTransparent ? '#ffffff' : r.couleurFond}"/>`
                : '';

            let styles = '';
            if (avecPolices) {
                const utilisees = new Set([r.policeBuque, r.policeFams, r.policeTextes]);
                const regles = [...utilisees]
                    .map((id) => this.polices.find((p) => p.id === id))
                    .filter((p) => p?.donnees)
                    .map((p) => `@font-face{font-family:'${p.id}';src:url(data:${p.mime ?? 'font/ttf'};base64,${p.donnees}) format('${p.format ?? 'truetype'}')}`);
                if (regles.length) styles = `<defs><style>${regles.join('')}</style></defs>`;
            }

            const reglages = {};
            for (const cle of [...TEXTES, ...COULEURS, ...BOOLEENS, ...POLICES, 'colonnes', 'orientationGauche', 'orientationDroite', ...Object.keys(BORNES)]) reglages[cle] = r[cle];
            reglages.bouls = r.bouls;
            const metadonnees = unite ? `<metadata id="${ID_METADONNEES}">${echapper(JSON.stringify(reglages))}</metadata>` : '';

            const taille = unite
                ? ` width="${largeurPx ?? `${voulueL}${unite}`}" height="${hauteurPx ?? `${voulueH}${unite}`}"`
                : '';

            this.tailles = { largeur: voulueL, hauteur: voulueH, reduction };

            return `<svg xmlns="http://www.w3.org/2000/svg"${taille} viewBox="0 0 ${L} ${H}" role="img" aria-label="Signature gadz">${metadonnees}${styles}<g id="signature-gadz">${fond}${motifSvg}${r.equerres ? equerres(L, H, r.couleurEquerres, k) : ''}${texte('bande', cx, 6.5, r.bande, style(r.policeTextes, r.tailleTextes))}${texte('buque', cx, yBuque, r.buque, style(r.policeBuque, r.tailleBuque))}${famsSvg}${!epaisseurProms ? '' : r.promsEmpilees ? pileSvg(lettresProms, xProms, cy, style(r.policeTextes, r.tailleTextes), texte) : texte('proms', xProms, cy, r.proms, style(r.policeTextes, r.tailleTextes), 'middle', tourne(-90, xProms, cy))}${aGauche ? texte('cote-gauche', xGauche, cy, r.gauche, style(r.policeTextes, r.tailleCotes), 'middle', tourne(r.orientationGauche, xGauche, cy)) : ''}${aDroite ? texte('cote-droit', xDroite, cy, r.droite, style(r.policeTextes, r.tailleCotes), 'middle', tourne(r.orientationDroite, xDroite, cy)) : ''}${boulsSvg}${texte('boquette', cx, H - 6.5, r.boquette, style(r.policeTextes, r.tailleTextes))}</g></svg>`;
        },

        // ---------- export ----------
        nomDeFichier(extension) {
            const base = (this.r.buque || 'signature').normalize('NFD').replace(/[̀-ͯ]/g, '').replace(/[^A-Za-z0-9_-]+/g, '-').replace(/^-+|-+$/g, '') || 'signature';
            return `signature-${base}.${extension}`;
        },

        telecharger(blob, nom) {
            const lien = document.createElement('a');
            lien.href = URL.createObjectURL(blob);
            lien.download = nom;
            document.body.appendChild(lien);
            lien.click();
            lien.remove();
            setTimeout(() => URL.revokeObjectURL(lien.href), 2000);
        },

        exporterSvg() {
            const texte = `<?xml version="1.0" encoding="UTF-8"?>\n${this.construire({ avecPolices: true })}`;
            this.telecharger(new Blob([texte], { type: 'image/svg+xml' }), this.nomDeFichier('svg'));
            this.dire('SVG téléchargé.');
        },

        /** Le dessin en pixels : une toile à 12 px par mm. */
        async enToile({ fondOpaque = false } = {}) {
            const texte = this.construire({ avecPolices: true, fondOpaque });
            const { largeur, hauteur } = this.tailles;
            const l = Math.round(largeur * PX_PAR_MM);
            const h = Math.round(hauteur * PX_PAR_MM);
            const adaptee = texte.replace(`width="${largeur}mm" height="${hauteur}mm"`, `width="${l}" height="${h}"`);
            const adresse = URL.createObjectURL(new Blob([adaptee], { type: 'image/svg+xml' }));
            try {
                const image = await new Promise((resolve, reject) => {
                    const i = new Image();
                    i.onload = () => resolve(i);
                    i.onerror = () => reject(new Error('dessin'));
                    i.src = adresse;
                });
                const toileExport = document.createElement('canvas');
                toileExport.width = l;
                toileExport.height = h;
                toileExport.getContext('2d').drawImage(image, 0, 0, l, h);
                return toileExport;
            } finally {
                URL.revokeObjectURL(adresse);
            }
        },

        async exporterPng() {
            await this.exporter('PNG', async () => {
                const t = await this.enToile();
                const blob = await new Promise((resolve) => t.toBlob(resolve, 'image/png'));
                this.telecharger(blob, this.nomDeFichier('png'));
            });
        },

        async exporterPdf() {
            await this.exporter('PDF', async () => {
                const t = await this.enToile({ fondOpaque: true });
                const jpeg = await new Promise((resolve) => t.toBlob(resolve, 'image/jpeg', 0.95));
                const octets = new Uint8Array(await jpeg.arrayBuffer());
                const { largeur, hauteur } = this.tailles;
                this.telecharger(pdfDUneImage(octets, t.width, t.height, largeur, hauteur), this.nomDeFichier('pdf'));
            });
        },

        async exporter(nom, travail) {
            this.occupe = true;
            try {
                await travail();
                this.dire(`${nom} téléchargé.`);
            } catch {
                this.dire(`Le ${nom} n’a pas pu être fait. Si tu as ajouté une image, essaie sans.`, true);
            } finally {
                this.occupe = false;
            }
        },

        dire(texte, erreur = false) {
            this.message = texte;
            this.erreur = erreur;
            clearTimeout(this.minuteur);
            this.minuteur = setTimeout(() => { this.message = ''; }, 5000);
        },

        destroy() {
            clearTimeout(this.minuteur);
        },
    }));
};

if (window.Alpine) {
    inscrire();
} else {
    document.addEventListener('alpine:init', inscrire);
}
