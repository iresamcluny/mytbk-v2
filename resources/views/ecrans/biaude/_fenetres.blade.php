{{-- Les fenêtres posées devant la biaude : une seule à la fois (fenetre, page-partage.js). Échap ou un appui à côté les ferme. --}}
<div class="biaude-voile" x-ref="fenetre" x-show="fenetre && fenetre !== 'menu'" x-cloak x-on:click.self="fermerLaFenetre()" data-sans-historique>
    <section class="biaude-fenetre" x-show="fenetre === 'partage'" role="dialog" aria-label="Partager" data-fenetre="partage" data-test="fenetre-partage">
        <div class="biaude-choix" role="group" aria-label="Vue">
            @foreach (['face' => 'Face', 'trois_quarts' => 'Trois-quarts', 'dos' => 'Dos', 'actuelle' => 'Vue actuelle'] as $cle => $nom)
                <button type="button" class="biaude-bouton" x-on:click="choisirLImage({ pose: '{{ $cle }}' })" x-bind:aria-pressed="partage.pose === '{{ $cle }}'" data-test="pose-{{ $cle }}">{{ $nom }}</button>
            @endforeach
        </div>
        <div class="biaude-choix" role="group" aria-label="Format">
            @foreach (['image' => 'Image', 'fond' => 'Fond d’écran'] as $cle => $nom)
                <button type="button" class="biaude-bouton" x-on:click="choisirLImage({ format: '{{ $cle }}' })" x-bind:aria-pressed="partage.format === '{{ $cle }}'" data-test="format-{{ $cle }}">{{ $nom }}</button>
            @endforeach
        </div>
        <img class="biaude-image-partagee" x-show="partage.apercu" x-bind:src="partage.apercu" alt="Aperçu de l’image à partager" data-test="image-partagee">
        <div class="flex flex-wrap gap-2">
            <flux:button variant="primary" x-on:click="enregistrerLImage()" data-test="enregistrer-image">Enregistrer l’image</flux:button>
            <flux:button x-show="saitEnvoyer" x-on:click="envoyerLImage()">Envoyer</flux:button>
            <flux:button x-show="! saitEnvoyer" x-on:click="copierLImage()">Copier l’image</flux:button>
            @if ($options['partages'])
                <flux:button x-show="! lien" x-on:click="creerLeLien()" data-test="creer-lien">Créer un lien 3D</flux:button>
            @endif
        </div>
        <div class="flex flex-wrap items-end gap-2" x-show="lien">
            <flux:input class="min-w-0 flex-1" x-bind:value="lien" readonly aria-label="Lien de ta biaude" data-test="lien" />
            <flux:button x-on:click="copierLeLien()">Copier le lien</flux:button>
        </div>
        <p class="text-sm" role="status" x-show="partage.message" x-text="partage.message" data-test="message-partage"></p>
        <flux:button variant="ghost" class="self-end" x-on:click="fermerLaFenetre()">Fermer</flux:button>
    </section>

    <section class="biaude-fenetre" x-show="fenetre === 'video'" role="dialog" aria-label="Vidéo 360°" data-fenetre="video" data-test="fenetre-video">
        <flux:heading>Vidéo 360°</flux:heading>
        <progress class="biaude-progres" max="1" x-bind:value="film.part" x-show="! film.adresse"></progress>
        <template x-if="film.adresse"><video class="biaude-image-partagee" x-bind:src="film.adresse" autoplay loop muted playsinline controls data-test="film"></video></template>
        <p class="text-sm" role="status" x-text="film.message" data-test="message-video"></p>
        <div class="flex flex-wrap justify-end gap-2">
            <flux:button variant="ghost" x-on:click="fermerLaFenetre()"><span x-text="film.adresse ? 'Fermer' : 'Arrêter'"></span></flux:button>
            <flux:button variant="primary" x-show="film.adresse" x-on:click="enregistrerLaVideo()">Enregistrer la vidéo</flux:button>
        </div>
    </section>

    @if ($options['partages'])
        <section class="biaude-fenetre" x-show="fenetre === 'depart'" role="dialog" aria-label="Préparer ma biaude" data-fenetre="depart" data-test="fenetre-depart">
            <flux:heading>Ta biaude en trois questions</flux:heading>
            <flux:input x-model="depart.buque" label="Ta buque" maxlength="30" autocomplete="off" data-test="depart-buque" />
            <flux:input x-model="depart.fams" label="Ta fam’s" maxlength="12" autocomplete="off" />
            <flux:select x-model="depart.bande" label="Ta bande" data-test="depart-bande">
                <flux:select.option value="">Je ne sais pas encore</flux:select.option>
                @foreach ($options['bandes'] as $cle => $b)
                    <flux:select.option value="{{ $cle }}">{{ $b['nom'] }}</flux:select.option>
                @endforeach
            </flux:select>
            <p class="text-sm text-texte-doux">Tout se change ensuite.</p>
            <div class="flex flex-wrap justify-end gap-2">
                <flux:button variant="ghost" x-on:click="fermerLaFenetre()" data-test="depart-plus-tard">Plus tard</flux:button>
                <flux:button x-on:click="commencer(); ouvrirLesPhotos()">Partir d’une photo</flux:button>
                <flux:button variant="primary" x-on:click="commencer(); noterBientot()" data-test="commencer">Commencer</flux:button>
            </div>
        </section>
        @include('ecrans.biaude._photo')
    @endif

    <section class="biaude-fenetre" x-show="fenetre === 'raccourcis'" role="dialog" aria-label="Raccourcis du clavier" data-fenetre="raccourcis" data-test="fenetre-raccourcis">
        <flux:heading>Raccourcis du clavier</flux:heading>
        <dl class="grid grid-cols-[auto_1fr] gap-x-4 gap-y-2 text-sm">
            @foreach (['1 à 6' => 'Changer de vue', 'E' => 'Modifier', 'R' => 'Admirer', 'Ctrl + Z' => 'Annuler', 'Ctrl + Y' => 'Rétablir', 'Échap' => 'Fermer'] as $touche => $effet)
                <dt class="font-semibold">{{ $touche }}</dt><dd>{{ $effet }}</dd>
            @endforeach
        </dl>
        <flux:button variant="ghost" class="self-end" x-on:click="fermerLaFenetre()">Fermer</flux:button>
    </section>

    <section class="biaude-fenetre" x-show="fenetre === 'avis'" role="alertdialog" aria-label="Information" data-fenetre="avis" data-test="fenetre-avis">
        <p x-text="avis"></p>
        <flux:button class="self-end" x-on:click="fermerLaFenetre()">D’accord</flux:button>
    </section>
</div>
