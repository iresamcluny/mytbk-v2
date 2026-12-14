{{-- Les annonces en ligne, l'une sous l'autre. $annonces : Collection<Annonce>. --}}
@foreach ($annonces as $annonce)
    <x-annonce
        wire:key="annonce-{{ $annonce->id }}"
        :titre="$annonce->titre"
        :html="$annonce->texteHtml()"
        :images="$annonce->images->map->pourAffichage()->all()"
        :importante="$annonce->importante"
        :date="'Publiée le '.\App\Domaines\Amphis\Horloge::afficher($annonce->debut_le ?? $annonce->publiee_le, 'd/m/Y').($annonce->fin_le ? ', jusqu’au '.\App\Domaines\Amphis\Horloge::afficher($annonce->fin_le, 'd/m/Y') : '')"
    />
@endforeach
