// Codes de secours du second facteur (docs/plans/2026-12-02_second-facteur, écran e2) : « Copier » et « Imprimer ».
// Sans ce script, les codes restent lisibles et recopiables à la main.
'use strict';
document.addEventListener('click', (e) => {
  const copier = e.target.closest('[data-copier]');
  if (copier) {
    const bloc = document.getElementById(copier.dataset.copier);
    if (!bloc || !navigator.clipboard) return;
    const texte = Array.from(bloc.children, (s) => s.textContent.trim()).join('\n');
    navigator.clipboard.writeText(texte).then(() => {
      copier.textContent = 'Copiés';
      setTimeout(() => { copier.textContent = 'Copier'; }, 2000);
    });
    return;
  }
  if (e.target.closest('[data-imprimer]')) window.print();
});
