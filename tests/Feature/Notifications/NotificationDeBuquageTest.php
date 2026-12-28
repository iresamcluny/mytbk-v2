<?php

namespace Tests\Feature\Notifications;

use App\Domaines\Annuaire\Pg;
use App\Domaines\Argent\Canal;
use App\Domaines\Argent\Entite;
use App\Domaines\Argent\Journal;
use App\Domaines\Argent\NouvelleEcriture;
use App\Domaines\Argent\TypeMouvement;
use App\Domaines\Notifications\Avis;
use App\Livewire\Mytbk\MonCompte;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

class NotificationDeBuquageTest extends TestCase
{
    use RefreshDatabase;

    private function buquer(Pg $pg): void
    {
        $journal = app(Journal::class);
        $journal->ouvrirCompte(Entite::Asso, $pg->id);
        $journal->enregistrer(new NouvelleEcriture(Entite::Asso, $pg->id, TypeMouvement::Ajustement, 1000, Canal::Tresorerie));
        $journal->enregistrer(new NouvelleEcriture(Entite::Asso, $pg->id, TypeMouvement::Conso, -250, Canal::Caisse));
    }

    public function test_eteinte_par_defaut_puis_envoyee_a_qui_la_demande(): void
    {
        Notification::fake();
        $muet = Pg::factory()->create();
        $curieux = Pg::factory()->create();

        Livewire::actingAs($curieux)->test(MonCompte::class)
            ->assertSee('Chaque buquage')
            ->set('notificationsActives', ['compte', 'buquage'])
            ->call('enregistrerNotifications');
        $this->assertTrue($curieux->fresh()->notifications_buquage);

        $this->buquer($muet->fresh());
        $this->buquer($curieux->fresh());

        Notification::assertNotSentTo($muet, Avis::class);
        Notification::assertSentToTimes($curieux, Avis::class, 1);
        Notification::assertSentTo($curieux, Avis::class, fn (Avis $a) => str_contains($a->titre, '2,50'));
    }
}
