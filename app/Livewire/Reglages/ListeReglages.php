<?php

namespace App\Livewire\Reglages;

use App\Domaines\Droits\Permission;
use App\Domaines\Reglages\Reglages;
use Illuminate\Support\Facades\Auth;
use InvalidArgumentException;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Admin : les réglages métier (config/mytbk.php, section « reglages »),
 * modifiables sans toucher au code. Chaque changement est historisé par
 * Reglages::definir, et le dernier peut être annulé tout de suite.
 */
#[Title('Réglages')]
class ListeReglages extends Component
{
    /** Valeurs saisies, par clé (les points des clés deviennent « __ » pour Livewire). */
    public array $valeurs = [];

    /** Dernier changement, pour le bouton « Annuler » : ['cle' => ..., 'ancienne' => ...] */
    public ?array $dernierChangement = null;

    public function mount(): void
    {
        $this->verifierDroit();
        foreach (array_keys(config('mytbk.reglages')) as $cle) {
            $this->valeurs[self::champ($cle)] = (string) (Reglages::valeur($cle) ?? '');
        }
    }

    public function enregistrer(string $cle): void
    {
        $this->verifierDroit();
        $saisie = trim((string) ($this->valeurs[self::champ($cle)] ?? ''));
        $definition = Reglages::definition($cle);
        $type = $definition['type'];

        $valeur = match (true) {
            $saisie === '' && ($type === 'date' || ($definition['facultatif'] ?? false)) => null,
            in_array($type, ['entier', 'centimes'], true) && preg_match('/^-?\d+$/', $saisie) === 1 => (int) $saisie,
            default => $saisie,
        };

        $this->changer($cle, $valeur);
    }

    public function remettreParDefaut(string $cle): void
    {
        $this->verifierDroit();
        $this->changer($cle, Reglages::definition($cle)['defaut']);
    }

    public function annulerDernierChangement(): void
    {
        $this->verifierDroit();
        if ($this->dernierChangement) {
            ['cle' => $cle, 'ancienne' => $ancienne] = $this->dernierChangement;
            Reglages::definir($cle, $ancienne, Auth::id());
            $this->valeurs[self::champ($cle)] = (string) ($ancienne ?? '');
            $this->dernierChangement = null;
        }
    }

    private function changer(string $cle, mixed $valeur): void
    {
        $this->resetErrorBag();
        $ancienne = Reglages::valeur($cle);

        try {
            Reglages::definir($cle, $valeur, Auth::id());
        } catch (InvalidArgumentException $e) {
            $this->addError(self::champ($cle), $e->getMessage());

            return;
        }

        $this->valeurs[self::champ($cle)] = (string) ($valeur ?? '');
        $this->dernierChangement = ['cle' => $cle, 'ancienne' => $ancienne];
    }

    private function verifierDroit(): void
    {
        abort_unless(Auth::user()?->aLaPermission(Permission::ReglagesAvances), 403);
    }

    public static function champ(string $cle): string
    {
        return str_replace('.', '__', $cle);
    }

    public function render()
    {
        return view('ecrans.reglages.liste-reglages', [
            'reglages' => config('mytbk.reglages'),
        ]);
    }
}
