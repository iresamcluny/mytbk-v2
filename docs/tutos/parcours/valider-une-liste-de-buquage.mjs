/** Côté harpag's : relire une liste envoyée par un bar, corriger, puis valider (tout le monde est buqué) ou refuser. */
import { donnerLaPermission, enTantQue, envoyerUneListe } from '../preparer.mjs';

const ATTENTE = '[data-test=liste-en-attente]';

export default {
    cle: 'valider-une-liste-de-buquage',
    titre: 'Valider une liste de buquage',
    resume: 'Un bar t’a envoyé une liste : relis-la, corrige-la, puis buque tout le monde d’un coup, ou refuse.',
    famille: 'tresorerie',
    droits: ['valider_listes_harpags'],
    ordre: 50,
    pour: 'les harpag’s',
    chemin: 'mode service › Listes à valider',
    compte: 'harpags.ha@example.test',
    role: 'Harpag',
    etapes: [
        {
            titre: 'Ouvre les listes',
            texte: 'En mode service, dans tes outils, touche **Listes à valider**.',
            faire: async (page, { site, calme }) => {
                // Avant : le zident du bb reçoit le droit d'envoyer des listes, et en envoie deux.
                await donnerLaPermission(page, site, 'bb', 'soumettre_liste_buquage');
                await enTantQue(page, site, 'zident.bb@example.test', 'bb', async (zident) => {
                    await envoyerUneListe(zident, site, 'Cotisation gala', '5,00', 'bis');
                    await envoyerUneListe(zident, site, 'Pulls de la promo', '25,00', 'cas');
                });
                await page.goto(site + '/service');
                await calme(page);
            },
            montrer: '[data-test=ouvrir-listes]',
            hauteur: 430,
        },
        {
            titre: 'Relis la liste',
            texte: 'En tête : le bar, la description, le prix à l’unité, le nombre de PG et le **total**.',
            astuce: 'Cadre orange : ce PG passera en négatif. Cadre rouge : il bloque la liste.',
            aller: '/service/harpags/listes',
            faire: async (page, { calme }) => {
                // Un PG refusé par les règles d'argent (découvert dépassé) bloquerait l'exemple : on le met à 0.
                for (const champ of await page.locator(`${ATTENTE} .border-danger input[type=number]`).all()) {
                    await champ.fill('0');
                    await champ.dispatchEvent('change');
                    await calme(page);
                }
            },
            montrer: `${ATTENTE} > div:first-child`,
            hauteur: 430,
        },
        {
            titre: 'Corrige si besoin',
            texte: 'Change une **quantité** : 2 pour deux places, **0 pour retirer** le PG. Le total suit.',
            faire: async (page, { calme }) => {
                const champ = page.locator(`${ATTENTE} input[type=number]`).nth(1);
                await champ.fill('2');
                await champ.dispatchEvent('change');
                await calme(page, 600);
            },
            montrer: `${ATTENTE} [wire\\:key^=al-]:nth-child(2) input[type=number]`,
            hauteur: 430,
        },
        {
            titre: 'Valide et buque',
            texte: 'Touche **Valider et buquer** et confirme. Tous les PG sont débités, ou aucun.',
            montrer: `${ATTENTE} [data-test=valider]`,
            hauteur: 430,
        },
        {
            titre: 'Ou refuse',
            texte: 'La liste n’est pas bonne ? Écris le **motif** (1), le bar le lira. Puis touche **Refuser** (2).',
            faire: async (page, { toucher, calme }) => {
                page.once('dialog', (boite) => boite.accept());
                await toucher(page, `${ATTENTE} [data-test=valider]`);
                await page.locator('[data-test=message]').waitFor();
                await calme(page);
                await page.locator(`${ATTENTE} input[placeholder="Motif du refus"]`).first().fill('Montant à revoir avec le bar');
            },
            montrer: [`${ATTENTE} input[placeholder="Motif du refus"]`, `${ATTENTE} [data-test=refuser]`],
            hauteur: 430,
        },
        {
            titre: 'Une erreur ? Annule',
            texte: 'Dans **Déjà traitées**, **Annuler la liste** recrédite tous les PG d’un bloc.',
            faire: async (page, { toucher }) => {
                await toucher(page, `${ATTENTE} [data-test=refuser]`);
                await page.locator('[data-test=annuler-liste]').first().waitFor();
            },
            montrer: '[data-test=annuler-liste]',
            hauteur: 430,
        },
    ],
    aRetenir: [
        'C’est **tout ou rien** : un seul PG refusé (cadre rouge) bloque toute la liste. Mets-le à 0 ou règle son compte.',
        'Un compte bloqué ou désactivé dans la liste : un champ **Motif** apparaît, il est obligatoire.',
        'Le bar voit ta décision, et le motif d’un refus, sur sa page **Liste de buquage**.',
    ],
    siCaCoince: [
        '**Valider et buquer** est grisé : une ligne est en rouge. Lis le message sous le PG.',
        '« Aucune liste en attente » : le bar n’a rien envoyé, ou il a retiré sa liste.',
    ],
};
