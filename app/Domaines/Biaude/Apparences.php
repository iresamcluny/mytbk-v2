<?php

namespace App\Domaines\Biaude;

use App\Domaines\Annuaire\Pg;
use App\Domaines\Images\ImageRefusee;
use App\Domaines\Images\NettoyageImage;
use App\Domaines\Reglages\Reglages;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Les apparences enregistrées de « Ma Biaude », liées au compte du PG.
 *
 * - Les réglages (moutarde, cadrage, OptionsBiaude) vont en base ; les images
 *   (zados, col, rallonge, fanals, poches, zones grises, manches, galons, patchs)
 *   sont nettoyées par NettoyageImage puis écrites hors du dossier public, et servies
 *   par ApparenceBiaudeController (propriétaire seulement).
 * - Les polices importées par le PG ne sont PAS gardées : elles restent dans son
 *   navigateur (fichiers sous licence inconnue). Une apparence qui en citait une
 *   s'affiche avec la police libre par défaut.
 * - Une apparence appartient à un PG : ni les autres PG ni les trésoriers ne la voient.
 *   Ce qu'il montre est une COPIE figée (un lien, ou sa biaude du Zagrisoscope) :
 *   voir PartagesBiaude.
 */
class Apparences
{
    /** Les pièces qui portent une image, toujours présentes dans les réglages. */
    public const PIECES = [
        'zados', 'col', 'rallonge', 'fanal_gauche', 'fanal_droit',
        'poche_haut_gauche', 'poche_haut_droite', 'poche_bas_gauche', 'poche_bas_droite',
        'zone_depucelage', 'zone_dos_gauche', 'zone_dos_droit', 'zone_pectoral_gauche', 'zone_pectoral_droit',
        'zone_devant_gauche', 'zone_devant_droit',
    ];

    /** Et celles dont le nombre change : une tranche de manche, une image posée sur une manche, un galon, un patch. */
    private const PIECES_NUMEROTEES = '/^(manche_(gauche|droite)(_posee)?|galon|patch)_\d{1,2}$/';

    public const CADRAGES = ['remplir', 'ajuster', 'etirer'];

    /** Ce qu'on met à la place d'une image : l'exemple déposé sur le serveur, ou rien. */
    public const EXEMPLE = 'exemple';

    private const DISQUE = 'local';

    /** Ce qu'est une ligne de biaude_apparences : la sienne, la copie d'un lien, ou celle du Zagrisoscope. */
    public const GENRE_APPARENCE = 'apparence';

    public const GENRE_LIEN = 'lien';

    public const GENRE_ZAGRISOSCOPE = 'zagrisoscope';

    /** L'image de la biaude vue de face et de dos, pour la liste du Zagrisoscope. */
    public const VIGNETTE = 'vignette';

    public function __construct(private NettoyageImage $nettoyage) {}

    public static function estUnePiece(string $piece): bool
    {
        return $piece === self::VIGNETTE || in_array($piece, self::PIECES, true) || preg_match(self::PIECES_NUMEROTEES, $piece) === 1;
    }

    /** @return Collection<int, ApparenceBiaude> la plus récente d'abord */
    public function lister(Pg $pg): Collection
    {
        return $this->de($pg, self::GENRE_APPARENCE)->orderByDesc('updated_at')->orderByDesc('id')->get();
    }

    /** Les lignes d'un PG, d'un seul genre. */
    private function de(Pg $pg, string $genre): Builder
    {
        return ApparenceBiaude::query()->where('pg_id', $pg->id)->where('genre', $genre);
    }

    /**
     * Enregistre une apparence ; le même nom remplace l'ancienne.
     *
     * @param  array{moutarde: array, cadrage: string, pieces: array<string, ?string>, options?: ?array}  $reglages  pieces : exemple, image ou null
     * @param  array<string, UploadedFile>  $images  l'image de chaque pièce qui vaut « image »
     *
     * @throws ApparenceRefusee
     */
    public function enregistrer(Pg $pg, string $nom, array $reglages, array $images, string $genre = self::GENRE_APPARENCE): ApparenceBiaude
    {
        $nom = trim($nom);
        if ($nom === '' || mb_strlen($nom) > 40) {
            throw new ApparenceRefusee('Donne un nom à cette apparence (40 lettres au plus).');
        }

        $existante = $this->de($pg, $genre)->where('nom', $nom)->first();
        $maximum = (int) Reglages::valeur('biaude.apparences_max');
        if ($genre === self::GENRE_APPARENCE && ! $existante && $this->de($pg, $genre)->count() >= $maximum) {
            throw new ApparenceRefusee("Tu as déjà $maximum apparences : supprime-en une avant d’en enregistrer une autre.");
        }

        $aGarder = array_keys(array_filter($reglages['pieces'], fn (?string $source) => $source === 'image'));
        $imagesMax = (int) Reglages::valeur('biaude.images_max');
        if (count($aGarder) > $imagesMax) {
            throw new ApparenceRefusee("Trop d’images dans cette apparence : $imagesMax au plus.");
        }

        $nettoyees = [];
        foreach ($aGarder as $piece) {
            if (! isset($images[$piece])) {
                throw new ApparenceRefusee('Il manque une image à enregistrer.');
            }
            try {
                $nettoyees[$piece] = $this->nettoyage->nettoyer($images[$piece], (int) Reglages::valeur('biaude.taille_max_mo'), 2048, 2100);
            } catch (ImageRefusee $e) {
                throw new ApparenceRefusee($e->getMessage());
            }
        }

        $ecrits = [];
        $anciens = [];
        try {
            $apparence = DB::transaction(function () use ($pg, $nom, $genre, $reglages, $nettoyees, $existante, &$ecrits, &$anciens) {
                if ($existante) {
                    $anciens = $existante->images->pluck('fichier')->all();
                    $existante->images()->delete();
                    $existante->update(['reglages' => $reglages]);
                    $apparence = $existante;
                    $apparence->touch();
                } else {
                    $apparence = ApparenceBiaude::create(['pg_id' => $pg->id, 'genre' => $genre, 'jeton' => $genre === self::GENRE_APPARENCE ? null : Str::random(24), 'nom' => $nom, 'reglages' => $reglages]);
                }

                foreach ($nettoyees as $piece => [$contenu, , , $mime, $extension]) {
                    $chemin = 'biaude/apparences/'.$pg->id.'/'.Str::uuid().'.'.$extension;
                    Storage::disk(self::DISQUE)->put($chemin, $contenu);
                    $ecrits[] = $chemin;
                    $apparence->images()->create(['piece' => $piece, 'fichier' => $chemin, 'mime' => $mime, 'taille' => strlen($contenu)]);
                }

                return $apparence;
            });
        } catch (\Throwable $e) {
            Storage::disk(self::DISQUE)->delete($ecrits);
            throw $e;
        }

        Storage::disk(self::DISQUE)->delete($anciens);

        return $apparence;
    }

    public function supprimer(ApparenceBiaude $apparence): void
    {
        $fichiers = $apparence->images->pluck('fichier')->all();
        $apparence->delete();
        Storage::disk(self::DISQUE)->delete($fichiers);
    }

    /** Le chemin du fichier d'une pièce, ou null. */
    public function cheminImage(ApparenceBiaude $apparence, string $piece): ?array
    {
        $image = $apparence->images()->where('piece', $piece)->first();
        if (! $image || ! Storage::disk(self::DISQUE)->exists($image->fichier)) {
            return null;
        }

        return [Storage::disk(self::DISQUE)->path($image->fichier), $image->mime];
    }

    /** Effacement du compte : tout part, fichiers compris. */
    public function oublier(Pg $pg): void
    {
        $fichiers = ImageBiaude::query()->whereIn('apparence_id', ApparenceBiaude::query()->where('pg_id', $pg->id)->select('id'))->pluck('fichier')->all();
        ApparenceBiaude::query()->where('pg_id', $pg->id)->delete();
        Storage::disk(self::DISQUE)->delete($fichiers);
    }

    /** Pour « Mes données » : ce qu'on garde, sans les images (des fichiers à lui, téléchargeables dans la page). */
    public function pourMesDonnees(Pg $pg): array
    {
        return [
            'explication' => 'Les apparences de ta biaude en 3D enregistrées sur ton compte (réglages et images), et les copies que tu as montrées (lien ou Zagrisoscope). Les polices que tu importes restent dans ton navigateur.',
            'apparences' => ApparenceBiaude::query()->where('pg_id', $pg->id)->orderBy('id')->get()->map(fn (ApparenceBiaude $a) => [
                'nom' => $a->nom,
                'genre' => $a->genre,
                'reglages' => $a->reglages,
                'images' => $a->images()->pluck('piece')->all(),
                'modifiee_le' => $a->updated_at->toIso8601String(),
            ])->all(),
        ];
    }
}
