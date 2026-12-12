{{-- Provenance d'un mouvement : un point de couleur ET le mot (Asso / MP), pour
     que la couleur ne soit jamais seule à porter l'information. --}}
@props(['entite'])
<span {{ $attributes->class('inline-flex shrink-0 items-center gap-1.5 text-sm font-medium') }} data-test="pastille-compte">
    <span @class(['size-2.5 rounded-full', 'bg-asso' => $entite === \App\Domaines\Argent\Entite::Asso, 'bg-mp' => $entite === \App\Domaines\Argent\Entite::Mp]) aria-hidden="true"></span>
    {{ $entite->libelle() }}
</span>
