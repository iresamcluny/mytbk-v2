/*
 * Mode hors ligne de la caisse (côté navigateur). Serveur : App\Domaines\Caisse\HorsLigne.
 *
 * - Tant que le réseau marche, la caisse garde une copie des comptes du bar.
 * - Réseau coupé : elle cherche le client dans cette copie, vérifie le solde et
 *   le plafond, et garde la vente dans le navigateur (IndexedDB, sur le disque).
 *   Sur le PC de caisse, elle l'ajoute aussi à un fichier choisi (clé USB).
 * - Réseau revenu : elle envoie tout. Chaque vente a un identifiant unique :
 *   envoyée deux fois, elle ne compte qu'une fois.
 *
 * Aucun PIN n'est gardé : chaque vente porte un jeton signé par le serveur, qui
 * dit qui servait avant la coupure.
 */

/** Sans réponse au bout de ce délai, on considère que le réseau est coupé. */
const DELAI_REPONSE = 12000;
const COUPURE = Symbol('coupure');

/* ---------- Le disque (IndexedDB) ---------- */

let base = null;

function ouvrir() {
    base ??= new Promise((ok, ko) => {
        const demande = indexedDB.open('mytbk-caisse', 1);
        demande.onupgradeneeded = () => {
            demande.result.createObjectStore('ventes', { keyPath: 'uuid' });
            demande.result.createObjectStore('copies', { keyPath: 'bar' });
            demande.result.createObjectStore('divers');
        };
        demande.onsuccess = () => ok(demande.result);
        demande.onerror = () => ko(demande.error);
    });
    return base;
}

async function disque(magasin, mode, action) {
    const db = await ouvrir();
    return new Promise((ok, ko) => {
        const transaction = db.transaction(magasin, mode);
        const demande = action(transaction.objectStore(magasin));
        transaction.oncomplete = () => ok(demande?.result);
        transaction.onerror = transaction.onabort = () => ko(transaction.error);
    });
}

/* ---------- La copie dans un fichier (PC de caisse) ---------- */

export const TITRES_FICHIER = ['Date', 'Heure', 'Client', 'Conso', 'Quantité', 'Prix unitaire', 'Identifiant'];

function caseCsv(valeur) {
    const texte = String(valeur);
    return /[";\r\n]/.test(texte) ? `"${texte.replaceAll('"', '""')}"` : texte;
}

export function lignesFichier(vente, fuseau, annulee = false) {
    const quand = new Date(vente.le);
    const date = quand.toLocaleDateString('fr-FR', { timeZone: fuseau, day: '2-digit', month: '2-digit', year: 'numeric' });
    const heure = quand.toLocaleTimeString('fr-FR', { timeZone: fuseau, hour: '2-digit', minute: '2-digit' });

    return vente.panier
        .map((l) =>
            [date, heure, `#${vente.client} ${vente.nom}`, `#${l.id} ${l.nom}`, annulee ? 'annulé' : l.qte, (l.prix / 100).toFixed(2).replace('.', ','), vente.uuid]
                .map(caseCsv)
                .join(';'),
        )
        .join('\r\n');
}

let ecriture = Promise.resolve();

/** Ajoute à la fin du fichier, une écriture après l'autre. */
function ajouterAuFichier(poignee, texte) {
    ecriture = ecriture
        .catch(() => {})
        .then(async () => {
            const fichier = await poignee.getFile();
            const flux = await poignee.createWritable({ keepExistingData: true });
            const entete = fichier.size === 0 ? '\uFEFF' + TITRES_FICHIER.join(';') + '\r\n' : '';
            await flux.write({ type: 'write', position: fichier.size, data: entete + texte + '\r\n' });
            await flux.close();
        });
    return ecriture;
}

/* ---------- Le composant : mêlé à « caisse » (voir caisse.js) ---------- */

const normaliser = (texte) => String(texte).normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().trim();

export function modeHorsLigne(config) {
    return {
        configHorsLigne: config,
        horsLigne: false,
        copie: null,
        ventes: [],
        serveurJeton: null,
        clientLocalId: null,
        rechercheLocale: '',
        noteLocale: null,
        secoursOuvert: false,
        stockageProtege: null,
        // indisponible | aucun | actif | a-reactiver | erreur
        fichierEtat: 'indisponible',
        fichierNom: '',
        refusees: 0,
        envoiEnCours: false,
        minuteurReseau: null,

        async demarrerHorsLigne() {
            this.serveurJeton = this.$root.dataset.serveur || null;
            if (!this.configHorsLigne || !window.indexedDB) return;

            window.addEventListener('offline', () => this.couper());
            window.addEventListener('online', () => this.rafraichir());
            window.addEventListener('mytbk:reseau-coupe', () => this.couper());

            // Demande au navigateur de ne pas effacer ces données de lui-même, même disque plein.
            this.stockageProtege = (await navigator.storage?.persist?.().catch(() => false)) ?? false;

            try {
                await this.relireLeDisque();
                await this.retrouverLeFichier();
            } catch {
                return; // Navigation privée ou disque refusé : la caisse marche, sans mode hors ligne.
            }
            await this.rafraichir();
            if (!navigator.onLine) this.couper();
        },

        async relireLeDisque() {
            const bar = this.configHorsLigne.bar;
            const copie = await disque('copies', 'readonly', (m) => m.get(bar));
            if (copie && Date.now() - copie.le > copie.copieHeures * 3600000) {
                await disque('copies', 'readwrite', (m) => m.delete(bar));
                this.copie = null;
            } else {
                this.copie = copie ?? null;
            }
            const toutes = (await disque('ventes', 'readonly', (m) => m.getAll())) ?? [];
            this.ventes = toutes.filter((v) => v.bar === bar).sort((a, b) => a.le.localeCompare(b.le));
        },

        adresse(chemin) {
            const c = this.configHorsLigne;
            return `${chemin}?bar=${c.bar}&poste=${c.poste ? 1 : 0}`;
        },

        /** Reprend la copie des comptes. C'est aussi ce qui dit si le réseau est là. */
        async rafraichir() {
            clearTimeout(this.minuteurReseau);
            try {
                const reponse = await fetch(this.adresse(this.configHorsLigne.donnees), {
                    headers: { Accept: 'application/json' },
                    cache: 'no-store',
                    signal: AbortSignal.timeout(DELAI_REPONSE),
                });
                if ([502, 503, 504].includes(reponse.status)) throw new Error('serveur injoignable');
                if (reponse.ok) {
                    let donnees = await reponse.json();
                    this.csrf = donnees.csrf;
                    this.serveurJeton = donnees.serveur ?? this.serveurJeton;
                    if (await this.envoyerLesVentes()) {
                        // Ces soldes datent d'avant l'envoi : une nouvelle coupure les montrerait. On les relit.
                        const apres = await fetch(this.adresse(this.configHorsLigne.donnees), {
                            headers: { Accept: 'application/json' },
                            cache: 'no-store',
                            signal: AbortSignal.timeout(DELAI_REPONSE),
                        });
                        if (apres.ok) donnees = await apres.json();
                    }
                    if (donnees.actif) {
                        const copie = { ...donnees, csrf: undefined, serveur: undefined, bar: this.configHorsLigne.bar, le: Date.now() };
                        await disque('copies', 'readwrite', (m) => m.put(JSON.parse(JSON.stringify(copie))));
                        this.copie = copie;
                    } else {
                        await disque('copies', 'readwrite', (m) => m.delete(this.configHorsLigne.bar));
                        this.copie = null;
                    }
                }
                this.revenir();
            } catch {
                this.couper();
            }
            this.programmer();
        },

        programmer() {
            clearTimeout(this.minuteurReseau);
            const attente = this.horsLigne ? 5000 : this.ventes.length > 0 ? 15000 : this.configHorsLigne.poste ? 180000 : 300000;
            this.minuteurReseau = setTimeout(() => this.rafraichir(), attente);
        },

        couper() {
            if (this.horsLigne) return;
            this.horsLigne = true;
            this.clientLocalId = this.$wire.client?.id ?? null;
            this.rechercheLocale = '';
            this.noteLocale = null;
            // Ce qui demandait le serveur se ferme. Une demande en cours, elle, est reprise par envoyer().
            if (!this.envoi) {
                if (this.pinOuvert) this.noteLocale = { type: 'succes', texte: 'Réseau coupé : rien n’est encore buqué. Appuie de nouveau sur « Buquer ».' };
                this.fermerPin();
                this.percussionOuverte = false;
                this.futVide = null;
                this.aAnnuler = null;
            }
            this.programmer();
        },

        revenir() {
            if (!this.horsLigne) return;
            this.horsLigne = false;
            this.clientLocalId = null;
            this.noteLocale = null;
            // La fiche d'avant la coupure est périmée.
            if (this.$wire.client) this.$wire.retirerClient();
        },

        /** Envoie les ventes gardées ; dit si le serveur en a reçu. */
        async envoyerLesVentes() {
            if (this.envoiEnCours) return false;
            this.envoiEnCours = true;
            let recues = false;
            try {
                while (this.ventes.length > 0) {
                    const lot = this.ventes.slice(0, 50);
                    const reponse = await fetch(this.adresse(this.configHorsLigne.envoyer), {
                        method: 'POST',
                        headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': this.csrf },
                        body: JSON.stringify({
                            ventes: lot.map((v) => ({
                                uuid: v.uuid,
                                client: v.client,
                                panier: v.panier.map(({ id, qte, prix }) => ({ id, qte, prix })),
                                le: v.le,
                                serveur: v.serveur,
                            })),
                        }),
                        signal: AbortSignal.timeout(60000),
                    });
                    if (!reponse.ok) return recues;

                    const { resultats } = await reponse.json();
                    const arrivees = resultats.filter((r) => r.statut !== 'erreur').map((r) => r.uuid);
                    for (const uuid of arrivees) await disque('ventes', 'readwrite', (m) => m.delete(uuid));
                    this.ventes = this.ventes.filter((v) => !arrivees.includes(v.uuid));
                    this.refusees += resultats.filter((r) => r.statut === 'refusee').length;
                    if (arrivees.length === 0) return recues;
                    recues = true;
                }
                return recues;
            } finally {
                this.envoiEnCours = false;
            }
        },

        /** Lance une action Livewire ; renvoie COUPURE si le réseau ne répond pas. */
        appelOuCoupure(action) {
            return new Promise((ok, ko) => {
                let fini = false;
                const finir = (suite, valeur) => {
                    if (fini) return;
                    fini = true;
                    clearTimeout(minuteur);
                    window.removeEventListener('mytbk:reseau-coupe', coupe);
                    suite(valeur);
                };
                const coupe = () => finir(ok, COUPURE);
                const minuteur = this.configHorsLigne ? setTimeout(coupe, DELAI_REPONSE) : null;
                if (this.configHorsLigne) window.addEventListener('mytbk:reseau-coupe', coupe);
                action().then(
                    (r) => finir(ok, r),
                    (e) => (this.configHorsLigne && !navigator.onLine ? coupe() : finir(ko, e)),
                );
            });
        },

        // --- Le client, dans la copie ------------------------------------------

        enAttente(client) {
            return this.ventes.filter((v) => v.client === client).reduce((t, v) => t + v.total, 0);
        },

        ficheLocale(id) {
            const c = this.copie?.comptes.find((compte) => compte.i === id);
            if (!c) return null;
            return {
                id: c.i,
                nom: c.n,
                solde: c.s - this.enAttente(c.i),
                avecAlcool: c.a,
                refus: c.r,
                habitude: [],
                alcoolemie: null,
            };
        },

        get resultatsLocaux() {
            const texte = normaliser(this.rechercheLocale);
            if (texte === '' || !this.copie) return [];
            const fams = /^\d/.test(texte);
            return this.copie.comptes
                .map((c) => {
                    const buque = normaliser(c.q);
                    const sesFams = normaliser(c.f).split(' ')[0] ?? '';
                    let rang = null;
                    if (fams) {
                        if (sesFams === texte) rang = 0;
                        else if (sesFams.startsWith(texte + '-')) rang = 1;
                    } else if (buque === texte) rang = 0;
                    else if (buque.startsWith(texte)) rang = 1;
                    else if (normaliser(`${c.n} ${c.q} ${c.f}`).includes(texte)) rang = 2;
                    return rang === null ? null : { rang, c };
                })
                .filter(Boolean)
                // Comme en ligne : Cluny d'abord ; pour un numéro, la prom's passe avant le reste.
                .sort((a, b) => a.c.t - b.c.t || (fams ? b.c.p - a.c.p : 0) || a.rang - b.rang || b.c.p - a.c.p || a.c.n.localeCompare(b.c.n))
                .slice(0, 5)
                .map((r) => this.ficheLocale(r.c.i));
        },

        choisirLocal(id) {
            this.clientLocalId = id;
            this.rechercheLocale = '';
            const refus = this.ficheLocale(id)?.refus;
            this.noteLocale = refus ? { type: 'erreur', texte: refus } : null;
        },

        // --- Buquer sans réseau --------------------------------------------------

        get plafondRestant() {
            if (!this.copie || this.clientLocalId === null) return null;
            return Math.max(0, this.copie.plafond - this.enAttente(this.clientLocalId));
        },

        /** Pourquoi le panier ne peut pas être buqué sans réseau, ou null. */
        refusHorsLigne(client) {
            if (!this.copie) return 'Pas de copie des comptes sur cet appareil : note la vente sur la feuille papier.';
            if (!client) return 'Choisis d’abord le client.';
            if (client.refus) return client.refus;
            if (this.panier.some((l) => !client.avecAlcool && this.produits[l.id].alcool)) return 'Produit refusé pour ce compte.';
            if (this.total <= 0) return 'Le panier est vide.';
            if (this.total > this.copie.maximum) return `Montant trop élevé pour un seul buquage (maximum ${this.montant(this.copie.maximum)}).`;
            if (this.enAttente(client.id) + this.total > this.copie.plafond) {
                return `Plafond hors ligne atteint : ${this.montant(this.copie.plafond)} par personne pendant la coupure.`;
            }
            if (client.solde - this.total < -this.decouvert) return 'Solde insuffisant.';
            return null;
        },

        /** « incertaine » : la demande est partie au serveur avant la coupure, on ne sait pas s'il l'a reçue. */
        async buquerHorsLigne({ incertaine = false } = {}) {
            const client = this.clientLocalId === null ? null : this.ficheLocale(this.clientLocalId);
            const refus = this.refusHorsLigne(client);
            if (refus) {
                this.noteLocale = {
                    type: 'erreur',
                    texte: incertaine ? `Pas de réponse du serveur. ${refus} Au retour du réseau, regarde dans « Récents » si la vente est passée.` : refus,
                };
                return;
            }

            const vente = {
                uuid: this.uuid,
                bar: this.configHorsLigne.bar,
                client: client.id,
                nom: client.nom,
                panier: this.panier.map((l) => ({ id: l.id, qte: l.qte, nom: this.produits[l.id].nom, prix: this.produits[l.id].prix })),
                total: this.total,
                le: new Date().toISOString(),
                serveur: this.serveurJeton,
                incertaine,
            };

            try {
                await disque('ventes', 'readwrite', (m) => m.put(vente));
            } catch {
                this.noteLocale = { type: 'erreur', texte: 'Impossible de garder la vente sur cet appareil : note-la sur la feuille papier.' };
                return;
            }

            this.ventes.push(vente);
            this.copierDansLeFichier(vente);
            this.noteLocale = {
                type: 'succes',
                texte: `Gardé hors ligne : ${vente.panier.map((l) => `${l.qte} ${l.nom}`).join(', ')} → ${client.nom}, solde ${this.montant(client.solde - vente.total)}`,
            };
            this.panier = [];
            this.multiplicateur = '';
            this.panierOuvert = false;
            this.precedent = null;
            this.uuid = this.nouvelIdentifiant();
            this.clientLocalId = null;
        },

        /** Retour en arrière tant que la vente n'est pas partie. */
        async annulerVente(uuid) {
            const vente = this.ventes.find((v) => v.uuid === uuid);
            if (!vente || vente.incertaine) return;
            await disque('ventes', 'readwrite', (m) => m.delete(uuid));
            this.ventes = this.ventes.filter((v) => v.uuid !== uuid);
            this.copierDansLeFichier(vente, true);
        },

        heureVente(vente) {
            return new Date(vente.le).toLocaleTimeString('fr-FR', { hour: '2-digit', minute: '2-digit' });
        },

        // --- Le fichier de secours -------------------------------------------------

        async retrouverLeFichier() {
            if (!this.configHorsLigne.poste || !window.showSaveFilePicker) return;
            const poignee = await disque('divers', 'readonly', (m) => m.get('fichier'));
            if (!poignee) {
                this.fichierEtat = 'aucun';
                return;
            }
            this.poignee = poignee;
            this.fichierNom = poignee.name;
            this.fichierEtat = (await poignee.queryPermission({ mode: 'readwrite' })) === 'granted' ? 'actif' : 'a-reactiver';
        },

        /** Les deux boutons partent d'un appui : le navigateur l'exige. */
        async choisirFichier() {
            try {
                const poignee = await window.showSaveFilePicker({
                    suggestedName: 'mytbk-secours.csv',
                    types: [{ description: 'CSV', accept: { 'text/csv': ['.csv'] } }],
                });
                await disque('divers', 'readwrite', (m) => m.put(poignee, 'fichier'));
                this.poignee = poignee;
                this.fichierNom = poignee.name;
                this.fichierEtat = 'actif';
                for (const vente of this.ventes) this.copierDansLeFichier(vente);
            } catch {
                // Fenêtre fermée sans choisir.
            }
        },

        async reactiverFichier() {
            const droit = await this.poignee.requestPermission({ mode: 'readwrite' });
            this.fichierEtat = droit === 'granted' ? 'actif' : 'a-reactiver';
            if (droit === 'granted') for (const vente of this.ventes) this.copierDansLeFichier(vente);
        },

        copierDansLeFichier(vente, annulee = false) {
            if (this.fichierEtat !== 'actif' && this.fichierEtat !== 'erreur') return;
            ajouterAuFichier(this.poignee, lignesFichier(vente, this.copie?.fuseau ?? 'Europe/Paris', annulee)).then(
                () => (this.fichierEtat = 'actif'),
                () => (this.fichierEtat = 'erreur'),
            );
        },
    };
}

export { COUPURE };
