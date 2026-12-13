<?php

namespace App\Domaines\Commandes;

use App\Domaines\Argent\Montant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Une ligne d'un ticket : « 2 × Burger classique, sans oignon, + bacon ».
 * Le nom et les prix sont ceux du moment : changer la carte ne touche pas
 * les anciens tickets.
 *
 * @property int $id
 * @property int $commande_id
 * @property ?int $produit_id
 * @property string $libelle
 * @property int $quantite
 * @property int $prix_unitaire_centimes
 * @property ?array<int, array{id: int, nom: string, supplement_centimes: int}> $options
 */
class CommandeLigne extends Model
{
    protected $table = 'commande_lignes';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'quantite' => 'integer',
            'prix_unitaire_centimes' => 'integer',
            'options' => 'array',
        ];
    }

    public function commande(): BelongsTo
    {
        return $this->belongsTo(Commande::class, 'commande_id');
    }

    /** Le prix d'une unité, avec les suppléments des options. */
    public function prixUnitaireAvecOptionsCentimes(): int
    {
        return $this->prix_unitaire_centimes + array_sum(array_column($this->options ?? [], 'supplement_centimes'));
    }

    public function totalCentimes(): int
    {
        return $this->quantite * $this->prixUnitaireAvecOptionsCentimes();
    }

    /** « sans oignon, + bacon » ; vide s'il n'y a pas d'option. */
    public function optionsEnTexte(): string
    {
        return implode(', ', array_column($this->options ?? [], 'nom'));
    }

    /** Le nom tel qu'il est écrit dans le buquage : « Burger classique (sans oignon, bacon) ». */
    public function libelleComplet(): string
    {
        $options = $this->optionsEnTexte();

        return $options === '' ? $this->libelle : "{$this->libelle} ({$options})";
    }

    public function totalAffiche(): string
    {
        return Montant::formater($this->totalCentimes());
    }
}
