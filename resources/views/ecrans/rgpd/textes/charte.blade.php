{{-- Texte de la charte. Le modifier = changer App\Domaines\Rgpd\Charte::VERSION
     dans la même PR (tout le monde la ré-accepte), sauf pour une faute de frappe. --}}
<div class="flex flex-col gap-5 text-[0.9375rem] leading-relaxed" data-test="texte-charte">
    <section>
        <h2 class="mb-1 font-semibold">Ton compte</h2>
        <p>Ton compte MyTBK est personnel. Ne donne ni ton mot de passe ni ton PIN serveur : tout ce qui est fait avec est fait en ton nom. Si tu perds ton téléphone ou crains qu’on utilise ton compte, bloque-le depuis « Mon compte ».</p>
    </section>
    <section>
        <h2 class="mb-1 font-semibold">L’argent</h2>
        <p>Tu as un compte par entité : le compte 1 (Asso) et le compte 2 (MP), séparés. Chaque buquage, recharge ou annulation est noté et ne s’efface pas : une erreur se corrige par une écriture inverse. Ton solde peut descendre jusqu’au découvert autorisé, pas plus. Un solde négatif (negat’ss) est une dette envers l’entité.</p>
    </section>
    <section>
        <h2 class="mb-1 font-semibold">L’alcool</h2>
        <p>Ton compte peut être « sans alcool ». Tu peux t’y mettre toi-même ; pour revenir en arrière, il faut passer par l’I-Resam. En caisse, le serveur voit seulement que le produit est refusé, jamais pourquoi.</p>
    </section>
    <section>
        <h2 class="mb-1 font-semibold">Tes données</h2>
        <p>MyTBK garde ce qu’il faut pour tenir ton compte et la comptabilité, et rien de plus. Ce qui est gardé, combien de temps et qui le voit est expliqué dans la page <a href="{{ route('confidentialite') }}" class="underline">Confidentialité</a>. Tu peux tout consulter, corriger ton prénom et ton nom, exporter tes données et demander leur effacement depuis « Mes données ».</p>
    </section>
    <section>
        <h2 class="mb-1 font-semibold">Si tu sers au bar</h2>
        <p>Tu vois le nom et le solde des clients que tu sers : ces informations restent au bar. Tu ne les notes pas, ne les partages pas et ne les cherches pas sans raison de service.</p>
    </section>
</div>
