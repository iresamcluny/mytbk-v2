<?php

namespace App\Livewire\Notifications;

use Illuminate\Support\Facades\Auth;
use Livewire\Component;

/**
 * Bandeau d'accueil : les notifications non lues du PG (§ 7.5, sans mail).
 * « Effacer » marque une notification lue : elle disparaît du bandeau, et la
 * purge de nuit la supprime plus tard (PurgeDonnees).
 */
class Bandeau extends Component
{
    private const NOMBRE = 10;

    public function lire(string $id): void
    {
        Auth::user()->unreadNotifications()->whereKey($id)->update(['read_at' => now()]);
    }

    public function toutLire(): void
    {
        Auth::user()->unreadNotifications()->update(['read_at' => now()]);
    }

    public function render()
    {
        $notifications = Auth::user()->unreadNotifications()->latest()->limit(self::NOMBRE)->get();

        return view('ecrans.notifications.bandeau', [
            'notifications' => $notifications,
            // Le bandeau est sur l'accueil : « Voir » vers l'accueil ne ferait rien.
            'iciMeme' => fn (string $lien): bool => parse_url($lien, PHP_URL_PATH) === parse_url(route('accueil'), PHP_URL_PATH),
            'total' => $notifications->count() < self::NOMBRE ? $notifications->count() : Auth::user()->unreadNotifications()->count(),
        ]);
    }
}
