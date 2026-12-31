<?php

use App\Domaines\Navigation\PageVoulue;
use App\Domaines\Annuaire\Pg;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Validate;
use Livewire\Volt\Component;

new #[Layout('components.layouts.auth')] class extends Component {
    /** Adresse mail, ou identifiant de l'ancien MyTBK. */
    #[Validate('required|string|max:255')]
    public string $identifiant = '';

    #[Validate('required|string')]
    public string $password = '';

    /** Décoché : sur un PC ou un téléphone partagé, la personne suivante ne doit pas arriver sur ce compte. */
    public bool $remember = false;

    /**
     * Handle an incoming authentication request.
     */
    public function login(): void
    {
        $this->validate();

        $this->ensureIsNotRateLimited();

        $compte = $this->compteDesigne();

        // Un compte désactivé ou archivé ne se connecte plus (un compte bloqué « ZK » si : il doit
        // pouvoir recharger). Refusé AVANT de connecter : sinon la session change et la page, encore
        // ouverte, est « expirée » à l'essai suivant.
        if ($compte && ! $compte->etat->peutSeConnecter()) {
            throw ValidationException::withMessages([
                'identifiant' => 'Ce compte est '.mb_strtolower($compte->etat->libelle()).'. Contacte iresam.',
            ]);
        }

        if (! Auth::attempt(['id' => $compte->id ?? 0, 'password' => $this->password], $this->remember)) {
            RateLimiter::hit($this->throttleKey());

            throw ValidationException::withMessages([
                'identifiant' => __('auth.failed'),
            ]);
        }

        RateLimiter::clear($this->throttleKey());

        Auth::user()->forceFill(['derniere_connexion_le' => now()])->save();
        Session::regenerate();

        $this->redirect(PageVoulue::adresse(), navigate: true);
    }

    /**
     * Le compte désigné par la saisie et le mot de passe (null = aucun). Avec
     * une arobase c'est un mail (ou un ancien identifiant qui était un mail),
     * sinon un identifiant de l'ancien MyTBK ; deux
     * PG qui ont le même identifiant sont départagés par leur mot de passe.
     */
    private function compteDesigne(): ?Pg
    {
        $saisie = Str::trim($this->identifiant); // aussi les espaces insécables d'un copier-coller
        $comptes = str_contains($saisie, '@')
            ? Pg::where('email', mb_strtolower($saisie))->orWhere('identifiant', $saisie)->get()
            : Pg::where('identifiant', $saisie)->get();

        $bons = $comptes->filter(fn (Pg $pg) => $pg->password !== null && Hash::check($this->password, $pg->password));

        return $bons->count() === 1 ? $bons->first() : null;
    }

    /**
     * Ensure the authentication request is not rate limited.
     */
    protected function ensureIsNotRateLimited(): void
    {
        if (! RateLimiter::tooManyAttempts($this->throttleKey(), 5)) {
            return;
        }

        event(new Lockout(request()));

        $seconds = RateLimiter::availableIn($this->throttleKey());

        throw ValidationException::withMessages([
            'identifiant' => __('auth.throttle', [
                'seconds' => $seconds,
                'minutes' => ceil($seconds / 60),
            ]),
        ]);
    }

    /**
     * Get the authentication rate limiting throttle key.
     */
    protected function throttleKey(): string
    {
        return Str::transliterate(Str::lower(trim($this->identifiant)).'|'.request()->ip());
    }
}; ?>

{{-- Entrée se connecte aussi quand le curseur n'est dans aucun champ (clic à côté, remplissage automatique).
     Les champs, boutons, liens et cases à cocher gèrent déjà la touche eux-mêmes. --}}
<div class="flex flex-col gap-6"
    x-data
    x-on:keydown.enter.window="if (! $event.defaultPrevented && ! $event.target.closest('a, button, input, ui-checkbox')) { $event.preventDefault(); $refs.formulaire.requestSubmit() }">
    <x-auth-header title="Connexion à MyTBK" />

    <!-- Session Status -->
    <x-auth-session-status class="text-center" :status="session('status')" />

    <form wire:submit="login" x-ref="formulaire" class="flex flex-col gap-6">
        <!-- Mail ou ancien identifiant -->
        <flux:input wire:model="identifiant" label="Mail ou identifiant" type="text" name="email" required autofocus autocomplete="username" autocapitalize="none" spellcheck="false" placeholder="prenom.nom@ensam.eu ou ton identifiant" />
        {{-- Le champ s'appelle « email » pour le remplissage automatique : Flux chercherait l'erreur sous ce nom. --}}
        <flux:error name="identifiant" />

        <!-- Password -->
        <div class="relative">
            <flux:input
                wire:model="password"
                label="Mot de passe"
                type="password"
                viewable
                name="password"
                required
                autocomplete="current-password"
                placeholder="Mot de passe"
            />

            @if (Route::has('password.request'))
                <x-text-link class="absolute right-0 top-0" href="{{ route('password.request') }}">
                    Mot de passe oublié ?
                </x-text-link>
            @endif
        </div>

        <!-- Remember Me -->
        <flux:checkbox wire:model="remember" label="Rester connecté" />

        <div class="flex items-center justify-end">
            <flux:button variant="primary" type="submit" class="w-full">Se connecter</flux:button>
        </div>
    </form>

    <div class="space-y-2 text-center">
        <flux:text class="text-sm">Problème de compte ? Va mettre un bonus à un Zt I-RESAM</flux:text>
        <p class="text-xs text-texte-doux">Usiné par M122 Cl225, aidé par A156, L133, K136, E151 Cl225 repris des travaux de M71 Cl223 et d'I-Resam Cl224</p>
    </div>
</div>
