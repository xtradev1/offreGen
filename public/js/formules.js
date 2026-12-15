// La page des formules au téléphone (comptes Équipe, D-0356) : les cartes défilent d'un glissement, deux points disent
// laquelle on voit et y mènent. La carte vue se retient le temps de la visite : changer de rythme recharge la page
// (liens ?rythme=, sans JavaScript) et la ramène. Sur PC, les cartes sont côte à côte : rien ne glisse.
(function () {
  'use strict';
  var bande = document.querySelector('.formules-page .formules');
  var points = document.querySelectorAll('.formules-points button');
  if (!bande || points.length < 2) return;
  var CLE = 'formules-carte';
  var cartes = bande.children;
  var pas = function () { return cartes.length > 1 ? cartes[1].offsetLeft - cartes[0].offsetLeft : 1; };
  var marquer = function (i) {
    points.forEach(function (b, j) { b.setAttribute('aria-current', j === i ? 'true' : 'false'); });
  };
  var vue = function () { return Math.max(0, Math.min(cartes.length - 1, Math.round(bande.scrollLeft / pas()))); };
  try {
    var gardee = parseInt(sessionStorage.getItem(CLE) || '0', 10);
    if (gardee > 0 && gardee < cartes.length) bande.scrollLeft = gardee * pas();
  } catch (e) { /* stockage fermé (navigation privée) : on part de la première carte */ }
  marquer(vue());
  bande.addEventListener('scroll', function () {
    var i = vue();
    marquer(i);
    try { sessionStorage.setItem(CLE, String(i)); } catch (e) { /* rien à retenir */ }
  }, { passive: true });
  points.forEach(function (b, i) {
    b.addEventListener('click', function () { bande.scrollTo({ left: i * pas(), behavior: 'smooth' }); });
  });
})();
