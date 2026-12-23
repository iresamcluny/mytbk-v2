/*
 * Apparences enregistrées, dans la base du navigateur (IndexedDB) : les images
 * et les polices importées ne partent jamais sur le serveur. Une apparence
 * reste donc sur l'appareil où elle a été enregistrée.
 *
 * Chaque PG a les siennes, même sur un ordinateur partagé : la clé est
 * [identifiant du PG, nom de l'apparence].
 */
const BASE = 'mytbk-biaude';
const TABLE = 'apparences';

/** Attend la fin d'une demande IndexedDB. */
function attendre(demande) {
    return new Promise((reussi, rate) => {
        demande.onsuccess = () => reussi(demande.result);
        demande.onerror = () => rate(demande.error);
    });
}

async function ouvrir() {
    const demande = indexedDB.open(BASE, 1);
    demande.onupgradeneeded = () => {
        demande.result.createObjectStore(TABLE, { keyPath: ['pg', 'nom'] }).createIndex('pg', 'pg');
    };

    return attendre(demande);
}

/** Fait une action dans la table, et attend que le navigateur ait tout écrit. */
async function dansLaTable(mode, action) {
    const base = await ouvrir();
    try {
        const transaction = base.transaction(TABLE, mode);
        const finie = new Promise((reussi, rate) => {
            transaction.oncomplete = reussi;
            transaction.onerror = transaction.onabort = () => rate(transaction.error);
        });
        const [resultat] = await Promise.all([attendre(action(transaction.objectStore(TABLE))), finie]);

        return resultat;
    } finally {
        base.close();
    }
}

/** Les apparences d'un PG, la plus récente d'abord. */
export async function lister(pg) {
    const apparences = await dansLaTable('readonly', (table) => table.index('pg').getAll(pg));

    return apparences.sort((a, b) => b.date - a.date);
}

/** Même nom = l'ancienne est remplacée. */
export function enregistrer(pg, nom, apparence) {
    return dansLaTable('readwrite', (table) => table.put({ pg, nom, date: Date.now(), apparence }));
}

export function supprimer(pg, nom) {
    return dansLaTable('readwrite', (table) => table.delete([pg, nom]));
}
