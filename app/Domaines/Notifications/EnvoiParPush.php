<?php

namespace App\Domaines\Notifications;

use NotificationChannels\WebPush\WebPushMessage;

/**
 * À mettre dans toute notification dont `via` = Pg::canauxDeNotification() :
 * la version poussée reprend le titre, le texte et le lien de toArray().
 */
trait EnvoiParPush
{
    public function toWebPush(object $notifiable, mixed $notification = null): WebPushMessage
    {
        return NotificationsPush::message($this->toArray($notifiable));
    }
}
