// Clin d'œil repris de l'ancien Buqueur : taper « 71 » dans la recherche de PG
// de la caisse fait surgir des 71 un peu partout, moins d'une seconde.
// Rien ne bouge si les animations sont réduites.
const COMBIEN = 12;
const DUREE = 800;

const reduit = () =>
    document.documentElement.dataset.mouvement === 'reduit' ||
    (document.documentElement.dataset.mouvement !== 'normal' && window.matchMedia('(prefers-reduced-motion: reduce)').matches);

document.addEventListener('input', (e) => {
    if (!e.target.matches?.('[data-soixante-et-onze]') || e.target.value.trim() !== '71' || reduit()) return;

    const pluie = document.createElement('div');
    pluie.className = 'soixante-et-onze';
    pluie.setAttribute('aria-hidden', 'true');
    for (let i = 0; i < COMBIEN; i++) {
        const image = document.createElement('img');
        image.src = '/images/71.png';
        image.alt = '';
        image.style.top = `${Math.random() * 85}%`;
        image.style.left = `${Math.random() * 85}%`;
        pluie.appendChild(image);
    }
    document.body.appendChild(pluie);
    setTimeout(() => pluie.remove(), DUREE);
});
