/*
 * Un PDF d'une seule page qui contient une image JPEG, sans bibliothèque
 * (docs/decisions.md : pas de dépendance pour si peu). La page a la taille de
 * la signature, en mm ; l'image la remplit. Le PDF est donc une image nette
 * (300 dpi), pas du texte vectoriel : pour du vectoriel, prendre le SVG.
 */

const PT_PAR_MM = 72 / 25.4;

/** @param {Uint8Array} jpeg  @param {number} px, py taille de l'image  @param {number} mmL, mmH taille de la page */
export function pdfDUneImage(jpeg, px, py, mmL, mmH) {
    const l = (mmL * PT_PAR_MM).toFixed(2);
    const h = (mmH * PT_PAR_MM).toFixed(2);
    const contenu = `q ${l} 0 0 ${h} 0 0 cm /Im0 Do Q`;
    const encodeur = new TextEncoder();

    const morceaux = [];
    const positions = [];
    let longueur = 0;
    const ajouter = (partie) => {
        const octets = typeof partie === 'string' ? encodeur.encode(partie) : partie;
        morceaux.push(octets);
        longueur += octets.length;
    };
    const objet = (numero, avant, flux = null) => {
        positions[numero] = longueur;
        ajouter(`${numero} 0 obj\n${avant}\n`);
        if (flux) {
            ajouter('stream\n');
            ajouter(flux);
            ajouter('\nendstream\n');
        }
        ajouter('endobj\n');
    };

    ajouter('%PDF-1.4\n');
    objet(1, '<< /Type /Catalog /Pages 2 0 R >>');
    objet(2, '<< /Type /Pages /Kids [3 0 R] /Count 1 >>');
    objet(3, `<< /Type /Page /Parent 2 0 R /MediaBox [0 0 ${l} ${h}] /Resources << /XObject << /Im0 5 0 R >> >> /Contents 4 0 R >>`);
    objet(4, `<< /Length ${contenu.length} >>`, contenu);
    objet(5, `<< /Type /XObject /Subtype /Image /Width ${px} /Height ${py} /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length ${jpeg.length} >>`, jpeg);

    const debut = longueur;
    let table = `xref\n0 6\n0000000000 65535 f \n`;
    for (let i = 1; i <= 5; i++) table += `${String(positions[i]).padStart(10, '0')} 00000 n \n`;
    ajouter(`${table}trailer\n<< /Size 6 /Root 1 0 R >>\nstartxref\n${debut}\n%%EOF\n`);

    return new Blob(morceaux, { type: 'application/pdf' });
}
