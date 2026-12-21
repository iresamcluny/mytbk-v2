/**
 * La mise en page d'un tuto : une feuille A4 en HTML, que le navigateur
 * imprime en PDF (voir generer.mjs). Tout le style des tutos est ici.
 */

/** Les familles de la page Aide (mêmes clés que App\Domaines\Aide\Tutos::FAMILLES). */
export const FAMILLES = {
    pg: 'Pour tous les PG',
    bar: 'Au bar',
    tresorerie: 'Harpag’s et trésorerie',
    gestion: 'Gérer le site',
};

const echapper = (texte) => String(texte).replace(/[&<>"]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' })[c]);

/** Un texte de tuto : **gras** pour le nom d'un bouton, rien d'autre. */
const texte = (brut) => echapper(brut).replace(/\*\*(.+?)\*\*/g, '<strong>$1</strong>');

const STYLE = `
    @page { size: A4; margin: 11mm 12mm 12mm; }
    * { box-sizing: border-box; }
    html { font: 10.5pt/1.4 'Inter', 'Segoe UI', 'Helvetica Neue', Arial, 'DejaVu Sans', 'Liberation Sans', sans-serif; color: #1f1f24; }
    body { margin: 0; }
    strong { font-weight: 700; color: #3f3585; }

    .tete { display: flex; align-items: center; justify-content: space-between; font-size: 9pt; font-weight: 700; color: #54489a; letter-spacing: .04em; text-transform: uppercase; }
    .tete .marque { display: flex; align-items: center; gap: 2mm; }
    .tete svg { height: 6mm; }
    .trait { height: 1.2mm; margin: 2mm 0 4mm; border-radius: 1mm; background: linear-gradient(90deg, #ea94be, #766fb6, #024aad); }
    h1 { margin: 0; font-size: 25pt; line-height: 1.1; letter-spacing: -.01em; }
    .resume { margin: 2mm 0 0; font-size: 12.5pt; color: #55555f; }
    .reperes { display: flex; flex-wrap: wrap; gap: 2mm 3mm; margin: 3.5mm 0 5mm; }
    .reperes div { padding: 1.4mm 3mm; border: .3mm solid #dcd9ee; border-radius: 2mm; background: #f6f5fc; font-size: 9.5pt; }
    .reperes b { color: #54489a; }

    .etapes { display: grid; grid-template-columns: repeat(6, 1fr); gap: 5mm 5mm; align-items: start; }
    .etape { grid-column: span 2; break-inside: avoid; }
    .etape.large { grid-column: span 6; }
    .etape.demi { grid-column: span 3; }
    .etape h2 { display: flex; align-items: center; gap: 2mm; margin: 0 0 2mm; font-size: 11.5pt; line-height: 1.2; }
    .numero { flex: none; width: 7mm; height: 7mm; border-radius: 50%; background: linear-gradient(135deg, #a8387f, #6a4bb0 55%, #1d4fb0); color: #fff; font-size: 10.5pt; line-height: 7mm; text-align: center; }
    .etape img { display: block; max-width: 100%; max-height: 104mm; margin: 0 auto 2mm; border: .3mm solid #c9c9d4; border-radius: 2.5mm; }
    .etape.large img { max-height: 105mm; }
    .etape p { margin: 0; color: #33333b; }
    .etape .astuce { margin-top: 1.2mm; font-size: 9.5pt; color: #6a6a75; }

    /* Les petits plus : utiles mais secondaires, donc plus petits et sans numéro. */
    .plus-titre { margin: 7mm 0 2.5mm; font-size: 9pt; font-weight: 700; letter-spacing: .05em; text-transform: uppercase; color: #77778a; break-after: avoid; }
    .plus { display: grid; grid-template-columns: repeat(4, 1fr); gap: 4mm; align-items: start; }
    .detail { break-inside: avoid; font-size: 8.8pt; line-height: 1.35; color: #4a4a55; }
    .detail.large { grid-column: span 2; }
    .detail h4 { margin: 0 0 1mm; font-size: 9.2pt; color: #1f1f24; }
    .detail img { display: block; max-width: 100%; max-height: 62mm; margin: 0 0 1.5mm; border: .3mm solid #c9c9d4; border-radius: 2mm; }
    .detail.large img { max-height: 75mm; }
    .detail p { margin: 0; }

    /* À retenir et Si ça coince : côte à côte, pour tenir sur la première page. */
    .boites { display: grid; grid-template-columns: 1fr 1fr; gap: 4mm; margin-top: 6mm; align-items: start; }
    .boites.seule { grid-template-columns: 1fr; }
    .boite { break-inside: avoid; padding: 3mm 4mm; border-radius: 2.5mm; font-size: 9.3pt; line-height: 1.35; }
    .boite h3 { margin: 0 0 1mm; font-size: 10.5pt; }
    .boite ul { margin: 0; padding-left: 4.2mm; }
    .boite li { margin: .7mm 0; }
    .retenir { background: #f1effa; border-left: 1.2mm solid #6a4bb0; }
    .retenir h3 { color: #54489a; }
    .coince { background: #fdf3e7; border-left: 1.2mm solid #d9822b; }
    .coince h3 { color: #9a5510; }
    .pied { margin-top: 4mm; font-size: 7.5pt; color: #8a8a94; text-align: center; }
`;

const LOGO = '<svg viewBox="0 0 24 32" xmlns="http://www.w3.org/2000/svg"><defs><linearGradient id="l" x1="1" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#54489a"/><stop offset=".55" stop-color="#c9649e"/><stop offset="1" stop-color="#ea9ac0"/></linearGradient></defs><path d="M14 0h10L10 32H0z" fill="url(#l)"/></svg>';

function etapeHtml(etape, numero, ecran) {
    const taille = etape.taille ?? (ecran === 'pc' ? 'large' : '');

    return `
        <section class="etape ${taille}">
            <h2><span class="numero">${numero}</span><span>${texte(etape.titre)}</span></h2>
            ${etape.image ? `<img src="${etape.image}" alt="">` : ''}
            <p>${texte(etape.texte)}</p>
            ${etape.astuce ? `<p class="astuce">${texte(etape.astuce)}</p>` : ''}
        </section>`;
}

function detailHtml(detail) {
    return `
        <section class="detail ${detail.taille ?? ''}">
            ${detail.image ? `<img src="${detail.image}" alt="">` : ''}
            <h4>${texte(detail.titre)}</h4>
            <p>${texte(detail.texte)}</p>
        </section>`;
}

const boite = (classe, titre, lignes) => (lignes?.length
    ? `<div class="boite ${classe}"><h3>${titre}</h3><ul>${lignes.map((l) => `<li>${texte(l)}</li>`).join('')}</ul></div>`
    : '');

/** La feuille complète d'un tuto, avec ses captures (données dans le HTML). */
export function pageDuTuto(tuto, etapes, details = []) {
    return `<!DOCTYPE html>
<html lang="fr">
<head><meta charset="utf-8"><title>${echapper(tuto.titre)} · tuto MyTBK</title><style>${STYLE}</style></head>
<body>
    <div class="tete"><span class="marque">${LOGO} MyTBK · tuto</span><span>${echapper(FAMILLES[tuto.famille])}</span></div>
    <div class="trait"></div>
    <h1>${echapper(tuto.titre)}</h1>
    <p class="resume">${texte(tuto.resume)}</p>
    <div class="reperes">
        ${tuto.pour ? `<div><b>Pour qui ?</b> ${texte(tuto.pour)}</div>` : ''}
        ${tuto.chemin ? `<div><b>Où ?</b> ${texte(tuto.chemin)}</div>` : ''}
        ${tuto.ilFaut ? `<div><b>Il te faut</b> ${texte(tuto.ilFaut)}</div>` : ''}
    </div>
    <div class="etapes">${etapes.map((e, i) => etapeHtml(e, i + 1, tuto.ecran ?? 'telephone')).join('')}</div>
    ${details.length ? `<h3 class="plus-titre">Les petits plus</h3><div class="plus">${details.map(detailHtml).join('')}</div>` : ''}
    <div class="boites ${tuto.aRetenir?.length && tuto.siCaCoince?.length ? '' : 'seule'}">
        ${boite('retenir', 'À retenir', tuto.aRetenir)}
        ${boite('coince', 'Si ça coince', tuto.siCaCoince)}
    </div>
    <p class="pied">Captures prises sur le site de démonstration : les noms et les soldes sont faux. D’autres tutos : menu « Tutos » de MyTBK.</p>
</body>
</html>`;
}
