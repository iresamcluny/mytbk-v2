<x-layouts.page>
    <h1 class="text-2xl font-semibold tracking-tight">Confidentialité</h1>
    <p class="mt-2 text-texte-doux">Ce que MyTBK garde sur toi, pourquoi, combien de temps, et qui le voit.</p>

    <div class="mt-8 flex flex-col gap-8 text-[0.9375rem] leading-relaxed">
        <section>
            <h2 class="mb-2 text-lg font-semibold">Qui est responsable</h2>
            <p><strong>{{ $responsable }}</strong>, {{ $adresse }}.</p>
            <p class="mt-1">Pour toute question sur tes données : <a href="mailto:{{ $contact }}" class="underline">{{ $contact }}</a>@if ($referent) (responsable RGPD de l’année : {{ $referent }})@endif.</p>
        </section>

        <section>
            <h2 class="mb-2 text-lg font-semibold">Ce qui est gardé, et combien de temps</h2>
            <div class="overflow-x-auto rounded-lg border border-ligne">
                <table class="w-full text-left text-sm">
                    <thead class="bg-surface-2 text-texte-doux">
                        <tr><th class="p-3 font-medium">Donnée</th><th class="p-3 font-medium">Pourquoi</th><th class="p-3 font-medium">Combien de temps</th></tr>
                    </thead>
                    <tbody class="divide-y divide-ligne align-top">
                        <tr><td class="p-3">Prénom, nom, buque, fam’s, prom’s, tabagn’s, mail</td><td class="p-3">Te reconnaître en caisse, t’envoyer tes identifiants</td><td class="p-3">Tant que ton compte existe. Après ton départ, effacés à ta demande, ou au nettoyage fait chaque année à la passation (comptes partis, solde à zéro)</td></tr>
                        <tr><td class="p-3">Mot de passe, PIN serveur</td><td class="p-3">Te connecter, buquer quand tu sers</td><td class="p-3">Jamais en clair : seulement une empreinte, effacée avec ton compte</td></tr>
                        <tr><td class="p-3">Buquages et mouvements du compte 1 (Asso)</td><td class="p-3">Comptabilité de l’association</td><td class="p-3">10 ans (durée légale des documents comptables). Si ton compte est effacé, ils restent sans ton nom</td></tr>
                        <tr><td class="p-3">Buquages et mouvements du compte 2 (MP)</td><td class="p-3">Tenir ton solde MP</td><td class="p-3">Jusqu’à la purge annuelle du compte 2, à la passation : seul ton solde reste</td></tr>
                        <tr><td class="p-3">Droit à l’alcool, état du compte (bloqué, désactivé), mode absence</td><td class="p-3">Appliquer tes choix et ceux de l’I-Resam en caisse</td><td class="p-3">Tant que ton compte existe</td></tr>
                        <tr><td class="p-3">Poids et sexe (facultatifs, saisis par toi dans « Mon compte »)</td><td class="p-3">Estimer ton alcoolémie en caisse, plus juste qu’avec des valeurs moyennes. Sans eux, tu n’es pas pénalisé</td><td class="p-3">Jusqu’à ce que tu les effaces (quand tu veux) ou que ton compte soit effacé. Les serveurs ne les voient jamais</td></tr>
                        <tr><td class="p-3">Historique des actions sur ton compte (qui a changé quoi, quand)</td><td class="p-3">Pouvoir vérifier qu’aucun changement n’a été fait sans raison</td><td class="p-3">Tant que ton compte existe</td></tr>
                        <tr><td class="p-3">Adresse IP de tes actions</td><td class="p-3">Enquêter en cas d’abus</td><td class="p-3">{{ $ipMois }} mois, puis effacée automatiquement</td></tr>
                        <tr><td class="p-3">Fichier d’import qui a créé ton compte</td><td class="p-3">Vérifier ou annuler un import</td><td class="p-3">{{ $importJours }} jours, puis vidé automatiquement</td></tr>
                        <tr><td class="p-3">Acceptation de la charte (version, date)</td><td class="p-3">Prouver que tu l’as acceptée</td><td class="p-3">Tant que ton compte existe</td></tr>
                    </tbody>
                </table>
            </div>
            <p class="mt-3">Ce qui n’est <strong>pas</strong> gardé : aucune photo, aucun taux d’alcoolémie (il est recalculé à chaque fois, jamais enregistré). Seuls deux cookies servent : celui de ta session, et celui qui reconnaît le PC d’un bar comme caisse. Pas de publicité, pas de mesure d’audience.</p>
        </section>

        <section>
            <h2 class="mb-2 text-lg font-semibold">Qui voit quoi</h2>
            <ul class="flex list-disc flex-col gap-1 pl-5">
                <li><strong>Toi</strong> : tout, depuis « Mes données ».</li>
                <li><strong>Le serveur qui te sert</strong> : ta buque, ta fam’s, ta prom’s, ton prénom et ton nom, ton solde dans l’entité du bar. S’il refuse un produit, il ne voit pas pourquoi.</li>
                <li><strong>Les zidents et chef² d’un bar</strong> : les buquages faits dans leur bar.</li>
                <li><strong>Le trésorier de chaque entité</strong> : les soldes et les mouvements de son entité seulement (Asso ou MP).</li>
                <li><strong>Les admins de l’I-Resam</strong> : les fiches des comptes, les groupes, les rôles et l’historique, pour gérer le site.</li>
            </ul>
            <p class="mt-2">Personne d’autre. Rien n’est vendu ni transmis hors de l’association.</p>
        </section>

        <section>
            <h2 class="mb-2 text-lg font-semibold">Pourquoi on a le droit</h2>
            <p>Tenir ton compte est nécessaire au service que tu demandes en adhérant (exécution du contrat). Garder les mouvements du compte 1 est une obligation comptable. Les adresses IP et l’historique servent la sécurité du site (intérêt légitime).</p>
        </section>

        <section>
            <h2 class="mb-2 text-lg font-semibold">Tes droits</h2>
            <p>Depuis <a href="{{ route('settings.donnees') }}" class="underline">Mes données</a>, tu peux voir tout ce qui est gardé, corriger ton prénom et ton nom, télécharger tes données, et demander leur effacement. Pour le reste (buque, mail, opposition, limitation), écris à <a href="mailto:{{ $contact }}" class="underline">{{ $contact }}</a> : réponse sous un mois.</p>
            <p class="mt-2">L’effacement a une limite : tant que ton solde n’est pas à zéro, il faut d’abord le régler ou te le faire rembourser, et les mouvements du compte 1 restent 10 ans dans la comptabilité, sans ton nom.</p>
            <p class="mt-2">Si tu estimes que tes droits ne sont pas respectés, tu peux saisir la CNIL (cnil.fr).</p>
        </section>

        <section>
            <h2 class="mb-2 text-lg font-semibold">Sécurité</h2>
            <p>Le site tourne sur un serveur de l’association, dans ses locaux. Les mots de passe et les PIN ne sont jamais stockés en clair. Le compte 2 est dans une base à part, pour que sa purge annuelle s’applique aussi aux sauvegardes.</p>
        </section>
    </div>
</x-layouts.page>
