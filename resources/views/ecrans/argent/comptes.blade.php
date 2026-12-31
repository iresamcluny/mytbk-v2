@php($m = fn (int $c) => \App\Domaines\Argent\Montant::formater($c))
<div class="flex flex-col gap-6">
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <x-bouton-retour class="max-lg:hidden" />
            <flux:heading size="xl">Comptes {{ $entiteChoisie->libelle() }} <x-info>Tous les PG qui ont un compte {{ $entiteChoisie->libelle() }}. Les filtres valent aussi pour l’export et pour « Tout cocher ».</x-info></flux:heading>
            <flux:text>
                <span data-test="nombre">{{ $nombre }}</span> compte(s), pour une somme de
                <strong class="tabular-nums" data-test="total">{{ $m($total) }}</strong>.
            </flux:text>
        </div>
        <flux:button icon="arrow-down-tray" wire:click="exporter" data-test="exporter">Exporter en CSV</flux:button>
    </div>

    <x-message-action :$erreur />

    @if (count($entites) > 1)
        <flux:select wire:model.live="entite" label="Quel compte ?" class="sm:max-w-80" data-test="entite">
            @foreach ($entites as $e)
                <flux:select.option :value="$e->value">Compte {{ $e->libelle() }}</flux:select.option>
            @endforeach
        </flux:select>
    @endif

    <div class="grid gap-3 sm:grid-cols-4">
        <flux:input wire:model.live.debounce.300ms="recherche" placeholder="Buque, fam’s, nom…" icon="magnifying-glass" class="sm:col-span-2" />
        <flux:select wire:model.live="promo">
            <flux:select.option value="">Toutes les prom’s</flux:select.option>
            @foreach ($filtres['promos'] as $p)
                <flux:select.option :value="$p">{{ $p }}</flux:select.option>
            @endforeach
        </flux:select>
        <flux:select wire:model.live="tbk">
            <flux:select.option value="">Tous les tabagn’s</flux:select.option>
            @foreach ($filtres['tbks'] as $t)
                <flux:select.option :value="$t">{{ $t }}</flux:select.option>
            @endforeach
        </flux:select>
    </div>
    <div class="grid gap-3 sm:grid-cols-3 lg:max-w-240">
        <flux:select wire:model.live="etat" data-test="etat">
            <flux:select.option value="">Tous les états</flux:select.option>
            @foreach ($etats as $e)
                <flux:select.option :value="$e->value">{{ $e->libelle() }}</flux:select.option>
            @endforeach
        </flux:select>
        <flux:select wire:model.live="filtre" data-test="filtre">
            @foreach (\App\Domaines\Argent\ComptesDuTresorier::FILTRES as $cle => $libelle)
                <flux:select.option :value="$cle">{{ $libelle }}</flux:select.option>
            @endforeach
        </flux:select>
        <flux:select wire:model.live="tri">
            @foreach (\App\Domaines\Argent\ComptesDuTresorier::TRIS as $cle => $libelle)
                <flux:select.option :value="$cle">Tri : {{ $libelle }}</flux:select.option>
            @endforeach
        </flux:select>
    </div>

    <flux:card data-cadre class="flex flex-col gap-3">
        <div class="flex flex-wrap items-center gap-3">
            <flux:button size="sm" wire:click="toutCocher" data-test="tout-cocher">Tout cocher</flux:button>
            <flux:button size="sm" variant="ghost" wire:click="toutDecocher">Tout décocher</flux:button>
            <flux:text><span data-test="nombre-choisis">{{ count($choisis) }}</span> PG coché(s)</flux:text>
        </div>
        <div class="flex flex-wrap items-end gap-3">
            <div class="min-w-[min(14rem,100%)] flex-1">
                <flux:input wire:model="motif" label="Motif" maxlength="{{ \App\Domaines\Argent\ComptesDuTresorier::MOTIF_MAX }}" placeholder="Negat’ss non réglé" data-test="motif" />
            </div>
            <flux:button wire:click="zker" wire:loading.attr="disabled" wire:confirm="Zk les PG cochés ? Ils ne pourront plus être buqués sur leur compte {{ $entiteChoisie->libelle() }}." data-test="zk">Zk</flux:button>
            <flux:button wire:click="dezker" wire:loading.attr="disabled" wire:confirm="Dzk les PG cochés ?" data-test="dzk">Dzk</flux:button>
        </div>
        <flux:text size="sm">Un zk ne bloque que le compte {{ $entiteChoisie->libelle() }}, pas l’autre.</flux:text>
    </flux:card>

    <flux:card class="p-0!">
        <flux:table data-cartes="carte">
            <flux:table.columns>
                <flux:table.column class="pl-5!">PG</flux:table.column>
                <flux:table.column>Prom’s</flux:table.column>
                <flux:table.column>État</flux:table.column>
                <flux:table.column align="end">Solde</flux:table.column>
                <flux:table.column class="pr-5!"></flux:table.column>
            </flux:table.columns>
            <flux:table.rows data-test="comptes">
                @forelse ($lignes as $l)
                    <flux:table.row wire:key="compte-{{ $l['pg']->id }}">
                        <flux:table.cell class="pl-5!">
                            <label class="flex items-center gap-3">
                                <flux:checkbox wire:model.live="choisis" value="{{ $l['pg']->id }}" />
                                <span>{{ $l['pg']->nomAffiche() }}</span>
                            </label>
                        </flux:table.cell>
                        <flux:table.cell data-label="Prom’s">{{ $l['pg']->tbk }}{{ $l['pg']->promo }}</flux:table.cell>
                        <flux:table.cell data-label="État">{{ $l['pg']->libelleEtat($entiteChoisie) }}</flux:table.cell>
                        <flux:table.cell align="end" data-label="Solde" :class="'tabular-nums'.($l['solde'] < 0 ? ' text-danger' : '')">{{ $m($l['solde']) }}</flux:table.cell>
                        <flux:table.cell class="pr-5!">
                            @if ($peutSolder && $l['pg']->etat === \App\Domaines\Annuaire\EtatCompte::Archive && $l['solde'] !== 0)
                                <flux:button size="sm" :href="route('service.buquage-libre', ['pg' => $l['pg']->id, 'compte' => $entiteChoisie->value])" wire:navigate data-test="solder">Solder</flux:button>
                            @endif
                            @can('gerer-comptes')
                                <flux:button size="sm" variant="ghost" :href="route('admin.pg.fiche', $l['pg'])" wire:navigate>Fiche</flux:button>
                            @endcan
                            <flux:button size="sm" variant="ghost" :href="route('service.comptes.historique', ['pg' => $l['pg']->id, 'compte' => $entiteChoisie->value])" wire:navigate>Historique</flux:button>
                        </flux:table.cell>
                    </flux:table.row>
                @empty
                    <flux:table.row>
                        <flux:table.cell colspan="5" class="pl-5! text-texte-doux">Aucun compte avec ces filtres.</flux:table.cell>
                    </flux:table.row>
                @endforelse
            </flux:table.rows>
        </flux:table>
    </flux:card>

    @if ($nombre > $lignes->count())
        <div><flux:button wire:click="voirPlus">Voir plus ({{ $nombre - $lignes->count() }} restants)</flux:button></div>
    @endif
</div>
