<div class="flex flex-col gap-6">
    <div>
        <flux:heading size="xl">Réglages du site <x-info tuto="regler-le-site">Chaque réglage a une valeur par défaut, des bornes, et chaque changement est gardé dans l’historique en bas de page, avec un bouton pour revenir en arrière. Les réglages « sensibles » (argent, alcoolémie) demandent une confirmation.</x-info></flux:heading>
        <flux:text class="mt-1">Les montants se tapent en euros (50 ou 50,00). Un réglage se range dans sa famille ; la recherche ouvre tout ce qui correspond.</flux:text>
    </div>

    <div class="flex flex-col gap-4" x-data="repliables">
        <div class="flex flex-wrap items-center gap-2">
            <div class="min-w-0 flex-1">
                <flux:input icon="magnifying-glass" placeholder="Chercher un réglage (découvert, PIN, alcoolémie…)" aria-label="Chercher un réglage" x-model="q" x-on:keydown.escape="q = ''" data-test="recherche-reglages" />
            </div>
            <flux:button size="sm" variant="ghost" x-show="q === ''" x-on:click="toutEstReplie() ? toutDeplier() : toutReplier()" x-text="toutEstReplie() ? 'Tout déplier' : 'Tout replier'" data-test="tout-replier">Tout déplier</flux:button>
        </div>

        @php
            $tousTextes = collect($familles)->flatMap(fn ($f) => array_values($f['textes']))->all();
        @endphp
        @foreach ($familles as $famille)
            <div wire:key="famille-{{ $famille['cle'] }}" x-show="aUneCorrespondance(@js(array_values($famille['textes'])))" data-test="famille-reglages">
                <x-repli :cle="$famille['cle']" :titre="$famille['titre']" :compte="count($famille['textes'])" ferme>
                    <div class="flex flex-col gap-6 pb-3">
                        @foreach ($famille['themes'] as $theme => $reglages)
                            <section class="flex flex-col gap-2" data-test="groupe-reglages" x-show="aUneCorrespondance(@js(array_values(array_intersect_key($famille['textes'], $reglages))))">
                                <flux:heading size="lg">{{ $theme }}</flux:heading>
                                <div class="flex flex-col divide-y divide-ligne rounded-lg border border-ligne">
                                    @foreach ($reglages as $cle => $reglage)
                                        @php
                                            $champ = \App\Livewire\Reglages\ListeReglages::champ($cle);
                                            $enEuros = $reglage['type'] === 'centimes';
                                            $ecritureSeule = \App\Domaines\Reglages\Reglages::estEnEcritureSeule($cle);
                                            $modifie = $ecritureSeule
                                                ? ($valeurs[$champ] ?? '') !== ''
                                                : ($valeurs[$champ] ?? '') !== \App\Domaines\Reglages\Reglages::saisie($cle, \App\Domaines\Reglages\Reglages::valeur($cle));
                                            $differeDuDefaut = $ecritureSeule
                                                ? \App\Domaines\Reglages\Reglages::valeur($cle) !== ($reglage['defaut'] ?? null)
                                                : ($valeurs[$champ] ?? '') !== \App\Domaines\Reglages\Reglages::saisie($cle, $reglage['defaut'] ?? null);
                                        @endphp
                                        <div wire:key="reglage-{{ $cle }}" class="flex flex-col gap-3 p-4" x-show="correspond(@js($famille['textes'][$cle]))">
                                        <form wire:submit="enregistrer('{{ $cle }}')" class="flex flex-wrap items-end justify-between gap-3" data-test="reglage-{{ $cle }}">
                                            <div class="min-w-0 max-w-xl flex-1 basis-64">
                                                <div class="flex flex-wrap items-center gap-2">
                                                    <span class="break-all font-mono text-sm font-medium">{{ $cle }}</span>
                                                    @if ($reglage['sensible'] ?? false)
                                                        <flux:badge size="sm" color="amber">sensible</flux:badge>
                                                    @endif
                                                </div>
                                                <flux:text class="mt-1">{{ \App\Domaines\Reglages\Reglages::explication($cle) }}</flux:text>
                                                <flux:text class="mt-1 text-xs">
                                                    Par défaut : {{ \App\Livewire\Reglages\ListeReglages::afficher($cle, $reglage['defaut'] ?? null) }}@isset($reglage['min']), entre {{ $enEuros ? \App\Domaines\Argent\Montant::formater($reglage['min']) : $reglage['min'] }} et {{ $enEuros ? \App\Domaines\Argent\Montant::formater($reglage['max']) : $reglage['max'] }}@endisset
                                                </flux:text>
                                            </div>
                                            <div class="flex min-w-0 max-w-full flex-wrap items-end gap-2">
                                                @if ($ecritureSeule)
                                                    {{-- Secret chiffré : jamais réaffiché ; on tape le nouveau pour le remplacer. --}}
                                                    <flux:input wire:model.live.debounce.300ms="valeurs.{{ $champ }}" type="password" viewable autocomplete="off" :placeholder="\App\Domaines\Reglages\Reglages::valeur($cle) !== null ? 'Renseigné (caché) : taper pour remplacer' : 'Vide'" class="w-full max-w-full sm:w-72" aria-label="{{ $cle }}" data-test="secret-{{ $cle }}" />
                                                @else
                                                    <flux:input wire:model.live.debounce.300ms="valeurs.{{ $champ }}" :type="$reglage['type'] === 'date' ? 'date' : 'text'" :inputmode="$reglage['type'] === 'entier' ? 'numeric' : ($enEuros ? 'decimal' : null)" :class="$reglage['type'] === 'texte' ? 'w-full max-w-full sm:w-72' : 'w-40 max-w-full'" aria-label="{{ $cle }}" />
                                                @endif
                                                @if ($enEuros)
                                                    <span class="pb-2 text-sm text-texte-doux">€</span>
                                                @endif
                                                <x-sauvegarde :cle="$cle" data-test="sauvegarde-{{ $cle }}">
                                                    @if ($modifie)
                                                        <flux:button type="submit" variant="primary" size="sm" x-on:click="demander()" data-test="enregistrer-{{ $cle }}">Enregistrer</flux:button>
                                                    @endif
                                                </x-sauvegarde>
                                                @if ($differeDuDefaut)
                                                    <flux:button size="sm" variant="ghost" wire:click="remettreParDefaut('{{ $cle }}')">Défaut</flux:button>
                                                @endif
                                            </div>
                                            @error($champ)
                                                <flux:text class="basis-full text-danger" role="alert" data-test="erreur-{{ $cle }}">{{ $message }}</flux:text>
                                            @enderror
                                        </form>
                                        {{-- Confirmation et « Annuler » juste sous le réglage : sur téléphone, en haut de page, on ne les voit pas. --}}
                                        @if (($enAttente['cle'] ?? null) === $cle && ($enAttente['ligne'] ?? null) === null)
                                            @include('ecrans.reglages.partials.confirmation')
                                        @endif
                                        @if (($dernierChangement['cle'] ?? null) === $cle && ($dernierChangement['ligne'] ?? null) === null)
                                            @include('ecrans.reglages.partials.enregistre')
                                        @endif
                                        </div>
                                    @endforeach
                                </div>
                            </section>
                        @endforeach
                    </div>
                </x-repli>
            </div>
        @endforeach

        {{-- @js dans l'attribut d'un composant Flux n'est pas compilé : le x-show est sur un div. --}}
        <div x-show="q !== '' && !aUneCorrespondance(@js($tousTextes))" x-cloak data-test="aucun-reglage"><flux:text>Aucun réglage ne correspond à cette recherche.</flux:text></div>
    </div>

    <section class="flex flex-col gap-2" data-test="historique-reglages">
        <flux:heading size="lg">Historique <x-info>Les 30 derniers changements. « Rétablir » remet la valeur d’avant ; c’est un nouveau changement, lui-même annulable.</x-info></flux:heading>
        @forelse ($historique as $ligne)
            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-ligne py-2">
                <div class="min-w-0">
                    <span class="break-all font-mono text-sm">{{ $ligne->cle }}</span>
                    <flux:text class="text-sm">{{ $ligne->ancienne }} → {{ $ligne->nouvelle }}</flux:text>
                    <flux:text class="text-xs">{{ \App\Domaines\Annuaire\Fams156::phrase($ligne->auteur) }}, {{ $ligne->quand }}</flux:text>
                </div>
                @unless ($ligne->secret)
                    <flux:button size="sm" variant="ghost" wire:click="retablir({{ $ligne->id }})" data-test="retablir-{{ $ligne->id }}">Rétablir</flux:button>
                @endunless
            </div>
            @error(\App\Livewire\Reglages\ListeReglages::champHistorique($ligne->id))
                <flux:text class="text-danger" role="alert">{{ $message }}</flux:text>
            @enderror
            @if (($enAttente['ligne'] ?? null) === $ligne->id)
                @include('ecrans.reglages.partials.confirmation')
            @endif
            @if (($dernierChangement['ligne'] ?? null) === $ligne->id)
                @include('ecrans.reglages.partials.enregistre')
            @endif
        @empty
            <flux:text>Aucun changement pour l’instant.</flux:text>
        @endforelse
    </section>
</div>
