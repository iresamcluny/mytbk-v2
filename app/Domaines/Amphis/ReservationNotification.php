<?php

namespace App\Domaines\Amphis;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Mail au PG quand le gestionnaire confirme, déplace ou annule sa réservation.
 * Le détail est dans « Mes réservations » (la phrase est déjà prête à lire).
 */
class ReservationNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public string $objet, public string $phrase) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('MyTBK : '.$this->objet)
            ->line($this->phrase)
            ->action('Voir mes réservations', route('amphis.mes-reservations'));
    }
}
