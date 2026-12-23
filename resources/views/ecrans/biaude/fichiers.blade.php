{{--
    Admin : déposer les fichiers de « Ma biaude en 3D » (modèle, images d'exemple, polices).
    Ils restent hors du dépôt public et hors du dossier public du serveur.
--}}
<div class="flex flex-col gap-6">
    <div>
        <x-bouton-retour class="max-lg:hidden" />
        <flux:heading size="xl">Biaude en 3D : fichiers</flux:heading>
        <flux:text class="mt-1">Le modèle 3D est indispensable ; le reste est facultatif. Les fichiers restent privés : seuls les PG qui voient « Ressources » les reçoivent. Taille maximum : {{ $maxMo }} Mo par fichier.</flux:text>
    </div>

    @if ($message)
        <flux:callout variant="success" icon="check-circle" data-test="message">{{ $message }}</flux:callout>
    @endif
    @if ($erreur)
        <flux:callout variant="danger" icon="exclamation-triangle" data-test="erreur">{{ $erreur }}</flux:callout>
    @endif

    <ul class="flex flex-col divide-y divide-ligne">
        @foreach ($etat as $nom => $fichier)
            @php($propriete = \Illuminate\Support\Str::camel($nom))
            <li class="flex flex-col gap-3 py-4" data-test="fichier-{{ $nom }}">
                <div class="flex flex-wrap items-baseline justify-between gap-2">
                    <flux:heading>{{ $fichier['libelle'] }}</flux:heading>
                    @if ($fichier['present'])
                        <flux:text class="text-sm">Déposé le {{ \App\Domaines\Amphis\Horloge::afficher($fichier['depose_le'], 'd/m/Y H:i') }} · {{ number_format($fichier['octets'] / 1048576, 1, ',', ' ') }} Mo</flux:text>
                    @else
                        <flux:text class="text-sm">Pas déposé{{ $nom === 'modele' ? ' : la page de la biaude ne s’affiche pas' : '' }}.</flux:text>
                    @endif
                </div>
                <div class="flex flex-wrap items-end gap-2">
                    <div class="min-w-[min(16rem,100%)] flex-1">
                        <flux:input type="file" wire:model="{{ $propriete }}" label="{{ $fichier['present'] ? 'Remplacer par' : 'Choisir le fichier' }}" data-test="envoi-{{ $nom }}" />
                    </div>
                    <flux:button wire:click="deposer('{{ $nom }}')" wire:loading.attr="disabled" wire:target="{{ $propriete }}, deposer" variant="primary" data-test="deposer-{{ $nom }}">Déposer</flux:button>
                    @if ($fichier['present'])
                        <flux:button variant="ghost" wire:click="retirer('{{ $nom }}')" data-test="retirer-{{ $nom }}">{{ $aConfirmer === $nom ? 'Confirmer' : 'Retirer' }}</flux:button>
                        @if ($aConfirmer === $nom)
                            <flux:button variant="ghost" wire:click="annulerLeRetrait" data-test="annuler-retrait-{{ $nom }}">Annuler</flux:button>
                        @endif
                    @endif
                </div>
                @error($propriete) <flux:text class="text-sm text-danger">{{ $message }}</flux:text> @enderror
            </li>
        @endforeach
    </ul>
</div>
