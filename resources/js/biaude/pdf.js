/*
 * Un petit PDF de plusieurs pages A4 (textes, rectangles, traits, images JPEG),
 * sans bibliothèque : la fiche de fabrication n'a besoin de rien d'autre.
 * Les mesures sont en millimètres, depuis le haut à gauche de la page.
 */
const PT = 72 / 25.4;
export const PAGE = { largeur: 210, hauteur: 297 };

const POLICES = { normal: 'Helvetica', gras: 'Helvetica-Bold' };

/** Les caractères du français qui ne sont pas à la même place dans l'encodage du PDF (WinAnsi). */
const AILLEURS = { '’': 0x92, '‘': 0x91, '“': 0x93, '”': 0x94, '–': 0x96, '—': 0x97, '…': 0x85, 'œ': 0x9c, 'Œ': 0x8c, '€': 0x80, '•': 0x95 };

const nombre = (n) => Number(n.toFixed(3)).toString();
const rvb = (couleur) => [1, 3, 5].map((i) => nombre(parseInt(couleur.slice(i, i + 2), 16) / 255)).join(' ');

/** Un texte entre parenthèses, en octets ; un caractère inconnu devient « ? ». */
function enTexte(texte) {
    const octets = [...texte].map((c) => AILLEURS[c] ?? (c.codePointAt(0) < 0x100 ? c.codePointAt(0) : 0x3f));

    return `(${octets.map((o) => (o < 32 || o > 126 || [40, 41, 92].includes(o) ? `\\${o.toString(8).padStart(3, '0')}` : String.fromCharCode(o))).join('')})`;
}

export function creerPdf() {
    const mesureur = document.createElement('canvas').getContext('2d');
    const pages = []; // instructions de chaque page
    const images = []; // { octets, largeur, hauteur }
    const y = (mm) => nombre((PAGE.hauteur - mm) * PT);
    const mm = (v) => nombre(v * PT);
    const dire = (instruction) => pages.at(-1).push(instruction);

    /** Largeur d'un texte, en millimètres (Arial a les mêmes largeurs que l'Helvetica du PDF). */
    function largeurDuTexte(texte, corps, gras = false) {
        mesureur.font = `${gras ? 'bold ' : ''}100px Helvetica, Arial, "Liberation Sans", sans-serif`;

        return ((mesureur.measureText(texte).width / 100) * corps) / PT;
    }

    return {
        ajouterUnePage: () => pages.push([]),

        texte(texte, x, depuisLeHaut, { corps = 10, gras = false, couleur = '#141820', cale = 'gauche' } = {}) {
            const recul = { gauche: 0, milieu: 0.5, droite: 1 }[cale] * largeurDuTexte(texte, corps, gras);
            dire(`BT /${gras ? 'F2' : 'F1'} ${corps} Tf ${rvb(couleur)} rg ${mm(x - recul)} ${y(depuisLeHaut)} Td ${enTexte(texte)} Tj ET`);
        },

        /** Coupe un texte en lignes qui tiennent dans cette largeur. */
        enLignes(texte, largeur, corps) {
            const lignes = [''];
            for (const mot of texte.split(' ')) {
                const plusLongue = lignes.at(-1) ? `${lignes.at(-1)} ${mot}` : mot;
                if (lignes.at(-1) && largeurDuTexte(plusLongue, corps) > largeur) lignes.push(mot);
                else lignes[lignes.length - 1] = plusLongue;
            }

            return lignes;
        },

        rectangle(x, haut, largeur, hauteur, couleur, bord = false) {
            dire(`${rvb(couleur)} rg 0.5 G 0.5 w ${mm(x)} ${y(haut + hauteur)} ${mm(largeur)} ${mm(hauteur)} re ${bord ? 'B' : 'f'}`);
        },

        trait(x1, haut, x2) {
            dire(`0.88 G 0.5 w ${mm(x1)} ${y(haut)} m ${mm(x2)} ${y(haut)} l S`);
        },

        /** Une image (canvas ou photo), sur fond blanc. */
        async image(source, x, haut, largeur, hauteur) {
            const canvas = document.createElement('canvas');
            canvas.width = source.width;
            canvas.height = source.height;
            const dessin = canvas.getContext('2d');
            dessin.fillStyle = '#ffffff';
            dessin.fillRect(0, 0, canvas.width, canvas.height);
            dessin.drawImage(source, 0, 0);
            const fichier = await new Promise((fini) => canvas.toBlob(fini, 'image/jpeg', 0.88));
            images.push({ octets: new Uint8Array(await fichier.arrayBuffer()), largeur: canvas.width, hauteur: canvas.height });
            dire(`q ${mm(largeur)} 0 0 ${mm(hauteur)} ${mm(x)} ${y(haut + hauteur)} cm /I${images.length - 1} Do Q`);
        },

        terminer: () => assembler(pages, images),
    };
}

/** Écrit le fichier : catalogue, polices, images, puis chaque page et son contenu. */
function assembler(pages, images) {
    const encodeur = new TextEncoder();
    const morceaux = [];
    const positions = [];
    let longueur = 0;
    const ajouter = (partie) => {
        const octets = typeof partie === 'string' ? encodeur.encode(partie) : partie;
        morceaux.push(octets);
        longueur += octets.length;
    };
    const objet = (description, flux = null) => {
        positions.push(longueur);
        ajouter(`${positions.length} 0 obj\n${description}\n`);
        if (flux) {
            ajouter('stream\n');
            ajouter(flux);
            ajouter('\nendstream\n');
        }
        ajouter('endobj\n');
    };

    const premiereImage = 5;
    const premierePage = premiereImage + images.length;
    const numeroDePage = (i) => premierePage + i * 2;
    const enPt = `${nombre(PAGE.largeur * PT)} ${nombre(PAGE.hauteur * PT)}`;

    ajouter('%PDF-1.4\n');
    objet('<< /Type /Catalog /Pages 2 0 R >>');
    objet(`<< /Type /Pages /Kids [${pages.map((_, i) => `${numeroDePage(i)} 0 R`).join(' ')}] /Count ${pages.length} >>`);
    for (const police of Object.values(POLICES)) objet(`<< /Type /Font /Subtype /Type1 /BaseFont /${police} /Encoding /WinAnsiEncoding >>`);
    for (const { octets, largeur, hauteur } of images) {
        objet(`<< /Type /XObject /Subtype /Image /Width ${largeur} /Height ${hauteur} /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length ${octets.length} >>`, octets);
    }
    const ressources = `<< /Font << /F1 3 0 R /F2 4 0 R >> /XObject << ${images.map((_, i) => `/I${i} ${premiereImage + i} 0 R`).join(' ')} >> >>`;
    pages.forEach((instructions, i) => {
        const contenu = instructions.join('\n');
        objet(`<< /Type /Page /Parent 2 0 R /MediaBox [0 0 ${enPt}] /Resources ${ressources} /Contents ${numeroDePage(i) + 1} 0 R >>`);
        objet(`<< /Length ${contenu.length} >>`, contenu);
    });

    const table = longueur;
    ajouter(`xref\n0 ${positions.length + 1}\n0000000000 65535 f \n`);
    for (const position of positions) ajouter(`${String(position).padStart(10, '0')} 00000 n \n`);
    ajouter(`trailer\n<< /Size ${positions.length + 1} /Root 1 0 R >>\nstartxref\n${table}\n%%EOF\n`);

    return new Blob(morceaux, { type: 'application/pdf' });
}
