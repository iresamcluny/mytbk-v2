<?php

use Illuminate\Auth\Events\Lockout;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Validate;
use Livewire\Volt\Component;

new #[Layout('components.layouts.auth')] class extends Component {
    #[Validate('required|string|email')]
    public string $email = '';

    #[Validate('required|string')]
    public string $password = '';

    public bool $remember = true;

    /**
     * Handle an incoming authentication request.
     */
    public function login(): void
    {
        $this->validate();

        $this->ensureIsNotRateLimited();

        if (! Auth::attempt(['email' => mb_strtolower($this->email), 'password' => $this->password], $this->remember)) {
            RateLimiter::hit($this->throttleKey());

            throw ValidationException::withMessages([
                'email' => __('auth.failed'),
            ]);
        }

        RateLimiter::clear($this->throttleKey());

        // Un compte désactivé ou archivé ne se connecte plus (un compte
        // bloqué « ZK » si : il doit pouvoir recharger).
        $pg = Auth::user();
        if (! $pg->etat->peutSeConnecter()) {
            Auth::logout();
            throw ValidationException::withMessages([
                'email' => 'Ce compte est '.mb_strtolower($pg->etat->libelle()).'. Contacte l’I-Resam.',
            ]);
        }

        $pg->forceFill(['derniere_connexion_le' => now()])->save();
        Session::regenerate();

        $this->redirectIntended(default: route('accueil', absolute: false), navigate: true);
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
            'email' => __('auth.throttle', [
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
        return Str::transliterate(Str::lower($this->email).'|'.request()->ip());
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
        <!-- Email Address -->
        <flux:input wire:model="email" label="Mail" type="email" name="email" required autofocus autocomplete="email" placeholder="prenom.nom@ensam.eu" />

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

    <flux:text class="text-center text-sm">Problème de compte ? Va mettre un bonus à un Zt I-RESAM</flux:text>
</div>
