<?php

namespace App\Domaines\Annuaire;

use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Mail de « Mot de passe oublié ». Il part par la file, comme les autres : la
 * page répond aussitôt, même si le relais de mail est lent ou en panne (et un
 * mail inconnu ne se devine pas au temps de réponse). La file garde le lien
 * chiffré.
 */
class MotDePasseOublieNotification extends Notification implements ShouldBeEncrypted, ShouldQueue
{
    use MailDeCompte;
    use MailPrioritaire;

    public function __construct(public string $token) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(Pg $pg): MailMessage
    {
        return (new MailMessage)
            ->subject('Mot de passe MyTBK')
            ->greeting('Salut '.($pg->prenom ?: $pg->buque).' !')
            ->line('Quelqu’un a demandé un nouveau mot de passe pour ton compte MyTBK.')
            ->action('Choisir mon mot de passe', route('password.reset', ['token' => $this->token, 'email' => $pg->email]))
            ->line('Le lien est valable '.$this->dureeDuLien().' et ne sert qu’une fois. Si tu en redemandes un, seul le dernier reçu marche.')
            ->line('Si ce n’est pas toi, ignore ce mail : rien ne change.');
    }
}
