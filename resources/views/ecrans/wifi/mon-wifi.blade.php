@php
    $heure = fn ($instant) => \App\Domaines\Amphis\Horloge::afficher($instant, 'd/m à H:i');
    $volume = function (float $octets) {
        foreach (['o', 'Ko', 'Mo', 'Go'] as $unite) {
            if ($octets < 1000) {
                return number_format($octets, $unite === 'o' ? 0 : 1, ',', ' ').' '.$unite;
            }
            $octets /= 1000;
        }

        return number_format($octets, 1, ',', ' ').' To';
    };
    $debit = fn (float $bits) => number_format($bits / 1_000_000, 1, ',', ' ').' Mbit/s';
    $etats = ['no_known_restriction' => 'Actif', 'blocked' => 'Suspendu', 'expired' => 'Expiré', 'missing' => 'Compte introuvable'];
@endphp
<div class="flex flex-col gap-6">
    <div>
        <x-bouton-retour class="max-lg:hidden" />
        <flux:heading size="xl">Mon Wi-Fi</flux:heading>
    </div>

    <x-message-action />

    @if (! $compte)
        <form wire:submit="associer" class="flex max-w-md flex-col gap-3" data-test="associer">
            <flux:heading>Associer mon compte Wi-Fi</flux:heading>
            <flux:text>Ce sont tes identifiants Wi-Fi IRESAM, pas ceux de MyTBK. Le mot de passe n’est pas gardé.</flux:text>
            <flux:input wire:model="identifiant" label="Identifiant Wi-Fi" autocomplete="off" maxlength="253" required />
            <flux:input wire:model="motDePasse" type="password" label="Mot de passe Wi-Fi" autocomplete="off" maxlength="1024" required viewable />
            <flux:button type="submit" variant="primary">Associer</flux:button>
        </form>
    @else
        <section class="flex flex-col gap-2" data-test="acces">
            <flux:heading>Mon accès</flux:heading>
            <flux:text class="texte-lu">Compte <strong class="break-all">{{ $compte->identifiant }}</strong></flux:text>
            @if ($indisponible)
                <flux:callout icon="exclamation-triangle" variant="warning" text="Le serveur Wi-Fi ne répond pas. Réessaie plus tard." data-test="indisponible" />
            @else
                <flux:text class="texte-lu">
                    État : <strong @class(['text-danger' => $etat['etat'] !== 'no_known_restriction']) data-test="etat">{{ $etats[$etat['etat']] ?? 'À vérifier' }}</strong>
                    @if ($etat['expire_le'])
                        · jusqu’au {{ $heure($etat['expire_le']) }}
                    @endif
                </flux:text>
                <flux:text class="texte-lu">Appareils connectés : <strong class="tabular-nums">{{ $etat['connexions'] }}@if ($etat['limite']) sur {{ $etat['limite'] }} permis @endif</strong></flux:text>
                <flux:text class="texte-lu">Ce mois-ci : <strong class="tabular-nums">{{ $volume($etat['recu']) }}</strong> reçus, <strong class="tabular-nums">{{ $volume($etat['envoye']) }}</strong> envoyés</flux:text>
                @if ($etat['dernier_refus'])
                    <flux:text>Dernière connexion refusée le {{ $heure($etat['dernier_refus']) }}.</flux:text>
                @endif
                @if ($etat['etat'] !== 'no_known_restriction')
                    <flux:text class="text-danger">Vois avec IRESAM pour faire vérifier ton compte.</flux:text>
                @endif
            @endif
        </section>

        @if ($etat)
            <section class="flex flex-col gap-3" data-test="appareils">
                <flux:heading>Mes appareils</flux:heading>
                @forelse ($etat['appareils'] as $appareil)
                    <form wire:key="appareil-{{ $appareil['empreinte'] }}" wire:submit="nommer('{{ $appareil['empreinte'] }}')" class="flex flex-col gap-1">
                        <flux:text class="texte-lu break-all">
                            <strong>{{ $appareil['nom'] ?? $appareil['mac'] }}</strong>
                            @if ($appareil['connecte'])
                                · connecté
                            @elseif ($appareil['vu_le'])
                                · vu le {{ $heure($appareil['vu_le']) }}
                            @endif
                        </flux:text>
                        <div class="flex max-w-md flex-wrap items-center gap-2">
                            <div class="min-w-[min(12rem,100%)] flex-1">
                                <flux:input size="sm" wire:model="noms.{{ $appareil['empreinte'] }}" maxlength="40" placeholder="Nom (ex. mon téléphone)" aria-label="Nom de l’appareil {{ $appareil['mac'] }}" />
                            </div>
                            <flux:button size="sm" type="submit">Enregistrer</flux:button>
                        </div>
                    </form>
                @empty
                    <flux:text>Aucun appareil vu ce mois-ci.</flux:text>
                @endforelse
            </section>
        @endif

        <div>
            <flux:button size="sm" variant="ghost" wire:click="dissocier" wire:confirm="Dissocier ce compte Wi-Fi ? Les noms de tes appareils seront effacés. Ton accès Wi-Fi ne change pas." data-test="dissocier">Dissocier mon compte Wi-Fi</flux:button>
        </div>
    @endif

    <section class="flex flex-col gap-2" data-test="reseau">
        <flux:heading>Le réseau en ce moment</flux:heading>
        @if ($mesures['appareils'] !== null)
            <flux:text class="texte-lu">Appareils connectés au Wi-Fi : <strong class="tabular-nums" data-test="appareils-connectes">{{ $mesures['appareils'] }}</strong></flux:text>
            @foreach ($mesures['reseaux'] as $nom => $nombre)
                <flux:text class="texte-lu break-all">{{ $nom }} : <strong class="tabular-nums">{{ $nombre }}</strong></flux:text>
            @endforeach
        @endif
        @if ($mesures['recu_bps'] !== null)
            <flux:text class="texte-lu">Débit Internet : <strong class="tabular-nums">{{ $debit($mesures['recu_bps']) }}</strong> reçus, <strong class="tabular-nums">{{ $debit($mesures['envoye_bps']) }}</strong> envoyés</flux:text>
        @endif
        @if ($reseau)
            <flux:text class="texte-lu">Comptes personnels connectés : <strong class="tabular-nums">{{ $reseau['comptes'] }}</strong></flux:text>
        @endif
        @if (! $reseau && $mesures['appareils'] === null && $mesures['recu_bps'] === null)
            <flux:text>Chiffres indisponibles pour l’instant.</flux:text>
        @elseif ($mesures['releve_le'] ?? $reseau['releve_le'] ?? null)
            <flux:text>Relevé du {{ $heure($mesures['releve_le'] ?? $reseau['releve_le']) }}</flux:text>
        @endif
    </section>
</div>
