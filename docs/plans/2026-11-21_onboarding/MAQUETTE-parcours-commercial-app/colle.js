/* Colle du prototype : posée dans chaque écran capturé de la vraie application. Rien n'est envoyé : le geste attendu
   (window.ECRAN.clic) mène à l'écran suivant, les champs se remplissent, les volets <details> s'ouvrent ; les autres
   boutons et liens montrent où toucher. Les textes du lot 14 se posent ici, corrigés ou d'aujourd'hui (#avant). */
(function () {
  'use strict';
  var E = window.ECRAN || {}, AVANT = location.hash === '#avant';
  // Le défilement de la vraie page au moment de la capture : l'anneau du guide, posé en position fixe, retombe sur sa cible.
  if (E.defile) { window.addEventListener('load', function () { window.scrollTo(0, E.defile); }); }
  function dire(m) { try { parent.postMessage(m, '*'); } catch (e) {} }

  // ---------- Les textes du lot 14 ----------
  function motif(t) {
    return t.replace(/[.*+?^${}()|[\]\\]/g, '\\$&').replace(/ /g, '[\\s\\u00a0\\u202f]+').replace(/([:;?!»])/g, '$1').replace(/«/g, '«');
  }
  function insecables(t) { return t.replace(/ ([:;?!»])/g, '\u202f$1').replace(/« /g, '«\u202f'); }
  var regles = (window.TEXTES_LOT14 || []).map(function (r) {
    var m = motif(r[0]);
    return { re: new RegExp(r[2] === 'seul' ? '^[\\s\\u00a0\\u202f]*' + m + '[\\s\\u00a0\\u202f]*$' : m), ancien: r[0], nouveau: insecables(r[1]), seul: r[2] === 'seul' };
  });
  function poserTextes() {
    var w = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT, null), n, a = [];
    while ((n = w.nextNode())) { if (n.parentNode && !/^(SCRIPT|STYLE|TEXTAREA)$/.test(n.parentNode.nodeName)) a.push(n); }
    a.forEach(function (n) {
      for (var i = 0; i < regles.length; i++) {
        var r = regles[i], m = r.re.exec(n.data);
        if (!m) continue;
        var s = document.createElement('span');
        s.className = 'mq-tx' + (AVANT ? ' mq-avant' : '');
        s.textContent = AVANT ? m[0].trim() : r.nouveau;
        s.title = AVANT ? 'Corrigé : ' + r.nouveau : 'Aujourd\'hui : ' + m[0].trim();
        if (r.seul) { n.parentNode.replaceChild(s, n); return; }
        var apres = n.splitText(m.index); apres.data = apres.data.slice(m[0].length);
        n.parentNode.insertBefore(s, apres);
        return;
      }
    });
  }

  // ---------- Le geste attendu ----------
  // Le sélecteur vient de la capture (Playwright) : « :has-text("…") » y est permis, pas dans le navigateur.
  function cibles() {
    if (!E.clic) return [];
    var l = [];
    E.clic.split(/,(?![^(]*\))/).forEach(function (part) {
      var m = part.match(/^(.*?):has-text\(["'](.+?)["']\)\s*$/), base = (m ? m[1] : part).trim() || '*', texte = m ? m[2] : null;
      try {
        Array.prototype.slice.call(document.querySelectorAll(base)).forEach(function (el) {
          if (!texte || el.textContent.replace(/\s+/g, ' ').indexOf(texte) !== -1) l.push(el);
        });
      } catch (e) {}
    });
    return l;
  }
  function montrer() {
    cibles().slice(0, 1).forEach(function (c) {
      c.scrollIntoView({ block: 'nearest' });
      c.classList.remove('mq-montre'); void c.offsetWidth; c.classList.add('mq-montre');
    });
  }
  function surCible(ev) {
    var t = ev.target, l = cibles();
    for (var i = 0; i < l.length; i++) {
      if (l[i].contains(t)) return true;
      var r = l[i].getBoundingClientRect();
      if (ev.clientX >= r.left && ev.clientX <= r.right && ev.clientY >= r.top && ev.clientY <= r.bottom) return true;
    }
    return false;
  }
  document.addEventListener('click', function (ev) {
    if (surCible(ev)) { ev.preventDefault(); ev.stopPropagation(); dire({ go: 1 }); return; }
    var t = ev.target;
    if (t.closest('summary, label, input, select, textarea, [data-oeil], .dx-tete button')) return;
    var b = t.closest('a, button, [role="button"], .micro-central');
    if (b) { ev.preventDefault(); ev.stopPropagation(); montrer(); dire({ rate: 1 }); }
  }, true);
  document.addEventListener('submit', function (ev) { ev.preventDefault(); }, true);
  document.addEventListener('keydown', function (ev) { if (ev.key === 'Enter' && ev.target.nodeName === 'INPUT') ev.preventDefault(); }, true);
  window.addEventListener('message', function (ev) { if (ev.data && ev.data.montrer) montrer(); });
  // La bascule des textes ne change que l'ancre (#avant) : sans rechargement, l'écran garderait ses textes.
  window.addEventListener('hashchange', function () { location.reload(); });

  function pret() {
    poserTextes();
    if (E.auto) setTimeout(function () { dire({ go: 1 }); }, E.auto);
    dire({ pret: E.id, geste: !!E.clic });
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', pret); else pret();
})();
