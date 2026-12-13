{{--
    Les permissions d'un rôle, rangées par section repliable, avec un compteur
    (« 2 / 5 ») et une case « Tout » par section.
    $modele = la propriété Livewire (liste de codes) que les cases remplissent.
    Usage : <x-permissions-par-section :sections="Permission::parSections($liste)" modele="permissionsNiveau" />
--}}
@props(['sections', 'modele', 'ferme' => false, 'verrous' => false, 'colonnes' => false])

<div x-data="permissionsParSection('{{ $modele }}')" class="flex flex-col gap-1" data-test="permissions-par-section">
    <div class="flex justify-end">
        <flux:button type="button" size="xs" variant="ghost" x-on:click="toutEstReplie() ? toutDeplier() : toutReplier()" x-text="toutEstReplie() ? 'Tout déplier' : 'Tout replier'">Tout replier</flux:button>
    </div>

    @foreach ($sections as $titre => $permissions)
        @php
            $codes = collect($permissions)->map(fn ($p) => $p->value)->values()->all();
            $cle = $modele.'-'.\Illuminate\Support\Str::slug($titre);
            // « 2 / 5 », calculé dans le navigateur au fil des cases cochées
            $compteJs = "'(' + nbCoches(".\Illuminate\Support\Js::from($codes).") + ' / ".count($codes).")'";
        @endphp
        <div class="border-b border-ligne last:border-b-0" wire:key="{{ $cle }}">
            <x-repli :cle="$cle" :titre="$titre" :compte-js="$compteJs" :ferme="$ferme">
                <x-slot:info>
                    <label class="flex shrink-0 cursor-pointer items-center gap-2 text-sm text-texte-doux">
                        <input
                            type="checkbox"
                            class="size-4 accent-accent"
                            x-bind:checked="toutCoche(@js($codes))"
                            x-effect="$el.indeterminate = partiel(@js($codes))"
                            x-on:change="basculerSection(@js($codes), $event.target.checked)"
                            data-test="tout-{{ $cle }}"
                        />
                        Tout
                    </label>
                </x-slot:info>
                <div @class(['flex flex-col gap-2 pb-3 pl-6', 'md:grid md:grid-cols-2' => $colonnes])>
                    @foreach ($permissions as $p)
                        <flux:checkbox wire:model="{{ $modele }}" value="{{ $p->value }}" label="{{ $p->libelle() }}{{ $verrous && ! $p->delegable() ? ' 🔒' : '' }}" />
                    @endforeach
                </div>
            </x-repli>
        </div>
    @endforeach
</div>
