<?php

namespace App\Domaines\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

/**
 * Un avis simple au PG : un titre, un texte, un lien vers la page à ouvrir.
 * Il part dans le site (bandeau d'accueil), par mail et en push selon les
 * choix du PG pour sa famille (TypeNotification). Envoyé après la fin de la
 * transaction : un avis ne part jamais pour une opération annulée.
 *
 * Exemple : $pg->notify(new Avis(TypeNotification::Recharge, 'Compte rechargé', 'Ton compte Asso a reçu 20,00 €.', route('accueil')));
 */
class Avis extends Notification implements ShouldQueue
{
    use EnvoiParPush, Queueable;

    public function __construct(
        public TypeNotification $type,
        public string $titre,
        public string $texte,
        public ?string $lien = null,
    ) {
        $this->afterCommit();
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return $notifiable->canauxDeNotification($this->type);
    }

    /** @return array{titre: string, texte: string, lien: string, type: string} */
    public function toArray(object $notifiable): array
    {
        return ['titre' => $this->titre, 'texte' => $this->texte, 'lien' => $this->lien ?? route('accueil'), 'type' => $this->type->value];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('MyTBK : '.Str::lcfirst($this->titre))
            ->line($this->texte)
            ->action('Ouvrir MyTBK', $this->lien ?? route('accueil'));
    }
}
