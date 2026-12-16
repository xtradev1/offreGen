// Codes de promotion, formulaire de l'administration : le prix que paiera le client suit la saisie, sous les champs qui
// le décident. Le calcul est celui de Compte\CodePromo::reduit : arrondi à 5 centimes en faveur du client.
(function () {
  'use strict';
  var NB = String.fromCharCode(160);
  var formulaire = document.getElementById('code');
  if (!formulaire) { return; }
  function chf(centimes) { return 'CHF' + NB + (centimes % 100 === 0 ? String(centimes / 100) : (centimes / 100).toFixed(2)); }
  function reduit(centimes, pourcent) { return Math.floor(centimes * (100 - pourcent) / 500) * 5; }
  function entier(id, min, max) {
    var v = formulaire.querySelector('#c-' + id).value.trim();
    return /^\d{1,3}$/.test(v) && Number(v) >= min && Number(v) <= max ? Number(v) : null;
  }
  function ecrire(sorte, gras, suite) {
    var p = formulaire.querySelector('[data-apercu="' + sorte + '"]');
    p.textContent = '';
    if (gras === null) { p.textContent = suite; return; }
    var b = document.createElement('b'); b.textContent = gras; p.appendChild(b); p.appendChild(document.createTextNode(suite));
  }
  function rendre() {
    var prixMois = Number(formulaire.getAttribute('data-prix-mois')), prixAn = Number(formulaire.getAttribute('data-prix-an'));
    var mois = entier('mois', 1, 100), duree = entier('duree', 1, 24), an = entier('an', 0, 100);
    if (mois === null || duree === null) { ecrire('mois', null, 'Le prix réduit s\'affiche ici.'); }
    else { ecrire('mois', chf(reduit(prixMois, mois)), ' par mois pendant ' + duree + NB + 'mois, puis ' + chf(prixMois) + '.'); }
    if (an === null) { ecrire('an', null, 'Le prix réduit s\'affiche ici.'); }
    else if (an === 0) { ecrire('an', chf(prixAn), ' par an, sans réduction.'); }
    else { ecrire('an', chf(reduit(prixAn, an)), ' la première année, puis ' + chf(prixAn) + '.'); }
  }
  formulaire.addEventListener('input', rendre);
}());
