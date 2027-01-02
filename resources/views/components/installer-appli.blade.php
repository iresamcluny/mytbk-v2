{{--
    « Installer l'appli » : MyTBK sur l'écran d'accueil (Android, iPhone) ou
    dans le menu Démarrer (Windows). Le bouton n'apparaît que si le navigateur
    sait installer ; sur iPhone, on explique le geste (Partager, puis « Sur
    l'écran d'accueil »). Logique : resources/js/appli.js.
--}}
<div x-data="installerAppli" data-test="installer-appli" class="flex flex-col gap-3">
    <flux:heading>Appli MyTBK <x-info tuto="installer-l-appli">MyTBK s’installe comme une appli : une icône sur ton téléphone ou ton PC, en plein écran, sans rien télécharger dans un store. Elle se met à jour toute seule. Dans l’appli, tire la page vers le bas pour l’actualiser.</x-info></flux:heading>

    <p x-show="etat === 'installee'" x-cloak class="text-sm text-texte-doux">Tu utilises déjà l’appli MyTBK.</p>

    <div x-show="etat === 'bouton'" x-cloak>
        <flux:button icon="arrow-down-tray" x-on:click="installer()" data-test="bouton-installer">Installer l’appli</flux:button>
    </div>

    <ol x-show="etat === 'iphone'" x-cloak class="texte-lu list-decimal ps-5 text-sm">
        <li>Ouvre MyTBK dans Safari.</li>
        <li>Touche <strong>Partager</strong> (le carré avec une flèche vers le haut).</li>
        <li>Choisis <strong>Sur l’écran d’accueil</strong>, puis <strong>Ajouter</strong>.</li>
    </ol>
    <flux:link x-show="etat === 'iphone'" x-cloak :href="route('aide.installer')" wire:navigate class="text-sm">Voir les étapes en images</flux:link>

    <p x-show="etat === 'autre'" class="text-sm text-texte-doux">Sur Android, ouvre MyTBK dans Chrome, puis menu ⋮ › <strong>Installer l’appli</strong> (ou « Ajouter à l’écran d’accueil »). Sur PC, clique sur l’icône d’installation dans la barre d’adresse d’Edge ou de Chrome.</p>
</div>
