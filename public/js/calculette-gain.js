// La calculette de l'aide à la vente (templates/admin/aide_vente.html.twig, chantier onboarding, lot 12) : le temps
// gagné par mois et ce qu'il vaut, avec les chiffres du client. Rien n'est mesuré : le commercial règle les trois
// curseurs avec lui. Les mots et les formules viennent du gabarit (config/textes-onboarding.json).
(function () {
  'use strict';
  function milliers(n) { return String(Math.round(n)).replace(/\B(?=(\d{3})+(?!\d))/g, '\u2019'); }
  Array.prototype.forEach.call(document.querySelectorAll('[data-calculette]'), function (c) {
    function valeur(nom) { return +c.querySelector('[data-champ="' + nom + '"]').value; }
    function ecrire(nom, texte) { c.querySelector('[data-sortie="' + nom + '"]').textContent = texte; }
    function compter() {
      var offres = valeur('offres'), minutes = valeur('minutes'), tarif = valeur('tarif');
      var total = offres * minutes, h = Math.floor(total / 60), m = total % 60, temps = [];
      if (h) { temps.push(h + ' ' + c.getAttribute(h > 1 ? 'data-heures' : 'data-heure')); }
      if (m || !h) { temps.push(m + ' ' + c.getAttribute('data-minutes')); }
      ecrire('offres', offres); ecrire('minutes', minutes); ecrire('tarif', 'CHF ' + tarif);
      ecrire('temps', temps.join(' '));
      ecrire('valeur', 'CHF ' + milliers(total / 60 * tarif));
      ecrire('formule', c.getAttribute(offres <= +c.getAttribute('data-solo-max') ? 'data-solo' : 'data-equipe'));
    }
    Array.prototype.forEach.call(c.querySelectorAll('[data-champ]'), function (champ) { champ.addEventListener('input', compter); });
  });
})();
