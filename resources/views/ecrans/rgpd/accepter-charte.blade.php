<div>
    <h1 class="text-2xl font-semibold tracking-tight">Charte MyTBK</h1>
    <p class="mt-2 text-texte-doux">
        @if ($premiereFois)
            Avant d’utiliser MyTBK, lis ces quelques règles. Deux minutes, promis.
        @else
            La charte a changé depuis ta dernière visite (version {{ \App\Domaines\Rgpd\Charte::VERSION }}). Relis-la avant de continuer.
        @endif
    </p>

    <div class="mt-8 rounded-lg border border-ligne bg-surface p-5 md:p-6">
        @include('ecrans.rgpd.textes.charte')
    </div>

    <div class="mt-6 flex flex-col-reverse gap-3 sm:flex-row sm:items-center sm:justify-between">
        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <flux:button type="submit" variant="ghost" size="sm">Se déconnecter</flux:button>
        </form>
        <flux:button variant="primary" wire:click="accepter" data-test="accepter-charte">J’ai lu et j’accepte</flux:button>
    </div>
    <p class="mt-3 text-xs text-texte-doux">Tu peux relire la charte à tout moment depuis « Mes données ». En caisse, rien ne change : tu peux être servi même sans l’avoir acceptée.</p>
</div>
