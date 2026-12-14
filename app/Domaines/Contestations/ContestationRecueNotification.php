<?php

namespace App\Domaines\Contestations;

use App\Domaines\Argent\Montant;
use App\Domaines\Notifications\EnvoiParPush;
use App\Domaines\Notifications\TypeNotification;
use App\Domaines\Reglages\Reglages;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Mail au trésorier de l'entité : une contestation attend sa réponse. Pas de nom de PG dans le mail. */
class ContestationRecueNotification extends Notification implements ShouldQueue
{
    use EnvoiParPush, Queueable;

    public function __construct(public int $contestationId, public int $montantCentimes, public string $entite) {}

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
        return ['titre' => 'Une contestation à traiter', 'texte' => 'Un buquage de '.Montant::formater($this->montantCentimes)." est contesté sur le compte {$this->entite}.", 'lien' => route('service.contestations')];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('MyTBK : une contestation à traiter')
            ->line('Un buquage de '.Montant::formater($this->montantCentimes)." est contesté sur le compte {$this->entite}.")
            ->line('Réponse attendue sous '.(int) Reglages::valeur('contestations.delai_reponse_jours').' jours.')
            ->action('Voir la contestation', route('service.contestations'));
    }
}
