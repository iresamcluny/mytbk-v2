<div class="texte-lu mx-auto flex w-full max-w-3xl flex-col gap-8">
    <flux:heading size="xl">Ressources</flux:heading>

    {{-- Le mot de passe avant le lien : on copie, on ouvre, on colle. --}}
    <section class="bloc" data-test="qveur-lien">
        <flux:heading>Qveur</flux:heading>
        <x-a-copier libelle="Mot de passe" :valeur="$motDePasse" test="qveur-mot-de-passe" />
        <x-lien-externe bouton :url="$lien">Ouvrir le Qveur</x-lien-externe>
    </section>

    <section class="bloc">
        <flux:heading>Films</flux:heading>
        <x-a-copier libelle="Identifiant" :valeur="$filmsIdentifiant" test="films-identifiant" />
        <x-a-copier libelle="Mot de passe" :valeur="$filmsMotDePasse" test="films-mot-de-passe" />
        <x-lien-externe bouton :url="$lienFilms">Ouvrir Films</x-lien-externe>
    </section>

    <section class="bloc">
        <flux:heading>Cloud</flux:heading>
        <p>Pour les strass qui ont un compte.</p>
        <x-lien-externe bouton :url="$lienCloud">Ouvrir le Cloud</x-lien-externe>
    </section>

    <section class="bloc">
        <flux:heading>Biaude</flux:heading>
        <a href="{{ route('qveur.biaude') }}" class="lien-action" wire:navigate data-test="lien-biaude">Personnaliser ma biaude en 3D<flux:icon.chevron-right class="size-5 shrink-0" /></a>
        @if (\App\Domaines\Reglages\Modules::actif(\App\Domaines\Reglages\Modules::ZAGRISOSCOPE))
            <a href="{{ route('qveur.zagrisoscope') }}" class="lien-action" wire:navigate data-test="lien-zagrisoscope">Zagrisoscope : voir les biaudes des autres<flux:icon.chevron-right class="size-5 shrink-0" /></a>
        @endif
        <p class="text-xs text-texte-doux" data-test="credit-biaude">Leone 133 Cl225</p>
    </section>

    <section class="bloc">
        <flux:heading>Signature gadz</flux:heading>
        <a href="{{ route('qveur.signature') }}" class="lien-action" wire:navigate data-test="lien-signature">Créer ma signature gadz (SVG, PNG, PDF)<flux:icon.chevron-right class="size-5 shrink-0" /></a>
        <p class="text-xs text-texte-doux" data-test="credit-signature">Echo 151 Cl225</p>
    </section>

    <section class="bloc">
        <flux:heading>Polices Trad’s</flux:heading>
        <a href="{{ route('qveur.police', 'clunsois') }}" class="lien-action">Télécharger le Clun’sois<flux:icon.arrow-down-tray class="size-5 shrink-0" /></a>
        <a href="{{ route('qveur.police', 'zagoth') }}" class="lien-action">Télécharger le Zagoth<flux:icon.arrow-down-tray class="size-5 shrink-0" /></a>
    </section>
</div>
