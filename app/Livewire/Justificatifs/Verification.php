<?php

namespace App\Livewire\Justificatifs;

use App\Domaines\Amphis\Horloge;
use App\Domaines\Droits\Permission;
use App\Domaines\Historique\Historique;
use App\Domaines\Justificatifs\Justificatif;
use App\Domaines\Justificatifs\JustificatifRefuse;
use App\Domaines\Justificatifs\Justificatifs;
use App\Domaines\Justificatifs\StatutJustificatif;
use App\Domaines\Pians\Pians;
use App\Livewire\Harpags\RoleHarpagsDuModeService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Title;
use Livewire\Component;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Côté harpag's : les justificatifs des entrées de stock des bars de l'entité.
 * On voit la pièce, on la marque « vérifiée » ou « à refaire » (avec un motif,
 * que le bar lira), on défait sa décision, et on exporte CSV ou archive ZIP.
 */
#[Title('Justificatifs')]
class Verification extends Component
{
    use RoleHarpagsDuModeService;

    public string $statut = 'a_verifier';

    public string $barId = '';

    public string $debut = '';

    public string $fin = '';

    /** @var array<int|string, string> motif « à refaire », par pièce */
    public array $motifs = [];

    public ?string $erreur = null;

    public function mount(): void
    {
        $this->roleAutorise(Permission::VerifierJustificatifs);
        $this->debut = Horloge::local(now())->startOfMonth()->toDateString();
        $this->fin = Horloge::aujourdhui();
    }

    public function verifier(int $id, Justificatifs $justificatifs): void
    {
        $this->roleAutorise(Permission::VerifierJustificatifs);
        $this->agir(fn () => $justificatifs->verifier(Auth::user(), Justificatif::findOrFail($id)));
    }

    public function demanderUneAutre(int $id, Justificatifs $justificatifs): void
    {
        $this->roleAutorise(Permission::VerifierJustificatifs);
        $this->agir(function () use ($id, $justificatifs) {
            $justificatifs->demanderUneAutre(Auth::user(), Justificatif::findOrFail($id), $this->motifs[$id] ?? '');
            unset($this->motifs[$id]);
        });
    }

    public function annulerLaDecision(int $id, Justificatifs $justificatifs): void
    {
        $this->roleAutorise(Permission::VerifierJustificatifs);
        $this->agir(fn () => $justificatifs->annulerLaDecision(Auth::user(), Justificatif::findOrFail($id)));
    }

    public function exporterCsv(Justificatifs $justificatifs): ?StreamedResponse
    {
        $role = $this->roleAutorise(Permission::VerifierJustificatifs);
        if (! ($periode = $this->periode())) {
            return null;
        }
        $bar = $this->barId !== '' ? (int) $this->barId : null;
        Historique::noter('justificatifs.export_csv', $role, ['entite' => $role->entite->value, 'debut' => $this->debut, 'fin' => $this->fin, 'bar' => $bar]);

        return response()->streamDownload(
            fn () => print ($justificatifs->csv($role->entite, $periode[0], $periode[1], $bar)),
            'justificatifs-'.mb_strtolower($role->entite->libelle()).'-'.$this->debut.'-'.$this->fin.'.csv',
            ['Content-Type' => 'text/csv; charset=UTF-8'],
        );
    }

    public function telechargerArchive(Justificatifs $justificatifs): ?BinaryFileResponse
    {
        $role = $this->roleAutorise(Permission::VerifierJustificatifs);
        if (! ($periode = $this->periode())) {
            return null;
        }
        $bar = $this->barId !== '' ? (int) $this->barId : null;
        $archive = $justificatifs->archive($role->entite, $periode[0], $periode[1], $bar);
        if ($archive === null) {
            $this->erreur = 'Aucune pièce (photo ou PDF) sur cette période.';

            return null;
        }
        Historique::noter('justificatifs.export_archive', $role, ['entite' => $role->entite->value, 'debut' => $this->debut, 'fin' => $this->fin, 'bar' => $bar]);

        return response()->download($archive, 'justificatifs-'.mb_strtolower($role->entite->libelle()).'-'.$this->debut.'-'.$this->fin.'.zip')->deleteFileAfterSend();
    }

    private function agir(callable $action): void
    {
        $this->erreur = null;
        try {
            $action();
        } catch (JustificatifRefuse $e) {
            $this->erreur = $e->getMessage();
        }
    }

    /** @return array{0: Carbon, 1: Carbon}|null */
    private function periode(): ?array
    {
        try {
            $debut = Carbon::createFromFormat('Y-m-d', $this->debut)->startOfDay();
            $fin = Carbon::createFromFormat('Y-m-d', $this->fin)->endOfDay();
        } catch (\Throwable) {
            $this->erreur = 'Choisis deux dates valides.';

            return null;
        }
        if ($fin->lt($debut)) {
            $this->erreur = 'La fin est avant le début.';

            return null;
        }

        return [$debut, $fin];
    }

    public function render(Justificatifs $justificatifs)
    {
        $role = $this->roleAutorise(Permission::VerifierJustificatifs);
        $periode = $this->periode();
        $statut = StatutJustificatif::tryFrom($this->statut);

        $pieces = $periode
            ? $justificatifs->liste($role->entite, $statut, $this->barId !== '' ? (int) $this->barId : null, $periode[0], $periode[1])
            : collect();

        $totaux = $justificatifs->totauxAchat($pieces->pluck('bon_reception_id'));

        return view('ecrans.justificatifs.verification', [
            'role' => $role,
            'comptes' => $justificatifs->compte($role->entite),
            'bars' => Pians::where('entite', $role->entite->value)->orderBy('nom')->get(),
            'pieces' => $pieces,
            'paye' => $pieces->mapWithKeys(fn (Justificatif $j) => [$j->id => (int) ($totaux[$j->bon_reception_id] ?? 0)]),
        ]);
    }
}
