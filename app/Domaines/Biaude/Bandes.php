<?php

namespace App\Domaines\Biaude;

use Illuminate\Support\Str;

/**
 * Les bandes régionales et leurs couleurs, portées sur les deux revers du
 * devant de la biaude : la première couleur côté cœur, la deuxième de l'autre
 * côté, la troisième en liseré. « points » : le tissu est à pois de cette couleur.
 *
 * La clé (« matous ») est gardée dans les apparences enregistrées : on peut
 * corriger un nom ou une couleur, jamais une clé.
 */
class Bandes
{
    public const COULEURS = [
        'mauve' => ['Mauve', '#7d5f9e'],
        'noir' => ['Noir', '#1b1b1d'],
        'orange' => ['Orange', '#e8731c'],
        'rouge' => ['Rouge', '#c62a2f'],
        'vert' => ['Vert', '#2f8f3e'],
        'blanc' => ['Blanc', '#f1f0ec'],
        'jaune' => ['Jaune', '#f0c419'],
        'ecru' => ['Écru', '#e6dcc2'],
        'bleu' => ['Bleu', '#2350a8'],
        'or' => ['Or', '#c9a227'],
        'violet' => ['Violet', '#5c2d8a'],
        'marron' => ['Marron', '#6b4426'],
        'rose' => ['Rose', '#ea8fb0'],
        'turquoise' => ['Turquoise', '#1fb3ad'],
        'ecarlate' => ['Rouge écarlate', '#e11d1a'],
        'ciel' => ['Bleu ciel', '#7cc3ea'],
        'vert-fonce' => ['Vert foncé', '#1e5b2d'],
    ];

    /** Clé => nom, couleurs, d'où viennent ses PG. */
    public const LISTE = [
        'anguilles' => ['nom' => 'Anguilles', 'couleurs' => ['mauve'], 'origine' => 'Seine-et-Marne'],
        'arvernes' => ['nom' => 'Arvernes', 'couleurs' => ['noir', 'orange'], 'origine' => 'Allier, Ardèche, Cantal, Drôme, Loire, Haute-Loire, Puy-de-Dôme'],
        'betteraves' => ['nom' => 'Betteraves', 'couleurs' => ['rouge', 'vert'], 'origine' => 'Aisne, Oise'],
        'bourguins' => ['nom' => 'Bourguin’s', 'couleurs' => ['orange', 'vert'], 'origine' => 'Côte-d’Or, Nièvre, Saône-et-Loire, Yonne'],
        'breizhous' => ['nom' => 'Breizhous', 'couleurs' => ['noir', 'blanc'], 'origine' => 'Côtes-d’Armor, Finistère, Ille-et-Vilaine, Morbihan'],
        'champs' => ['nom' => 'Champ’s', 'couleurs' => ['vert', 'jaune'], 'origine' => 'Marne'],
        'chtims' => ['nom' => 'Chtim’s', 'couleurs' => ['blanc', 'noir'], 'origine' => 'Nord, Pas-de-Calais, Somme'],
        'cotons' => ['nom' => 'Coton’s', 'couleurs' => ['ecru'], 'origine' => 'Aube'],
        'crochus' => ['nom' => 'Crochus', 'couleurs' => ['bleu', 'blanc'], 'origine' => 'Calvados, Eure, Manche, Orne, Seine-Maritime'],
        'cuiras' => ['nom' => 'Cuira’s', 'couleurs' => ['noir', 'jaune'], 'origine' => 'Corrèze, Creuse, Indre, Indre-et-Loire, Haute-Vienne'],
        'dauphins' => ['nom' => 'Dauphin’s', 'couleurs' => ['noir'], 'points' => 'vert', 'origine' => 'Isère'],
        'foincs' => ['nom' => 'Foinc’s', 'couleurs' => ['blanc', 'rouge'], 'origine' => 'Bas-Rhin, Haut-Rhin'],
        'franc-comts' => ['nom' => 'Franc-Comt’s', 'couleurs' => ['jaune', 'bleu'], 'origine' => 'Doubs, Jura, Haute-Saône, Territoire de Belfort'],
        'gones' => ['nom' => 'Gones', 'couleurs' => ['bleu', 'rouge', 'or'], 'origine' => 'Ain, Rhône'],
        'goujons' => ['nom' => 'Goujons', 'couleurs' => ['orange'], 'origine' => 'Meuse'],
        'guepes' => ['nom' => 'Guêpes', 'couleurs' => ['jaune'], 'origine' => 'Cher, Eure-et-Loir, Loir-et-Cher, Loiret'],
        'kromagns' => ['nom' => 'Kromagn’s', 'couleurs' => ['violet', 'blanc'], 'origine' => 'Ariège, Aude, Aveyron, Corse, Gard, Haute-Garonne, Gers, Hérault, Lot, Lozère, Hautes-Pyrénées, Pyrénées-Orientales, Tarn, Tarn-et-Garonne'],
        'marcass' => ['nom' => 'Marcass', 'couleurs' => ['jaune', 'marron'], 'origine' => 'Ardennes'],
        'matous' => ['nom' => 'Matoüs', 'couleurs' => ['rouge', 'mauve'], 'origine' => 'Essonne, Hauts-de-Seine, Seine-Saint-Denis, Val-de-Marne, Val-d’Oise, Yvelines'],
        'moselons' => ['nom' => 'Moselons', 'couleurs' => ['jaune', 'rouge'], 'origine' => 'Meurthe-et-Moselle, Moselle'],
        'ours' => ['nom' => 'Ours', 'couleurs' => ['rose'], 'origine' => 'Vosges'],
        'outrems' => ['nom' => 'Outrem’s', 'couleurs' => ['turquoise', 'orange'], 'origine' => 'Guadeloupe, Guyane, Martinique, Nouvelle-Calédonie, Réunion'],
        'piafs' => ['nom' => 'Piaf’s', 'couleurs' => ['rouge', 'bleu'], 'origine' => 'Paris'],
        'queniaux' => ['nom' => 'Queniaux', 'couleurs' => ['blanc', 'violet'], 'origine' => 'Loire-Atlantique, Maine-et-Loire, Mayenne, Sarthe, Deux-Sèvres, Vendée, Vienne'],
        'ramons' => ['nom' => 'Ramon’s', 'couleurs' => ['noir'], 'origine' => 'Savoie, Haute-Savoie'],
        'raps' => ['nom' => 'Rap’s', 'couleurs' => ['vert', 'noir'], 'origine' => 'Landes, Pyrénées-Atlantiques'],
        'varoms' => ['nom' => 'Varom’s', 'couleurs' => ['noir', 'rouge'], 'origine' => 'Alpes-de-Haute-Provence, Hautes-Alpes, Alpes-Maritimes, Var, Vaucluse'],
        'zhomards' => ['nom' => 'Z’homards', 'couleurs' => ['ecarlate'], 'origine' => 'Haute-Marne'],
        'zzurs' => ['nom' => 'Zzur’s', 'couleurs' => ['ciel', 'blanc'], 'origine' => 'Bouches-du-Rhône'],
        'zorients' => ['nom' => 'Zorient’s', 'couleurs' => ['rouge', 'or'], 'origine' => 'Asie'],
        'pecos' => ['nom' => 'PECOS', 'couleurs' => ['bleu'], 'origine' => 'Hongrie, Pologne, République tchèque, Roumanie, Slovaquie'],
        'dz' => ['nom' => 'DZ', 'couleurs' => ['blanc', 'vert-fonce'], 'origine' => 'Algérie'],
    ];

    /** « Rouge et mauve », « Noir à points verts » : pour choisir sans connaître les couleurs. */
    public static function couleursEnMots(string $cle): string
    {
        $bande = self::LISTE[$cle];
        $noms = array_map(fn (string $c) => self::COULEURS[$c][0], $bande['couleurs']);
        $mots = Str::ucfirst(Str::lower(implode(', ', $noms)));
        if (isset($bande['points'])) {
            $mots .= ' à points '.Str::lower(self::COULEURS[$bande['points']][0]).'s';
        }

        return $mots;
    }

    /** @return array<string, array{nom: string, mots: string, origine: string, couleurs: list<string>, points: ?string}> pour la page, couleurs en code */
    public static function pourLaPage(): array
    {
        return collect(self::LISTE)->map(fn (array $bande, string $cle) => [
            'nom' => $bande['nom'],
            'mots' => self::couleursEnMots($cle),
            'origine' => $bande['origine'],
            'couleurs' => array_map(fn (string $c) => self::COULEURS[$c][1], $bande['couleurs']),
            'points' => isset($bande['points']) ? self::COULEURS[$bande['points']][1] : null,
        ])->all();
    }
}
