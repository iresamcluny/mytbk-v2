@php($m = fn (int $c) => \App\Domaines\Argent\Montant::formater($c))
<div class="flex flex-col gap-6">
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <x-bouton-retour class="max-lg:hidden" />
            <flux:heading size="xl">Stock de {{ $bar->nom }} <x-info tuto="lire-le-stock" /></flux:heading>
            <flux:text>Valeur du stock : <strong class="tabular-nums" data-test="valeur-stock">{{ $m($valeurTotale) }}</strong> (au prix d’achat moyen).</flux:text>
        </div>
        <flux:button variant="primary" icon="plus" wire:click="editer" data-test="nouvel-article">Nouvel article</flux:button>
    </div>

    @include('ecrans.stock._onglets')

    <x-message-action />

    @if ($consosSansStock->isNotEmpty())
        <div class="flex flex-wrap items-center justify-between gap-3" data-test="consos-sans-stock">
            <flux:text>{{ $consosSansStock->count() }} conso{{ $consosSansStock->count() > 1 ? 's' : '' }} de la caisse ne {{ $consosSansStock->count() > 1 ? 'retirent' : 'retire' }} rien du stock.</flux:text>
            <flux:button icon="squares-plus" wire:click="ouvrirAjoutConsos" data-test="ajouter-les-consos">Les ajouter au stock</flux:button>
        </div>
    @endif

    @if ($courses->isNotEmpty())
        <flux:card class="flex flex-col gap-3" data-test="liste-de-courses">
            <flux:heading size="lg">Liste de courses <x-info>Les articles au seuil d’alerte ou en dessous, avec la quantité pour revenir au double du seuil.</x-info></flux:heading>
            <ul class="flex flex-col gap-1 text-sm">
                @foreach ($courses as $l)
                    <li class="flex justify-between gap-4" wire:key="course-{{ $l['article']->id }}">
                        <span>{{ $l['article']->nom }} <span class="text-texte-doux">(reste {{ $l['quantite'] }})</span></span>
                        <span class="font-medium tabular-nums">{{ $l['conseil'] }}</span>
                    </li>
                @endforeach
            </ul>
        </flux:card>
    @endif

    <flux:card class="p-0!">
        <flux:table data-cartes="carte">
            <flux:table.columns>
                <flux:table.column class="pl-5!">Article</flux:table.column>
                <flux:table.column align="end">Stock</flux:table.column>
                <flux:table.column align="end">Seuil</flux:table.column>
                <flux:table.column align="end">Prix d’achat moyen</flux:table.column>
                <flux:table.column align="end">Valeur</flux:table.column>
                <flux:table.column></flux:table.column>
            </flux:table.columns>
            <flux:table.rows>
                @forelse ($etat as $l)
                    <flux:table.row :key="'article-'.$l['article']->id">
                        <flux:table.cell class="pl-5!">
                            <span class="font-medium">{{ $l['article']->nom }}</span>
                            @if ($l['alerte'])
                                <flux:badge size="sm" color="amber" class="ml-1">à racheter</flux:badge>
                            @endif
                            @if (isset($futs[$l['article']->id]) && $futs[$l['article']->id]['restantCl'] !== null)
                                <span class="ml-1 text-xs text-texte-doux" data-test="fut-en-perce">fût en perce : {{ \App\Domaines\Stock\Futs::formater($futs[$l['article']->id]['restantCl']) }}</span>
                            @endif
                        </flux:table.cell>
                        <flux:table.cell align="end" class="tabular-nums" data-label="Stock">{{ $l['quantite'] }} {{ $l['article']->unite }}</flux:table.cell>
                        <flux:table.cell align="end" class="tabular-nums" data-label="Seuil">{{ $l['article']->seuil_alerte ?: '—' }}</flux:table.cell>
                        <flux:table.cell align="end" class="tabular-nums" data-label="Prix d’achat moyen">{{ $l['prixAchat'] !== null ? $m($l['prixAchat']) : '—' }}</flux:table.cell>
                        <flux:table.cell align="end" class="tabular-nums" data-label="Valeur">{{ $m($l['valeur']) }}</flux:table.cell>
                        <flux:table.cell align="end">
                            <flux:dropdown align="end">
                                <flux:button size="sm" variant="ghost" icon="ellipsis-horizontal" aria-label="Actions" />
                                <flux:menu>
                                    <flux:menu.item icon="pencil" wire:click="editer({{ $l['article']->id }})">Modifier, codes-barres</flux:menu.item>
                                    <flux:menu.item icon="beaker" wire:click="ouvrirPercussion({{ $l['article']->id }})" data-test="percuter-{{ $l['article']->id }}">Percuter un fût</flux:menu.item>
                                    @if (isset($futs[$l['article']->id]) && $futs[$l['article']->id]['restantCl'] !== null)
                                        <flux:menu.item icon="arrow-path" wire:click="ouvrirFutVide({{ $l['article']->id }})" data-test="fut-vide-{{ $l['article']->id }}">Le fût est vide</flux:menu.item>
                                    @endif
                                    <flux:menu.item icon="exclamation-triangle" wire:click="ouvrirPerte({{ $l['article']->id }})">Casse ou perte</flux:menu.item>
                                    <flux:menu.separator />
                                    <flux:menu.item icon="eye-slash" wire:click="masquer({{ $l['article']->id }})" wire:confirm="Ne plus suivre {{ $l['article']->nom }} ?">Ne plus suivre</flux:menu.item>
                                </flux:menu>
                            </flux:dropdown>
                        </flux:table.cell>
                    </flux:table.row>
                @empty
                    <flux:table.row>
                        <flux:table.cell colspan="6" class="py-8 text-center text-texte-doux">Aucun article suivi. Crée-les ici, ou scanne-les directement à la réception.</flux:table.cell>
                    </flux:table.row>
                @endforelse
            </flux:table.rows>
        </flux:table>
    </flux:card>

    {{-- Journal : chaque mouvement, et la correction d'une erreur de saisie. --}}
    <flux:card class="flex flex-col gap-3">
        <flux:heading size="lg">Derniers mouvements</flux:heading>
        <flux:text size="sm">Une erreur se corrige par le mouvement inverse : rien ne s’efface. Une vente se corrige en annulant le buquage en caisse.</flux:text>
        <div class="divide-y divide-ligne text-sm">
            @forelse ($mouvements as $mv)
                <div class="flex flex-wrap items-center gap-x-3 gap-y-1 py-2" wire:key="mv-{{ $mv->id }}">
                    <span class="w-24 shrink-0 text-texte-doux tabular-nums">{{ \App\Domaines\Amphis\Horloge::afficher($mv->created_at, 'd/m H:i') }}</span>
                    <span class="min-w-0 flex-1 basis-40 break-words">
                        <span @class(['line-through opacity-60' => isset($annules[$mv->id])])>{{ $mv->type->libelle() }} : {{ $mv->article->nom }}</span>
                        <span class="text-texte-doux">({{ $mv->saisie->libelle() }}{{ \App\Domaines\Annuaire\Fams156::phrase($mv->auteur ? ', '.$mv->auteur->nomAffiche() : '') }}{{ $mv->motif ? ', '.$mv->motif : '' }})</span>
                    </span>
                    <span @class(['w-16 text-right font-medium tabular-nums', 'text-danger' => $mv->quantite < 0])>{{ $mv->quantite > 0 ? '+' : '' }}{{ $mv->quantite }}</span>
                    <span class="w-20 text-right">
                        @if (in_array($mv->type, $corrigeables, true) && ! isset($annules[$mv->id]))
                            <flux:button size="xs" variant="ghost" wire:click="annulerMouvement({{ $mv->id }})" wire:confirm="Annuler ce mouvement ({{ $mv->quantite }} {{ $mv->article->nom }}) ?">Annuler</flux:button>
                        @endif
                    </span>
                </div>
            @empty
                <div class="py-4 text-center text-texte-doux">Aucun mouvement.</div>
            @endforelse
        </div>
    </flux:card>

    {{-- Les tuiles de la caisse qui ne sont reliées à aucun article --}}
    <flux:modal name="ajout-consos" class="w-full max-w-lg">
        <form wire:submit="ajouterLesConsos" class="flex flex-col gap-4">
            <flux:heading size="lg">Ajouter les consos au stock</flux:heading>
            <flux:text size="sm">Chaque conso cochée reçoit un article du même nom (ou celui qui existe déjà), et une vente en retire un. Les pressions se décomptent par le fût : laisse-les décochées. Une même bouteille vendue sous plusieurs tuiles se règle ensuite dans la fiche de la conso.</flux:text>
            <flux:error name="ajoutConsos" />
            <div class="flex max-h-80 flex-col overflow-y-auto">
                @foreach ($consosSansStock as $p)
                    <label class="flex min-h-11 items-center gap-3 text-sm" wire:key="ajout-{{ $p->id }}">
                        <flux:checkbox wire:model="aAjouter.{{ $p->id }}" />
                        <span class="min-w-0 break-words">{{ $p->nom }}</span>
                    </label>
                @endforeach
            </div>
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button>Annuler</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary" data-test="valider-ajout-consos">Ajouter</flux:button>
            </div>
        </form>
    </flux:modal>

    {{-- Fiche article --}}
    <flux:modal name="article" class="w-full max-w-lg">
        <form wire:submit="enregistrer" class="flex flex-col gap-4">
            <flux:heading size="lg">{{ $articleEdite ? 'Modifier l’article' : 'Nouvel article' }}</flux:heading>
            <flux:error name="article" />
            <flux:input wire:model="nom" label="Nom" placeholder="Triple 33 cl" required />
            <div class="grid grid-cols-2 gap-4">
                <flux:input wire:model="unite" label="Ce qu’on compte" placeholder="bouteille" />
                <flux:input wire:model="seuil" label="Seuil d’alerte" placeholder="0 = aucun" inputmode="numeric" />
            </div>
            <flux:input wire:model="futLitres" label="C’est un fût de… (litres, facultatif)" placeholder="30" inputmode="decimal" description="Laisse vide si ce n’est pas un fût. Avec un volume, la caisse suit le fût en perce." />

            @if ($articleEnCours)
                <div class="flex flex-col gap-2">
                    <flux:label>Conditionnements et codes-barres</flux:label>
                    @foreach ($articleEnCours->conditionnements as $c)
                        <div class="flex items-center gap-2" wire:key="cond-{{ $c->id }}">
                            <span class="w-36 shrink-0 text-sm">{{ $c->nom }} <span class="text-texte-doux">({{ $c->unites }})</span></span>
                            <div class="flex-1"><flux:input size="sm" wire:model="codes.{{ $c->id }}" placeholder="Code-barres" /></div>
                            <flux:button size="sm" variant="subtle" icon="trash" wire:click="retirerConditionnement({{ $c->id }})" aria-label="Retirer" />
                        </div>
                    @endforeach
                </div>
            @endif

            <div class="flex flex-col gap-2">
                <flux:label>Ajouter un conditionnement (facultatif)</flux:label>
                <div class="grid grid-cols-[1fr_5rem_1fr] gap-2">
                    <flux:input size="sm" wire:model="nomConditionnement" placeholder="Caisse de 24" />
                    <flux:input size="sm" wire:model="unitesConditionnement" placeholder="24" inputmode="numeric" />
                    <flux:input size="sm" wire:model="eanConditionnement" placeholder="Code-barres" inputmode="numeric" />
                </div>
            </div>

            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button>Annuler</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">Enregistrer</flux:button>
            </div>
        </form>
    </flux:modal>

    {{-- Fût vide : on le déclare, et on peut percuter le suivant d'un geste --}}
    <flux:modal name="fut-vide" class="w-full max-w-md">
        <div class="flex flex-col gap-4">
            <flux:heading size="lg">Le fût est vide ?</flux:heading>
            <flux:text size="sm">Il est fini en vrai avant que le site le dise. On le marque vide : ce qui restait en théorie va dans les stats (écart). Le fût n'est pas décompté une seconde fois du stock.</flux:text>
            <flux:error name="futVide" />
            <div class="flex flex-wrap justify-end gap-2">
                <flux:modal.close><flux:button>Annuler</flux:button></flux:modal.close>
                <flux:button wire:click="viderFut(false)" data-test="valider-fut-vide">Vide, sans percuter</flux:button>
                <flux:button variant="primary" wire:click="viderFut(true)" data-test="valider-fut-vide-suivant">Vide, percuter le suivant</flux:button>
            </div>
        </div>
    </flux:modal>

    {{-- Percussion : un fût sort du stock, les pintes ne consomment rien --}}
    <flux:modal name="percussion" class="w-full max-w-md">
        <form wire:submit="percuter" class="flex flex-col gap-4">
            <flux:heading size="lg">Percuter un fût</flux:heading>
            <flux:text size="sm">Le fût sort du stock (un de moins). Les pintes vendues ne consomment rien : c’est ici qu’on le décompte.</flux:text>
            <flux:error name="percussion" />
            <flux:input wire:model="tireuse" label="Tireuse (facultatif)" placeholder="Tireuse 1" />
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button>Annuler</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary" data-test="valider-percussion">Percuter</flux:button>
            </div>
        </form>
    </flux:modal>

    {{-- Casse ou perte --}}
    <flux:modal name="perte" class="w-full max-w-md">
        <form wire:submit="enregistrerPerte" class="flex flex-col gap-4">
            <flux:heading size="lg">Casse ou perte</flux:heading>
            <flux:error name="perte" />
            <flux:input wire:model="quantitePerte" label="Combien d’articles" inputmode="numeric" required />
            <flux:input wire:model="motifPerte" label="Motif" placeholder="Bouteille cassée, périmé…" required />
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button>Annuler</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">Enregistrer</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
