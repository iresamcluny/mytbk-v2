<?php

namespace App\Http\Controllers;

use App\Domaines\Annuaire\CarteContact;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Téléchargements : polices Trad's (page Ressources, droit « voir-qveur » vérifié dans la route) et Vcards de prom's ou de rôles (annuaire, tout PG connecté). */
class QveurController extends Controller
{
    public const POLICES = [
        'clunsois' => 'clunsois_complet.ttf',
        'zagoth' => 'zagoth_complet.ttf',
    ];

    public function police(string $nom): Response
    {
        abort_unless(isset(self::POLICES[$nom]), 404);

        return response()->download(resource_path('polices/'.self::POLICES[$nom]));
    }

    /** Un fichier pour tout ce qui est coché : « ?promos[]=225&roles[]=3 ». */
    public function vcard(Request $requete, CarteContact $cartes): Response|RedirectResponse
    {
        $choix = $requete->validate([
            'promos' => ['array', 'max:200'], 'promos.*' => ['string', 'max:20'],
            'roles' => ['array', 'max:200'], 'roles.*' => ['integer'],
        ]);
        $promos = array_values($choix['promos'] ?? []);
        $roles = array_map('intval', array_values($choix['roles'] ?? []));

        $contenu = $cartes->pour($promos, $roles);
        abort_if($contenu === null, 404);
        // Personne n'a de numéro visible : un fichier vide ne s'ouvre sur aucun téléphone.
        if ($contenu === '') {
            return redirect()->route('annuaire')->with('vcard-vide', 'Aucun numéro à télécharger : dans ce que tu as coché, personne n’a donné son numéro ou ne le montre.');
        }

        $nom = count($promos) === 1 && $roles === [] ? 'prom-'.preg_replace('/[^A-Za-z0-9_-]/', '', $promos[0]) : 'contacts-gadzarts';

        return response($contenu, 200, [
            'Content-Type' => 'text/vcard; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="'.$nom.'.vcf"',
        ]);
    }
}
