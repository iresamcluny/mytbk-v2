@php($m = fn (int $c) => \App\Domaines\Argent\Montant::formater($c))
<div class="flex flex-col gap-6">
    <div>
        <x-bouton-retour class="max-lg:hidden" />
        <flux:heading size="xl">E-boutique {{ $pians ? 'du '.$pians->nom : 'du C-vis' }}</flux:heading>
        @if ($solde !== null)
            <flux:text class="texte-lu">Solde {{ $pians->entite->libelle() }} : <strong @class(['tabular-nums', 'text-danger' => $solde < 0]) data-test="solde">{{ $m($solde) }}</strong>. Tu paies en commandant ; le {{ $pians->nom }} te livre ensuite.</flux:text>
        @endif
    </div>

    {{-- Compte ZK ou en négatif : mêmes messages que l'accueil et le micromarché, la boutique reste visible, l'achat est refusé. --}}
    @unless ($accessible)
        @if ($pg->etat === \App\Domaines\Annuaire\EtatCompte::Bloque && $pg->motif_etat !== \App\Domaines\Annuaire\BlocageNegatss::MOTIF)
            <flux:callout variant="danger" icon="lock-closed" heading="Ton compte est ZK (bloqué)" data-test="compte-bloque">
                <flux:callout.text>{{ $pg->motif_etat }} : tu peux encore recharger. Pour le débloquer, vois le trésorier ou l’I-Resam.</flux:callout.text>
            </flux:callout>
        @endif
        <livewire:rechargement.alerte-negatif />
        <flux:callout icon="exclamation-triangle" variant="warning" data-test="inaccessible">
            <flux:callout.heading>Tu ne peux pas commander avec ce compte pour l’instant.</flux:callout.heading>
            <flux:callout.text>Il te faut un compte actif (ni ZK, ni désactivé). Recharge ton compte, ou vois le trésorier.</flux:callout.text>
            <x-slot name="actions">
                <flux:button size="sm" variant="primary" icon="credit-card" :href="route('recharger')" wire:navigate data-test="inaccessible-recharger">Recharger</flux:button>
            </x-slot>
        </flux:callout>
    @endunless

    @if ($message)
        <flux:callout :variant="$message['type'] === 'erreur' ? 'danger' : 'success'" :icon="$message['type'] === 'erreur' ? 'x-circle' : 'check-circle'" :heading="$message['texte']" data-test="message" />
    @endif

    @if (! $pians)
        <flux:callout icon="information-circle" heading="L’e-boutique n’est pas ouverte pour l’instant." :text="auth()->user()->estAdminIresam() ? 'Admin : aucun pian’s ne tient l’e-boutique (ou le module est éteint). Active « Tient l’e-boutique » dans Bars et caisses, et vérifie le réglage modules.boutique.' : null" data-test="fermee" />
    @elseif ($articles->isEmpty())
        <flux:callout icon="information-circle" heading="Rien en vente pour le moment." text="Reviens bientôt : le catalogue se remplit au fil des stocks." data-test="vide" />
    @else
        <div class="grid grid-cols-2 gap-3 lg:grid-cols-3 xl:grid-cols-4" data-test="catalogue">
            @foreach ($articles as $a)
                @php($dansLePanier = $panier[$a->id] ?? 0)
                <div class="flex flex-col overflow-hidden rounded-xl border border-ligne bg-surface" wire:key="article-{{ $a->id }}" data-cadre data-test="article">
                    <button type="button" wire:click="ajouter({{ $a->id }})" class="appui flex flex-1 flex-col text-left" aria-label="Ajouter {{ $a->nom }} au panier">
                        <span class="flex aspect-square w-full items-center justify-center bg-surface-2">
                            @if ($a->adresseImage())
                                <img src="{{ $a->adresseImage() }}" alt="" loading="lazy" draggable="false" class="size-full object-contain p-2">
                            @else
                                <flux:icon name="shopping-bag" class="size-12 text-texte-doux" />
                            @endif
                        </span>
                        <span class="flex flex-col gap-0.5 p-3">
                            <span class="font-medium">{{ $a->nom }}</span>
                            <span class="tabular-nums text-texte-doux">{{ $m($a->prix_centimes) }}@if ($a->stock <= 5), plus que {{ $a->stock }}@endif</span>
                        </span>
                    </button>
                    @if ($dansLePanier)
                        <div class="flex items-center justify-between border-t border-ligne p-2">
                            <flux:button size="sm" icon="minus" wire:click="retirer({{ $a->id }})" class="zone-tactile" aria-label="En retirer un" />
                            <span class="font-semibold tabular-nums" data-test="quantite">{{ $dansLePanier }}</span>
                            <flux:button size="sm" icon="plus" wire:click="ajouter({{ $a->id }})" class="zone-tactile" aria-label="En ajouter un" />
                        </div>
                    @endif
                </div>
            @endforeach
        </div>

        @if ($lignes->isNotEmpty())
            <section class="flex flex-col gap-3 rounded-xl border border-ligne p-4" data-cadre data-test="panier">
                <flux:heading size="lg">Mon panier</flux:heading>
                @foreach ($lignes as $l)
                    <div class="flex flex-wrap items-center justify-between gap-2" wire:key="ligne-{{ $l['article']->id }}">
                        <span>{{ $l['qte'] }} × {{ $l['article']->nom }}</span>
                        <span class="tabular-nums">{{ $m($l['qte'] * $l['article']->prix_centimes) }}</span>
                    </div>
                @endforeach
                <div class="flex flex-wrap items-center justify-between gap-2 border-t border-ligne pt-3">
                    <strong>Total</strong>
                    <strong class="tabular-nums" data-test="total">{{ $m($total) }}</strong>
                </div>
                <div class="flex flex-wrap gap-2">
                    <flux:button variant="primary" icon="shopping-cart" wire:click="commander" wire:loading.attr="disabled" :disabled="! $accessible" data-test="commander">Commander et payer {{ $m($total) }}</flux:button>
                    <flux:button wire:click="vider">Vider</flux:button>
                </div>
            </section>
        @endif
    @endif

    @if ($commandes->isNotEmpty())
        <section class="flex flex-col gap-3" data-test="mes-commandes">
            <flux:heading size="lg">Mes commandes</flux:heading>
            @foreach ($commandes as $c)
                <div class="flex flex-col gap-2 rounded-lg border border-ligne p-3" wire:key="commande-{{ $c->id }}" data-cadre data-test="commande">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <span class="text-sm text-texte-doux">{{ \App\Domaines\Amphis\Horloge::afficher($c->passee_le, 'd/m H:i') }}</span>
                        <flux:badge size="sm" data-test="statut">{{ $c->statut->libelle() }}</flux:badge>
                    </div>
                    <p>{{ $c->lignes->map(fn ($l) => $l->quantite.' × '.$l->libelle)->join(', ') }} <span class="tabular-nums text-texte-doux">({{ $m($c->montant_centimes) }})</span></p>
                    @if ($c->statut === \App\Domaines\Boutique\StatutBoutique::Planifiee)
                        <p class="font-medium" data-test="livraison">Livraison prévue le {{ $c->livraison_estimee_le->format('d/m/Y') }}, {{ $c->lieu_livraison }}.</p>
                    @elseif ($c->statut === \App\Domaines\Boutique\StatutBoutique::Annulee && $c->motif_annulation)
                        <p class="text-sm text-texte-doux">{{ $c->motif_annulation }}</p>
                    @endif
                    @if ($c->statut === \App\Domaines\Boutique\StatutBoutique::ATraiter)
                        <div>
                            <flux:button size="sm" wire:click="annuler({{ $c->id }})" wire:confirm="Annuler cette commande ? Tu seras remboursé." data-test="annuler">Annuler</flux:button>
                        </div>
                    @endif
                </div>
            @endforeach
        </section>
    @endif
</div>
