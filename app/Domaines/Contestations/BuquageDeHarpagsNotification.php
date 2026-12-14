<?php

namespace App\Domaines\Contestations;

use App\Domaines\Argent\Montant;
use App\Domaines\Notifications\EnvoiParPush;
use App\Domaines\Notifications\TypeNotification;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Mail au zident d'un service : des harpag's ont buqué pour son service (§ 4.1). Il peut contester. */
class BuquageDeHarpagsNotification extends Notification implements ShouldQueue
{
    use EnvoiParPush, Queueable;

    public function __construct(public string $service, public int $nombre, public int $totalCentimes, public string $description) {}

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
        return ['titre' => "Des harpag's ont buqué pour {$this->service}", 'texte' => $this->nombre.' buquage'.($this->nombre > 1 ? 's' : '').' pour '.Montant::formater($this->totalCentimes)." au nom de {$this->service}.", 'lien' => route('service.buquages-du-service')];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject("MyTBK : des harpag's ont buqué pour {$this->service}")
            ->line($this->nombre.' buquage'.($this->nombre > 1 ? 's' : '').' pour '.Montant::formater($this->totalCentimes)." au nom de {$this->service} : {$this->description}")
            ->line('Tu peux les voir et en contester un si besoin.')
            ->action('Voir les buquages', route('service.buquages-du-service'));
    }
}
