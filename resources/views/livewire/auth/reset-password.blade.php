<?php

use App\Domaines\Annuaire\SessionsDuPg;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Session;
use Illuminate\Validation\Rules;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Volt\Component;

new #[Layout('components.layouts.auth')] class extends Component {
    #[Locked]
    public string $token = '';
    public string $email = '';
    public string $password = '';
    public string $password_confirmation = '';

    /**
     * Mount the component.
     */
    public function mount(string $token): void
    {
        $this->token = $token;

        $this->email = request()->string('email');
    }

    /**
     * Reset the password for the given user.
     */
    public function resetPassword(): void
    {
        $this->validate([
            'token' => ['required'],
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string', 'confirmed', Rules\Password::defaults()],
        ]);

        // Here we will attempt to reset the user's password. If it is successful we
        // will update the password on an actual user model and persist it to the
        // database. Otherwise we will parse the error and return the response.
        $change = null;
        $status = Password::reset(
            $this->only('email', 'password', 'password_confirmation', 'token'),
            function ($user) use (&$change) {
                $change = $user->id;
                $user->forceFill([
                    'password' => Hash::make($this->password),
                ])->save();

                app(SessionsDuPg::class)->fermerLesAutres($user);

                event(new PasswordReset($user));
            }
        );

        // If the password was successfully reset, we will redirect the user back to
        // the application's home authenticated view. If there is an error we can
        // redirect them back to where they came from with their error message.
        if ($status != Password::PasswordReset) {
            // Adresse inconnue ou lien périmé : même message (on ne dit pas qui a un compte).
            $this->addError('email', __($status === Password::InvalidUser ? Password::InvalidToken : $status));

            return;
        }

        // Encore connecté sur cet appareil (téléphone resté ouvert) : la page de connexion renverrait à l'accueil sans rien dire.
        if (Auth::id() === $change) {
            Session::flash('message', __($status));
            $this->redirectRoute('settings.compte', navigate: true);

            return;
        }

        // Le compte resté ouvert sur cet appareil est celui de quelqu'un d'autre (PC partagé) : on le ferme.
        // Sinon celui qui vient de choisir son mot de passe arriverait dans « Mon compte » de l'autre, en croyant que c'est le sien.
        if (Auth::check()) {
            Auth::guard('web')->logout();
            Session::invalidate();
            Session::regenerateToken();
        }

        Session::flash('status', __($status));

        $this->redirectRoute('login', navigate: true);
    }
}; ?>

<div class="flex flex-col gap-6">
    <x-auth-header title="Choisir mon mot de passe" description="Tape ton nouveau mot de passe" />

    <!-- Session Status -->
    <x-auth-session-status class="text-center" :status="session('status')" />

    <form wire:submit="resetPassword" class="flex flex-col gap-6">
        <!-- Email Address -->
        <div class="grid gap-2">
            <flux:input wire:model="email" id="email" label="{{ __('Email') }}" type="email" name="email" required autocomplete="email" />
        </div>

        <!-- Password -->
        <div class="grid gap-2">
            <flux:input
                wire:model="password"
                id="password"
                label="{{ __('Password') }}"
                type="password"
                viewable
                name="password"
                required
                autocomplete="new-password"
            />
        </div>

        <!-- Confirm Password -->
        <div class="grid gap-2">
            <flux:input
                wire:model="password_confirmation"
                id="password_confirmation"
                label="{{ __('Confirm password') }}"
                type="password"
                viewable
                name="password_confirmation"
                required
                autocomplete="new-password"
            />
        </div>

        <div class="flex items-center justify-end">
            <flux:button type="submit" variant="primary" class="w-full">
                {{ __('Reset password') }}
            </flux:button>
        </div>
    </form>

    @guest
        <div class="text-center">
            <x-text-link href="{{ route('password.request') }}">Lien périmé ? Reçois-en un nouveau</x-text-link>
        </div>
    @endguest
</div>
