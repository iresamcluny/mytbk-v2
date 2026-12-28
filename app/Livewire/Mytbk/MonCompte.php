<?php

namespace App\Livewire\Mytbk;

use App\Domaines\Alcoolemie\ProfilCorporel;
use App\Domaines\Alcoolemie\ProfilRefuse;
use App\Domaines\Annuaire\ChangementEmail;
use App\Domaines\Annuaire\ChangementEmailRefuse;
use App\Domaines\Annuaire\GestionComptes;
use App\Domaines\Annuaire\Pg;
use App\Domaines\Annuaire\SansAlcool;
use App\Domaines\Annuaire\SansAlcoolRefuse;
use App\Domaines\Annuaire\Telephone;
use App\Domaines\Argent\Entite;
use App\Domaines\Argent\Journal;
use App\Domaines\Notifications\AbonnementRefuse;
use App\Domaines\Notifications\NotificationsPush;
use App\Domaines\Notifications\TypeNotification;
use App\Domaines\Reglages\Reglages;
use App\Livewire\SansAlcool\ChoisitUnePersonneDeConfiance;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Mon compte : infos, mode absence (compte 1 et compte 2, séparément),
 * se mettre « sans alcool » (§ 2.6), bloquer un de ses comptes (§ 2.5).
 *
 * Le mode absence se met et s'enlève par le PG lui-même. « Sans alcool » et
 * le blocage (ZK) sont à sens unique : pour revenir en arrière, on passe par
 * un admin iresam. Pour « sans alcool », le PG choisit une durée et peut
 * désigner une personne de confiance, qui le lève (et qui voit ici ceux
 * qui l'ont désignée).
 */
#[Title('Mon compte')]
class MonCompte extends Component
{
    use ChoisitUnePersonneDeConfiance;

    public int $dureeJours = 0;

    public ?string $erreurSansAlcool = null;

    /** Poids (kg) et sexe, facultatifs, pour l'alcoolémie estimée. */
    public ?string $poids = null;

    public string $sexe = '';

    public ?string $erreurProfil = null;

    /** Téléphone (annuaire), facultatif. */
    public string $telephone = '';

    public bool $telephoneMasque = false;

    public ?string $erreurTelephone = null;

    public bool $notificationsMail = false;

    /** @var list<string> les familles de notifications que le PG veut recevoir (TypeNotification) */
    public array $notificationsActives = [];

    /** Clé publique VAPID, ou null si le push n'est pas branché sur ce site. */
    public ?string $clePush = null;

    public ?string $erreurPush = null;

    /** Changement d'adresse mail : nouvelle adresse + mot de passe. */
    public string $nouvelEmail = '';

    public string $motDePasseEmail = '';

    public ?string $erreurEmail = null;

    public function mount(): void
    {
        $this->dureeJours = (int) Reglages::valeur('sans_alcool.duree_min_jours');
        $this->poids = Auth::user()->poids_kg === null ? null : (string) Auth::user()->poids_kg;
        $this->sexe = (string) Auth::user()->sexe;
        $this->telephone = (string) Auth::user()->telephone;
        $this->telephoneMasque = (bool) Auth::user()->telephone_masque;
        $this->notificationsMail = (bool) Auth::user()->notifications_mail;
        $this->clePush = NotificationsPush::clePublique();
        $this->notificationsActives = collect(TypeNotification::cases())
            ->filter(fn (TypeNotification $t) => Auth::user()->veutLesNotifications($t))
            ->map(fn (TypeNotification $t) => $t->value)->values()->all();
    }

    /**
     * Appelé par le navigateur (resources/js/appli.js) une fois l'appareil abonné.
     *
     * @param  array<string, mixed>  $abonnement  PushSubscription.toJSON() du navigateur
     */
    public function abonnerPush(array $abonnement): bool
    {
        try {
            app(NotificationsPush::class)->abonner(Auth::user(), $abonnement);
            $this->erreurPush = null;

            return true;
        } catch (AbonnementRefuse $e) {
            $this->erreurPush = $e->getMessage();

            return false;
        }
    }

    public function desabonnerPush(string $adresse): void
    {
        app(NotificationsPush::class)->desabonner(Auth::user(), $adresse);
        $this->erreurPush = null;
    }

    public function enregistrerNotifications(): void
    {
        $coupees = collect(TypeNotification::cases())
            ->reject(fn (TypeNotification $t) => $t === TypeNotification::Buquage)
            ->map(fn (TypeNotification $t) => $t->value)
            ->reject(fn (string $type) => in_array($type, $this->notificationsActives, true))
            ->values()->all();
        Auth::user()->forceFill(['notifications_mail' => $this->notificationsMail, 'notifications_coupees' => $coupees ?: null,
            'notifications_buquage' => in_array(TypeNotification::Buquage->value, $this->notificationsActives, true),
        ])->save();

        session()->flash('message', $this->notificationsMail
            ? 'Tu recevras aussi tes notifications par mail.'
            : 'Tes notifications s’affichent seulement dans MyTBK, plus par mail.');
        $this->dispatch('enregistre');
    }

    public function demanderChangementEmail(ChangementEmail $changements): void
    {
        $this->erreurEmail = null;

        try {
            $changements->demander(Auth::user(), $this->motDePasseEmail, $this->nouvelEmail);
        } catch (ChangementEmailRefuse $e) {
            $this->motDePasseEmail = '';
            $this->erreurEmail = $e->getMessage();

            return;
        }

        $this->motDePasseEmail = '';
        $this->nouvelEmail = '';
        session()->flash('message', 'Un lien de confirmation vient d’être envoyé à ta nouvelle adresse. Ton adresse actuelle reste valable en attendant.');
        $this->dispatch('enregistre');
    }

    public function annulerChangementEmail(ChangementEmail $changements): void
    {
        $changements->annuler(Auth::user());
        session()->flash('message', 'Changement d’adresse annulé.');
    }

    public function enregistrerTelephone(Telephone $telephones): void
    {
        $this->erreurTelephone = null;

        try {
            $telephones->enregistrer(Auth::user(), $this->telephone, $this->telephoneMasque);
        } catch (\InvalidArgumentException $e) {
            $this->erreurTelephone = $e->getMessage();

            return;
        }

        $this->telephone = (string) Auth::user()->fresh()->telephone;
        session()->flash('message', 'Ton numéro de téléphone est enregistré.');
        $this->dispatch('enregistre');
    }

    public function effacerTelephone(Telephone $telephones): void
    {
        $telephones->enregistrer(Auth::user(), null, false);
        $this->telephone = '';
        $this->telephoneMasque = false;
        $this->erreurTelephone = null;

        session()->flash('message', 'Ton numéro de téléphone est effacé.');
    }

    public function enregistrerProfil(ProfilCorporel $profil): void
    {
        $this->erreurProfil = null;
        $poids = trim((string) $this->poids);

        if ($poids !== '' && ! ctype_digit($poids)) {
            $this->erreurProfil = 'Le poids s’écrit en kilos, sans virgule (exemple : 68).';

            return;
        }

        try {
            $profil->enregistrer(Auth::user(), $poids === '' ? null : (int) $poids, $this->sexe === '' ? null : $this->sexe);
        } catch (ProfilRefuse $e) {
            $this->erreurProfil = $e->getMessage();

            return;
        }

        session()->flash('message', 'Tes informations pour l’alcoolémie estimée sont enregistrées.');
        $this->dispatch('enregistre');
    }

    public function effacerProfil(ProfilCorporel $profil): void
    {
        $profil->effacer(Auth::user());
        $this->poids = null;
        $this->sexe = '';
        $this->erreurProfil = null;

        session()->flash('message', 'Ton poids et ton sexe sont effacés. Le calcul utilise de nouveau des valeurs moyennes.');
    }

    public function changerModeAbsence(int $entite, bool $actif, GestionComptes $comptes): void
    {
        $entite = Entite::from($entite);
        $comptes->changerModeAbsence(Auth::user(), $entite, $actif);

        session()->flash('message', $actif
            ? "Mode absence activé : plus aucun débit sur ton compte {$entite->libelle()}."
            : "Mode absence désactivé : ton compte {$entite->libelle()} peut de nouveau être débité.");
    }

    public function passerSansAlcool(SansAlcool $sansAlcool): void
    {
        $this->erreurSansAlcool = null;

        try {
            $sansAlcool->passerSoiMeme(Auth::user(), $this->dureeJours, $this->confiance());
        } catch (SansAlcoolRefuse $e) {
            $this->erreurSansAlcool = $e->getMessage();

            return;
        }

        $this->retirerConfiance();
        session()->flash('message', "Ton compte est « sans alcool » pour {$this->dureeJours} jours.");
    }

    /** La personne de confiance lève le « sans alcool » de quelqu'un qui l'a désignée. */
    public function leverPour(int $pgId, SansAlcool $sansAlcool): void
    {
        try {
            $sansAlcool->lever(Pg::findOrFail($pgId), Auth::user());
        } catch (SansAlcoolRefuse $e) {
            $this->erreurSansAlcool = $e->getMessage();

            return;
        }

        session()->flash('message', 'Le « sans alcool » est levé.');
    }

    public function seBloquer(int $entite, GestionComptes $comptes): void
    {
        $entite = Entite::from($entite);
        $comptes->seBloquer(Auth::user(), $entite);
        session()->flash('message', 'Ton compte '.$entite->libelle().' est bloqué. Pour le débloquer, contacte l’I-Resam.');
    }

    public function render(Journal $journal, SansAlcool $sansAlcool, ProfilCorporel $profil, ChangementEmail $changements)
    {
        $pg = Auth::user()->fresh();

        $absences = [];
        foreach (Entite::cases() as $entite) {
            if ($journal->aUnCompte($entite, $pg->id)) {
                $absences[] = ['entite' => $entite, 'actif' => $journal->enModeAbsence($entite, $pg->id)];
            }
        }

        return view('ecrans.mytbk.mon-compte', [
            'pg' => $pg,
            'changementEmail' => $changements->enAttente($pg),
            'absences' => $absences,
            'confiance' => $this->confiance(),
            'resultatsConfiance' => $this->resultatsConfiance($pg->id),
            'proteges' => $sansAlcool->proteges($pg),
            'profilProchainChangement' => $profil->prochainChangement($pg),
            'profilBornes' => ['min' => Reglages::valeur('alcoolemie.poids_min_kg'), 'max' => Reglages::valeur('alcoolemie.poids_max_kg')],
            'duree' => ['min' => Reglages::valeur('sans_alcool.duree_min_jours'), 'max' => Reglages::valeur('sans_alcool.duree_max_jours')],
        ]);
    }
}
