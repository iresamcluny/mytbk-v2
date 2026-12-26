/*
 * Les blasons cousus sur la poche haut gauche, un par bande. Celui de Paris est
 * dessiné ici ; les autres sont des dessins de resources/blasons, avec leur
 * auteur et leur licence (Blasons.php, resources/blasons/LICENCES.md).
 */
import { alleger, creerCanvas } from './tissus';

const CREME = '#f4efe4';
const ENCRE = '#2a2320';
const VOILE = '#f4f2ee';
const OR = '#f2c230';

/** Trace un chemin écrit en une ligne, comme dans un dessin SVG, puis le remplit et le borde. */
function tracer(dessin, chemin, { fond = null, bord = null, epaisseur = 3 }) {
    const trace = new Path2D(chemin);
    if (fond) {
        dessin.fillStyle = fond;
        dessin.fill(trace);
    }
    if (bord) {
        dessin.strokeStyle = bord;
        dessin.lineWidth = epaisseur;
        dessin.stroke(trace);
    }
}

function fleurDeLys(dessin, x, y) {
    dessin.save();
    dessin.translate(x, y);
    dessin.scale(1.7, 1.7);
    const style = { fond: OR, bord: '#8a6410', epaisseur: 1.2 };
    tracer(dessin, 'M0 -16 C6 -9 6 -2 0 6 C-6 -2 -6 -9 0 -16 Z', style);
    tracer(dessin, 'M2 4 C6 -8 16 -8 15 1 C14 -3 9 -3 7 4 Z', style);
    tracer(dessin, 'M-2 4 C-6 -8 -16 -8 -15 1 C-14 -3 -9 -3 -7 4 Z', style);
    tracer(dessin, 'M-8 4 H8 V7.5 H-8 Z', style);
    tracer(dessin, 'M-2 8 H2 L5 15 L0 12 L-5 15 Z', style);
    dessin.restore();
}

/** Paris : une nef d'argent sur champ rouge, sous un chef bleu semé de fleurs de lys. */
function dessinerParis() {
    const canvas = creerCanvas([400, 470]);
    const dessin = canvas.getContext('2d');
    const ecu = 'M12 12 H388 V273 C388 385 248 423 200 460 C152 423 12 385 12 273 Z';

    dessin.save();
    dessin.clip(new Path2D(ecu));
    tracer(dessin, 'M0 127 H400 V470 H0 Z', { fond: '#d3212c' });
    tracer(dessin, 'M0 0 H400 V127 H0 Z', { fond: '#1d3c9b' });
    for (const x of [56, 128, 200, 272, 344]) fleurDeLys(dessin, x, 46);
    for (const x of [92, 164, 236, 308]) fleurDeLys(dessin, x, 99);
    tracer(dessin, 'M0 124 H400 V130 H0 Z', { fond: CREME });

    // Deux rangs de vagues.
    for (const y of [348, 370]) {
        let vague = `M30 ${y + 14}`;
        for (let x = 30; x <= 370; x += 34) vague += ` Q${x + 8} ${y - 8} ${x + 17} ${y + 4} Q${x + 26} ${y + 14} ${x + 34} ${y + 2}`;
        tracer(dessin, `${vague} L370 ${y + 16} H30 Z`, { fond: '#e9e9ee', bord: '#6e7080', epaisseur: 2 });
    }

    // La nef : coque et ses bordages, proue et poupe, mât, voile et ses coutures, flamme.
    const bord = '#3a3530';
    tracer(dessin, 'M64 282 H336 Q320 338 264 343 H136 Q80 338 64 282 Z', { fond: VOILE, bord });
    tracer(dessin, 'M80 303 H320 M104 324 H296', { bord });
    tracer(dessin, 'M64 282 Q40 259 56 244 M336 282 Q360 259 344 244', { bord });
    tracer(dessin, 'M200 282 V146', { bord });
    tracer(dessin, 'M120 169 Q200 155 280 169 Q296 221 272 263 Q200 249 128 263 Q104 221 120 169 Z', { fond: VOILE, bord });
    tracer(dessin, 'M120 197 Q200 183 284 197 M120 235 Q200 221 284 235', { bord, epaisseur: 2 });
    tracer(dessin, 'M200 146 L240 136 L200 127 Z', { fond: VOILE, bord, epaisseur: 2 });
    dessin.restore();

    // Bordure brodée.
    tracer(dessin, ecu, { bord: ENCRE, epaisseur: 13 });
    tracer(dessin, ecu, { bord: CREME, epaisseur: 10 });
    tracer(dessin, ecu, { bord: ENCRE, epaisseur: 3 });

    return canvas;
}

/** Clé de la bande => dessin fait dans ce fichier. */
const BLASONS = { matous: dessinerParis, piafs: dessinerParis };

/** resources/blasons/<clé de la bande>.svg ou .png => adresse du fichier, téléchargé quand on en a besoin. */
const FICHIERS = Object.fromEntries(
    Object.entries(import.meta.glob('../../blasons/*.{svg,png}', { query: '?url', import: 'default', eager: true })).map(([chemin, adresse]) => [
        chemin.split('/').pop().replace(/\.(svg|png)$/, ''),
        adresse,
    ]),
);

export const aUnBlason = (bande) => bande in BLASONS || bande in FICHIERS;

async function lireLeFichier(adresse) {
    const image = new Image();
    image.src = adresse;
    await image.decode();

    return alleger(image); // redessiner un canvas va bien plus vite que le fichier d'origine
}

const lus = new Map(); // clé de la bande => promesse de son dessin

/** Le dessin du blason (un canvas), ou null si cette bande n'en a pas. Préparé une seule fois. */
export function lireLeBlason(bande) {
    if (!aUnBlason(bande)) return Promise.resolve(null);
    if (!lus.has(bande)) lus.set(bande, BLASONS[bande] ? Promise.resolve(BLASONS[bande]()) : lireLeFichier(FICHIERS[bande]));

    return lus.get(bande);
}
