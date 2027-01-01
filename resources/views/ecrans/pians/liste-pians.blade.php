<div class="flex flex-col gap-6">
    <flux:heading size="xl">Bars et caisses <x-info tuto="creer-un-bar" /></flux:heading>

    <x-message-action />

    <form wire:submit="creer" class="flex flex-wrap items-end gap-3">
        <flux:input wire:model="nom" label="Nouveau bar ou service" placeholder="bb, C-vis…" />
        <flux:select wire:model="entite" label="Entité" class="max-w-32">
            <option value="1">Asso</option>
            <option value="2">MP</option>
        </flux:select>
        <flux:checkbox wire:model="aUneCaisse" label="Local avec une caisse" class="mb-2" />
        <flux:button type="submit" variant="primary">Créer</flux:button>
    </form>

    @foreach ($pians as $p)
        <flux:card class="flex flex-col gap-3" wire:key="pians-{{ $p->id }}">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div class="flex items-center gap-2">
                    <flux:heading>{{ $p->nom }}</flux:heading>
                    <flux:badge size="sm">{{ $p->entite->libelle() }}</flux:badge>
                </div>
                <div class="flex flex-wrap gap-2">
                    <flux:button size="sm" wire:click="basculerCaisse({{ $p->id }})">{{ $p->a_une_caisse ? 'Retirer de la liste des caisses' : 'Ce local a une caisse' }}</flux:button>
                    @if ($p->a_une_caisse)
                        <flux:button size="sm" icon="plus" wire:click="ajouterPoste({{ $p->id }})">Ajouter un poste</flux:button>
                    @endif
                    <flux:button size="sm" wire:click="basculerBoutique({{ $p->id }})" data-test="basculer-boutique">{{ $p->boutique ? 'Ne plus tenir l’e-boutique' : 'Tient l’e-boutique' }}</flux:button>
                    <flux:button size="sm" wire:click="basculerRepro({{ $p->id }})" data-test="basculer-repro">{{ $p->repro ? 'Ne plus vendre de Repro' : 'Vend du Repro' }}</flux:button>
                    @isset($servicesDeCommandes[$p->id])
                        <flux:badge size="sm" data-test="service-de-commandes">Prend des commandes ({{ $servicesDeCommandes[$p->id] }}-001)</flux:badge>
                        <flux:button size="sm" wire:click="desactiverCommandes({{ $p->id }})" wire:confirm="Retirer les commandes et la cuisine de {{ $p->nom }} ? L’écran public sera coupé. Les anciennes commandes sont gardées et tu pourras les réactiver." data-test="desactiver-commandes">Ne plus prendre de commandes</flux:button>
                    @else
                        <flux:button size="sm" wire:click="activerCommandes({{ $p->id }})" data-test="activer-commandes">Prend des commandes (tickets)</flux:button>
                    @endisset
                    <flux:button size="sm" variant="danger" icon="trash" wire:click="supprimer({{ $p->id }})" wire:confirm="Supprimer {{ $p->nom }} ? Sa caisse et ses outils ne s’ouvriront plus. L’historique est gardé et tu pourras le restaurer." data-test="supprimer-pians">Supprimer le bar</flux:button>
                </div>
            </div>

            @foreach ($p->caisses as $c)
                <div class="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-ligne p-3 ">
                    <div>
                        <span class="font-medium">{{ $c->nom }}</span>
                        <span class="text-sm text-texte-doux">
                            {{ $c->estEnrolee() ? 'PC enregistré le '.$c->enrolee_le->format('d/m/Y') : 'Aucun PC enregistré' }}
                            @if ($c->derniere_activite_le), vue le {{ \App\Domaines\Amphis\Horloge::afficher($c->derniere_activite_le, 'd/m H:i') }} @endif
                        </span>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        @isset($codes[$c->id])
                            <span class="font-mono text-lg">{{ $codes[$c->id] }}</span>
                            <flux:text size="sm">à taper sur le PC dans {{ route('caisse.enregistrer') }}</flux:text>
                        @else
                            <flux:button size="sm" wire:click="genererCode({{ $c->id }})">{{ $c->estEnrolee() ? 'Changer de PC' : 'Enregistrer un PC' }}</flux:button>
                        @endisset
                        @if ($c->estEnrolee())
                            <flux:button size="sm" variant="danger" wire:click="retirerPc({{ $c->id }})" wire:confirm="Le PC actuel ne pourra plus servir de caisse. Continuer ?">Retirer le PC</flux:button>
                        @endif
                        <flux:button size="sm" variant="ghost" icon="trash" wire:click="supprimerCaisse({{ $c->id }})" wire:confirm="Supprimer {{ $c->nom }} ? {{ $c->estEnrolee() ? 'Son PC ne pourra plus servir de caisse : envoie d’abord ses ventes hors ligne s’il en a. ' : '' }}Les buquages déjà faits restent." data-test="supprimer-caisse">Supprimer le poste</flux:button>
                    </div>
                </div>
            @endforeach
        </flux:card>
    @endforeach

    @if ($supprimes->isNotEmpty())
        <div class="flex flex-col gap-2">
            <flux:heading>Bars supprimés</flux:heading>
            @foreach ($supprimes as $p)
                <div class="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-ligne p-3" wire:key="supprime-{{ $p->id }}" data-test="pians-supprime">
                    <div class="flex items-center gap-2 text-texte-doux">
                        <span>{{ $p->nom }}</span>
                        <flux:badge size="sm">{{ $p->entite->libelle() }}</flux:badge>
                    </div>
                    <flux:button size="sm" wire:click="restaurer({{ $p->id }})" data-test="restaurer-pians">Restaurer</flux:button>
                </div>
            @endforeach
        </div>
    @endif
</div>
