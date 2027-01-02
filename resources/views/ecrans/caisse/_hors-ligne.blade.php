{{-- Bandeau « hors ligne », ventes en attente et copie de secours (resources/js/horsligne.js). --}}
<div wire:ignore>
    <div x-show="horsLigne" x-cloak class="flex flex-wrap items-center gap-x-3 gap-y-1 border-b border-ligne bg-alerte/15 px-4 py-2 text-sm font-semibold text-alerte" data-test="bandeau-hors-ligne">
        <span class="min-w-0 flex-1" x-text="copie
            ? 'Hors ligne : les ventes sont gardées sur cet appareil, ' + montant(copie.plafond) + ' au plus par personne. Ne ferme pas la page.'
            : 'Hors ligne, sans copie des comptes : note les ventes sur la feuille papier.'"></span>
        <button type="button" x-on:click="secoursOuvert = true" class="rounded-md border border-current px-2.5 py-1">
            En attente : <span x-text="ventes.length"></span>
        </button>
    </div>

    <div x-show="!horsLigne && ventes.length > 0" x-cloak class="border-b border-ligne px-4 py-2 text-sm text-texte-doux" data-test="ventes-en-attente">
        <span x-text="ventes.length"></span> vente(s) en attente d’envoi.
    </div>

    <div x-show="refusees > 0" x-cloak class="flex flex-wrap items-center gap-x-3 gap-y-1 border-b border-ligne bg-danger/15 px-4 py-2 text-sm font-semibold text-danger" data-test="ventes-refusees">
        <span class="min-w-0 flex-1"><span x-text="refusees"></span> vente(s) hors ligne non buquée(s) : le zident ou le trésorier les traite dans Outils, Secours de la caisse.</span>
        <button type="button" x-on:click="refusees = 0" class="rounded-md border border-current px-2.5 py-1">Compris</button>
    </div>

    <div x-show="noteLocale" x-cloak class="flex items-center gap-3 border-b border-ligne px-4 py-2 text-sm font-medium" :class="noteLocale?.type === 'erreur' ? 'bg-danger/15 text-danger' : 'bg-surface-2 text-texte'" role="status" data-test="note-hors-ligne">
        <span class="min-w-0 flex-1 break-words" x-nom-pg="noteLocale?.texte"></span>
        <button type="button" x-on:click="noteLocale = null" class="zone-tactile flex size-7 items-center justify-center rounded-md" aria-label="Fermer">
            <flux:icon.x-mark variant="micro" />
        </button>
    </div>

    <div x-show="secoursOuvert" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4" x-on:click.self="secoursOuvert = false">
        <div class="flex max-h-[85dvh] w-full max-w-lg flex-col gap-4 overflow-y-auto rounded-panneau border border-ligne bg-surface p-5 text-texte shadow-flottant" role="dialog" aria-label="Hors ligne et secours" data-test="panneau-secours">
            <div class="flex items-center justify-between gap-3">
                <h2 class="text-lg font-semibold">Hors ligne et secours</h2>
                <button type="button" x-on:click="secoursOuvert = false" class="zone-tactile flex size-8 items-center justify-center rounded-md text-texte-doux hover:bg-surface-2" aria-label="Fermer">
                    <flux:icon.x-mark variant="micro" />
                </button>
            </div>

            <div class="space-y-1 text-sm">
                <p x-text="copie ? 'Copie des comptes prête (' + copie.comptes.length + ').' : 'Pas de copie des comptes sur cet appareil.'"></p>
                <p class="text-texte-doux" x-text="stockageProtege ? 'Stockage protégé : le navigateur ne l’effacera pas de lui-même.' : 'Stockage non protégé : installe l’appli ou ajoute le site aux favoris.'"></p>
            </div>

            <div class="space-y-2 text-sm" x-show="fichierEtat !== 'indisponible'">
                <p x-show="fichierEtat === 'aucun'">Copie dans un fichier (clé USB) : en plus, chaque vente hors ligne s’y ajoute.</p>
                <p x-show="fichierEtat === 'actif'">Copie dans le fichier <strong x-text="fichierNom"></strong> : active.</p>
                <p x-show="fichierEtat === 'a-reactiver'" class="text-alerte">La copie dans <strong x-text="fichierNom"></strong> attend ton accord.</p>
                <p x-show="fichierEtat === 'erreur'" class="text-danger">Impossible d’écrire dans le fichier : la clé est-elle branchée ?</p>
                <div class="flex flex-wrap gap-2">
                    <button type="button" x-show="fichierEtat === 'a-reactiver'" x-on:click="reactiverFichier()" class="rounded-lg bg-marque px-3 py-2 font-semibold text-marque-texte">Réactiver la copie</button>
                    <button type="button" x-on:click="choisirFichier()" class="rounded-lg border border-ligne px-3 py-2 font-medium hover:bg-surface-2" data-test="choisir-fichier">Choisir le fichier</button>
                </div>
            </div>

            <div class="space-y-2">
                <h3 class="text-sm font-semibold">En attente d’envoi</h3>
                <p class="text-sm text-texte-doux" x-show="ventes.length === 0">Rien.</p>
                <template x-for="vente in ventes" :key="vente.uuid">
                    <div class="flex items-center gap-3 rounded-lg border border-ligne p-2 text-sm" data-test="vente-en-attente">
                        <span class="shrink-0 text-texte-doux tabular-nums" x-text="heureVente(vente)"></span>
                        <span class="min-w-0 flex-1 break-words" x-nom-pg="vente.nom + ' : ' + vente.panier.map((l) => l.qte + ' ' + l.nom).join(', ')"></span>
                        <span class="shrink-0 font-semibold tabular-nums" x-text="montant(vente.total)"></span>
                        <button type="button" x-show="!vente.incertaine" x-on:click="annulerVente(vente.uuid)" class="shrink-0 rounded-md border border-ligne px-2 py-1 hover:bg-surface-2">Annuler</button>
                    </div>
                </template>
            </div>
        </div>
    </div>
</div>
