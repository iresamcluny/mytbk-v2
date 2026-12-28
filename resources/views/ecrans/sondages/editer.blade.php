<div class="flex flex-col gap-6">
    <div>
        <x-bouton-retour />
        <flux:heading size="xl">{{ $sondage ? 'Corriger le sondage' : 'Nouveau sondage' }} <x-info tuto="creer-un-sondage" /></flux:heading>
    </div>

    @if (session('message'))
        <flux:callout variant="success" icon="check-circle" :heading="session('message')" data-test="message" />
    @endif
    @if ($erreur)
        <flux:callout variant="danger" icon="x-circle" :heading="$erreur" role="status" data-test="erreur" />
    @endif
    @if ($refuse)
        <flux:callout variant="warning" icon="exclamation-triangle" heading="Refusé par ceux qui publient" data-test="refuse">
            <flux:callout.text>{{ $refuse }}</flux:callout.text>
        </flux:callout>
    @endif

    <form wire:submit="sauver" class="flex flex-col gap-6">
        <section class="bloc">
            <flux:heading>Question</flux:heading>
            <flux:input wire:model="titre" label="Question" maxlength="150" data-test="titre" />
            <flux:textarea wire:model="description" label="Description (facultative)" rows="3" maxlength="1000" />
        </section>

        <section class="bloc">
            <flux:heading>Choix de réponse</flux:heading>
            <div class="flex flex-col gap-2">
                @foreach ($choix as $i => $libelle)
                    <div class="flex items-center gap-2" wire:key="choix-{{ $i }}">
                        <div class="min-w-0 flex-1"><flux:input wire:model="choix.{{ $i }}" :placeholder="'Choix '.($i + 1)" maxlength="150" aria-label="Choix {{ $i + 1 }}" data-test="choix" /></div>
                        <flux:button type="button" size="sm" variant="ghost" icon="x-mark" class="zone-tactile" wire:click="retirerChoix({{ $i }})" aria-label="Retirer ce choix" />
                    </div>
                @endforeach
            </div>
            <div>
                <flux:button type="button" size="sm" icon="plus" wire:click="ajouterChoix" data-test="ajouter-choix">Ajouter un choix</flux:button>
            </div>
            <flux:switch wire:model="choix_multiple" label="Plusieurs réponses possibles" />
        </section>

        <section class="bloc">
            <flux:heading>Vote</flux:heading>
            <flux:switch wire:model.live="anonyme" label="Vote anonyme" data-test="anonyme" />
            <flux:text>Anonyme : personne ne peut savoir qui a voté quoi, pas même les admins ni ceux qui publient. Public : on voit qui a voté quoi, et les PG en sont prévenus avant de voter.</flux:text>
            @unless ($anonyme)
                <flux:switch wire:model="vote_modifiable" label="On peut changer son vote jusqu’à la clôture" />
            @endunless
            <flux:switch wire:model="resultats_en_direct" label="Résultats visibles en direct (après son vote)" />
            <flux:input type="datetime-local" wire:model="cloture" label="Clôture (heure de l’asso)" data-test="cloture" />
            <flux:switch wire:model="obligatoire" label="Vote obligatoire" data-test="obligatoire" />
            <flux:text>Obligatoire : {{ (int) \App\Domaines\Reglages\Reglages::valeur('sondages.blocage_avant_cloture_minutes') }} minutes avant la clôture, un PG visé qui n’a pas voté ne peut plus consommer dans les locaux jusqu’à ce qu’il vote. Celui qui publie doit l’accepter.</flux:text>
        </section>

        <section class="bloc">
            <flux:heading>Qui est visé ?</flux:heading>
            <flux:radio.group wire:model.live="public" data-test="public">
                <flux:radio value="tous" label="Tout le monde" />
                <flux:radio value="cibles" label="Seulement…" />
            </flux:radio.group>
            @if ($public === 'cibles')
                <div class="flex flex-col gap-4" data-test="cibles">
                    <flux:checkbox.group wire:model="promos" label="Promos">
                        @foreach ($promosPossibles as $promo)
                            <flux:checkbox :value="$promo" :label="$promo" wire:key="promo-{{ $promo }}" />
                        @endforeach
                    </flux:checkbox.group>
                    <flux:checkbox.group wire:model="groupes" label="Groupes">
                        @foreach ($groupesPossibles as $g)
                            <flux:checkbox :value="$g->id" :label="$g->nom" wire:key="groupe-{{ $g->id }}" />
                        @endforeach
                    </flux:checkbox.group>
                    <flux:checkbox.group wire:model="roles" label="Rôles">
                        @foreach ($rolesPossibles as $r)
                            <flux:checkbox :value="$r->id" :label="$r->nom" wire:key="role-{{ $r->id }}" />
                        @endforeach
                    </flux:checkbox.group>
                </div>
            @endif
        </section>

        <div class="flex flex-wrap items-center gap-3">
            <flux:button type="button" variant="primary" wire:click="proposer" wire:loading.attr="disabled" data-test="proposer">Proposer à la publication</flux:button>
            <x-sauvegarde texte="Brouillon enregistré"><flux:button type="submit" wire:loading.attr="disabled" x-on:click="demander()" data-test="sauver">Enregistrer le brouillon</flux:button></x-sauvegarde>
            <flux:button :href="route('sondages.gestion')" variant="ghost" wire:navigate>Annuler</flux:button>
        </div>
    </form>
</div>
