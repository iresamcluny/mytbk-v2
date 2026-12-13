<div>
    @if ($bloquant)
        <flux:callout variant="danger" icon="lock-closed" heading="Tu ne peux plus consommer tant que tu n’as pas voté" data-test="rappel-bloque">
            <flux:callout.text>Sondage obligatoire : « {{ $bloquant->titre }} ». <flux:link :href="route('sondages.voir', $bloquant)" wire:navigate>Voter maintenant</flux:link></flux:callout.text>
        </flux:callout>
    @elseif ($aVoter->isNotEmpty())
        <flux:callout icon="chart-pie" :heading="$aVoter->count() > 1 ? $aVoter->count().' sondages à voter' : '1 sondage à voter'" data-test="rappel-a-voter">
            <flux:callout.text>
                @foreach ($aVoter->take(3) as $s)
                    <div class="break-words" wire:key="rappel-{{ $s->id }}">
                        <flux:link :href="route('sondages.voir', $s)" wire:navigate>{{ $s->titre }}</flux:link>
                        <span class="text-texte-doux">avant le {{ $s->afficherDate($s->cloture_le) }}{{ $s->obligatoire ? ', obligatoire' : '' }}</span>
                    </div>
                @endforeach
            </flux:callout.text>
        </flux:callout>
    @endif
</div>
