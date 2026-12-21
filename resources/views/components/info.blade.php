{{-- Petite bulle « i » : explique en deux phrases ce que fait une fonction, sans
     alourdir l'écran. Un clic ouvre, un clic ailleurs, Échap ou un défilement ferme.
     La bulle s'ouvre sous le « i », ou au-dessus s'il n'y a pas la place en bas.
     Sur téléphone elle prend la largeur de l'écran (marge de 1 rem) au lieu de dépasser.
     Usage : <flux:heading>Titre <x-info>Explication courte.</x-info></flux:heading>

     Avec `tuto` : la bulle propose aussi le tuto en PDF de ce parcours (clé du
     catalogue, voir App\Domaines\Aide\Tutos). Sans texte, elle affiche le résumé du tuto.
     Usage : <flux:heading size="xl">Stock <x-info tuto="rentrer-du-stock" /></flux:heading> --}}
@props(['droite' => false, 'tuto' => null])
@php($leTuto = $tuto ? app(\App\Domaines\Aide\Tutos::class)->trouver($tuto) : null)
{{-- Une bulle sans texte dont le tuto n'existe pas (encore) n'aurait rien à dire : on ne l'affiche pas. --}}
@if ($leTuto || $slot->isNotEmpty())
<span
    x-data="{
        ouvert: false,
        dessus: false,
        placer() {
            const b = this.$refs.bouton.getBoundingClientRect();
            const hauteur = this.$refs.bulle.offsetHeight;
            this.dessus = b.bottom + hauteur + 16 > window.innerHeight && b.top - hauteur - 16 > 0;
            // Téléphone : la bulle est fixe, on la place nous-mêmes.
            this.$refs.bulle.style.top = window.innerWidth < 640
                ? (this.dessus ? b.top - hauteur - 8 : b.bottom + 8) + 'px'
                : '';
        },
        basculer() {
            this.ouvert = ! this.ouvert;
            if (this.ouvert) this.$nextTick(() => this.placer());
        },
    }"
    x-on:keydown.escape.window="ouvert = false"
    x-on:click.outside="ouvert = false"
    x-on:scroll.window.passive="ouvert = false"
    class="relative inline-flex align-middle"
    data-test="info"
>
    <button
        type="button"
        x-ref="bouton"
        x-on:click="basculer()"
        x-bind:aria-expanded="ouvert"
        aria-label="{{ $leTuto ? 'Explication et tuto' : 'Explication' }}"
        class="zone-tactile inline-flex size-5 items-center justify-center rounded-full border border-repere text-xs font-semibold text-repere transition hover:bg-surface-2"
    >i</button>
    <span
        x-ref="bulle"
        x-show="ouvert"
        x-cloak
        x-transition.opacity.duration.100ms
        role="note"
        x-bind:class="dessus ? 'sm:bottom-full sm:top-auto sm:mb-2 sm:mt-0' : ''"
        @class([
            'absolute top-full z-30 mt-2 w-64 rounded-panneau border border-ligne bg-surface p-3 text-left text-sm font-normal leading-snug text-texte shadow-flottant max-sm:fixed max-sm:inset-x-4 max-sm:w-auto',
            'right-0' => $droite,
            'left-0' => ! $droite,
        ])
    >{{ $slot->isEmpty() ? ($leTuto['resume'] ?? '') : $slot }}@if ($leTuto)
        <a href="{{ route('aide.tuto', $leTuto['cle']) }}" class="mt-2 flex items-center gap-2 font-semibold text-repere underline-offset-2 hover:underline" data-test="info-tuto" data-stat="tuto:{{ $leTuto['cle'] }}">
            <flux:icon.arrow-down-tray variant="micro" class="shrink-0" />
            <span>Le tuto en PDF : {{ $leTuto['titre'] }}</span>
        </a>
    @endif</span>
</span>
@endif
