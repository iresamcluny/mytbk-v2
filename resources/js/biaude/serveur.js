/*
 * Apparences enregistrées sur le compte du PG (ApparenceBiaudeController), et
 * biaudes montrées aux autres (PartageBiaudeController).
 * Les réglages et les images partent au serveur, qui nettoie les images ; les
 * polices importées restent dans le navigateur.
 */
function jeton() {
    return document.querySelector('meta[name="csrf-token"]')?.content ?? '';
}

async function demander(adresse, options = {}) {
    const reponse = await fetch(adresse, {
        credentials: 'same-origin',
        ...options,
        headers: { Accept: 'application/json', 'X-CSRF-TOKEN': jeton(), ...(options.headers ?? {}) },
    });
    if (!reponse.ok) {
        const erreur = new Error((await reponse.json().catch(() => ({}))).message ?? `Erreur ${reponse.status}`);
        erreur.statut = reponse.status;
        throw erreur;
    }

    return reponse.json();
}

export function lister(adresses) {
    return demander(adresses.liste);
}

export function lire(adresses, id) {
    return demander(adresses.une.replace('__ID__', id));
}

export function supprimer(adresses, id) {
    return demander(adresses.une.replace('__ID__', id), { method: 'DELETE' });
}

/** Une biaude montrée, ou ce qu'on peut en reprendre. */
export const lireLePartage = (adresse) => demander(adresse);

/** Retire un lien, ou sa biaude du Zagrisoscope. */
export const retirer = (adresse) => demander(adresse, { method: 'DELETE' });

/** Les liens déjà créés : { id, adresse, date }. */
export const listerLesLiens = (adresses) => demander(adresses.liens);

/** Une copie figée, à une adresse à envoyer. Rend `adresse` et son QR code (`qr`). */
export function partager(adresse, reglages, pieces) {
    return demander(adresse, { method: 'POST', body: mettreEnFormulaire(reglages, pieces) });
}

/** Au Zagrisoscope. `choix` : accord et inspirer (oui ou non). */
export function montrer(adresse, reglages, pieces, choix) {
    const formulaire = mettreEnFormulaire(reglages, pieces);
    for (const [cle, oui] of Object.entries(choix)) formulaire.append(cle, oui ? '1' : '0');

    return demander(adresse, { method: 'POST', body: formulaire });
}

export function enregistrer(adresses, nom, reglages, pieces) {
    const formulaire = mettreEnFormulaire(reglages, pieces);
    formulaire.append('nom', nom);

    return demander(adresses.liste, { method: 'POST', body: formulaire });
}

/**
 * @param {{moutarde: object, cadrage: string, options: ?object}} reglages
 * @param {Record<string, string|Blob|null>} pieces exemple, image (Blob) ou rien, pour chaque pièce
 */
function mettreEnFormulaire({ moutarde, cadrage, options = null }, pieces) {
    const formulaire = new FormData();
    for (const [cle, valeur] of Object.entries(moutarde)) formulaire.append(`moutarde[${cle}]`, valeur ?? '');
    formulaire.append('cadrage', cadrage);
    if (options) formulaire.append('options', JSON.stringify(options));
    for (const [piece, source] of Object.entries(pieces)) {
        if (source instanceof Blob) {
            formulaire.append(`pieces[${piece}]`, 'image');
            formulaire.append(`images[${piece}]`, source, `${piece}`);
        } else if (source === 'exemple') {
            formulaire.append(`pieces[${piece}]`, 'exemple');
        }
    }

    return formulaire;
}
