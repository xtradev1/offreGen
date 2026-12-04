// Maquette des propositions de Chat (4 décembre 2026) : menu du téléphone, vidéo en fenêtre, onglets du contact,
// vignette du modèle choisi gardée visible dans la rangée. Chargé après les scripts du site.
(function () {
  var d = document;
  var burger = d.querySelector('.burger'), menu = d.getElementById('menu-m');
  if (burger && menu) {
    burger.addEventListener('click', function () {
      var ouvrir = menu.hidden;
      menu.hidden = !ouvrir;
      burger.setAttribute('aria-expanded', String(ouvrir));
    });
    menu.addEventListener('click', function (ev) {
      if (ev.target.closest('a')) { menu.hidden = true; burger.setAttribute('aria-expanded', 'false'); }
    });
  }
  var fen = d.getElementById('video-d'), video = d.getElementById('video-dicta');
  if (fen && video) {
    d.querySelectorAll('[data-video-ouvrir]').forEach(function (b) {
      b.addEventListener('click', function (ev) {
        ev.preventDefault();
        fen.showModal();
        var p = video.play();
        if (p && p.catch) { p.catch(function () {}); }
      });
    });
    d.querySelectorAll('[data-video-fermer]').forEach(function (b) { b.addEventListener('click', function () { fen.close(); }); });
    fen.addEventListener('click', function (ev) { if (ev.target === fen) { fen.close(); } });
    fen.addEventListener('close', function () { video.pause(); });
  }
  // « Poser une question » et « Réserver une démo » (bloc final, pied de page) déplient le vrai formulaire sur l'onglet
  // voulu ; ses propres onglets restent dans la page, masqués, et c'est eux qu'on actionne.
  var form = d.querySelector('.fin-form');
  d.querySelectorAll('[data-onglet-vers]').forEach(function (a) {
    a.addEventListener('click', function () {
      var voie = a.dataset.ongletVers, onglet = d.querySelector('#agenda [data-onglet="' + voie + '"]');
      if (form) { form.hidden = false; }
      if (onglet) { onglet.click(); }
      d.querySelectorAll('.fin-voies [data-onglet-vers]').forEach(function (b) { b.setAttribute('aria-pressed', String(b.dataset.ongletVers === voie)); });
      if (a.tagName === 'BUTTON' && form) {
        var champ = form.querySelector('form:not([hidden]) input, form:not([hidden]) textarea');
        form.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
        if (champ && !matchMedia('(pointer: coarse)').matches) { champ.focus({ preventScroll: true }); }
      }
    });
  });
  var rangee = d.querySelector('#image .puces');
  if (rangee && 'MutationObserver' in window) {
    new MutationObserver(function () {
      var choisi = rangee.querySelector('[aria-pressed="true"]');
      if (!choisi || rangee.scrollWidth <= rangee.clientWidth) { return; }
      // Seulement quand la rangée est entière à l'écran, et sans animation : un défilement doux de la rangée
      // interrompt celui de la page (relevé : le lien « Tarifs » du menu s'arrêtait 1792 px trop tôt).
      var r = rangee.getBoundingClientRect();
      if (r.top < 0 || r.bottom > innerHeight) { return; }
      rangee.scrollLeft = Math.max(0, choisi.offsetLeft - (rangee.clientWidth - choisi.offsetWidth) / 2);
    }).observe(rangee, { subtree: true, attributes: true, attributeFilter: ['aria-pressed'] });
  }
})();
