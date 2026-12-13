<div class="mx-auto flex w-full max-w-3xl flex-col gap-6">
    <flux:heading size="xl">Tuysse</flux:heading>

    <section class="flex flex-col gap-1" data-test="tuysse-lien">
        <flux:heading>La Tuysse</flux:heading>
        <p><x-lien-externe :url="$lien">Ouvrir la Tuysse</x-lien-externe></p>
        @if ($motDePasse)<p>Mot de passe : <span class="font-mono" data-test="tuysse-mot-de-passe">{{ $motDePasse }}</span></p>@endif
    </section>

    <section class="flex flex-col gap-1">
        <flux:heading>Règles</flux:heading>
        <p>C’est complètement barre en birse !</p>
        <p>Ça aide, mais ça ne remplace pas la birse.</p>
    </section>

    <section class="flex flex-col gap-2">
        <flux:heading>Récolte des Tuysses</flux:heading>
        <p>Il ne faut pas que l’actualisation des tuysses s’arrête ! C’est important que ça se fasse en première an’s comme en deuxième, pour le semestre suivant ou les prom’s d’après !</p>
        <p class="font-medium">Les Zt Tuysses ne peuvent rien faire sans vous, pour cela :</p>
        <ul class="list-disc ps-5">
            <li>Si vous avez une bonne note, demandez votre copie de F’cez la</li>
            <li>Prenez en photo les sujets de tests</li>
            <li>Si c’est un rendu (exposé, TP ou autre), c’est pareil</li>
        </ul>
        <p class="font-medium">Pour envoyer vos tuysses, FC les documents :</p>
        <ul class="list-disc ps-5">
            @if ($contact)<li data-test="tuysse-contact">{{ $contact }}</li>@endif
            @if (is_string($lienDrive) && str_starts_with($lienDrive, 'https://'))<li>Ou sur le drive : <x-lien-externe :url="$lienDrive">lien vers le drive</x-lien-externe></li>@endif
        </ul>
    </section>
</div>
