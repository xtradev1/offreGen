// Rubrique « Parrainage » des réglages (docs/plans/2026-12-19_parrainage) : « Partager » ouvre la feuille de partage
// du téléphone, « Copier le lien » copie le lien sur PC. Sans ce script, le code reste lisible et se dicte.
'use strict';
document.addEventListener('click', (e) => {
  const bouton = e.target.closest('[data-parr-lien]');
  if (!bouton) return;
  const lien = bouton.dataset.parrLien;
  if (navigator.share && window.matchMedia('(max-width: 1023px)').matches) {
    navigator.share({ url: lien }).catch(() => {});
    return;
  }
  if (!navigator.clipboard) return;
  navigator.clipboard.writeText(lien).then(() => {
    const texte = bouton.querySelector('.pc-seul') || bouton;
    const avant = texte.textContent;
    // La largeur est tenue : le bouton ne bouge pas quand son texte change.
    bouton.style.minWidth = bouton.offsetWidth + 'px';
    texte.textContent = 'Lien copié.';
    setTimeout(() => { texte.textContent = avant; bouton.style.minWidth = ''; }, 2000);
  });
});
