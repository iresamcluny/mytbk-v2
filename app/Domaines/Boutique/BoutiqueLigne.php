<?php

namespace App\Domaines\Boutique;

use Illuminate\Database\Eloquent\Model;

/**
 * Une ligne d'une commande de l'e-boutique, figée à la commande.
 *
 * @property int $commande_id
 * @property ?int $article_id
 * @property string $libelle
 * @property int $quantite
 * @property int $prix_unitaire_centimes
 */
class BoutiqueLigne extends Model
{
    protected $table = 'boutique_lignes';

    public $timestamps = false;

    protected $guarded = ['id'];
}
