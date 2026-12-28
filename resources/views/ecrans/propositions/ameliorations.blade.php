<div class="flex flex-col gap-6">
    <flux:heading size="xl">Proposer une amélioration</flux:heading>

    @if (session('message'))
        <flux:callout variant="success" icon="check-circle">{{ session('message') }}</flux:callout>
    @endif

    <form wire:submit="envoyer" class="flex max-w-xl flex-col gap-4">
        <flux:select wire:model="destinataire" label="À qui ?" data-test="destinataire">
            <flux:select.option value="">{{ \App\Domaines\Propositions\Proposition::IRESAM }}</flux:select.option>
            @foreach ($roles as $role)
                <flux:select.option value="{{ $role->id }}">{{ $role->nom }}</flux:select.option>
            @endforeach
        </flux:select>
        <flux:textarea wire:model="texte" label="Ta proposition" rows="4" :maxlength="\App\Domaines\Propositions\Propositions::LONGUEUR_MAXI" data-test="texte" />
        @if ($erreur)
            <p class="text-sm text-danger" role="alert">{{ $erreur }}</p>
        @endif
        <flux:button type="submit" variant="primary" class="self-start" data-test="envoyer">Envoyer</flux:button>
    </form>

    @if ($recues !== null)
        <section class="bloc flex flex-col gap-4" data-test="recues">
            <flux:heading size="lg">Reçues</flux:heading>
            @if ($erreurReception)
                <p class="text-sm text-danger" role="alert" data-test="erreur-reception">{{ $erreurReception }}</p>
            @endif
            @forelse ($recues as $p)
                <article class="flex flex-col gap-2 border-b border-ligne pb-4" wire:key="recue-{{ $p->id }}">
                    <p class="text-sm text-texte-doux">De {{ $p->auteur->nomAffiche() }} à {{ $p->destinataire() }}, le {{ \App\Domaines\Amphis\Horloge::afficher($p->created_at, 'd/m') }}</p>
                    <p class="texte-lu whitespace-pre-line break-words">{{ $p->texte }}</p>
                    @if ($p->traitee_le)
                        <p class="text-sm text-texte-doux">Traitée{{ $p->reponse ? ' : '.$p->reponse : '' }}</p>
                    @else
                        <flux:textarea wire:model="reponses.{{ $p->id }}" label="Réponse (facultative)" rows="2" />
                        <flux:button class="self-start" wire:click="traiter({{ $p->id }})" wire:loading.attr="disabled" data-test="traiter">Marquer comme traitée</flux:button>
                    @endif
                </article>
            @empty
                <flux:text>Rien pour l’instant.</flux:text>
            @endforelse
        </section>
    @endif

    <section class="bloc flex flex-col gap-4">
        <flux:heading size="lg">Mes propositions</flux:heading>
        @forelse ($miennes as $p)
            <article class="flex flex-col gap-1 border-b border-ligne pb-3" wire:key="mienne-{{ $p->id }}">
                <p class="text-sm text-texte-doux">À {{ $p->destinataire() }}, le {{ \App\Domaines\Amphis\Horloge::afficher($p->created_at, 'd/m') }}. {{ $p->traitee_le ? 'Traitée.' : 'En attente.' }}</p>
                <p class="whitespace-pre-line break-words">{{ $p->texte }}</p>
                @if ($p->reponse)
                    <p class="whitespace-pre-line break-words text-sm">Réponse : {{ $p->reponse }}</p>
                @endif
            </article>
        @empty
            <flux:text>Tu n’as encore rien proposé.</flux:text>
        @endforelse
    </section>
</div>
