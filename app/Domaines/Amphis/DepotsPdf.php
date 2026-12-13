<?php

namespace App\Domaines\Amphis;

use App\Domaines\Annuaire\Pg;
use App\Domaines\Historique\Historique;
use App\Domaines\Reglages\Reglages;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use ZipArchive;

/**
 * Les PDF des présentations.
 *
 * - Le PG dépose ou remplace son PDF jusqu'à amphis.depot_pdf_minutes_avant
 *   avant le début de la plage ; ensuite seul le gestionnaire peut encore
 *   ajouter un fichier.
 * - Le fichier est contrôlé sur son contenu (pas sur son nom), gardé hors du
 *   dossier public, servi seulement à son auteur et au gestionnaire, puis
 *   effacé amphis.pdf_conservation_jours après la fin de la plage (RGPD).
 */
class DepotsPdf
{
    private const DISQUE = 'local';

    public function __construct(private DroitsAmphis $droits) {}

    // --- Qui peut déposer, et jusqu'à quand ---------------------------------------------

    /** Après cet instant, le PG ne dépose plus. */
    public function limiteDuPg(PlageAmphi $plage): Carbon
    {
        return $plage->debut->copy()->subMinutes((int) Reglages::valeur('amphis.depot_pdf_minutes_avant'));
    }

    public function depotOuvertAuPg(PlageAmphi $plage): bool
    {
        return ! $plage->estAnnulee() && now()->lt($this->limiteDuPg($plage));
    }

    public function peutDeposer(Pg $pg, ReservationAmphi $reservation): bool
    {
        if (! $reservation->statut->occupe()) {
            return false;
        }

        $plage = $reservation->plage;

        if ($this->droits->peutGerer($pg, $plage->amphi)) {
            return ! $plage->estTerminee() && ! $plage->estAnnulee();
        }

        return $reservation->pg_id === $pg->id && $this->depotOuvertAuPg($plage);
    }

    // --- Déposer, remplacer, retirer ----------------------------------------------------

    /** @throws AmphiRefuse */
    public function deposer(Pg $auteur, ReservationAmphi $reservation, UploadedFile $fichier): void
    {
        if (! $this->peutDeposer($auteur, $reservation)) {
            throw new AmphiRefuse($this->raisonRefus($auteur, $reservation));
        }

        $maxMo = (int) Reglages::valeur('amphis.pdf_taille_max_mo');
        if (! $fichier->isValid()) {
            throw new AmphiRefuse('Le fichier n’est pas arrivé en entier. Essaie encore.');
        }
        if ((int) $fichier->getSize() > $maxMo * 1024 * 1024) {
            throw new AmphiRefuse("Ce PDF est trop lourd (maximum $maxMo Mo). Allège-le, par exemple en réduisant ses images.");
        }
        // Le contenu fait foi (pas le nom, ni la taille annoncée). get() marche aussi pour un envoi Livewire temporaire.
        $contenu = (string) $fichier->get();
        $octets = strlen($contenu);
        if ($octets > $maxMo * 1024 * 1024) {
            throw new AmphiRefuse("Ce PDF est trop lourd (maximum $maxMo Mo). Allège-le, par exemple en réduisant ses images.");
        }
        if ($octets === 0 || ! str_starts_with($contenu, '%PDF-')) {
            throw new AmphiRefuse('Ce fichier n’est pas un PDF. Exporte ta présentation en PDF puis envoie-la.');
        }

        $ancien = $reservation->fichier_chemin;
        $chemin = 'amphis/'.$reservation->plage_id.'/'.Str::uuid().'.pdf';
        if (! Storage::disk(self::DISQUE)->put($chemin, $contenu)) {
            throw new AmphiRefuse('Le fichier n’a pas pu être enregistré. Essaie encore.');
        }

        $reservation->update([
            'fichier_chemin' => $chemin,
            'fichier_nom' => $this->nomPropre($fichier->getClientOriginalName()),
            'fichier_taille' => $octets,
            'fichier_depose_le' => now(),
            'fichier_depose_par_pg_id' => $auteur->id,
        ]);

        if ($ancien) {
            Storage::disk(self::DISQUE)->delete($ancien);
        }

        Historique::noter($ancien ? 'amphi.pdf_remplace' : 'amphi.pdf_depose', $reservation, ['plage' => $reservation->plage_id, 'octets' => $octets], $auteur->id);
    }

    /** @throws AmphiRefuse */
    public function retirer(Pg $auteur, ReservationAmphi $reservation): void
    {
        if (! $this->peutDeposer($auteur, $reservation)) {
            throw new AmphiRefuse($this->raisonRefus($auteur, $reservation));
        }

        $this->effacer($reservation);
        Historique::noter('amphi.pdf_retire', $reservation, ['plage' => $reservation->plage_id], $auteur->id);
    }

    /** Efface le fichier et ses traces sur la ligne (sans noter : l'appelant le fait). */
    public function effacer(ReservationAmphi $reservation): void
    {
        if ($reservation->fichier_chemin) {
            Storage::disk(self::DISQUE)->delete($reservation->fichier_chemin);
        }

        $reservation->update([
            'fichier_chemin' => null,
            'fichier_nom' => null,
            'fichier_taille' => null,
            'fichier_depose_le' => null,
            'fichier_depose_par_pg_id' => null,
        ]);
    }

    // --- Lire ---------------------------------------------------------------------------

    /** Le chemin du fichier sur le disque du serveur, ou null s'il n'y en a pas. */
    public function chemin(ReservationAmphi $reservation): ?string
    {
        if (! $reservation->fichier_chemin || ! Storage::disk(self::DISQUE)->exists($reservation->fichier_chemin)) {
            return null;
        }

        return Storage::disk(self::DISQUE)->path($reservation->fichier_chemin);
    }

    /**
     * Tous les PDF d'une plage dans un seul zip, dans l'ordre de passage
     * (« 01-14h00-… »), avec la liste de passage. Retourne le chemin d'un
     * fichier temporaire (à supprimer après l'envoi), ou null s'il n'y a aucun PDF.
     */
    public function zip(PlageAmphi $plage): ?string
    {
        $reservations = $plage->reservations()->whereIn('statut', StatutReservation::occupantes())->with('pg')->get();
        if ($reservations->filter(fn (ReservationAmphi $r) => $this->chemin($r) !== null)->isEmpty()) {
            return null;
        }

        $temporaire = tempnam(sys_get_temp_dir(), 'amphi');
        $zip = new ZipArchive;
        $zip->open($temporaire, ZipArchive::OVERWRITE);

        $liste = ['Ordre de passage : '.$plage->amphi->nom.', '.Horloge::jour($plage->debut), ''];
        foreach ($reservations->values() as $i => $r) {
            $numero = str_pad((string) ($i + 1), 2, '0', STR_PAD_LEFT);
            $nom = $numero.'-'.str_replace(':', 'h', Horloge::heure($r->debut)).'-'.Str::limit(Str::slug($r->pg->nomAffiche().' '.$r->titre), 80, '').'.pdf';
            $chemin = $this->chemin($r);
            if ($chemin) {
                $zip->addFile($chemin, $nom);
            }
            $liste[] = $numero.'  '.Horloge::heure($r->debut).' à '.Horloge::heure($r->fin).'  '.$r->pg->nomAffiche().', « '.$r->titre.' »'.($chemin ? '' : '  (pas de PDF)');
        }
        $zip->addFromString('ordre-de-passage.txt', implode("\n", $liste)."\n");
        $zip->close();

        return $temporaire;
    }

    // --- Conservation -------------------------------------------------------------------

    /** Efface les PDF des plages terminées depuis plus de amphis.pdf_conservation_jours. Retourne le nombre de fichiers effacés. */
    public function purger(): int
    {
        $limite = now()->subDays((int) Reglages::valeur('amphis.pdf_conservation_jours'));

        $reservations = ReservationAmphi::query()
            ->whereNotNull('fichier_chemin')
            ->whereHas('plage', fn ($q) => $q->where('fin', '<', $limite))
            ->get();

        DB::transaction(fn () => $reservations->each(fn (ReservationAmphi $r) => $this->effacer($r)));

        if ($reservations->isNotEmpty()) {
            Historique::noter('amphi.pdf_purges', null, ['fichiers' => $reservations->count()]);
        }

        return $reservations->count();
    }

    // --- Détails ------------------------------------------------------------------------

    private function nomPropre(string $nom): string
    {
        $nom = preg_replace('/[\x00-\x1F\x7F\/\\\\]+/u', ' ', $nom) ?? '';

        return mb_substr(trim($nom), 0, 150) ?: 'presentation.pdf';
    }

    private function raisonRefus(Pg $pg, ReservationAmphi $reservation): string
    {
        if (! $reservation->statut->occupe()) {
            return 'Cette réservation est annulée.';
        }

        $plage = $reservation->plage;
        if ($this->droits->peutGerer($pg, $plage->amphi)) {
            return 'Cette plage est terminée ou annulée.';
        }
        if ($reservation->pg_id !== $pg->id) {
            return 'Cette réservation n’est pas la tienne.';
        }
        if ($plage->estAnnulee()) {
            return 'Cette plage est annulée.';
        }

        return 'Le dépôt est fermé (il ferme '.(int) Reglages::valeur('amphis.depot_pdf_minutes_avant').' minutes avant le début de la plage). Envoie ton PDF au gestionnaire de l’amphi.';
    }
}
