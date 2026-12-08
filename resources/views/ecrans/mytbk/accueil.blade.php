<div class="flex flex-col gap-6">
    <flux:heading size="xl">Salut {{ $pg->prenom }} !</flux:heading>

    @if ($pg->etat === \App\Domaines\Annuaire\EtatCompte::Bloque)
        <flux:callout variant="danger" icon="lock-closed" heading="Ton compte est ZK (bloqué)">
            <flux:callout.text>{{ $pg->motif_etat }} — tu peux encore recharger. Pour le débloquer, vois le trésorier ou l’I-Resam.</flux:callout.text>
        </flux:callout>
    @endif

    <div class="grid gap-4 md:grid-cols-2">
        @forelse ($comptes as $compte)
            <flux:card>
                <flux:subheading>Compte {{ $compte['entite']->libelle() }}</flux:subheading>
                <p @class([
                    'mt-2 text-4xl font-semibold tabular-nums',
                    'text-red-600 dark:text-red-400' => $compte['solde'] < 0,
                ])>{{ \App\Domaines\Argent\Montant::formater($compte['solde']) }}</p>

                <flux:separator class="my-4" />

                @if ($compte['derniers']->isEmpty())
                    <flux:text>Aucun mouvement pour l’instant.</flux:text>
                @else
                    <ul class="divide-y divide-zinc-200 text-sm dark:divide-zinc-700">
                        @foreach ($compte['derniers'] as $m)
                            <li class="flex justify-between py-2">
                                <span>{{ $m->effectue_le->format('d/m H:i') }} · {{ $m->type->libelle() }}@if($m->motif) · {{ $m->motif }}@endif</span>
                                <span class="tabular-nums">{{ \App\Domaines\Argent\Montant::formater($m->montant_centimes) }}</span>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </flux:card>
        @empty
            <flux:callout icon="information-circle">
                <flux:callout.text>Tu n’as pas encore de compte Asso ni MP. Contacte l’I-Resam.</flux:callout.text>
            </flux:callout>
        @endforelse
    </div>

    @if ($roles->isNotEmpty())
        <flux:card>
            <flux:heading>Mode service</flux:heading>
            <flux:text class="mb-4">Les outils de tes rôles. Retour automatique au mode PG après une période d’inactivité.</flux:text>
            <form method="POST" action="{{ route('mode.service') }}" class="flex flex-wrap items-end gap-3">
                @csrf
                <flux:select name="membre_role_id" label="Rôle" class="max-w-xs">
                    @foreach ($roles as $appartenance)
                        <option value="{{ $appartenance->id }}">{{ $appartenance->role->nom }} ({{ $appartenance->niveau->nom }})</option>
                    @endforeach
                </flux:select>
                <flux:button type="submit" variant="primary">Passer en mode service</flux:button>
            </form>
        </flux:card>
    @endif
</div>
