@php
    use App\Domaines\Amphis\Horloge;
    use App\Domaines\Annonces\StatutAnnonce;

    // Une ligne par annonce : titre, état, dates, puis les gestes. $enLigne, $brouillons, $finies sont des listes d'annonces.
    $quand = function ($a) {
        $parties = [];
        if ($a->planifiee()) {
            $parties[] = 'commence le '.Horloge::afficher($a->debut_le, 'd/m/Y \à H:i');
        }
        if ($a->fin_le) {
            $parties[] = ($a->fin_le->isPast() ? 'le ' : 'jusqu’au ').Horloge::afficher($a->fin_le, 'd/m/Y \à H:i');
        }

        return implode(', ', $parties);
    };
@endphp
<div class="flex flex-col gap-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <x-bouton-retour class="self-start max-lg:hidden" />
            <flux:heading size="xl">Gérer les annonces <x-info tuto="publier-une-annonce" /></flux:heading>
        </div>
        <flux:button variant="primary" icon="plus" :href="route('annonces.nouvelle')" wire:navigate data-test="nouvelle">Nouvelle annonce</flux:button>
    </div>

    @if (session('message'))
        <flux:callout variant="success" icon="check-circle" :heading="session('message')" role="status" data-test="message" />
    @endif
    @if ($erreur)
        <flux:callout variant="danger" icon="x-circle" :heading="$erreur" role="status" data-test="erreur" />
    @endif

    <section class="bloc" data-test="en-ligne">
        <flux:heading>En ligne et planifiées</flux:heading>
        <div class="divide-y divide-ligne">
            @forelse ($enLigne as $a)
                <div class="flex flex-wrap items-center gap-x-4 gap-y-2 py-3" wire:key="en-ligne-{{ $a->id }}" data-test="ligne-annonce">
                    <div class="min-w-0 flex-1 basis-56">
                        <a href="{{ route('annonces.modifier', $a) }}" class="break-words font-medium hover:underline" wire:navigate>{{ $a->titre }}</a>
                        <div class="mt-0.5 flex flex-wrap items-center gap-x-2 gap-y-1 text-sm text-texte-doux">
                            <flux:badge size="sm" :color="$a->planifiee() ? 'zinc' : 'green'">{{ $a->etatAffiche() }}</flux:badge>
                            @if ($a->importante)
                                <flux:badge size="sm" color="amber" icon="exclamation-circle">Importante</flux:badge>
                            @endif
                            @if ($quand($a))
                                <span>{{ $quand($a) }}</span>
                            @endif
                            @unless ($a->tous_les_pg)
                                <span data-test="public-vise">Pour : {{ app(\App\Domaines\Ciblage\Ciblage::class)->decrire(false, $a->cibles) }}</span>
                            @endunless
                            @if (isset($lectures[$a->id]))
                                <span data-test="lectures">lue par {{ $lectures[$a->id]['lues'] }} sur {{ $lectures[$a->id]['concernes'] }}</span>
                            @endif
                        </div>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        @if ($a->importante)
                            <flux:button size="sm" variant="ghost" wire:click="reafficher({{ $a->id }})" wire:confirm="Tous les PG reverront cette annonce à leur prochaine page. Continuer ?" data-test="reafficher">Réafficher à tous</flux:button>
                        @endif
                        <flux:button size="sm" wire:click="retirer({{ $a->id }})" data-test="retirer">Retirer</flux:button>
                    </div>
                </div>
            @empty
                <div class="py-3 text-sm text-texte-doux">Aucune annonce en ligne. Écris-en une avec « Nouvelle annonce ».</div>
            @endforelse
        </div>
    </section>

    <section class="bloc" data-test="brouillons">
        <flux:heading>Brouillons</flux:heading>
        <div class="divide-y divide-ligne">
            @forelse ($brouillons as $a)
                <div class="flex flex-wrap items-center gap-x-4 gap-y-2 py-3" wire:key="brouillon-{{ $a->id }}" data-test="ligne-annonce">
                    <div class="min-w-0 flex-1 basis-56">
                        <a href="{{ route('annonces.modifier', $a) }}" class="break-words hover:underline" wire:navigate>{{ $a->titre }}</a>
                        @if ($a->importante)
                            <flux:badge size="sm" color="amber" icon="exclamation-circle" class="ms-2">Importante</flux:badge>
                        @endif
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        <flux:button size="sm" variant="ghost" wire:click="supprimer({{ $a->id }})" wire:confirm="Supprimer ce brouillon et ses images ? C’est définitif." data-test="supprimer">Supprimer</flux:button>
                        @if ($a->importante)
                            <flux:button size="sm" variant="primary" wire:click="publier({{ $a->id }})" wire:confirm="Cette annonce importante s’affichera à chaque PG à sa prochaine page. Publier ?" data-test="publier">Publier</flux:button>
                        @else
                            <flux:button size="sm" variant="primary" wire:click="publier({{ $a->id }})" data-test="publier">Publier</flux:button>
                        @endif
                    </div>
                </div>
            @empty
                <div class="py-3 text-sm text-texte-doux">Aucun brouillon.</div>
            @endforelse
        </div>
    </section>

    <section class="bloc" data-test="finies">
        <flux:heading>Finies et retirées</flux:heading>
        <div class="divide-y divide-ligne">
            @forelse ($finies as $a)
                <div class="flex flex-wrap items-center gap-x-4 gap-y-2 py-3" wire:key="finie-{{ $a->id }}" data-test="ligne-annonce">
                    <div class="min-w-0 flex-1 basis-56">
                        <a href="{{ route('annonces.modifier', $a) }}" class="break-words hover:underline" wire:navigate>{{ $a->titre }}</a>
                        <div class="mt-0.5 text-sm text-texte-doux">
                            {{ $a->statut === StatutAnnonce::Retiree ? 'Retirée' : 'Terminée' }}@if ($quand($a)) {{ $quand($a) }}@endif
                        </div>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        <flux:button size="sm" variant="ghost" wire:click="supprimer({{ $a->id }})" wire:confirm="Supprimer cette annonce et ses images ? C’est définitif." data-test="supprimer">Supprimer</flux:button>
                        @if ($a->statut === StatutAnnonce::Retiree)
                            <flux:button size="sm" wire:click="publier({{ $a->id }})" data-test="remettre">Remettre en ligne</flux:button>
                        @endif
                    </div>
                </div>
            @empty
                <div class="py-3 text-sm text-texte-doux">Rien de fini pour l’instant.</div>
            @endforelse
        </div>
    </section>
</div>
