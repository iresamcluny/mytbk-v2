<?php

namespace App\Livewire\Caisse;

use App\Domaines\Caisse\EnrolementCaisse;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Sur le PC du bar : taper le code donné par l'admin pour en faire une caisse.
 */
#[Layout('components.layouts.caisse')]
#[Title('Enregistrer ce PC comme caisse')]
class EnregistrerPc extends Component
{
    public string $code = '';

    public function enregistrer(EnrolementCaisse $enrolement): void
    {
        $cle = 'enrolement:'.request()->ip();
        if (RateLimiter::tooManyAttempts($cle, 5)) {
            $this->addError('code', 'Trop d’essais. Réessaie dans '.RateLimiter::availableIn($cle).' s.');

            return;
        }

        $jeton = $enrolement->enregistrerLePc($this->code);

        if (! $jeton) {
            RateLimiter::hit($cle, 300);
            $this->addError('code', 'Code faux ou expiré. Demande un nouveau code à l’I-Resam.');

            return;
        }

        RateLimiter::clear($cle);
        // Cookie chiffré, inaccessible au JavaScript, valable 5 ans.
        Cookie::queue(Cookie::make(EnrolementCaisse::COOKIE, $jeton, 60 * 24 * 365 * 5, httpOnly: true, sameSite: 'strict'));

        $this->redirectRoute('caisse.ecran');
    }

    public function render()
    {
        return view('ecrans.caisse.enregistrer-pc');
    }
}
