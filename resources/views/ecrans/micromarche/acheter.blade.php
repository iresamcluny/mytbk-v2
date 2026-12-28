<div class="mx-auto flex w-full max-w-2xl flex-col gap-6" @if ($panier) data-sans-rafraichir @endif>
    @if (! $bar)
        <flux:heading size="xl">Micromarché</flux:heading>
        <flux:text>Le micromarché n’est pas encore ouvert sur le site. Reviens bientôt.</flux:text>
    @else
        <div class="flex flex-wrap items-end justify-between gap-2">
            <flux:heading size="xl">
                Micromarché
                <x-info tuto="acheter-au-micromarche">Scanne les codes-barres avec la caméra de ton téléphone, vérifie ton panier, puis achète : c’est débité sur ton compte {{ $bar->entite->libelle() }}. Tu peux annuler quelques secondes après l’achat.</x-info>
            </flux:heading>
            @if ($solde !== null)
                <p class="text-texte-doux" data-test="solde">Solde <span class="font-semibold tabular-nums text-texte">{{ App\Domaines\Argent\Montant::formater($solde) }}</span></p>
            @endif
        </div>

        @if (! $ouvert)
            <flux:callout icon="lock-closed" data-test="ferme">
                <flux:callout.heading>Le micromarché est fermé pour le moment.</flux:callout.heading>
                <flux:callout.text>Reviens plus tard, ou passe par une caisse.</flux:callout.text>
            </flux:callout>
        @elseif (! $accessible)
            <flux:callout icon="exclamation-triangle" variant="warning" data-test="inaccessible">
                <flux:callout.heading>Tu ne peux pas acheter ici avec ce compte.</flux:callout.heading>
                <flux:callout.text>Il te faut un compte {{ $bar->entite->libelle() }} actif (ni ZK, ni désactivé). Vois le trésorier si tu penses que c’est une erreur.</flux:callout.text>
            </flux:callout>
        @else
            {{-- Le ticket du dernier achat, avec « Annuler » pendant quelques secondes --}}
            @if ($ticket)
                <section class="flex flex-col gap-3" aria-live="polite" data-test="ticket">
                    <flux:heading class="flex items-center gap-2">
                        @unless ($ticket['annule'])
                            <svg class="coche size-6 shrink-0 text-succes" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                                <circle cx="12" cy="12" r="11" fill="currentColor" fill-opacity="0.18" />
                                <path d="M6.5 12.5l4 4 7-8" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round" />
                            </svg>
                        @endunless
                        {{ $ticket['annule'] ? 'Achat annulé' : 'Achat enregistré' }}
                    </flux:heading>
                    <p class="text-texte-doux">
                        Micromarché : {{ $ticket['nombre'] }} {{ $ticket['nombre'] > 1 ? 'articles' : 'article' }},
                        <span class="font-semibold tabular-nums text-texte">{{ App\Domaines\Argent\Montant::formater($ticket['total']) }}</span>
                        @if ($ticket['annule'])
                            (recrédité).
                        @endif
                        Solde : <span class="tabular-nums">{{ App\Domaines\Argent\Montant::formater($ticket['solde']) }}</span>.
                    </p>
                    <ul class="flex flex-col gap-1 text-sm text-texte-doux">
                        @foreach ($ticket['lignes'] as $l)
                            <li class="flex justify-between gap-3"><span class="min-w-0">{{ $l['quantite'] }} × {{ $l['nom'] }}</span><span class="tabular-nums">{{ App\Domaines\Argent\Montant::formater($l['total']) }}</span></li>
                        @endforeach
                    </ul>
                    <div class="flex flex-wrap items-center gap-2">
                        @if (! $ticket['annule'] && $secondesPourAnnuler > 0)
                            <div x-data="{ reste: {{ $secondesPourAnnuler }}, init() { const t = setInterval(() => { this.reste--; if (this.reste <= 0) clearInterval(t); }, 1000); } }" x-show="reste > 0">
                                <flux:button wire:click="annulerAchat" wire:loading.attr="disabled" class="min-h-11" data-test="annuler-achat">Annuler (<span x-text="reste"></span> s)</flux:button>
                            </div>
                        @endif
                        <flux:button wire:click="nouvelAchat" variant="primary" class="min-h-11" data-test="nouvel-achat">Nouvel achat</flux:button>
                    </div>
                </section>
            @endif

            @if ($message)
                <p role="status" data-test="message" @class([
                    'text-sm font-medium',
                    'text-succes' => $message['type'] === 'succes',
                    'text-alerte' => $message['type'] === 'alerte',
                    'text-danger' => $message['type'] === 'erreur',
                ])>{{ $message['texte'] }}</p>
            @endif

            @if (! $ticket)
                {{-- Le scan : caméra, douchette ou clavier. La caméra reste ouverte entre deux articles. --}}
                <section class="flex flex-col gap-3" data-test="scan">
                    <x-champ-scan action="scanner" label="Scanner un article" lettres :autofocus="false" />
                </section>

                {{-- Le panier --}}
                <section class="flex flex-col gap-3" data-test="panier">
                    <flux:heading>Mon panier</flux:heading>
                    @forelse ($lignes as $l)
                        <div class="ligne-arrive flex flex-wrap items-center gap-3 border-b border-ligne pb-3" wire:key="ligne-{{ $l['produit']->id }}" data-test="ligne">
                            <div class="min-w-0 flex-1 basis-40">
                                <div class="break-words font-medium">{{ $l['produit']->nom }}</div>
                                <div class="text-sm tabular-nums text-texte-doux">{{ $l['produit']->prixAffiche() }} l’unité</div>
                            </div>
                            <div class="flex items-center gap-1">
                                <flux:button wire:click="moins({{ $l['produit']->id }})" class="size-11" aria-label="Un de moins">−</flux:button>
                                <span class="gonfle w-8 text-center text-lg font-semibold tabular-nums" wire:key="quantite-{{ $l['produit']->id }}-{{ $l['quantite'] }}" data-test="quantite">{{ $l['quantite'] }}</span>
                                <flux:button wire:click="plus({{ $l['produit']->id }})" class="size-11" aria-label="Un de plus">+</flux:button>
                            </div>
                            <span class="w-20 text-right font-semibold tabular-nums">{{ App\Domaines\Argent\Montant::formater($l['total']) }}</span>
                            <flux:button wire:click="retirer({{ $l['produit']->id }})" variant="ghost" icon="x-mark" class="zone-tactile" aria-label="Retirer {{ $l['produit']->nom }} du panier" />
                        </div>
                    @empty
                        <p class="text-texte-doux" data-test="panier-vide">Rien pour l’instant : scanne un article, ou choisis-le dans la liste.</p>
                    @endforelse

                    @if ($lignes !== [])
                        <div class="flex flex-col gap-1 text-sm text-texte-doux">
                            <div class="flex justify-between"><span>Solde après cet achat</span><span class="tabular-nums {{ $soldeApres !== null && $soldeApres < 0 ? 'text-alerte' : '' }}" data-test="solde-apres">{{ App\Domaines\Argent\Montant::formater($soldeApres) }}</span></div>
                            <div class="flex justify-between"><span>Encore possible aujourd’hui</span><span class="tabular-nums">{{ App\Domaines\Argent\Montant::formater($resteDuJour) }}</span></div>
                        </div>
                        <div class="flex gap-2">
                            <flux:button wire:click="acheter" wire:loading.attr="disabled" variant="primary" class="min-h-12 flex-1 text-base" data-test="acheter">
                                Acheter <span class="gonfle ml-1 tabular-nums" wire:key="total-{{ $total }}" data-test="total">{{ App\Domaines\Argent\Montant::formater($total) }}</span>
                            </flux:button>
                            <flux:button wire:click="vider" variant="ghost" class="min-h-12" data-test="vider">Vider</flux:button>
                        </div>
                    @endif
                </section>

                {{-- La liste : les articles sans code-barres, ou quand le scan ne marche pas --}}
                <section class="flex flex-col gap-3" data-test="liste">
                    <flux:heading>
                        Choisir dans la liste
                        <x-info>Pour les articles sans code-barres (fruits, vrac, fait maison) ou quand le scan ne marche pas. Tu peux aussi scanner le code imprimé affiché sur place.</x-info>
                    </flux:heading>
                    <flux:input wire:model.live.debounce.250ms="recherche" type="search" placeholder="Chercher un article" aria-label="Chercher un article" icon="magnifying-glass" />
                    <div class="grid grid-cols-2 gap-2 sm:grid-cols-3">
                        @forelse ($tuiles as $p)
                            @php($refuse = in_array($p->id, $refuses, true))
                            <button type="button" wire:click="ajouter({{ $p->id }})" wire:key="tuile-{{ $p->id }}" @disabled($refuse)
                                class="appui flex min-h-16 flex-col items-start justify-between gap-1 rounded-lg border border-ligne bg-tuile p-3 text-left transition hover:bg-surface-2 disabled:opacity-50" data-test="tuile">
                                <span class="break-words font-medium">{{ $p->nom }}</span>
                                <span class="text-sm tabular-nums text-texte-doux">{{ $refuse ? 'Refusé' : $p->prixAffiche() }}</span>
                            </button>
                        @empty
                            <p class="col-span-full text-texte-doux">Aucun article ne correspond. Essaie un autre mot, ou préviens le gestionnaire.</p>
                        @endforelse
                    </div>
                </section>
            @endif
        @endif
    @endif
</div>
