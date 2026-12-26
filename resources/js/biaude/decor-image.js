/*
 * Ce qui entoure la biaude dans une image à garder (image partagée, vidéo) :
 * le ciel de la page, l'ombre au sol et le bandeau du bas. Et de quoi
 * enregistrer un fichier.
 */

/** Les mêmes ciels que --biaude-fond (biaude.css) : clair, et bleu nuit en mode sombre. */
const CIEL = [
    [0, '#f4f9fe'],
    [0.42, '#dcecf9'],
    [0.76, '#b9d8f1'],
    [1, '#9cc5e8'],
];
const CIEL_DE_NUIT = [
    [0, '#4a62c4'],
    [0.45, '#2b3a8c'],
    [0.78, '#151d52'],
    [1, '#0a0e2c'],
];

/** L'écran est-il en mode sombre ? Les images et vidéos gardées prennent alors le ciel de nuit. */
export const enModeSombre = () => document.documentElement.classList.contains('dark');
const OR = '#e9bc55';
const CLAIR = '#f4f2ed';

export function peindreLeCiel(dessin, l, h, ombre = true, nuit = false) {
    const ciel = dessin.createRadialGradient(l / 2, h * 0.44, 0, l / 2, h * 0.44, h * 0.75);
    for (const [arret, couleur] of nuit ? CIEL_DE_NUIT : CIEL) ciel.addColorStop(arret, couleur);
    dessin.fillStyle = ciel;
    dessin.fillRect(0, 0, l, h);
    if (!ombre) return;
    const sol = dessin.createRadialGradient(l / 2, h * 0.92, 0, l / 2, h * 0.92, l * 0.31);
    sol.addColorStop(0, 'rgba(28,58,98,0.33)');
    sol.addColorStop(1, 'rgba(28,58,98,0)');
    dessin.fillStyle = sol;
    dessin.fillRect(0, h * 0.82, l, h * 0.18);
}

/** Le bandeau : la buque et la fam's, la bande, la prom's à droite. */
export function peindreLeBandeau(dessin, l, h, { buque, fams, bande, proms }) {
    const e = l / 1080;
    const police = (graisse, corps) => `${graisse} ${corps * e}px system-ui, sans-serif`;
    dessin.fillStyle = 'rgba(21,28,43,0.82)';
    dessin.fillRect(0, h - 118 * e, l, 118 * e);
    dessin.textBaseline = 'middle';
    dessin.textAlign = 'left';
    dessin.fillStyle = OR;
    dessin.font = police(800, 46);
    dessin.fillText([buque, fams].filter(Boolean).join('  ') || 'Ma Biaude', 44 * e, h - 74 * e, l * 0.66);
    dessin.fillStyle = CLAIR;
    dessin.font = police(500, 27);
    dessin.fillText([bande, 'faite sur Ma Biaude'].filter(Boolean).join(' · '), 46 * e, h - 30 * e);
    if (!proms) return;
    dessin.textAlign = 'right';
    dessin.fillStyle = OR;
    dessin.font = police(800, 40);
    dessin.fillText(`Prom’s ${proms}`, l - 44 * e, h - 58 * e, l * 0.28);
}

/** « ma-biaude-untel » : un nom de fichier sans accent ni espace. */
export function nomDeFichier(debut, buque) {
    const suite = buque
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .toLowerCase()
        .replace(/[^a-z0-9]+/g, '-')
        .replace(/^-|-$/g, '');

    return suite ? `${debut}-${suite}` : debut;
}

export function enregistrerLeFichier(nom, contenu) {
    const lien = document.createElement('a');
    lien.href = URL.createObjectURL(contenu);
    lien.download = nom;
    lien.click();
    setTimeout(() => URL.revokeObjectURL(lien.href), 60000);
}
