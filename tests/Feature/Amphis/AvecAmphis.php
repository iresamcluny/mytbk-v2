<?php

namespace Tests\Feature\Amphis;

use App\Domaines\Amphis\Amphi;
use App\Domaines\Amphis\Amphis;
use App\Domaines\Amphis\PlageAmphi;
use App\Domaines\Amphis\ReservationAmphi;
use App\Domaines\Annuaire\Pg;
use App\Domaines\Droits\Permission;
use App\Domaines\Droits\Role;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/**
 * Le décor des tests d'amphi : « maintenant » = lundi 14/12/2026 09:00 UTC (10 h à Paris),
 * un amphi géré par un rôle, une plage le lendemain de 13:00 à 16:00 UTC (14 h à 17 h à Paris).
 */
trait AvecAmphis
{
    protected Amphis $amphis;

    protected Amphi $amphi;

    protected Role $roleGestion;

    protected Pg $gestionnaire;

    protected PlageAmphi $plage;

    protected function decorAmphis(): void
    {
        Carbon::setTestNow('2026-12-14 09:00:00');
        Storage::fake('local');
        // Le temps est figé dans le futur : sans ça, Livewire croirait les envois de test vieux de plus d'un jour et les effacerait.
        config(['livewire.temporary_file_upload.cleanup' => false]);

        $this->amphis = app(Amphis::class);
        $this->gestionnaire = Pg::factory()->create();
        $this->roleGestion = $this->donnerRole($this->gestionnaire, [Permission::GererAmphis]);
        $this->amphi = Amphi::create(['nom' => 'Amphi A', 'lieu' => 'Bâtiment principal', 'role_id' => $this->roleGestion->id, 'actif' => true]);
        $this->plage = $this->amphis->ouvrirPlage($this->gestionnaire, $this->amphi, Carbon::parse('2026-12-15 13:00:00'), Carbon::parse('2026-12-15 16:00:00'), 'Soutenances');
    }

    /** Réserve à « 13:00 + $decalage minutes » le 15/12 (UTC). */
    protected function reserver(Pg $pg, int $decalage = 0, int $minutes = 15, string $titre = 'Mon projet', ?PlageAmphi $plage = null): ReservationAmphi
    {
        return $this->amphis->reserver($pg, $plage ?? $this->plage, Carbon::parse('2026-12-15 13:00:00')->addMinutes($decalage), $minutes, $titre, 'Une description');
    }

    protected function pdf(string $nom = 'presentation.pdf', string $contenu = "%PDF-1.4\n%test\n"): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($nom, $contenu);
    }

    protected function autreGestionnaire(): Pg
    {
        $pg = Pg::factory()->create();
        $this->donnerRole($pg, [Permission::GererAmphis]);

        return $pg;
    }
}
