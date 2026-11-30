// offreGen : le suivi des offres (docs/plans/2026-11-28_relance-offres). Trois gestes que le serveur seul ne fait pas :
// - « Envoyer ce message » confie le texte et le PDF au partage du téléphone ; la relance n'est notée que si le partage
//   aboutit (R3). Sans partage (certains PC), le texte est copié et la relance notée.
// - « Appeler » compose le numéro ; la fenêtre « Résultat de l'appel » prend la place de la fenêtre pendant l'appel,
//   l'artisan la trouve à son retour.
// - Sur une offre acceptée, toucher une ligne ouvre la fenêtre du verrou.
// La CSP refuse le JavaScript en ligne : tout passe par ce fichier.
'use strict';

(() => {
  if (window.suiviOffres) return;
  window.suiviOffres = true;

  const partagerPuisNoter = async (form) => {
    const texte = form.dataset.texte || '';
    if (!navigator.share) {
      try { await navigator.clipboard.writeText(texte); } catch (e) { /* le texte reste lisible dans la fenêtre */ }
      return true;
    }
    let fichier = null;
    try {
      const r = await fetch(form.dataset.pdf, { credentials: 'same-origin' });
      if (r.ok) fichier = new File([await r.blob()], form.dataset.fichier || 'offre.pdf', { type: 'application/pdf' });
    } catch (e) { fichier = null; }
    const donnees = fichier && navigator.canShare && navigator.canShare({ files: [fichier] }) ? { text: texte, files: [fichier] } : { text: texte };
    try {
      await navigator.share(donnees);
      return true;
    } catch (e) {
      return false; // partage annulé : rien n'est noté
    }
  };

  // En capture : avant la fenêtre (app.js), qui enverrait le formulaire tout de suite.
  document.addEventListener('submit', (e) => {
    const form = e.target;
    if (!(form instanceof HTMLFormElement) || !form.hasAttribute('data-relance-message')) return;
    if (form.dataset.partage === '1') { delete form.dataset.partage; return; }
    e.preventDefault();
    e.stopPropagation();
    partagerPuisNoter(form).then((ok) => {
      if (!ok) return;
      form.dataset.partage = '1';
      if (form.requestSubmit) form.requestSubmit(); else form.submit();
    });
  }, true);

  document.addEventListener('click', (e) => {
    const appeler = e.target.closest && e.target.closest('a[data-appeler]');
    if (appeler) {
      const fenetre = appeler.closest('[data-feuille-page]') || document;
      const resultat = fenetre.querySelector('a[data-resultat-appel]');
      if (resultat) setTimeout(() => resultat.click(), 1200);
      return;
    }
    const verrou = document.querySelector('a[data-verrou]');
    if (verrou && e.target.closest && e.target.closest('#lignes .row, #options .row')) {
      e.preventDefault();
      verrou.click();
    }
  });
})();
