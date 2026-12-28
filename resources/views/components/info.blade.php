{{-- Petite bulle « i » : explique en deux phrases ce que fait une fonction, sans
     alourdir l'écran. Un clic ouvre, un clic ailleurs, Échap ou un défilement ferme.
     La bulle s'ouvre sous le « i », ou au-dessus s'il n'y a pas la place en bas, et
     passe devant tout le reste de la page (attribut `popover`, style `.bulle-info` d'app.css).
     Sur téléphone elle prend la largeur de l'écran (marge de 1 rem) au lieu de dépasser.
     Usage : <flux:heading>Titre <x-info>Explication courte.</x-info></flux:heading>

     Avec `tuto` : la bulle propose aussi le tuto en PDF de ce parcours (clé du
     catalogue, voir App\Domaines\Aide\Tutos). Sans texte, elle affiche le résumé du tuto.
     Usage : <flux:heading size="xl">Stock <x-info tuto="rentrer-du-stock" /></flux:heading> --}}
@props(['droite' => false, 'tuto' => null])
{{-- Le tuto n'est proposé qu'à ceux qui le voient sur la page Aide (leurs rôles). --}}
@php($lesTutos = app(\App\Domaines\Aide\Tutos::class))
@php($leTuto = $tuto && auth()->user() && $lesTutos->visiblePar(auth()->user(), $tuto) ? $lesTutos->trouver($tuto) : null)
{{-- Une bulle sans texte dont le tuto n'existe pas (encore) n'aurait rien à dire : on ne l'affiche pas. --}}
@if ($leTuto || $slot->isNotEmpty())
<span
    x-data="{
        ouvert: false,
        placer() {
            const b = this.$refs.bouton.getBoundingClientRect();
            const bulle = this.$refs.bulle;
            const marge = 16;
            // Téléphone : toute la largeur. Ailleurs : calée sur le « i », sans sortir de l'écran.
            const etroit = window.innerWidth < 640;
            bulle.style.width = etroit ? (window.innerWidth - 2 * marge) + 'px' : '';
            const largeur = bulle.offsetWidth;
            const voulu = this.$el.dataset.droite ? b.right - largeur : b.left;
            bulle.style.left = (etroit ? marge : Math.max(marge, Math.min(voulu, window.innerWidth - largeur - marge))) + 'px';
            const hauteur = bulle.offsetHeight;
            const dessus = b.bottom + hauteur + marge > window.innerHeight && b.top - hauteur - marge > 0;
            bulle.style.top = (dessus ? b.top - hauteur - 8 : b.bottom + 8) + 'px';
        },
        ouvrir() {
            this.ouvert = true;
            const bulle = this.$refs.bulle;
            // La classe sert aux navigateurs sans popover (iPhone avant iOS 17) : Flux y ajoute
            // un faux showPopover(), que la règle CSS « :popover-open » ne voit pas.
            bulle.classList.add('ouverte');
            bulle.showPopover?.();
            this.placer();
        },
        fermer() {
            if (! this.ouvert) return;
            this.ouvert = false;
            const bulle = this.$refs.bulle;
            bulle.classList.remove('ouverte');
            bulle.hidePopover?.();
        },
        basculer() {
            this.ouvert ? this.fermer() : this.ouvrir();
        },
    }"
    x-on:keydown.escape.window="fermer()"
    x-on:click.outside="fermer()"
    x-on:scroll.window.capture.passive="fermer()"
    x-on:resize.window.passive="fermer()"
    class="inline-flex align-middle"
    data-test="info"
    @if ($droite) data-droite="1" @endif
>
    <button
        type="button"
        x-ref="bouton"
        x-on:click="basculer()"
        x-bind:aria-expanded="ouvert"
        aria-label="Explication"
        class="zone-tactile inline-flex size-5 items-center justify-center rounded-full border border-repere text-xs font-semibold text-repere transition hover:bg-surface-2"
    >i</button>
    {{-- `popover` : le navigateur affiche la bulle devant toute la page (texte qui
         suit, barre de recherche collée, fenêtre ouverte), quel que soit l'endroit du « i ». --}}
    <span
        x-ref="bulle"
        popover="manual"
        role="note"
        data-test="info-bulle"
        class="bulle-info w-64 rounded-panneau border border-ligne bg-surface p-3 text-left text-sm font-normal leading-snug text-texte shadow-flottant"
    >{{ $slot->isEmpty() ? ($leTuto['resume'] ?? '') : $slot }}@if ($leTuto)
            <a href="{{ route('aide.tuto', $leTuto['cle']) }}" class="mt-2 flex items-center gap-2 font-semibold text-repere underline-offset-2 hover:underline" data-test="info-tuto" data-stat="tuto:{{ $leTuto['cle'] }}">
                <flux:icon.arrow-down-tray variant="micro" class="shrink-0" />
                <span>Le tuto en PDF : {{ $leTuto['titre'] }}</span>
            </a>
        @endif</span>
</span>
@endif
