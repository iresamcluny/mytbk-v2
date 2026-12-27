<?php

namespace App\Livewire\Argent;

use App\Domaines\Argent\Entite;
use App\Domaines\Droits\MembreRole;
use App\Domaines\Droits\ModeService;
use App\Domaines\Droits\Permission;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Url;

/**
 * Les écrans du trésorier : en mode service, avec un rôle qui a la permission
 * « Trésorerie ». Le compte est celui du rôle (les deux pour un rôle lié à rien).
 */
trait RoleDeTresorier
{
    /** Le compte suivi : la valeur de l'entité, en texte pour le sélecteur. */
    #[Url(as: 'compte')]
    public string $entite = '';

    /** Revérifié à chaque action. */
    private function appartenance(): MembreRole
    {
        $appartenance = app(ModeService::class)->actif(Auth::user());
        abort_unless(
            in_array(Permission::Tresorerie->value, $appartenance?->niveau->permissions ?? [], true),
            403,
            'Passe en mode service avec un rôle de trésorerie.',
        );

        return $appartenance;
    }

    /** @return list<Entite> */
    private function entites(): array
    {
        $role = $this->appartenance()->role;
        $entite = $role->entite ?? $role->pians?->entite;

        return $entite ? [$entite] : Entite::cases();
    }

    private function entiteChoisie(): Entite
    {
        $entites = $this->entites();
        $entite = ctype_digit($this->entite) ? Entite::tryFrom((int) $this->entite) : null;

        return in_array($entite, $entites, true) ? $entite : $entites[0];
    }
}
