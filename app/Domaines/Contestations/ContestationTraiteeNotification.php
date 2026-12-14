<?php

namespace App\Domaines\Contestations;

use App\Domaines\Notifications\EnvoiParPush;
use App\Domaines\Notifications\TypeNotification;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Mail au demandeur : le trésorier a répondu. Le détail de la réponse est dans MyTBK. */
class ContestationTraiteeNotification extends Notification implements ShouldQueue
{
    use EnvoiParPush, Queueable;

    public function __construct(public StatutContestation $statut) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return $notifiable->canauxDeNotification(TypeNotification::Contestation);
    }

    /**
     * Version affichée dans le site (bandeau d'accueil).
     *
     * @return array{titre: string, texte: string, lien: string}
     */
    public function toArray(object $notifiable): array
    {
        return ['titre' => 'Réponse à ta contestation', 'texte' => 'Ta contestation est '.mb_strtolower($this->statut->libelle()).'.', 'lien' => route('contestations')];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('MyTBK : réponse à ta contestation')
            ->line('Ta contestation est '.mb_strtolower($this->statut->libelle()).'.')
            ->action('Lire la réponse', route('contestations'));
    }
}
