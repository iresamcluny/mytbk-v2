<?php

use Illuminate\Support\Facades\Auth;
use Livewire\Volt\Component;

/**
 * Apparence : le thème, et pour ceux qui servent en caisse, ce que l'écran de
 * caisse montre (« Comme d'habitude », « En ce moment »).
 */
new class extends Component {
    public bool $commeDHabitude = true;

    public bool $enCeMoment = false;

    public function mount(): void
    {
        $this->commeDHabitude = (bool) Auth::user()->caisse_comme_d_habitude;
        $this->enCeMoment = (bool) Auth::user()->caisse_en_ce_moment;
    }

    public function enregistrerPreferencesCaisse(): void
    {
        $pg = Auth::user();
        abort_unless($pg->aAccesCaisse(), 403);

        $pg->forceFill(['caisse_comme_d_habitude' => $this->commeDHabitude, 'caisse_en_ce_moment' => $this->enCeMoment])->save();

        session()->flash('message', 'Tes préférences de caisse sont enregistrées.');
        $this->dispatch('enregistre');
    }

    public function with(): array
    {
        return ['accesCaisse' => Auth::user()->aAccesCaisse()];
    }
}; ?>

<div class="flex flex-col items-start">
    @include('partials.settings-heading', ['tuto' => 'regler-l-affichage'])

    <x-settings.layout heading="Apparence" subheading="Clair, sombre, ou comme ton appareil">
        <flux:radio.group x-data variant="segmented" x-model="$flux.appearance">
            <flux:radio value="light" icon="sun">Clair</flux:radio>
            <flux:radio value="dark" icon="moon">Sombre</flux:radio>
            <flux:radio value="system" icon="computer-desktop">Système</flux:radio>
        </flux:radio.group>

        <div class="mt-6 flex flex-col gap-2" data-test="taille-du-texte"
            x-data="{ taille: localStorage.getItem('mytbk.taille') || 'normal' }"
            x-init="$watch('taille', (t) => { t === 'normal' ? localStorage.removeItem('mytbk.taille') : localStorage.setItem('mytbk.taille', t); t === 'normal' ? delete document.documentElement.dataset.taille : document.documentElement.dataset.taille = t; })">
            <flux:heading>Taille du texte</flux:heading>
            <flux:radio.group variant="segmented" x-model="taille">
                <flux:radio value="normal">Normal</flux:radio>
                <flux:radio value="grand">Grand</flux:radio>
                <flux:radio value="tres-grand">Très grand</flux:radio>
            </flux:radio.group>
        </div>

        {{-- Thème : « Standard » ou « Noël » (sapin, baie et or, avec son décor :
             voir resources/css/theme-noel.css). Même fonctionnement ; marche en
             clair comme en sombre. Gardé dans le navigateur, comme la taille du texte. --}}
        <div class="mt-6 flex flex-col gap-2" data-test="theme"
            x-data="{ theme: localStorage.getItem('mytbk.theme') || 'standard' }"
            x-init="$watch('theme', (t) => { t === 'noel' ? localStorage.setItem('mytbk.theme', 'noel') : localStorage.removeItem('mytbk.theme'); t === 'noel' ? document.documentElement.dataset.theme = 'noel' : delete document.documentElement.dataset.theme; })">
            <flux:heading>Thème</flux:heading>
            <flux:radio.group variant="segmented" x-model="theme">
                <flux:radio value="standard">Standard</flux:radio>
                <flux:radio value="noel">Noël</flux:radio>
            </flux:radio.group>
            <flux:text x-show="theme === 'noel'" x-cloak>Sapin, baie et or. Une guirlande s’allume en haut, un traîneau passe de temps en temps, il neige derrière le menu sur ordinateur. Tout mouvement s’arrête avec « Animations réduites », et rien ne change sur la caisse ni en mode service.</flux:text>
        </div>

        {{-- Animations : par défaut, celles du téléphone ou de l'ordinateur (s'il
             réduit les animations, le site aussi). « Réduites » garde les fondus et
             retire les mouvements. Rien n'est envoyé au serveur. --}}
        <div class="mt-6 flex flex-col gap-2" data-test="animations"
            x-data="{ mouvement: localStorage.getItem('mytbk.mouvement') || (matchMedia('(prefers-reduced-motion: reduce)').matches ? 'reduit' : 'normal') }"
            x-init="$watch('mouvement', (m) => { localStorage.setItem('mytbk.mouvement', m); document.documentElement.dataset.mouvement = m; })">
            <flux:heading>Animations</flux:heading>
            <flux:radio.group variant="segmented" x-model="mouvement">
                <flux:radio value="normal">Normales</flux:radio>
                <flux:radio value="reduit">Réduites</flux:radio>
            </flux:radio.group>
        </div>

        @if ($accesCaisse)
            <flux:separator class="my-6" />

            <div data-test="preferences-caisse" class="flex flex-col gap-3">
                <div>
                    <flux:heading>Ma caisse</flux:heading>
                    <flux:text>Ce que tu veux voir quand tu sers en mode service. Tu peux changer quand tu veux.</flux:text>
                </div>
                @if (session('message'))
                    <flux:text class="text-succes">{{ session('message') }}</flux:text>
                @endif
                <flux:switch wire:model="commeDHabitude" label="« Comme d’habitude »" description="Un bouton pour remettre le dernier buquage du client." data-test="pref-habitude" />
                <flux:switch wire:model="enCeMoment" label="« En ce moment »" description="Une bande avec les consos les plus vendues à cette heure-ci." data-test="pref-en-ce-moment" />
                <div><x-sauvegarde><flux:button wire:click="enregistrerPreferencesCaisse" x-on:click="demander()" data-test="enregistrer-preferences-caisse">Enregistrer</flux:button></x-sauvegarde></div>
            </div>
        @endif
    </x-settings.layout>
</div>
