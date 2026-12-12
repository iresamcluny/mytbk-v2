<?php

namespace App\Livewire\Reglages;

use App\Domaines\Annuaire\Pg;
use App\Domaines\Argent\Montant;
use App\Domaines\Droits\Permission;
use App\Domaines\Reglages\Reglages;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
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

    /** Texte tapé dans la recherche (clé ou explication). */
    public string $recherche = '';

    /** Changement d'un réglage sensible, en attente de confirmation : ['cle' => ..., 'valeur' => ...] */
    public ?array $enAttente = null;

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

        $this->demander($cle, $valeur);
    }

    public function remettreParDefaut(string $cle): void
    {
        $this->verifierDroit();
        $this->demander($cle, Reglages::definition($cle)['defaut']);
    }

    /** Remet un réglage comme avant une ligne de l'historique (c'est un nouveau changement, lui-même annulable). */
    public function retablir(int $ligneId): void
    {
        $this->verifierDroit();
        $ligne = DB::table('historique_reglages')->find($ligneId);
        abort_if($ligne === null, 404);

        $this->demander($ligne->cle, json_decode($ligne->ancienne_valeur, true));
    }

    public function confirmerChangement(): void
    {
        $this->verifierDroit();
        if ($this->enAttente) {
            ['cle' => $cle, 'valeur' => $valeur] = $this->enAttente;
            $this->enAttente = null;
            $this->changer($cle, $valeur);
        }
    }

    public function abandonnerChangement(): void
    {
        $this->enAttente = null;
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

    /** Un réglage sensible (argent, alcoolémie…) demande une confirmation explicite avant de changer. */
    private function demander(string $cle, mixed $valeur): void
    {
        $this->resetErrorBag();
        $this->enAttente = null;

        if (Reglages::definition($cle)['sensible'] ?? false) {
            if ($valeur === Reglages::valeur($cle)) {
                return;
            }
            $this->enAttente = ['cle' => $cle, 'valeur' => $valeur];

            return;
        }

        $this->changer($cle, $valeur);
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

    /** « 5000 » → « 5000 (50,00 €) » pour les montants, la valeur telle quelle sinon. */
    public static function afficher(string $cle, mixed $valeur): string
    {
        if ($valeur === null || $valeur === '') {
            return 'vide';
        }
        if ((Reglages::definition($cle)['type'] ?? '') === 'centimes' && is_int($valeur)) {
            return $valeur.' ('.Montant::formater($valeur).')';
        }

        return (string) $valeur;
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
        $recherche = mb_strtolower(trim($this->recherche));

        // Réglages regroupés par thème, filtrés par la recherche.
        $groupes = collect(config('mytbk.reglages'))
            ->filter(fn ($r, $cle) => $recherche === '' || str_contains(mb_strtolower($cle.' '.$r['explication'].' '.Reglages::titreDuGroupe($cle)), $recherche))
            ->groupBy(fn ($r, $cle) => Reglages::titreDuGroupe($cle), preserveKeys: true);

        $historique = DB::table('historique_reglages')
            ->orderByDesc('id')
            ->limit(30)
            ->get()
            ->map(function ($ligne) {
                $auteur = $ligne->auteur_pg_id ? Pg::find($ligne->auteur_pg_id)?->nomAffiche() : null;

                return (object) [
                    'id' => $ligne->id,
                    'cle' => $ligne->cle,
                    'quand' => Carbon::parse($ligne->created_at)->translatedFormat('j M Y H:i'),
                    'auteur' => $auteur ?? 'Système',
                    'ancienne' => self::afficher($ligne->cle, json_decode($ligne->ancienne_valeur, true)),
                    'nouvelle' => self::afficher($ligne->cle, json_decode($ligne->nouvelle_valeur, true)),
                ];
            });

        return view('ecrans.reglages.liste-reglages', [
            'groupes' => $groupes,
            'historique' => $historique,
        ]);
    }
}
