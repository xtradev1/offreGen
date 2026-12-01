// Rien ne part sans le nom, l'adresse et la TVA de l'entreprise (templates/apercu_pdf.html.twig, lot 15, R25) : un toucher
// sur « Envoyer » (ou « Renvoyer ») ouvre la feuille « Votre entreprise d'abord » à la place du partage ; « Revenir à
// l'aperçu », Échap ou un toucher à côté la ferment. Le serveur refuse aussi de noter l'envoi (409).
(function () {
  'use strict';
  var feuille = document.querySelector('[data-envoi-bloque]');
  if (!feuille) { return; }
  var declencheur = null;
  function fermer() {
    feuille.hidden = true;
    if (declencheur) { declencheur.focus(); }
  }
  document.addEventListener('click', function (e) {
    var l = e.target.closest && e.target.closest('[data-partager]');
    if (!l) { return; }
    e.preventDefault();
    e.stopImmediatePropagation();
    declencheur = l;
    feuille.hidden = false;
    feuille.querySelector('.btn.primary').focus();
  }, true);
  feuille.querySelector('[data-revenir]').addEventListener('click', fermer);
  feuille.addEventListener('click', function (e) { if (e.target === feuille) { fermer(); } });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !feuille.hidden) { fermer(); } });
})();
