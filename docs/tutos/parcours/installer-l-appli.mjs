/**
 * Installer MyTBK comme une appli. Les menus du navigateur (Partager de
 * Safari, ⋮ de Chrome) ne se capturent pas : seules la page et l'encart
 * « Appli MyTBK » ont une image, le reste est en texte.
 */
export default {
    cle: 'installer-l-appli',
    titre: 'Installer l’appli',
    resume: 'Mettre MyTBK sur l’écran d’accueil de ton téléphone, comme une vraie appli.',
    famille: 'pg',
    ordre: 130,
    pour: 'tous les PG',
    chemin: 'tes initiales › Mon compte › Appli MyTBK',
    compte: 'tresorier.asso@example.test',
    etapes: [
        {
            titre: 'Ouvre Mon compte',
            texte: 'Touche tes **initiales** en haut à droite, puis **Mon compte**. Descends à **Appli MyTBK**.',
            astuce: 'S’il y a un bouton **Installer l’appli**, touche-le : c’est fini.',
            aller: '/settings/compte',
            montrer: '[data-test=installer-appli]',
            hauteur: 430,
        },
        {
            titre: 'Sur iPhone',
            texte: 'Ouvre MyTBK dans **Safari**. Touche **Partager** (le carré avec une flèche), puis **Sur l’écran d’accueil** et **Ajouter**.',
            sansImage: true,
        },
        {
            titre: 'Sur Android',
            texte: 'Ouvre MyTBK dans **Chrome**. Touche le menu **⋮** en haut à droite, puis **Installer l’appli** (ou **Ajouter à l’écran d’accueil**).',
            sansImage: true,
        },
        {
            titre: 'Ouvre l’appli',
            texte: 'L’icône MyTBK est sur ton écran d’accueil. Touche-la : le site s’ouvre en plein écran, déjà connecté.',
            sansImage: true,
        },
    ],
    details: [
        {
            titre: 'Actualiser',
            texte: 'Dans l’appli, tire la page vers le bas pour l’actualiser.',
        },
        {
            titre: 'Sur PC',
            texte: 'Dans Edge ou Chrome, clique sur l’icône d’installation au bout de la barre d’adresse.',
        },
    ],
    aRetenir: [
        'Rien à télécharger dans un store : l’appli, c’est le site, et elle se met à jour toute seule.',
        'Sur iPhone, l’appli installée est aussi le seul moyen de recevoir les notifications sur le téléphone.',
    ],
    siCaCoince: [
        'Sur iPhone, pas de **Sur l’écran d’accueil** : tu n’es pas dans Safari. Rouvre le lien dans Safari.',
        'L’encart dit **Tu utilises déjà l’appli MyTBK** : elle est installée, cherche l’icône.',
    ],
};
