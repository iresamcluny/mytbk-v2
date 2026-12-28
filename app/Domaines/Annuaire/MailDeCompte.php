<?php

namespace App\Domaines\Annuaire;

use Illuminate\Bus\Queueable;

/**
 * Ce que partagent les mails de compte (bienvenue, mot de passe oublié,
 * changement d'adresse) : ils partent par la file, et si le relais de mail
 * refuse ou ne répond pas (panne, quota atteint un jour d'ouverture à toute
 * une promo), on réessaie de plus en plus tard, pendant une demi-journée.
 * Sans ça, un mail refusé une fois ne part jamais et le PG n'a pas de lien.
 */
trait MailDeCompte
{
    use Queueable;

    public int $tries = 8;

    /** @return list<int> secondes d'attente avant chaque nouvel essai */
    public function backoff(): array
    {
        return [60, 300, 1800, 3600, 7200, 14400, 14400];
    }

    /** « 24 heures » plutôt que « 1440 minutes ». */
    private function dureeDuLien(): string
    {
        $minutes = (int) config('auth.passwords.users.expire');

        return $minutes >= 120 && $minutes % 60 === 0 ? intdiv($minutes, 60).' heures' : $minutes.' minutes';
    }
}
