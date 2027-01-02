{{-- Tuto « Installer l'appli ». L'état (installée, bouton, iPhone, autre) vient de resources/js/appli.js. --}}
<div x-data="installerAppli" class="mx-auto flex w-full max-w-xl flex-col gap-8">
    <div class="flex flex-col gap-2">
        <x-bouton-retour class="self-start max-lg:hidden" />
        <flux:heading size="xl">Installer l’appli</flux:heading>
        <p class="text-texte-doux">MyTBK sur ton écran d’accueil, en plein écran. Rien à télécharger dans un store.</p>
        <p x-show="etat === 'installee'" x-cloak class="text-texte">Tu utilises déjà l’appli MyTBK.</p>
        <div x-show="etat === 'bouton'" x-cloak>
            <flux:button variant="primary" icon="arrow-down-tray" x-on:click="installer()" data-test="installer-maintenant">Installer l’appli</flux:button>
        </div>
    </div>

    {{-- Inutile quand le navigateur sait installer tout seul (Android, PC) : le bouton suffit. --}}
    <section x-show="etat !== 'bouton'" class="flex flex-col gap-4" data-test="installer-iphone">
        <flux:heading>Sur iPhone</flux:heading>
        <ol class="flex list-decimal flex-col gap-6 ps-5">
            @foreach ($etapesIphone as $etape)
                <li>
                    <p>{{ $etape['texte'] }}</p>
                    <img src="{{ asset('images/installer/'.$etape['image']) }}" alt="{{ $etape['description'] }}" width="720" height="{{ $etape['hauteur'] }}" class="mt-3 h-auto w-full max-w-sm rounded-lg border border-ligne">
                </li>
            @endforeach
            <li>Touche « Ajouter » en haut à droite. L’icône MyTBK est sur ton écran d’accueil.</li>
        </ol>
    </section>

    <section class="flex flex-col gap-4" data-test="installer-android">
        <flux:heading>Sur Android</flux:heading>
        <ol class="flex list-decimal flex-col gap-2 ps-5">
            <li>Ouvre MyTBK dans Chrome.</li>
            <li>Touche le menu ⋮ en haut à droite.</li>
            <li>Touche « Installer l’appli » ou « Ajouter à l’écran d’accueil ».</li>
        </ol>
    </section>
</div>
