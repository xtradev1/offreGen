// Le calculateur du gain (templates/admin/_calculette.html.twig ; maquette de Xavier du 2026-12-06), dans la
// bienvenue du commercial et dans l'aide à la vente : le temps récupéré par mois, ce qu'il vaut, l'abonnement qui
// couvre ce volume et la valeur nette. Rien n'est mesuré : le commercial règle les trois curseurs avec son client.
// Les mots et les prix viennent du gabarit (config/textes-onboarding.json, AdminControleur::CALCULETTE).
(function () {
  'use strict';
  function milliers(n) { return String(Math.round(n)).replace(/\B(?=(\d{3})+(?!\d))/g, '’'); }
  Array.prototype.forEach.call(document.querySelectorAll('[data-calculette]'), function (c) {
    function valeur(nom) { return +c.querySelector('[data-champ="' + nom + '"]').value; }
    function ecrire(nom, texte) { var s = c.querySelector('[data-sortie="' + nom + '"]'); if (s) { s.textContent = texte; } }
    function compter() {
      var offres = valeur('offres'), minutes = valeur('minutes'), tarif = valeur('tarif');
      var total = offres * minutes, h = Math.floor(total / 60), m = total % 60;
      var equipe = offres > +c.getAttribute('data-solo-max');
      var prix = +c.getAttribute(equipe ? 'data-prix-equipe' : 'data-prix-solo');
      var gain = Math.round(total / 60 * tarif);
      ecrire('offres', offres); ecrire('minutes', minutes + ' min'); ecrire('tarif', 'CHF ' + tarif);
      ecrire('temps', h + ' h' + (m ? ' ' + m : ''));
      ecrire('valeur', 'CHF ' + milliers(gain));
      ecrire('formule', c.getAttribute(equipe ? 'data-equipe' : 'data-solo'));
      ecrire('prix', 'CHF ' + prix);
      ecrire('nette', (gain - prix < 0 ? '−' : '') + 'CHF ' + milliers(Math.abs(gain - prix)));
    }
    Array.prototype.forEach.call(c.querySelectorAll('[data-champ]'), function (champ) { champ.addEventListener('input', compter); });
  });
})();
