/*
 * La fiche de fabrication : un PDF à imprimer avec les vues de la biaude, la
 * liste de ses éléments (couleurs, dimensions) et chaque image à sa taille.
 */
import { peindreLeCiel } from './decor-image';
import { creerPdf, PAGE } from './pdf';
import { alleger, creerCanvas } from './tissus';

const MARGE = 14;
const LARGEUR = PAGE.largeur - MARGE * 2;
const VUES = [['face', 'Face'], ['dos', 'Dos'], ['trois_quarts', 'Trois-quarts'], ['actuelle', 'Vue actuelle']];
const TAILLE_DES_VUES = [864, 1080];
const CADRAGES = { remplir: 'remplir', ajuster: 'image entière', etirer: 'étirer' };

/** La largeur réelle des tissus dont on la connaît, en millimètres. */
const LARGEURS = { zados: 400 };

/**
 * @param {object} scene scene.js
 * @param {{reglages: object, pieces: Record<string, ?{image: object}>}} biaude voir relever() (biaude.js)
 * @param {{pieces: object, zones: object, places: object, styles: object, drapeaux: object}} noms noms affichés
 * @param {{buque: string, fams: string, bande: string}} identite
 * @param {?{x: number, noirs: number[][]}} qr le QR code du lien, s'il y en a un
 */
export async function faireLaFiche(scene, { reglages, pieces }, noms, { buque, fams, bande }, qr) {
    const pdf = creerPdf();
    const { moutarde, cadrage, options } = reglages;
    const porte = (piece) => Boolean(pieces[piece]);

    const entete = (titre) => {
        pdf.ajouterUnePage();
        pdf.rectangle(0, 0, PAGE.largeur, 18, '#151c2b');
        pdf.texte('Ma Biaude · fiche de fabrication', MARGE, 11.5, { corps: 13, gras: true, couleur: '#e9bc55' });
        pdf.texte(titre, PAGE.largeur - MARGE, 11.5, { corps: 9.5, couleur: '#f4f2ed', cale: 'droite' });
    };

    /* Page 1 : les vues */
    entete(new Date().toLocaleDateString('fr-FR'));
    pdf.texte([buque, fams].filter(Boolean).join('  ') || 'Ma biaude', MARGE, 32, { corps: 20, gras: true });
    pdf.texte([bande && `Bande : ${bande}`, 'biaude grise, ouverte, manches longues'].filter(Boolean).join(' · '), MARGE, 39, { corps: 11 });
    if (qr) {
        const cote = 24;
        const [x, haut] = [PAGE.largeur - MARGE - cote, 20];
        const pas = cote / qr.length;
        qr.forEach((ligne, j) => [...ligne].forEach((noir, i) => noir === '1' && pdf.rectangle(x + i * pas, haut + j * pas, pas * 1.03, pas * 1.03, '#151c2b')));
    }
    const l = (LARGEUR - 6) / 2;
    const h = l * 1.25;
    for (const [i, [pose, nom]] of VUES.entries()) {
        const vue = creerCanvas(TAILLE_DES_VUES);
        const dessin = vue.getContext('2d');
        peindreLeCiel(dessin, ...TAILLE_DES_VUES);
        scene.photographier({ largeur: vue.width, hauteur: vue.height, pose, seule: true }, (image) => dessin.drawImage(image, 0, 0));
        const [x, haut] = [MARGE + (i % 2) * (l + 6), 47 + Math.floor(i / 2) * (h + 9)];
        await pdf.image(vue, x, haut, l, h);
        pdf.texte(nom, x, haut + h + 5, { corps: 9.5 });
    }

    /* Page 2 : les éléments */
    let y = 0;
    const page = (titre) => {
        entete(titre);
        y = 28;
    };
    page('Éléments, couleurs et dimensions');
    const ligne = (nom, detail, couleur = null) => {
        const lignes = pdf.enLignes(detail, LARGEUR - 70, 9.5);
        if (y + lignes.length * 4.6 > PAGE.hauteur - 15) page('Éléments (suite)');
        pdf.enLignes(nom, 52, 10.5).forEach((texte, i) => pdf.texte(texte, MARGE, y + i * 4.6, { corps: 10.5, gras: true }));
        lignes.forEach((texte, i) => pdf.texte(texte, MARGE + 56, y + i * 4.6, { corps: 9.5 }));
        if (couleur) pdf.rectangle(PAGE.largeur - MARGE - 8, y - 4, 8, 5, couleur, true);
        y += Math.max(7, lignes.length * 4.6 + 2.5);
        pdf.trait(MARGE, y - 3.5, PAGE.largeur - MARGE);
        y += 1;
    };

    ligne(
        'Moutarde',
        `35 × 6,2 cm, en haut du dos. Buque « ${moutarde.buque || '…'} » en ${moutarde.policeBuque} (${moutarde.tailleBuque} %), fam’s « ${moutarde.fams || '…'} » en ${moutarde.policeFams} (${moutarde.tailleFams} %). Texte noir.`,
        '#e9c063',
    );
    ligne('Zados', porte('zados') ? `Image peinte sur le dos, 40 cm de large × 70 cm de haut, sous la moutarde et jusqu’à la rallonge. Cadrage : ${CADRAGES[cadrage]}.` : 'Aucun.');
    ligne('Col de prom’s', porte('col') ? 'Image sur les faces extérieures du col.' : 'Aucun.');
    ligne('Rallonge', porte('rallonge') ? 'Bande cousue sous l’ourlet, 60 cm de haut, d’un bord du devant à l’autre en passant par le dos.' : 'Aucune.');
    ligne('Bande', bande ? `${bande} : ses couleurs sur les revers du devant, la première côté cœur.` : 'Aucune.');
    ligne('Fanals', options.fanaux.portes ? 'Pièces noires sur le haut des manches, 14 cm depuis la couture de l’épaule, tour complet.' : 'Aucun.', options.fanaux.portes ? '#121314' : null);
    ligne('Bouts de manche', options.fanaux.bouts ? 'Pièces noires autour des poignets, 8 cm, tour complet.' : 'Aucun.', options.fanaux.bouts ? '#121314' : null);

    for (const cote of ['gauche', 'droite']) {
        const { coupes, tranches, posees } = options.manches[options.manches.liees ? 'gauche' : cote];
        if (!tranches.some(Boolean) && !posees.length) continue;
        const bords = [0, ...coupes, 1].map((c) => Math.round(c * 100));
        const parts = tranches.map((t, i) => `${bords[i]} à ${bords[i + 1]} % : ${t ?? 'gris'}`);
        ligne(`Manche ${cote}`, `De l’épaule au poignet, ${parts.join(' ; ')}${posees.length ? ` ; ${posees.length} image(s) posée(s)` : ''}.`);
    }
    for (const [zone, { couleur, cadrage: c }] of Object.entries(options.zones)) {
        if (porte(`zone_${zone}`)) ligne(noms.zones[zone], `Image (cadrage : ${CADRAGES[c]}).`);
        else if (couleur) ligne(noms.zones[zone], `Couleur unie ${couleur}.`, couleur);
    }
    if (options.poches.droite) ligne('Poche haut droite', 'Cousue en plus, pareille à celle du cœur.');
    options.galons.forEach((g, i) => {
        const cote = { deux: 'des deux côtés', gauche: 'à gauche', droite: 'à droite' }[g.cote];
        const style = g.style === 'drapeau' ? `drapeau ${noms.drapeaux[g.drapeau]}` : noms.styles[g.style].toLowerCase();
        ligne(`Galon ${i + 1}`, `${noms.places[g.place]}, ${cote} : ${style}, ${g.largeur} mm de large.`, ['drapeau', 'image'].includes(g.style) ? null : g.couleur);
    });
    options.patchs.forEach((p, i) => ligne(`${p.genre === 'pin' ? 'Pin' : 'Patch'} ${i + 1}`, `${p.taille} mm de large, tourné de ${p.rotation}°.`));

    /* Une page par image, à sa taille si elle est connue */
    for (const [piece, contenu] of Object.entries(pieces)) {
        if (!contenu) continue;
        const patch = piece.startsWith('patch_') ? options.patchs[Number(piece.slice(6))] : null;
        const reelle = patch?.taille ?? LARGEURS[piece] ?? null;
        const image = alleger(contenu.image, 1600);
        const nom = noms.pieces(piece);
        entete(nom);
        const taille = reelle ?? LARGEUR;
        const echelle = Math.min(1, LARGEUR / taille, (PAGE.hauteur - 50) / ((taille * image.height) / image.width));
        const [largeur, hauteur] = [taille * echelle, (taille * echelle * image.height) / image.width];
        await pdf.image(image, (PAGE.largeur - largeur) / 2, 30, largeur, hauteur);
        const enCm = (mm) => (mm / 10).toLocaleString('fr-FR', { maximumFractionDigits: 1 });
        let legende = 'Image fournie : ses dimensions dépendent de l’emplacement.';
        if (reelle && echelle === 1) legende = `Taille réelle : ${enCm(reelle)} cm de large. À imprimer à 100 %.`;
        else if (reelle) legende = `Réduite ${(1 / echelle).toLocaleString('fr-FR', { maximumFractionDigits: 1 })} fois : ${enCm(reelle)} cm de large en vrai.`;
        pdf.texte(legende, MARGE, 30 + hauteur + 7, { corps: 9.5 });
    }

    return pdf.terminer();
}
