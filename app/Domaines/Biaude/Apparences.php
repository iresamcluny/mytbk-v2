<?php

namespace App\Domaines\Biaude;

use App\Domaines\Annuaire\Pg;
use App\Domaines\Images\ImageRefusee;
use App\Domaines\Images\NettoyageImage;
use App\Domaines\Reglages\Reglages;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Les apparences enregistrées de « Ma biaude en 3D », liées au compte du PG.
 *
 * - Les réglages (moutarde, cadrage) vont en base ; les images (zados, col,
 *   rallonge) sont nettoyées par NettoyageImage puis écrites hors du dossier
 *   public, et servies par ApparenceBiaudeController (propriétaire seulement).
 * - Les polices importées par le PG ne sont PAS gardées : elles restent dans son
 *   navigateur (fichiers sous licence inconnue). Une apparence qui en citait une
 *   s'affiche avec la police libre par défaut.
 * - Une apparence appartient à un PG : ni les autres PG ni les trésoriers ne la voient.
 */
class Apparences
{
    public const PIECES = ['zados', 'col', 'rallonge'];

    public const CADRAGES = ['remplir', 'ajuster', 'etirer'];

    /** Ce qu'on met à la place d'une image : l'exemple déposé sur le serveur, ou rien. */
    public const EXEMPLE = 'exemple';

    private const DISQUE = 'local';

    public function __construct(private NettoyageImage $nettoyage) {}

    /** @return Collection<int, ApparenceBiaude> la plus récente d'abord */
    public function lister(Pg $pg): Collection
    {
        return ApparenceBiaude::query()->where('pg_id', $pg->id)->orderByDesc('updated_at')->orderByDesc('id')->get();
    }

    /**
     * Enregistre une apparence ; le même nom remplace l'ancienne.
     *
     * @param  array{moutarde: array, cadrage: string, pieces: array<string, ?string>}  $reglages  pieces : exemple, image ou null
     * @param  array<string, UploadedFile>  $images  l'image de chaque pièce qui vaut « image »
     *
     * @throws ApparenceRefusee
     */
    public function enregistrer(Pg $pg, string $nom, array $reglages, array $images): ApparenceBiaude
    {
        $nom = trim($nom);
        if ($nom === '' || mb_strlen($nom) > 40) {
            throw new ApparenceRefusee('Donne un nom à cette apparence (40 lettres au plus).');
        }

        $existante = ApparenceBiaude::query()->where('pg_id', $pg->id)->where('nom', $nom)->first();
        $maximum = (int) Reglages::valeur('biaude.apparences_max');
        if (! $existante && ApparenceBiaude::query()->where('pg_id', $pg->id)->count() >= $maximum) {
            throw new ApparenceRefusee("Tu as déjà $maximum apparences : supprime-en une avant d’en enregistrer une autre.");
        }

        $nettoyees = [];
        foreach (self::PIECES as $piece) {
            if (($reglages['pieces'][$piece] ?? null) !== 'image') {
                continue;
            }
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
            $apparence = DB::transaction(function () use ($pg, $nom, $reglages, $nettoyees, $existante, &$ecrits, &$anciens) {
                if ($existante) {
                    $anciens = $existante->images->pluck('fichier')->all();
                    $existante->images()->delete();
                    $existante->update(['reglages' => $reglages]);
                    $apparence = $existante;
                    $apparence->touch();
                } else {
                    $apparence = ApparenceBiaude::create(['pg_id' => $pg->id, 'nom' => $nom, 'reglages' => $reglages]);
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
            'explication' => 'Les apparences de ta biaude en 3D enregistrées sur ton compte (réglages et images). Les polices que tu importes restent dans ton navigateur.',
            'apparences' => $this->lister($pg)->map(fn (ApparenceBiaude $a) => [
                'nom' => $a->nom,
                'reglages' => $a->reglages,
                'images' => $a->images()->pluck('piece')->all(),
                'modifiee_le' => $a->updated_at->toIso8601String(),
            ])->all(),
        ];
    }
}
