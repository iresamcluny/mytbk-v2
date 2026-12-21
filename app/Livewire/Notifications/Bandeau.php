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
        return view('ecrans.notifications.bandeau', [
            'notifications' => Auth::user()->unreadNotifications()->latest()->limit(10)->get(),
        ]);
    }
}
