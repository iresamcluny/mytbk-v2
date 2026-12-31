<?php

namespace App\Domaines\Rechargement;

use App\Domaines\Argent\Entite;
use App\Domaines\Argent\Montant;
use App\Domaines\Notifications\EnvoiParPush;
use App\Domaines\Notifications\TypeNotification;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Mail de rappel au PG encore en négatif avant l'heure de blocage (AlerteNegatif::prevenir). */
class NegatifNotification extends Notification implements ShouldQueue
{
    use EnvoiParPush, Queueable;

    /**
     * @param  list<array{entite: Entite, solde: int}>  $comptes
     */
    public function __construct(public array $comptes, public string $echeance) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return $notifiable->canauxDeNotification(TypeNotification::Compte);
    }

    /**
     * Version affichée dans le site (bandeau d'accueil).
     *
     * @return array{titre: string, texte: string, lien: string}
     */
    public function toArray(object $notifiable): array
    {
        return ['titre' => 'Ton compte est en négatif', 'texte' => 'Recharge-le avant '.$this->echeance.' : un compte encore négatif à cette heure est bloqué (ZK).', 'lien' => route('accueil')];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)->subject('MyTBK : ton compte est en négatif');

        foreach ($this->comptes as $c) {
            $mail->line('Ton compte '.$c['entite']->libelle().' est à '.Montant::formater($c['solde']).'.');
        }

        return $mail
            ->line('Recharge-le avant '.$this->echeance.' : un compte encore négatif à cette heure est bloqué (ZK) jusqu’à ce qu’il repasse à 0 €.')
            ->action('Voir mon compte', route('accueil'));
    }
}
