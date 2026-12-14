{{--
    Coche verte après un enregistrement : entoure le bouton « Enregistrer » ; quand
    le serveur confirme, la coche se dessine à sa place pendant 1,8 s (resources/js/sauvegarde.js).
    Usage :
      <x-sauvegarde>
          <flux:button x-on:click="demander()" wire:click="enregistrer">Enregistrer</flux:button>
      </x-sauvegarde>
    et, côté serveur, quand l'enregistrement a réussi : $this->dispatch('enregistre');
    Le bouton peut être retiré par le serveur après l'enregistrement (réglage) : mets
    alors le @if autour du bouton, dans le composant.
    $cle : pour un bouton qui disparaît après l'enregistrement et une confirmation à part
    (réglage sensible) : la coche s'affiche quand l'évènement porte cette clé
    ($this->dispatch('enregistre', cle: $cle)).
    $evenement : autre nom d'évènement (par défaut « enregistre »). $texte : mot affiché.
--}}
@props(['evenement' => 'enregistre', 'texte' => 'Enregistré', 'cle' => null])

<span
    x-data="sauvegarde"
    x-on:{{ $evenement }}.window="confirmer($event)"
    @if ($cle) data-cle="{{ $cle }}" @endif
    x-bind:data-fait="fait"
    {{ $attributes->class('sauvegarde inline-flex items-center') }}
>
    {{ $slot }}
    <span x-show="fait" x-cloak class="sauvegarde-ok inline-flex min-h-8 items-center gap-1.5 text-sm font-semibold text-succes" aria-hidden="true">
        <svg class="coche size-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12.5l4.5 4.5L19 7.5"></path></svg>
        {{ $texte }}
    </span>
    <span class="sr-only" role="status" x-text="fait ? @js($texte) : ''"></span>
</span>
