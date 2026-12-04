(function () {
  'use strict';
  var CLE = 'mk-dicta-site-vente-2026-11-30-scenarios', NB = String.fromCharCode(0xA0), etat = {};
  try { etat = JSON.parse(localStorage.getItem(CLE) || '{}') || {}; } catch (e) { etat = {}; }
  function garder() { try { localStorage.setItem(CLE, JSON.stringify(etat)); } catch (e) { /* navigation privée */ } }
  function recap() {
    var lignes = [];
    document.querySelectorAll('.choix').forEach(function (c) {
      var r = etat[c.dataset.q] || {};
      lignes.push(c.dataset.titre + NB + ': ' + (r.v || '(pas de réponse)') + (r.c ? '\n   Commentaire' + NB + ': ' + r.c : ''));
    });
    document.getElementById('recap').textContent = 'Maquette du site de vente de Dicta, deux scénarios de lecture, 30 novembre 2026\n\n' + lignes.join('\n');
  }
  document.querySelectorAll('.choix').forEach(function (c) {
    var q = c.dataset.q, zone = c.querySelector('textarea'), r = etat[q] || {};
    c.querySelectorAll('.choix-btns button').forEach(function (b) {
      b.setAttribute('aria-pressed', r.v === b.dataset.v ? 'true' : 'false');
      b.addEventListener('click', function () {
        var deja = b.getAttribute('aria-pressed') === 'true';
        c.querySelectorAll('.choix-btns button').forEach(function (x) { x.setAttribute('aria-pressed', 'false'); });
        etat[q] = etat[q] || {};
        if (deja) { delete etat[q].v; } else { b.setAttribute('aria-pressed', 'true'); etat[q].v = b.dataset.v; }
        garder(); recap();
      });
    });
    if (r.c) { zone.value = r.c; }
    zone.addEventListener('input', function () { etat[q] = etat[q] || {}; etat[q].c = zone.value.trim(); garder(); recap(); });
  });
  document.getElementById('copier').addEventListener('click', function () {
    var t = document.getElementById('recap').textContent, note = document.getElementById('copie');
    function fait() { note.textContent = 'Copié.'; setTimeout(function () { note.textContent = ''; }, 2500); }
    if (navigator.clipboard && navigator.clipboard.writeText) { navigator.clipboard.writeText(t).then(fait, function () { note.textContent = 'Copie refusée par le navigateur : sélectionne le texte.'; }); }
    else { var z = document.createElement('textarea'); z.value = t; document.body.appendChild(z); z.select(); try { document.execCommand('copy'); fait(); } catch (e) { note.textContent = 'Sélectionne le texte.'; } z.remove(); }
  });
  recap();
})();
