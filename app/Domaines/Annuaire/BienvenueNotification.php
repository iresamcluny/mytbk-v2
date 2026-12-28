<?php

namespace App\Domaines\Annuaire;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Password;

/**
 * Mail envoyé à la création d'un compte, avec un lien pour choisir son mot
 * de passe (§ 2.5 : « envoi automatique des identifiants »). Aucun mot de
 * passe ne circule par mail. En dev et en staging, les mails sont interceptés.
 */
class BienvenueNotification extends Notification implements ShouldQueue
{
    use MailDeCompte;

    /** @param  bool  $renvoi  true quand un admin renvoie le lien d'accès à un compte qui existe déjà */
    public function __construct(public bool $renvoi = false) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(Pg $pg): MailMessage
    {
        $jeton = Password::broker()->createToken($pg);
        $lien = route('password.reset', ['token' => $jeton, 'email' => $pg->email]);

        return (new MailMessage)
            ->subject('Ton compte MyTBK')
            ->greeting('Salut '.($pg->prenom ?: $pg->buque).' !')
            ->line($this->renvoi ? 'Un admin t’envoie ce lien pour entrer dans ton compte MyTBK.' : 'Ton compte MyTBK vient d’être créé.')
            ->line('Choisis ton mot de passe avec le bouton ci-dessous. Le lien est valable '.$this->dureeDuLien().' ; passé ce délai, utilise « Mot de passe oublié ».')
            ->action('Choisir mon mot de passe', $lien);
    }
}
