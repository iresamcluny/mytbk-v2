<?php

namespace App\Livewire\Notifications;

use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Bandeau d'accueil : les notifications non lues du PG (§ 7.5, sans mail).
 * « Effacer » marque une notification lue : elle disparaît du bandeau, et la
 * purge de nuit la supprime plus tard (PurgeDonnees).
 */
class Bandeau extends Component
{
    /** Au départ, 2 seulement : sur téléphone, le solde doit rester visible sans défiler. */
    private const AU_DEPART = 2;

    /** Ce que « Voir plus » ajoute à chaque appui. */
    private const EN_PLUS = 10;

    #[Locked]
    public int $limite = self::AU_DEPART;

    public function voirPlus(): void
    {
        $this->limite += self::EN_PLUS;
    }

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
        $notifications = Auth::user()->unreadNotifications()->latest()->limit($this->limite)->get();

        return view('ecrans.notifications.bandeau', [
            'notifications' => $notifications,
            // Le bandeau est sur l'accueil : « Voir » vers l'accueil ne ferait rien.
            'iciMeme' => fn (string $lien): bool => parse_url($lien, PHP_URL_PATH) === parse_url(route('accueil'), PHP_URL_PATH),
            'total' => $notifications->count() < $this->limite ? $notifications->count() : Auth::user()->unreadNotifications()->count(),
        ]);
    }
}
