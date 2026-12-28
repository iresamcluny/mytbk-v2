<?php

namespace Tests\Feature\Argent;

use App\Domaines\Argent\Entite;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** Les lectures « ce bar, depuis telle date » ont leurs index, dans les deux bases. */
class IndexDeDateTest extends TestCase
{
    use RefreshDatabase;

    public function test_le_journal_des_deux_entites_a_ses_index_de_date(): void
    {
        foreach (Entite::cases() as $entite) {
            $schema = Schema::connection($entite->connexion());
            foreach ([['pians_id', 'enregistre_le'], ['pians_id', 'effectue_le'], ['effectue_le']] as $colonnes) {
                $this->assertTrue($schema->hasIndex('mouvements', $colonnes), $entite->libelle().' : '.implode(', ', $colonnes));
            }
        }
        $this->assertTrue(Schema::hasIndex('mouvements_stock', ['pians_id', 'article_id', 'quantite']));
        $this->assertTrue(Schema::hasIndex('mouvements_stock', ['pians_id', 'created_at']));
    }
}
