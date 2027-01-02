{{-- En-tête de la caisse sans réseau : le client, ou sa recherche dans la copie (resources/js/horsligne.js). --}}
<div class="min-w-0 flex-1 basis-48 lg:relative" x-show="horsLigne" x-cloak wire:ignore data-test="recherche-hors-ligne">
    <template x-if="client">
        <div class="flex max-w-full items-center gap-3 rounded-lg border border-ligne py-1 pr-1 pl-3">
            <div class="min-w-0 flex-1 leading-tight">
                <div class="text-[0.9375rem] font-semibold break-words" :class="client?.solde < 0 && 'text-danger'" x-nom-pg="client?.nom"></div>
                <div class="text-sm font-medium text-texte-doux tabular-nums">
                    Solde <span x-text="montant(client?.solde ?? 0)"></span>, encore <span x-text="montant(plafondRestant ?? 0)"></span> hors ligne
                </div>
            </div>
            <button type="button" x-on:click="retirerClient()" class="zone-tactile flex size-8 items-center justify-center rounded-md text-texte-doux transition hover:bg-surface-2" aria-label="Changer de client">
                <flux:icon.x-mark variant="micro" />
            </button>
        </div>
    </template>
    <div x-show="!client">
        <input
            x-ref="rechercheLocale"
            x-model="rechercheLocale"
            x-on:focus="rechercheOuverte = true"
            x-on:blur="rechercheOuverte = false"
            type="search"
            autocomplete="off"
            autocapitalize="off"
            spellcheck="false"
            placeholder="Buque, fam’s ou nom (hors ligne)"
            aria-label="Chercher le client"
            class="h-12 w-full rounded-lg border border-ligne bg-surface px-4 text-[1.0625rem] text-texte placeholder:text-texte-doux focus:ring-2 focus:ring-marque focus:outline-none"
            data-test="recherche-locale"
            data-soixante-et-onze
        />
        <div x-show="rechercheLocale.trim() !== ''" class="absolute inset-x-0 top-full z-30 mt-1 max-h-[min(24rem,55dvh)] overflow-y-auto rounded-panneau border border-ligne bg-surface shadow-flottant">
            <template x-for="pg in resultatsLocaux" :key="pg.id">
                <button type="button" x-on:mousedown.prevent x-on:click="choisirLocal(pg.id)" class="flex min-h-12 w-full items-baseline gap-x-2.5 px-4 py-3 text-left transition-colors hover:bg-surface-2" data-test="resultat-local">
                    <span class="min-w-0 truncate text-base font-medium" x-nom-pg="pg.nom"></span>
                    <span class="ml-auto shrink-0 text-base font-semibold tabular-nums" :class="pg.solde < 0 && 'text-danger'" x-text="montant(pg.solde)"></span>
                </button>
            </template>
            <div x-show="resultatsLocaux.length === 0" class="px-4 py-4 text-sm text-texte-doux">Personne dans la copie de cet appareil.</div>
        </div>
    </div>
</div>
