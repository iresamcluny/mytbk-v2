{{--
    Un outil du mode service : une ligne cliquable (icône, libellé, flèche).
    `principal` : l'outil qu'on ouvre le plus (la caisse, la prise de commande,
    la cuisine), en dégradé I-Resam plein ; les autres ont le cadre en dégradé
    des liens d'action (.lien-action). Styles dans app.css.
    Usage : <x-lien-outil :route="route('service.stock')" icone="archive-box" libelle="Stock" test="ouvrir-stock" />
--}}
@props(['route', 'icone', 'libelle', 'test', 'principal' => false])
<a href="{{ $route }}" wire:navigate {{ $attributes->class(['lien-action', 'lien-action-principal' => $principal]) }} data-test="{{ $test }}">
    <span class="flex min-w-0 items-center gap-3">
        <flux:icon :name="$icone" class="size-6 shrink-0" />
        <span class="min-w-0 break-words">{{ $libelle }}</span>
    </span>
    <flux:icon.chevron-right class="size-5 shrink-0" />
</a>
