/*
 * Les drapeaux des galons (Galons::DRAPEAUX). Le ruban est long et fin : les
 * rayures y courent toutes dans la longueur, même quand elles sont verticales
 * sur le vrai drapeau. Les autres drapeaux sont dessinés en entier.
 */

/** Les rayures, d’un bord à l’autre du ruban (celle du milieu de l’Espagne compte double). */
const RAYURES = {
    fr: ['#0055a4', '#ffffff', '#ef4135'],
    de: ['#000000', '#dd0000', '#ffce00'],
    it: ['#009246', '#ffffff', '#ce2b37'],
    es: ['#aa151b', '#f1bf00', '#f1bf00', '#aa151b'],
    be: ['#000000', '#fdda24', '#ef3340'],
    nl: ['#ae1c28', '#ffffff', '#21468b'],
    lu: ['#ed2939', '#ffffff', '#00a1de'],
    ie: ['#169b62', '#ffffff', '#ff883e'],
    at: ['#ed2939', '#ffffff', '#ed2939'],
    pl: ['#ffffff', '#dc143c'],
    ua: ['#0057b7', '#ffd700'],
    arc_en_ciel: ['#e40303', '#ff8c00', '#ffed00', '#008026', '#004dff', '#750787'],
};

/** Croix des pays du Nord : fond, croix, et liseré autour d'elle. */
const CROIX = {
    se: ['#006aa7', '#fecc00'],
    dk: ['#c8102e', '#ffffff'],
    fi: ['#ffffff', '#002f6c'],
    no: ['#ba0c2f', '#00205b', '#ffffff'],
};

function rectangle(dessin, couleur, x, y, l, h) {
    dessin.fillStyle = couleur;
    dessin.fillRect(x, y, l, h);
}

function croix(dessin, [fond, couleur, lisere], l, h) {
    rectangle(dessin, fond, 0, 0, l, h);
    const bras = (teinte, epaisseur) => {
        rectangle(dessin, teinte, l * 0.3 + h * (0.1 - epaisseur / 2), 0, h * epaisseur, h);
        rectangle(dessin, teinte, 0, h * (0.5 - epaisseur / 2), l, h * epaisseur);
    };
    if (lisere) bras(lisere, 0.3);
    bras(couleur, lisere ? 0.16 : 0.2);
}

const DESSINS = {
    pt(dessin, l, h) {
        rectangle(dessin, '#da291c', 0, 0, l, h);
        rectangle(dessin, '#046a38', 0, 0, l * 0.4, h);
        dessin.fillStyle = '#ffe900';
        dessin.beginPath();
        dessin.arc(l * 0.4, h / 2, h * 0.2, 0, Math.PI * 2);
        dessin.fill();
        rectangle(dessin, '#da291c', l * 0.4 - h * 0.1, h * 0.38, h * 0.2, h * 0.24);
    },

    gb(dessin, l, h) {
        rectangle(dessin, '#012169', 0, 0, l, h);
        for (const [couleur, epaisseur] of [['#ffffff', 0.2], ['#c8102e', 0.07]]) {
            dessin.strokeStyle = couleur;
            dessin.lineWidth = h * epaisseur;
            dessin.beginPath();
            dessin.moveTo(0, 0);
            dessin.lineTo(l, h);
            dessin.moveTo(l, 0);
            dessin.lineTo(0, h);
            dessin.stroke();
        }
        for (const [couleur, epaisseur] of [['#ffffff', 0.34], ['#c8102e', 0.2]]) {
            rectangle(dessin, couleur, l / 2 - (h * epaisseur) / 2, 0, h * epaisseur, h);
            rectangle(dessin, couleur, 0, h * (0.5 - epaisseur / 2), l, h * epaisseur);
        }
    },

    ch(dessin, l, h) {
        rectangle(dessin, '#da291c', 0, 0, l, h);
        const [long, large] = [h * 0.6, h * 0.19];
        rectangle(dessin, '#ffffff', (l - large) / 2, (h - long) / 2, large, long);
        rectangle(dessin, '#ffffff', (l - long) / 2, (h - large) / 2, long, large);
    },

    gr(dessin, l, h) {
        const rayure = h / 9;
        for (let i = 0; i < 9; i++) rectangle(dessin, i % 2 ? '#ffffff' : '#0d5eaf', 0, i * rayure, l, rayure + 1);
        rectangle(dessin, '#0d5eaf', 0, 0, 5 * rayure, 5 * rayure);
        rectangle(dessin, '#ffffff', 2 * rayure, 0, rayure, 5 * rayure);
        rectangle(dessin, '#ffffff', 0, 2 * rayure, 5 * rayure, rayure);
    },

    eu(dessin, l, h) {
        rectangle(dessin, '#003399', 0, 0, l, h);
        dessin.fillStyle = '#ffcc00';
        for (let i = 0; i < 12; i++) {
            const angle = (i / 12) * Math.PI * 2;
            const [x, y] = [l / 2 + Math.cos(angle) * h * 0.33, h / 2 + Math.sin(angle) * h * 0.33];
            dessin.beginPath();
            for (let pointe = 0; pointe < 10; pointe++) {
                const rayon = h * (pointe % 2 ? 0.022 : 0.055);
                const a = -Math.PI / 2 + (pointe * Math.PI) / 5;
                dessin.lineTo(x + Math.cos(a) * rayon, y + Math.sin(a) * rayon);
            }
            dessin.fill();
        }
    },
};

export function dessinerDrapeau(dessin, pays, largeur, hauteur) {
    if (CROIX[pays]) croix(dessin, CROIX[pays], largeur, hauteur);
    else if (DESSINS[pays]) DESSINS[pays](dessin, largeur, hauteur);
    else {
        const rayures = RAYURES[pays] ?? RAYURES.fr;
        const h = hauteur / rayures.length;
        rayures.forEach((couleur, i) => rectangle(dessin, couleur, 0, i * h, largeur, h + 1));
    }
}
