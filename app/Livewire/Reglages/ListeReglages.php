<?php

namespace App\Livewire\Reglages;

use App\Domaines\Amphis\Horloge;
use App\Domaines\Annuaire\Pg;
use App\Domaines\Argent\Montant;
use App\Domaines\Droits\Permission;
use App\Domaines\Reglages\Reglages;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Admin : les réglages métier (config/mytbk.php, section « reglages »),
 * modifiables sans toucher au code. Chaque changement est historisé par
 * Reglages::definir, et le dernier peut être annulé tout de suite.
 */
#[Title('Réglages du site')]
class ListeReglages extends Component
{
    /** Valeurs saisies, par clé (les points des clés deviennent « __ » pour Livewire). */
    public array $valeurs = [];

    /**
     * Dernier changement, pour le bouton « Annuler » : ['cle' => ..., 'ancienne' => ..., 'ligne' => id ou null].
     * Affiché juste sous le réglage (ou sous la ligne d'historique rétablie) : sur
     * téléphone, un message en haut de page passerait inaperçu.
     */
    #[Locked]
    public ?array $dernierChangement = null;

    public function mount(): void
    {
        $this->verifierDroit();
        foreach (array_keys(config('mytbk.reglages')) as $cle) {
            // Un secret chiffré (clé d'API…) ne repart jamais vers le navigateur.
            $this->valeurs[self::champ($cle)] = Reglages::estEnEcritureSeule($cle) ? '' : Reglages::saisie($cle, Reglages::valeur($cle));
        }
    }

    /**
     * Changement d'un réglage sensible, en attente de confirmation :
     * ['cle' => ..., 'valeur' => ..., 'ligne' => id de l'historique si « Rétablir », sinon null].
     * La confirmation s'affiche à l'endroit du clic, pas en haut de page.
     */
    #[Locked]
    public ?array $enAttente = null;

    public function enregistrer(string $cle): void
    {
        $this->verifierDroit();
        $saisie = trim((string) ($this->valeurs[self::champ($cle)] ?? ''));
        $definition = Reglages::definition($cle);
        $type = $definition['type'];

        // Secret en écriture seule : un champ vide veut dire « ne rien changer »
        // (pour l'effacer : « Défaut »).
        if (Reglages::estEnEcritureSeule($cle) && $saisie === '') {
            $this->resetErrorBag();

            return;
        }

        // Les montants se tapent en euros (« 50 » ou « 50,00 »), on garde des centimes.
        if ($type === 'centimes' && Montant::lire($saisie) === null) {
            $this->addError(self::champ($cle), 'Montant illisible. Exemple : 50,00');

            return;
        }

        $valeur = match (true) {
            $saisie === '' && ($type === 'date' || ($definition['facultatif'] ?? false)) => null,
            $type === 'centimes' => Montant::lire($saisie),
            $type === 'entier' && preg_match('/^-?\d+$/', $saisie) === 1 => (int) $saisie,
            default => $saisie,
        };

        if ($type === 'centimes' && ($valeur < $definition['min'] || $valeur > $definition['max'])) {
            $this->addError(self::champ($cle), 'Le montant doit être entre '.Montant::formater($definition['min']).' et '.Montant::formater($definition['max']).'.');

            return;
        }

        // Rien n'a changé : rien à enregistrer, rien dans l'historique.
        if ($valeur === Reglages::valeur($cle)) {
            $this->resetErrorBag();

            return;
        }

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
        // L'historique d'un secret ne garde que « *** » : rien à rétablir.
        abort_if(Reglages::definition($ligne->cle)['secret'] ?? false, 403);

        $this->demander($ligne->cle, json_decode($ligne->ancienne_valeur, true), $ligne->id);
    }

    public function confirmerChangement(): void
    {
        $this->verifierDroit();
        if ($this->enAttente) {
            ['cle' => $cle, 'valeur' => $valeur] = $this->enAttente;
            $ligne = $this->enAttente['ligne'] ?? null;
            $this->enAttente = null;
            $this->changer($cle, $valeur, $ligne);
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
            $this->valeurs[self::champ($cle)] = Reglages::saisie($cle, $ancienne);
            $this->dernierChangement = null;
        }
    }

    /** Un réglage sensible (argent, alcoolémie…) demande une confirmation explicite avant de changer. */
    private function demander(string $cle, mixed $valeur, ?int $ligne = null): void
    {
        $this->resetErrorBag();
        $this->enAttente = null;
        $this->dernierChangement = null;

        // Une saisie refusée l'est tout de suite, avec son message sous le champ,
        // plutôt qu'après la confirmation.
        try {
            Reglages::verifier($cle, $valeur);
        } catch (InvalidArgumentException $e) {
            $this->addError($ligne ? self::champHistorique($ligne) : self::champ($cle), $e->getMessage());

            return;
        }

        if (Reglages::definition($cle)['sensible'] ?? false) {
            if ($valeur === Reglages::valeur($cle)) {
                return;
            }
            $this->enAttente = ['cle' => $cle, 'valeur' => $valeur, 'ligne' => $ligne];

            return;
        }

        $this->changer($cle, $valeur, $ligne);
    }

    private function changer(string $cle, mixed $valeur, ?int $ligne = null): void
    {
        $this->resetErrorBag();
        $ancienne = Reglages::valeur($cle);

        try {
            Reglages::definir($cle, $valeur, Auth::id());
        } catch (InvalidArgumentException $e) {
            $this->addError($ligne ? self::champHistorique($ligne) : self::champ($cle), $e->getMessage());

            return;
        }

        // Coche verte à côté du réglage (x-sauvegarde, resources/js/sauvegarde.js).
        $this->dispatch('enregistre', cle: $cle);

        if (Reglages::estEnEcritureSeule($cle)) {
            // Ni le nouveau ni l'ancien secret ne restent dans la page.
            $this->valeurs[self::champ($cle)] = '';
            $this->dernierChangement = null;

            return;
        }

        $this->valeurs[self::champ($cle)] = Reglages::saisie($cle, $valeur);
        $this->dernierChangement = ['cle' => $cle, 'ancienne' => $ancienne, 'ligne' => $ligne];
    }

    /** Les montants s'affichent en euros (« 50,00 € »), la valeur telle quelle sinon. */
    public static function afficher(string $cle, mixed $valeur): string
    {
        if ($valeur === null || $valeur === '') {
            return 'vide';
        }
        if (config('mytbk.reglages')[$cle]['secret'] ?? false) {
            return '***';
        }
        if ((Reglages::definition($cle)['type'] ?? '') === 'centimes' && is_int($valeur)) {
            return Montant::formater($valeur);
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

    /** Nom d'erreur d'une ligne d'historique (« Rétablir » refusé). */
    public static function champHistorique(int $ligne): string
    {
        return 'historique_'.$ligne;
    }

    public function render()
    {
        $familles = [];
        foreach (Reglages::parFamilles() as $titre => $themes) {
            $textes = [];
            foreach ($themes as $theme => $reglages) {
                foreach ($reglages as $cle => $reglage) {
                    $textes[$cle] = $titre.' '.$theme.' '.$cle.' '.$reglage['explication'];
                }
            }
            $familles[] = ['cle' => Str::slug($titre), 'titre' => $titre, 'themes' => $themes, 'textes' => $textes];
        }

        $historique = DB::table('historique_reglages')
            ->orderByDesc('id')
            ->limit(30)
            ->get()
            ->map(function ($ligne) {
                $auteur = $ligne->auteur_pg_id ? Pg::find($ligne->auteur_pg_id)?->nomAffiche() : null;

                return (object) [
                    'id' => $ligne->id,
                    'secret' => (bool) (config('mytbk.reglages')[$ligne->cle]['secret'] ?? false),
                    'cle' => $ligne->cle,
                    'quand' => Horloge::local(Carbon::parse($ligne->created_at))->translatedFormat('j M Y H:i'),
                    'auteur' => $auteur ?? 'Système',
                    'ancienne' => self::afficher($ligne->cle, json_decode($ligne->ancienne_valeur, true)),
                    'nouvelle' => self::afficher($ligne->cle, json_decode($ligne->nouvelle_valeur, true)),
                ];
            });

        return view('ecrans.reglages.liste-reglages', [
            'familles' => $familles,
            'historique' => $historique,
        ]);
    }
}
