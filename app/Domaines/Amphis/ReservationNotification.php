<?php

namespace App\Domaines\Amphis;

use App\Domaines\Notifications\EnvoiParPush;
use App\Domaines\Notifications\TypeNotification;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

/**
 * Mail au PG quand le gestionnaire confirme, déplace ou annule sa réservation.
 * Le détail est dans « Mes réservations » (la phrase est déjà prête à lire).
 */
class ReservationNotification extends Notification implements ShouldQueue
{
    use EnvoiParPush, Queueable;

    public function __construct(public string $objet, public string $phrase) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return $notifiable->canauxDeNotification(TypeNotification::Amphi);
    }

    /**
     * Version affichée dans le site (bandeau d'accueil).
     *
     * @return array{titre: string, texte: string, lien: string}
     */
    public function toArray(object $notifiable): array
    {
        return ['titre' => Str::ucfirst($this->objet), 'texte' => $this->phrase, 'lien' => route('amphis.mes-reservations')];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('MyTBK : '.$this->objet)
            ->line($this->phrase)
            ->action('Voir mes réservations', route('amphis.mes-reservations'));
    }
}
