<x-layouts.page>
    <h1 class="text-2xl font-semibold tracking-tight">Charte MyTBK</h1>
    <p class="mt-2 text-texte-doux">Version {{ \App\Domaines\Rgpd\Charte::VERSION }}</p>
    <div class="mt-8">
        @include('ecrans.rgpd.textes.charte')
    </div>
</x-layouts.page>
