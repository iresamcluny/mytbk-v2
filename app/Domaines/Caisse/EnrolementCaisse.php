<?php

namespace App\Domaines\Caisse;

use App\Domaines\Annuaire\Pg;
use App\Domaines\Historique\Historique;
use App\Domaines\Reglages\Reglages;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;

/**
 * Lier un PC à une caisse (§ 2.3).
 *
 * 1. Un admin iresam génère un code à usage unique (valable quelques minutes).
 * 2. Sur le PC du bar, on ouvre /caisse/enregistrer et on tape le code.
 * 3. Le site enregistre un long jeton secret dans un cookie de ce navigateur,
 *    et garde seulement son empreinte (SHA-256) en base.
 *
 * Sans ce cookie, l'écran caisse est inaccessible : rien ne sert de connaître
 * un mot de passe. Pour un PC perdu ou remplacé : « Retirer le PC » dans
 * l'admin, puis recommencer.
 */
class EnrolementCaisse
{
    public const COOKIE = 'mytbk_caisse';

    /** Renvoie le code à afficher à l'admin (une seule fois). */
    public function genererCode(Pg $auteur, Caisse $caisse): string
    {
        // Le code se recopie à la main, d'un écran à l'autre : ni O ni 0, ni I, L ni 1.
        $caracteres = str_split('ABCDEFGHJKMNPQRSTUVWXYZ23456789');
        $code = implode('', array_map(fn () => Arr::random($caracteres), range(1, 8)));
        $code = substr($code, 0, 4).'-'.substr($code, 4);

        $caisse->update([
            'code_enrolement_hash' => hash('sha256', $code),
            'code_enrolement_expire_le' => now()->addMinutes((int) Reglages::valeur('caisse.enrolement_minutes')),
        ]);

        Historique::noter('caisse.code_genere', $caisse, [], $auteur->id);

        return $code;
    }

    /**
     * Échange le code contre le jeton machine. Renvoie le jeton à mettre dans
     * le cookie, ou null si le code est faux ou expiré.
     */
    public function enregistrerLePc(string $code): ?string
    {
        // Tapé sans le tiret, avec une espace ou en minuscules : c'est le même code.
        $code = Str::upper(preg_replace('/[^A-Za-z0-9]/', '', $code));
        $code = substr($code, 0, 4).'-'.substr($code, 4);

        $caisse = Caisse::query()
            ->where('code_enrolement_hash', hash('sha256', $code))
            ->where('code_enrolement_expire_le', '>', now())
            ->where('active', true)
            ->whereRelation('pians', 'actif', true)
            ->first();

        if (! $caisse) {
            Historique::noter('caisse.code_refuse');

            return null;
        }

        $jeton = Str::random(64);

        $caisse->update([
            'jeton_hash' => hash('sha256', $jeton),
            'code_enrolement_hash' => null,
            'code_enrolement_expire_le' => null,
            'enrolee_le' => now(),
        ]);

        Historique::noter('caisse.pc_enregistre', $caisse);

        return $jeton;
    }

    public function caisseDuJeton(?string $jeton): ?Caisse
    {
        if (! $jeton) {
            return null;
        }

        return Caisse::query()
            ->with('pians')
            ->where('jeton_hash', hash('sha256', $jeton))
            ->where('active', true)
            ->whereRelation('pians', 'actif', true)
            ->first();
    }

    public function retirerLePc(Pg $auteur, Caisse $caisse): void
    {
        $caisse->update(['jeton_hash' => null, 'enrolee_le' => null]);
        Historique::noter('caisse.pc_retire', $caisse, [], $auteur->id);
    }
}
