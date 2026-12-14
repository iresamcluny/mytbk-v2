<?php

namespace App\Domaines\Annuaire;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\URL;

/** Mail envoyé à la NOUVELLE adresse, avec le lien qui confirme le changement (voir ChangementEmail). */
class ConfirmationEmailNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public ?string $prenom, public string $jeton, public int $pgId) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $minutes = ChangementEmail::dureeMinutes();
        $lien = URL::temporarySignedRoute('settings.email.confirmer', now()->addMinutes($minutes), ['jeton' => $this->jeton]);

        return (new MailMessage)
            ->subject('Confirme ta nouvelle adresse MyTBK')
            ->greeting('Salut '.($this->prenom ?: '').' !')
            ->line('Tu as demandé à utiliser cette adresse pour ton compte MyTBK.')
            ->line("Clique sur le bouton pour confirmer. Tu devras être connecté à MyTBK. Le lien est valable $minutes minutes.")
            ->action('Confirmer cette adresse', $lien)
            ->line('Si ce n’est pas toi, ignore ce mail : rien ne change.');
    }
}
