/*
 * Apparences enregistrées sur le compte du PG (ApparenceBiaudeController).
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

/**
 * @param {string} nom
 * @param {{moutarde: object, cadrage: string, options: ?object}} reglages
 * @param {Record<string, string|Blob|null>} pieces exemple, image (Blob) ou rien, pour chaque pièce
 */
export function enregistrer(adresses, nom, { moutarde, cadrage, options = null }, pieces) {
    const formulaire = new FormData();
    formulaire.append('nom', nom);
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

    return demander(adresses.liste, { method: 'POST', body: formulaire });
}
