/*
 * La roue des couleurs : la teinte tourne autour du centre, la couleur est plus
 * vive vers le bord. La luminosité (0 à 100) se règle à part.
 */

/** Teinte en degrés, intensité et luminosité de 0 à 1 => « #rrggbb ». */
function enCode(teinte, intensite, luminosite) {
    const partie = (n) => {
        const k = (n + teinte / 60) % 6;
        return luminosite * (1 - intensite * Math.max(0, Math.min(k, 4 - k, 1)));
    };
    return `#${[partie(5), partie(3), partie(1)].map((v) => Math.round(v * 255).toString(16).padStart(2, '0')).join('')}`;
}

/** La couleur en (x, y), de -1 à 1 depuis le centre ; au-delà du bord, celle du bord. */
export function couleurDeLaRoue(x, y, luminosite) {
    const teinte = ((Math.atan2(y, x) * 180) / Math.PI + 360) % 360;
    return enCode(teinte, Math.min(1, Math.hypot(x, y)), luminosite / 100);
}

export function dessinerLaRoue(canvas, luminosite) {
    const { width: cote } = canvas;
    const dessin = canvas.getContext('2d');
    const image = dessin.createImageData(cote, cote);
    for (let i = 0; i < cote * cote; i++) {
        const x = ((i % cote) / cote) * 2 - 1;
        const y = (Math.floor(i / cote) / cote) * 2 - 1;
        if (Math.hypot(x, y) > 1) continue;
        const code = couleurDeLaRoue(x, y, luminosite);
        image.data.set([parseInt(code.slice(1, 3), 16), parseInt(code.slice(3, 5), 16), parseInt(code.slice(5, 7), 16), 255], i * 4);
    }
    dessin.putImageData(image, 0, 0);
}
