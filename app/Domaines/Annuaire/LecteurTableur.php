<?php

namespace App\Domaines\Annuaire;

/**
 * Lecture des fichiers CSV des imports (§ 3.5) : UTF-8, séparateur « ; »,
 * une ligne d'en-tête. Accepte aussi la virgule comme séparateur et le BOM
 * qu'Excel ajoute. (L'import .xlsx viendra avec PhpSpreadsheet.)
 */
class LecteurTableur
{
    /**
     * Les lignes vides sont sautées. La clé est le rang de la ligne dans le fichier, sans l'en-tête :
     * « clé + 2 » est le numéro de ligne que le tableur affiche.
     *
     * @return array<int, array<string, string>> une ligne = [en-tête normalisé => valeur]
     */
    public static function lireCsv(string $contenu): array
    {
        $contenu = preg_replace('/^\xEF\xBB\xBF/', '', self::enUtf8($contenu));
        $lignes = preg_split('/\r\n|\n|\r/', trim($contenu));

        if (! $lignes || $lignes[0] === '') {
            return [];
        }

        $separateur = substr_count($lignes[0], ';') >= substr_count($lignes[0], ',') ? ';' : ',';
        $entetes = array_map([self::class, 'normaliserEntete'], str_getcsv(array_shift($lignes), $separateur, '"', ''));

        $resultat = [];
        foreach ($lignes as $i => $ligne) {
            $valeurs = array_map([self::class, 'sansEspacesAutour'], str_getcsv($ligne, $separateur, '"', ''));
            // Une ligne vide, ou « ;;; » : Excel garde les lignes effacées au milieu ou à la fin du tableau.
            if (implode('', $valeurs) === '') {
                continue;
            }
            $resultat[$i] = array_combine($entetes, array_pad(array_slice($valeurs, 0, count($entetes)), count($entetes), ''));
        }

        return $resultat;
    }

    /**
     * Excel sous Windows enregistre ses CSV en Windows-1252, pas en UTF-8 : sans
     * conversion, « Quantité » devient illisible, et un écran Livewire qui garde ce
     * texte plante. À appeler dès la lecture du fichier envoyé.
     */
    public static function enUtf8(string $contenu): string
    {
        return mb_check_encoding($contenu, 'UTF-8') ? $contenu : mb_convert_encoding($contenu, 'UTF-8', 'Windows-1252');
    }

    /**
     * Une valeur copiée d'un mail ou d'un téléphone arrive souvent avec une espace
     * insécable ou invisible au bout, que trim() laisse : « Mail invalide » sans
     * rien voir à l'écran.
     */
    public static function sansEspacesAutour(string $valeur): string
    {
        return preg_replace('/^[\s\x{00A0}\x{202F}\x{200B}\x{FEFF}]+|[\s\x{00A0}\x{202F}\x{200B}\x{FEFF}]+$/u', '', $valeur) ?? trim($valeur);
    }

    /** « Prénom » → « prenom », « Fam's » → « fams », « Entité(s) » → « entites » */
    public static function normaliserEntete(string $entete): string
    {
        $entete = mb_strtolower(trim($entete));
        $entete = strtr($entete, ['é' => 'e', 'è' => 'e', 'ê' => 'e', 'à' => 'a', 'ç' => 'c', "'" => '', '’' => '', '(' => '', ')' => '']);

        $entete = preg_replace('/[^a-z0-9]+/', '_', $entete);

        // « Tabagn's » est l'intitulé du modèle ; la colonne du code s'appelle `tbk`.
        return $entete === 'tabagns' ? 'tbk' : $entete;
    }
}
