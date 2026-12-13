<div class="mx-auto flex w-full max-w-3xl flex-col gap-6">
    <flux:heading size="xl">Qveur</flux:heading>

    <section class="flex flex-col gap-1" data-test="qveur-lien">
        <flux:heading>I-Resam Qveur</flux:heading>
        <p>Sur le Qveur tu retrouves des fichiers et bien plus encore…</p>
        <p><x-lien-externe :url="$lien">Ouvrir le Qveur</x-lien-externe></p>
        @if ($motDePasse)<p>Mot de passe : <span class="font-mono" data-test="qveur-mot-de-passe">{{ $motDePasse }}</span></p>@endif
    </section>

    <section class="flex flex-col gap-1">
        <flux:heading>I-Resam Cloud</flux:heading>
        <p>Le cloud I-Resam, pour toutes les strass qui ont un compte.</p>
        <p><x-lien-externe :url="$lienCloud">Ouvrir le Cloud</x-lien-externe></p>
    </section>

    <section class="flex flex-col gap-1">
        <flux:heading>I-Resam Films</flux:heading>
        <p>Des films en tout genre.</p>
        <p><x-lien-externe :url="$lienFilms">Ouvrir I-Resam Films</x-lien-externe></p>
        @if ($filmsIdentifiant)<p>Identifiant : <span class="font-mono">{{ $filmsIdentifiant }}</span></p>@endif
        @if ($filmsMotDePasse)<p>Mot de passe : <span class="font-mono" data-test="films-mot-de-passe">{{ $filmsMotDePasse }}</span></p>@endif
    </section>

    <section class="flex flex-col gap-1">
        <flux:heading>Les polices d’écriture Trad’s</flux:heading>
        <p><a href="{{ route('qveur.police', 'clunsois') }}" class="underline">Télécharger le Clun’sois</a></p>
        <p><a href="{{ route('qveur.police', 'zagoth') }}" class="underline">Télécharger le Zagoth</a></p>
    </section>

    <section class="flex flex-col gap-1" data-test="vcards">
        <flux:heading>Les V-cards <x-info>Générées depuis l’annuaire, avec les numéros que les PG n’ont pas masqués. À importer dans ton répertoire.</x-info></flux:heading>
        @forelse ($promos as $promo)
            <p><a href="{{ route('qveur.vcard', $promo) }}" class="underline">Télécharger la V-card de la prom’s {{ $promo }}</a></p>
        @empty
            <p class="text-texte-doux">Aucune prom’s pour l’instant.</p>
        @endforelse
    </section>
</div>
