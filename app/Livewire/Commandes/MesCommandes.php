<?php

namespace App\Livewire\Commandes;

use App\Domaines\Commandes\Commandes;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

/**
 * « Mes commandes » sur l'accueil MyTBK (§ 5, point 3) : le client suit son
 * ticket (en attente, en préparation, prête, retirée). Le bloc n'existe que
 * s'il y a quelque chose à montrer, et se rafraîchit seul : toutes les
 * 5 secondes tant qu'une commande est en cours, sinon une fois par minute.
 *
 * Un PG ne passe pas commande lui-même : c'est le comptoir du service.
 */
class MesCommandes extends Component
{
    public function render(Commandes $commandes)
    {
        $suivi = $commandes->suiviDuPg(Auth::user());

        return view('ecrans.commandes.mes-commandes', [
            'suivi' => $suivi,
            'enCours' => $suivi->contains(fn ($c) => $c->statut->enCours()),
        ]);
    }
}
