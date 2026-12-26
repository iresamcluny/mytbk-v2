/*
 * Polices de la moutarde. Celles-ci sont libres (licence OFL ou Apache) et
 * servies par le site, jamais par Google. Les deux polices habituelles des
 * biaudes (Bronco, Forte) s'y ajoutent si elles sont déposées sur le serveur
 * (docs/guides/installer-la-biaude-3d.md).
 */
import '@fontsource/smokum/index.css';
import '@fontsource/rye/index.css';
import '@fontsource/sancreek/index.css';
import '@fontsource/fugaz-one/index.css';
import '@fontsource/kaushan-script/index.css';
import '@fontsource/sigmar-one/index.css';
// Et celles du texte brodé (broderie.js).
import '@fontsource/great-vibes/index.css';
import '@fontsource/oswald/index.css';
import '@fontsource/pacifico/index.css';
import '@fontsource/unifrakturmaguntia/index.css';

/** Rend une police utilisable. `source` : une adresse, ou un fichier choisi par le PG. */
export async function ajouterPolice(nom, source) {
    const contenu = typeof source === 'string' ? `url("${source}")` : await source.arrayBuffer();
    const police = new FontFace(nom, contenu);
    await police.load();
    document.fonts.add(police);
}
