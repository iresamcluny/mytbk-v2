{{-- Provenance d'un mouvement : un point de couleur (compte Asso ou MP) et le nom
     du bar ou du service (Foy's, BB, MP…). Sans bar, on écrit le nom du compte. --}}
@props(['entite', 'libelle' => null])
<span {{ $attributes->class('inline-flex shrink-0 items-center gap-1.5 text-sm font-medium') }} data-test="pastille-compte">
    <span @class(['size-2.5 rounded-full', 'bg-asso' => $entite === \App\Domaines\Argent\Entite::Asso, 'bg-mp' => $entite === \App\Domaines\Argent\Entite::Mp]) aria-hidden="true"></span>
    {{ $libelle ?? $entite->libelle() }}
</span>
