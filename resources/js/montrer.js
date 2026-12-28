/*
 * Un formulaire ouvert par un bouton d'une liste peut apparaître hors de l'écran
 * (en bas de la plage d'amphi, en haut de la carte) : on croirait que le bouton
 * n'a rien fait. Le composant Livewire demande de l'amener à l'écran :
 *     $this->dispatch('montrer', cible: 'formulaire-reservation');
 * où la cible est l'id de l'élément.
 */
window.addEventListener('montrer', (e) => {
    // Après la mise à jour de la page : le formulaire vient d'arriver.
    setTimeout(() => document.getElementById(e.detail.cible)?.scrollIntoView({ block: 'center' }), 50);
});
