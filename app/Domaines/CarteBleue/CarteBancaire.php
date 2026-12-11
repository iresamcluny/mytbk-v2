<?php

namespace App\Domaines\CarteBleue;

use Illuminate\Database\Eloquent\Model;

/**
 * Une carte bleue de l'asso. On peut en avoir plusieurs : chaque prêt, dépense
 * et relevé bancaire est rattaché à l'une d'elles.
 *
 * @property int $id
 * @property string $nom
 * @property ?string $derniers_chiffres
 * @property bool $actif
 */
class CarteBancaire extends Model
{
    protected $table = 'cartes_bancaires';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['actif' => 'boolean'];
    }

    /** « Carte du bar (…4521) » */
    public function libelle(): string
    {
        return $this->nom.($this->derniers_chiffres ? " (…{$this->derniers_chiffres})" : '');
    }
}
