<?php

namespace App\Domaines\Annuaire;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Mail envoyé à l'ANCIENNE adresse : une demande de changement vient d'être
 * faite, puis le changement a eu lieu. Si ce n'est pas le PG, il peut réagir.
 */
class AlerteEmailNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public const DEMANDE = 'demande';

    public const FAIT = 'fait';

    public function __construct(public string $quoi, public ?string $prenom, public string $nouvelEmail) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)->greeting('Salut '.($this->prenom ?: '').' !');

        if ($this->quoi === self::DEMANDE) {
            return $mail->subject('Demande de changement d’adresse MyTBK')
                ->line("Quelqu’un a demandé à remplacer l’adresse de ton compte MyTBK par {$this->nouvelEmail}.")
                ->line('Rien ne change tant que la nouvelle adresse n’est pas confirmée. Si ce n’est pas toi, change ton mot de passe dans Mon compte et préviens l’I-Resam.');
        }

        return $mail->subject('Ton adresse MyTBK a changé')
            ->line("L’adresse de ton compte MyTBK est maintenant {$this->nouvelEmail}.")
            ->line('Si ce n’est pas toi, préviens vite l’I-Resam : ton compte est peut-être compromis.');
    }
}
