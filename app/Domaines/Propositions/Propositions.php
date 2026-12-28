<?php

namespace App\Domaines\Propositions;

use App\Domaines\Annuaire\Pg;
use App\Domaines\Droits\Permission;
use App\Domaines\Droits\Role;
use App\Domaines\Historique\Historique;
use App\Domaines\Notifications\Avis;
use App\Domaines\Notifications\TypeNotification;
use App\Domaines\Reglages\Reglages;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * « Proposer une amélioration » : un PG écrit à iresam ou à un rôle qui a la
 * permission « Recevoir les propositions ». Le destinataire répond et classe.
 */
class Propositions
{
    public const LONGUEUR_MAXI = 2000;

    /** @return Collection<int, Role> les rôles à qui l'on peut écrire, en plus d'iresam */
    public function rolesDestinataires(): Collection
    {
        return Role::query()->with('niveaux')->where('slug', '!=', 'iresam')->orderBy('nom')->get()
            ->filter(fn (Role $r) => $r->niveaux->contains(
                fn ($n) => in_array(Permission::RecevoirPropositions->value, $n->permissions, true)
            ))->values();
    }

    public function proposer(Pg $pg, ?int $roleId, string $texte): Proposition
    {
        $texte = trim($texte);
        if ($texte === '') {
            throw new PropositionRefusee('Écris ta proposition.');
        }
        if (mb_strlen($texte) > self::LONGUEUR_MAXI) {
            throw new PropositionRefusee('Fais plus court : '.self::LONGUEUR_MAXI.' caractères au plus.');
        }
        $role = null;
        if ($roleId !== null) {
            $role = $this->rolesDestinataires()->firstWhere('id', $roleId)
                ?? throw new PropositionRefusee('Choisis un destinataire de la liste.');
        }
        $maximum = (int) Reglages::valeur('propositions.max_par_jour');
        if (Proposition::query()->where('pg_id', $pg->id)->where('created_at', '>', now()->subDay())->count() >= $maximum) {
            throw new PropositionRefusee("Tu en as déjà envoyé {$maximum} depuis hier. Reviens demain.");
        }

        $proposition = Proposition::create(['pg_id' => $pg->id, 'role_id' => $role?->id, 'texte' => $texte]);

        foreach ($this->lecteurs($role)->where('id', '!=', $pg->id) as $lecteur) {
            $lecteur->notify(new Avis(TypeNotification::Compte, 'Nouvelle proposition', 'Une proposition d’amélioration t’attend.', route('propositions')));
        }

        return $proposition;
    }

    /** @return Collection<int, Pg> ceux qui lisent ce qui est adressé à ce rôle (null = iresam) */
    private function lecteurs(?Role $role): Collection
    {
        $membres = $role
            ? $role->membres()->with(['pg', 'niveau'])->get()
                ->filter(fn ($m) => in_array(Permission::RecevoirPropositions->value, $m->niveau->permissions, true))
            : Role::query()->where('slug', 'iresam')->first()?->membres()->with('pg')->get() ?? collect();

        return $membres->pluck('pg')->filter()->unique('id')->values();
    }

    /** @return list<int> les rôles dont ce PG lit les propositions */
    private function rolesLus(Pg $pg): array
    {
        return $pg->tousSesRoles()
            ->filter(fn ($m) => in_array(Permission::RecevoirPropositions->value, $m->niveau->permissions, true))
            ->pluck('role_id')->unique()->values()->all();
    }

    public function peutRecevoir(Pg $pg): bool
    {
        return $pg->estAdminIresam() || $this->rolesLus($pg) !== [];
    }

    /** Les propositions que ce PG peut lire : celles de ses rôles, et celles d'iresam pour un admin. */
    public function recues(Pg $pg): Builder
    {
        $roles = $this->rolesLus($pg);
        $admin = $pg->estAdminIresam();

        return Proposition::query()->where(function (Builder $q) use ($roles, $admin) {
            $q->whereIn('role_id', $roles);
            if ($admin) {
                $q->orWhereNull('role_id');
            }
        });
    }

    /**
     * Répondre (facultatif) et classer. L'auteur est prévenu.
     *
     * @throws PropositionRefusee déjà traitée (deux personnes lisent les mêmes)
     */
    public function traiter(Pg $par, int $propositionId, ?string $reponse): void
    {
        $proposition = $this->recues($par)->findOrFail($propositionId);
        if ($proposition->traitee_le !== null) {
            throw new PropositionRefusee('Cette proposition vient d’être traitée par quelqu’un d’autre : ta réponse n’est pas partie.');
        }
        $reponse = trim((string) $reponse);

        $proposition->update([
            'reponse' => $reponse === '' ? null : mb_substr($reponse, 0, self::LONGUEUR_MAXI),
            'traitee_le' => now(),
            'traitee_par_pg_id' => $par->id,
        ]);
        Historique::noter('proposition.traitee', $proposition, [], $par->id);

        $proposition->auteur->notify(new Avis(TypeNotification::Compte, 'Proposition traitée', $reponse === '' ? 'Ta proposition a été lue et classée.' : 'Une réponse t’attend.', route('propositions')));
    }
}
