<?php

namespace App\Console\Commands;

use App\Domaines\Annuaire\ArchivagePromos;
use App\Domaines\Annuaire\Pg;
use App\Domaines\Argent\Montant;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;

/**
 * Archive les comptes des anciennes prom's. Par défaut, ne fait que montrer
 * ce qui changerait. Mode d'emploi : docs/guides/archiver-les-anciennes-proms.md.
 */
class ArchiverPromos extends Command
{
    protected $signature = 'mytbk:archiver-promos
        {gardees?* : Prom’s à garder, avec leur tabagn’s, par exemple Cl224 Cl225 Cl226}
        {--confirmer : Enregistrer pour de vrai (sans cette option : essai à blanc)}
        {--annuler : Retour en arrière : réactiver les comptes archivés par cette commande}';

    protected $description = 'Archive les comptes des prom’s qui ne sont plus à l’école (essai à blanc par défaut)';

    public function handle(ArchivagePromos $archivage): int
    {
        $confirme = (bool) $this->option('confirmer');

        if ($this->option('annuler')) {
            $this->info($confirme
                ? $archivage->annuler().' compte(s) réactivé(s).'
                : $archivage->archivesIci()->count().' compte(s) seraient réactivés. Essai à blanc : ajoute --confirmer.');

            return self::SUCCESS;
        }

        $gardees = $this->argument('gardees');
        foreach ($gardees as $proms) {
            if (! preg_match('/^\s*(\p{L}+\s*\d+|\d+\s*\p{L}+)\s*$/u', $proms)) {
                $this->error("« $proms » : écris le tabagn’s et l’année collés, par exemple Cl224. Rien n’a été enregistré.");

                return self::FAILURE;
            }
        }
        if ($gardees === []) {
            $this->error('Dis quelles prom’s garder, par exemple : php artisan mytbk:archiver-promos Cl224 Cl225 Cl226');

            return self::FAILURE;
        }

        $plan = $archivage->plan($gardees);
        // Une faute de frappe (« Cl24 ») ne garderait personne et archiverait toute l'école.
        if ($plan['gardes']->isEmpty()) {
            $this->error('Aucun compte actif dans '.implode(', ', $gardees).' : vérifie l’écriture. Rien n’a été enregistré.');

            return self::FAILURE;
        }

        $this->info($plan['gardes']->count().' compte(s) gardé(s) : '.$this->parProms($plan['gardes']).'.');
        $this->info($plan['a_archiver']->count().' compte(s) à archiver.');
        foreach ($archivage->soldes($plan['a_archiver']) as $compte => $s) {
            $this->line("  Compte $compte : {$s['positifs']} positif(s), ".Montant::formater($s['du'])." à rendre ; {$s['negatifs']} négatif(s), ".Montant::formater($s['doivent']).' à récupérer.');
        }
        if ($plan['avec_role']->isNotEmpty()) {
            $this->warn($plan['avec_role']->count().' compte(s) d’autres prom’s restent actifs car un rôle leur donne une responsabilité : '.$plan['avec_role']->map(fn (Pg $pg) => "n° {$pg->id} {$pg->nomAffiche()}")->join(', ').'.');
        }
        $this->line($plan['sans_promo']->count().' compte(s) sans prom’s (service, démo, temporaires) : pas touchés.');

        if (! $confirme) {
            $this->info('Essai à blanc : rien n’est enregistré. Relance avec --confirmer.');

            return self::SUCCESS;
        }

        $this->info($archivage->archiver($gardees).' compte(s) archivé(s). Retour en arrière : --annuler --confirmer.');

        return self::SUCCESS;
    }

    /** @param  Collection<int, Pg>  $pgs */
    private function parProms(Collection $pgs): string
    {
        return $pgs->countBy(fn (Pg $pg) => $pg->promsAvecTbk())->map(fn (int $n, string $proms) => "$proms ($n)")->join(', ');
    }
}
