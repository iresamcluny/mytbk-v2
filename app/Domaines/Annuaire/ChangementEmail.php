<?php

namespace App\Domaines\Annuaire;

use App\Domaines\Historique\Historique;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * Un PG change l'adresse mail de son compte (Mon compte).
 *
 * Trois protections : il redonne son mot de passe, la nouvelle adresse doit
 * être confirmée par un lien reçu à cette adresse (l'ancienne reste valable
 * d'ici là), et l'ancienne adresse est prévenue à la demande puis au
 * changement. Le jeton n'est gardé que sous forme d'empreinte.
 *
 * @property int $pg_id
 * @property string $nouvel_email
 * @property Carbon $expire_le
 */
class ChangementEmail extends Model
{
    protected $table = 'changements_email';

    protected $fillable = ['pg_id', 'nouvel_email', 'jeton_hash', 'expire_le'];

    protected function casts(): array
    {
        return ['expire_le' => 'datetime'];
    }

    /** Durée de validité du lien, en minutes (réglage Laravel des liens de vérification). */
    public static function dureeMinutes(): int
    {
        return (int) config('auth.verification.expire', 60);
    }

    public function enAttente(Pg $pg): ?self
    {
        return self::query()->where('pg_id', $pg->id)->where('expire_le', '>', now())->first();
    }

    /** Envoie le lien de confirmation à la nouvelle adresse. L'adresse du compte ne change pas encore. */
    public function demander(Pg $pg, string $motDePasse, string $nouvelEmail): void
    {
        $cle = 'changement-email:'.$pg->id;
        if (RateLimiter::tooManyAttempts($cle, 5)) {
            throw new ChangementEmailRefuse('Trop d’essais. Réessaie dans une heure.');
        }
        RateLimiter::hit($cle, 3600);

        if (! Hash::check($motDePasse, (string) $pg->password)) {
            throw new ChangementEmailRefuse('Mot de passe incorrect.');
        }

        $email = Str::lower(trim($nouvelEmail));
        if (! filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 255) {
            throw new ChangementEmailRefuse('Cette adresse mail n’est pas valide.');
        }
        if ($email === Str::lower((string) $pg->email)) {
            throw new ChangementEmailRefuse('C’est déjà l’adresse de ton compte.');
        }
        if ($this->priseParUnAutre($email, $pg)) {
            // Même message qu'une erreur banale : on ne révèle pas qui a un compte.
            throw new ChangementEmailRefuse('Cette adresse ne peut pas être utilisée. Essaie-en une autre.');
        }

        $jeton = Str::random(64);
        self::query()->updateOrCreate(['pg_id' => $pg->id], [
            'nouvel_email' => $email,
            'jeton_hash' => hash('sha256', $jeton),
            'expire_le' => now()->addMinutes(self::dureeMinutes()),
        ]);

        Notification::route('mail', $email)->notify(new ConfirmationEmailNotification($pg->prenom, $jeton));
        if ($pg->email) {
            Notification::route('mail', $pg->email)->notify(new AlerteEmailNotification(AlerteEmailNotification::DEMANDE, $pg->prenom, $email));
        }

        Historique::noter('annuaire.email_demande', $pg, [], $pg->id);
    }

    /** Le lien reçu à la nouvelle adresse : le PG connecté confirme, l'adresse du compte change. */
    public function confirmer(Pg $pg, string $jeton): void
    {
        $demande = self::query()->where('pg_id', $pg->id)->first();

        if (! $demande || ! hash_equals($demande->jeton_hash, hash('sha256', $jeton))) {
            throw new ChangementEmailRefuse('Ce lien a déjà servi ou n’est plus valable. Si ton adresse actuelle n’est pas la bonne, refais la demande.');
        }
        if ($demande->expire_le->isPast()) {
            $demande->delete();
            throw new ChangementEmailRefuse('Ce lien a expiré. Refais la demande depuis Mon compte.');
        }
        if ($this->priseParUnAutre($demande->nouvel_email, $pg)) {
            $demande->delete();
            throw new ChangementEmailRefuse('Cette adresse ne peut plus être utilisée. Refais la demande avec une autre.');
        }

        $ancien = $pg->email;
        $nouveau = $demande->nouvel_email;

        DB::transaction(function () use ($pg, $demande, $ancien, $nouveau) {
            $pg->forceFill(['email' => $nouveau])->save();
            $demande->delete();
            // Un lien « mot de passe oublié » envoyé à l'ancienne adresse ne doit plus servir.
            if ($ancien) {
                DB::table('password_reset_tokens')->where('email', $ancien)->delete();
            }
            Historique::noter('annuaire.email_modifie', $pg, [], $pg->id);
        });

        if ($ancien) {
            Notification::route('mail', $ancien)->notify(new AlerteEmailNotification(AlerteEmailNotification::FAIT, $pg->prenom, $nouveau));
        }
    }

    public function annuler(Pg $pg): void
    {
        if (self::query()->where('pg_id', $pg->id)->delete()) {
            Historique::noter('annuaire.email_annule', $pg, [], $pg->id);
        }
    }

    /** Insensible à la casse : MariaDB compare déjà sans casse, on le dit quand même. */
    private function priseParUnAutre(string $email, Pg $pg): bool
    {
        return Pg::query()->whereRaw('LOWER(email) = ?', [Str::lower($email)])->where('id', '!=', $pg->id)->exists();
    }
}
