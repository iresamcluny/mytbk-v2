{{-- Dans la bulle « Apparences » : montrer sa biaude au Zagrisoscope, et ses liens. --}}
@if ($options['partages']['zagrisoscope'])
    <div class="flex flex-col gap-3 border-t border-ligne pt-4" data-test="montrer">
        <h3 class="font-semibold">Zagrisoscope</h3>
        <p class="text-sm text-texte-doux" x-text="montree ? 'Ta biaude y est montrée. Si tu la modifies, mets-la à jour ici.' : 'La page où les PG montrent leur biaude. Une seule par PG, à retirer quand tu veux.'"></p>
        <div x-show="! montree"><flux:checkbox x-model="accord" label="J’accepte de montrer aux PG connectés la biaude affichée, avec ma buque, ma fam’s, ma prom’s et ma bande" data-test="accord" /></div>
        <flux:checkbox x-model="inspirer" label="Les autres peuvent reprendre mes galons et mes couleurs (pas mes images)" data-test="inspirer" />
        <div class="flex flex-wrap gap-2">
            <flux:button x-on:click="montrerLaBiaude()" x-bind:disabled="enregistrement || (! accord && ! montree)" data-test="montrer-bouton"><span x-text="montree ? 'Mettre à jour' : 'Montrer cette biaude'"></span></flux:button>
            <flux:button variant="ghost" x-show="montree" x-on:click="retirerDuZagrisoscope()" data-test="retirer-zagrisoscope">Retirer</flux:button>
        </div>
    </div>
@endif
<div class="flex flex-col gap-2 border-t border-ligne pt-4" x-show="liens.length" data-test="liens">
    <h3 class="font-semibold">Mes liens</h3>
    <ul class="flex flex-col divide-y divide-ligne">
        <template x-for="l in liens" x-bind:key="l.id">
            <li class="flex flex-wrap items-center gap-2 py-2">
                <span class="min-w-0 flex-1 basis-32 text-sm" x-text="'Créé le ' + l.date"></span>
                <flux:button x-on:click="copierLeLien(l.adresse)">Copier</flux:button>
                <flux:button variant="ghost" x-on:click="supprimerLeLien(l.id)" data-test="supprimer-lien">Supprimer</flux:button>
            </li>
        </template>
    </ul>
</div>
