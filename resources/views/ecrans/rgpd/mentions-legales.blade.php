<x-layouts.page>
    <h1 class="text-2xl font-semibold tracking-tight">Mentions légales</h1>

    <div class="mt-8 flex flex-col gap-6 text-[0.9375rem] leading-relaxed">
        <section>
            <h2 class="mb-1 font-semibold">Éditeur</h2>
            <p>{{ $responsable }}, association régie par la loi du 1er juillet 1901.<br>{{ $adresse }}<br>Directeur de la publication : le président ou la présidente de l’association.<br>Contact : <a href="mailto:{{ $contact }}" class="underline">{{ $contact }}</a></p>
        </section>
        <section>
            <h2 class="mb-1 font-semibold">Hébergement</h2>
            <p>{{ $hebergeur }}.</p>
        </section>
        <section>
            <h2 class="mb-1 font-semibold">Données personnelles</h2>
            <p>Voir la page <a href="{{ route('confidentialite') }}" class="underline">Confidentialité</a>.</p>
        </section>
        <section>
            <h2 class="mb-1 font-semibold">Code source</h2>
            <p>Le code du site est public et ne contient aucune donnée réelle.</p>
        </section>
    </div>
</x-layouts.page>
