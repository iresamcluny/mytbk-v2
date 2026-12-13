<?php

namespace Database\Seeders;

use App\Domaines\Annuaire\Pg;
use App\Domaines\Droits\GestionRoles;
use App\Domaines\Droits\Permission as P;
use App\Domaines\Sondages\BulletinSondage;
use App\Domaines\Sondages\ParticipationSondage;
use App\Domaines\Sondages\Sondage;
use App\Domaines\Sondages\Sondages;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;

/**
 * Faux sondages pour tester l'écran (jamais de vraies données) :
 * - bureau@example.test peut créer et publier, com@example.test seulement créer
 *   (mot de passe « password ») ;
 * - un sondage obligatoire anonyme en cours, un public en direct à choix multiples,
 *   un obligatoire clos auquel 40 PG n'ont pas voté (ils sont bloqués en caisse),
 *   un proposé, un refusé et un brouillon.
 */
class SondagesSeeder extends Seeder
{
    /** @param  Collection<int, Pg>  $pgs */
    public function run(Pg $admin, Collection $pgs, GestionRoles $roles, Sondages $sondages): void
    {
        // Les faux PG sont « arrivés » avant les sondages : un PG arrivé après la publication n'est pas bloqué.
        Pg::query()->update(['created_at' => now()->subDays(60)]);

        $pgs[130]->update(['email' => 'bureau@example.test', 'buque' => 'Bureau']);
        $pgs[131]->update(['email' => 'com@example.test', 'buque' => 'Com']);
        $roles->creerRole($admin, 'Bureau', [P::CreerSondage, P::PublierSondage], $pgs[130]);
        $roles->creerRole($admin, 'Com', [P::CreerSondage], $pgs[131]);
        $bureau = $pgs[130]->fresh();
        $com = $pgs[131]->fresh();

        // En cours, obligatoire, anonyme : 60 PG ont déjà voté.
        $gala = $this->publier($sondages, $com, $bureau, 'Quel jour pour le gala ?', ['Vendredi 20', 'Samedi 21', 'Dimanche 22'], [
            'anonyme' => true, 'obligatoire' => true, 'cloture_le' => now()->addDays(5),
        ]);
        foreach ($pgs->skip(50)->take(60) as $pg) {
            $sondages->voter($gala, $pg, [$gala->choix()->get()->random()->id]);
        }

        // En cours, public, résultats en direct, plusieurs réponses, modifiable, réservé aux promos 224 et 225.
        $soiree = $this->publier($sondages, $com, $bureau, 'Quelles soirées à thème au foy’s ?', ['Années 80', 'Karaoké', 'Blind test', 'Casino'], [
            'choix_multiple' => true, 'resultats_en_direct' => true, 'vote_modifiable' => true,
            'tous_les_pg' => false, 'cibles' => [['type' => 'promo', 'valeur' => '224'], ['type' => 'promo', 'valeur' => '225']],
            'cloture_le' => now()->addDays(3),
        ]);
        foreach ($pgs->filter(fn ($pg) => in_array($pg->promo, ['224', '225'], true))->take(25) as $pg) {
            $sondages->voter($soiree, $pg, $soiree->choix()->get()->random(2)->pluck('id')->all());
        }

        // Clos et obligatoire : 110 PG ont voté, les autres sont bloqués en caisse jusqu'à ce qu'ils votent.
        $clos = Sondage::factory()->clos()->obligatoire()->create([
            'titre' => 'Faut-il changer les horaires du bar ?', 'createur_pg_id' => $com->id, 'decide_par_pg_id' => $bureau->id,
            'obligation_acceptee_par_pg_id' => $bureau->id, 'anonyme' => true,
        ]);
        $choixClos = $clos->choix()->get();
        foreach ($pgs->take(110) as $pg) {
            ParticipationSondage::create(['sondage_id' => $clos->id, 'pg_id' => $pg->id, 'hors_delai' => false]);
            BulletinSondage::create(['id' => bin2hex(random_bytes(16)), 'sondage_id' => $clos->id, 'choix_id' => $choixClos->random()->id, 'pg_id' => null, 'hors_delai' => false]);
        }

        // En attente de validation, refusé, brouillon.
        $this->proposer($sondages, $com, 'Un nouveau logo pour le site ?', ['Oui', 'Non', 'Sans avis']);
        $refuse = $this->proposer($sondages, $com, 'Qui est le plus beau ?', ['Moi', 'Moi aussi']);
        $sondages->refuser($refuse, $bureau, 'Question sans intérêt pour l’asso : reformule.');
        $sondages->enregistrer($com, null, [
            'titre' => 'Veut-on un baby-foot de plus ?', 'choix' => ['Oui', 'Non'], 'cloture_le' => now()->addDays(10),
        ]);

        // Sondage publié puis annulé (pour voir l'état « annulé »).
        $annule = $this->publier($sondages, $com, $bureau, 'Sortie ski en mars ?', ['Oui', 'Non'], ['cloture_le' => now()->addDays(8)]);
        $sondages->annuler($annule, $bureau, 'Doublon avec le sondage du BDE.');
    }

    /** @param  list<string>  $choix */
    private function proposer(Sondages $sondages, Pg $createur, string $titre, array $choix, array $options = []): Sondage
    {
        $sondage = $sondages->enregistrer($createur, null, $options + ['titre' => $titre, 'choix' => $choix, 'cloture_le' => now()->addDays(7)]);
        $sondages->proposer($sondage, $createur);

        return $sondage->fresh();
    }

    /** @param  list<string>  $choix */
    private function publier(Sondages $sondages, Pg $createur, Pg $publieur, string $titre, array $choix, array $options = []): Sondage
    {
        $sondage = $this->proposer($sondages, $createur, $titre, $choix, $options);
        $sondages->publier($sondage, $publieur, true);

        return $sondage->fresh();
    }
}
