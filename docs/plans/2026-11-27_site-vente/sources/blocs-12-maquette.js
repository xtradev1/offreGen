// Maquette « dix blocs » (2026-12-08). Chargé à la place d'essai.js et de site.js : message des boutons d'essai, barre
// fixe du téléphone (règle d'essai.js, avec la marge de la bande collante), exemples réglés sur le métier, couleur des
// modèles. Rien ne part de la page.
(function () {
  'use strict';
  var d = document, NB = ' ', AP = '’';
  function $$(s, r) { return [].slice.call((r || d).querySelectorAll(s)); }
  d.documentElement.classList.add('js');
  $$('.obs').forEach(function (e) { e.classList.add('vu'); });

  var note = d.createElement('p');
  note.className = 'mq-note'; note.setAttribute('role', 'status'); note.hidden = true;
  d.body.appendChild(note);
  var minuterie = 0;
  function dire(t) { note.textContent = t; note.hidden = false; clearTimeout(minuterie); minuterie = setTimeout(function () { note.hidden = true; }, 3200); }
  $$('[data-essai]').forEach(function (b) { b.addEventListener('click', function () { dire('Maquette : ici s' + AP + 'ouvre la dictée d' + AP + 'essai, inchangée.'); }); });
  $$('a[href^="/"]').forEach(function (a) { a.addEventListener('click', function (ev) { ev.preventDefault(); dire('Maquette : ce lien ouvre ' + a.getAttribute('href') + ' sur le site.'); }); });

  if ('IntersectionObserver' in window) {
    var vus = new Set();
    var veille = new IntersectionObserver(function (es) {
      es.forEach(function (x) { if (x.isIntersecting) { vus.add(x.target); } else { vus.delete(x.target); } });
      d.body.classList.toggle('haut-visible', vus.size > 0);
    }, { threshold: [0, 0.5], rootMargin: '-60px 0px 0px 0px' });
    $$('[data-essai]').forEach(function (x) { if (!x.closest('.pouce') && !x.closest('.bande')) { veille.observe(x); } });
    if (d.getElementById('agenda')) { veille.observe(d.getElementById('agenda')); }
  }

  var barre = d.createElement('div');
  barre.className = 'mq-barre';
  var b = d.createElement('b'); b.textContent = 'Maquette : version 12 (8 décembre)'; barre.appendChild(b);
  if (!d.documentElement.dataset.mqFige) {
    var a = d.createElement('a'); a.href = 'MAQUETTE-conversion-avant.html'; a.textContent = 'Voir la page en service'; barre.appendChild(a);
  }
  d.body.insertBefore(barre, d.body.firstChild);

  // Les exemples : un exemple commun à tous les métiers, puis celui du métier touché dans le bloc 2.
  var M = window.DICTA_METIERS || {}, X = window.DICTA_COUCHE || {};
  var PREST = ['informatique', 'conseil', 'marketing', 'prestation'];
  var COMMUN = {
    dictee: 'Offre pour Madame Lachat, à Delémont. Une installation. La préparation du matériel. Et trois heures de travail, à nonante francs l' + AP + 'heure.',
    phrase: 'Une installation, la préparation du matériel et trois heures de travail à nonante francs',
    lignes: [['Installation', 450, '1 forfait'], ['Préparation du matériel', 120, '1 forfait'], ['Heures de travail', 270, '3' + NB + 'h × 90.00']]
  };
  var choisi = window.dictaMetier || 'peintre';  // l'exemple d'arrivée : un vrai métier, avec ses calculs
  function fmt(n) { var s = (Math.round(n * 100) / 100).toFixed(2).split('.'); return s[0].replace(/\B(?=(\d{3})+(?!\d))/g, AP) + '.' + s[1]; }
  function mettre(cle, t) { $$('[data-bl="' + cle + '"]').forEach(function (e) { e.textContent = t; }); }
  function court(n) { return n % 1 ? fmt(n) : fmt(n).slice(0, -3); }
  function rond(n) { return n % 1 ? fmt(n) : fmt(n).slice(0, -2) + '-'; }
  function ligneApp(l, hors, m) {
    var prix = hors ? l.p : (l.dicte || l.p), div = d.createElement('div'), t = d.createElement('div'), s = d.createElement('span'), b = d.createElement('b');
    function sous(cl, txt) { var e = d.createElement('div'); e.className = cl; e.textContent = txt; div.appendChild(e); }
    div.className = 'ligne' + (hors ? ' bl-opt' : '');
    t.className = 'bl-l-tete';
    s.textContent = l.nom;
    // L'option et la variante portent leur mot dans une étiquette de couleur : se lit sans deviner la couleur (D-0122).
    if (hors) { var n = d.createElement('i'); n.className = 'bl-nat bl-nat-' + (l.nature === 'variante' ? 'var' : 'opt'); n.textContent = l.nature === 'variante' ? 'Variante' : 'Option'; s.appendChild(d.createTextNode(' ')); s.appendChild(n); }
    b.textContent = rond(l.q * prix); t.appendChild(s); t.appendChild(b); div.appendChild(t);
    sous('bl-l-q', qte(l.q, l.u) + ' × ' + court(prix) + NB + 'CHF');
    if (l.calcul && !hors) { sous('bl-l-calc', l.calcul.replace(/ (m²|m|h)\b/g, NB + '$1')); }
    if (l.dicte && !hors) { sous('bl-l-prix', 'Prix adapté' + NB + ': ' + court(l.dicte) + NB + 'CHF au lieu de ' + court(l.p) + NB + 'CHF'); }
    if (hors && l.nature === 'variante') { sous('bl-l-q', 'À la place de «' + NB + m.lignes[l.remplace].nom + NB + '»'); }
    return div;
  }
  function rangee(nom, detail, montant, option) {
    var p = d.createElement('p'), s = d.createElement('span'), pt = d.createElement('small'), b = d.createElement('b');
    if (option) { p.className = 'bl-opt'; }
    s.textContent = nom; pt.textContent = detail; s.appendChild(pt); b.textContent = montant; p.appendChild(s); p.appendChild(b);
    return p;
  }
  function debut(t) {
    t = t.replace(/^Offre pour [^.]*\. /, '');
    var fin = t.search(/francs/);
    if (fin >= 0 && fin + 6 <= 125) { return t.slice(0, fin + 6); }
    if (t.length > 96) { t = t.slice(0, 96); t = t.slice(0, t.lastIndexOf(' ')); }
    return t.replace(/[.,…]+$/, '');
  }
  function qte(q, u) { return q + NB + (q > 1 && (u === 'jour' || u === 'forfait') ? u + 's' : u); }
  var zoneDictee = d.querySelector('.bl-ex-dictee'), tout = d.querySelector('.bl-ex-tout');
  function replier() {
    zoneDictee.classList.remove('ouverte'); tout.setAttribute('aria-expanded', 'false'); tout.textContent = 'Lire la suite';
    var p = zoneDictee.querySelector('.bl-ex-texte'); tout.hidden = p.scrollHeight <= p.clientHeight + 1;
  }
  tout.addEventListener('click', function () {
    var v = !zoneDictee.classList.contains('ouverte');
    zoneDictee.classList.toggle('ouverte', v); tout.setAttribute('aria-expanded', v ? 'true' : 'false'); tout.textContent = v ? 'Replier la dictée' : 'Lire la suite';
  });
  function regler() {
    var m = choisi && M[choisi], x = choisi && X[choisi];
    var lignes = m ? m.lignes.filter(function (l) { return !l.nature; }).map(function (l) { return [l.nom, l.q * (l.dicte || l.p), qte(l.q, l.u) + ' × ' + fmt(l.dicte || l.p)]; }) : COMMUN.lignes;
    var total = 0, h = '';
    lignes.forEach(function (l) { total += l[1]; h += '<p><span></span><b>' + fmt(l[1]) + '</b></p>'; });
    $$('[data-bl="lignes"]').forEach(function (zone) {
      zone.innerHTML = h;
      $$('span', zone).forEach(function (s, i) { s.textContent = lignes[i][0]; });
    });
    // Bloc 2 : chaque mot dicté se retrouve dans l'offre (quantité, prix à l'unité, option ou variante hors du total).
    var hors = m ? m.lignes.filter(function (l) { return l.nature; }) : [];
    $$('[data-bl="detail"]').forEach(function (zone) {
      zone.textContent = '';
      if (m) {
        // Comme dans l'application : la variante sous la ligne qu'elle remplace, les options à la fin.
        m.lignes.forEach(function (l, i) {
          if (l.nature) { return; }
          zone.appendChild(ligneApp(l, false, m));
          m.lignes.forEach(function (v) { if (v.nature === 'variante' && v.remplace === i) { zone.appendChild(ligneApp(v, true, m)); } });
        });
        hors.forEach(function (l) { if (l.nature !== 'variante') { zone.appendChild(ligneApp(l, true, m)); } });
      } else { lignes.forEach(function (l) { zone.appendChild(rangee(l[0], l[2], fmt(l[1]), false)); }); }
    });
    if (liste) { liste.value = choisi || ''; }
    // Sous la dictée : ce que Dicta en a fait.
    var avecCalcul = m ? m.lignes.filter(function (l) { return l.calcul; })[0] : null;
    mettre('fait-calc', avecCalcul ? avecCalcul.calcul.replace(/ (m²|m|h)\b/g, NB + '$1') : 'Dicta reprend les quantités que vous dictez.');
    var nVar = hors.filter(function (l) { return l.nature === 'variante'; }).length, nOpt = hors.length - nVar;
    mettre('fait-opt', nVar && nOpt ? 'Options et variantes à part' : (nVar ? 'Les variantes sont séparées' : 'Les options sont séparées'));
    mettre('geste3', (m && /^Monsieur/.test(m.client) ? 'Votre client' : 'Votre cliente') + ' reçoit le PDF.');
    mettre('total', 'CHF' + NB + rond(total));
    mettre('total-l', hors.length ? 'Total hors ' + [nOpt ? 'option' : '', nVar ? 'variante' : ''].filter(Boolean).join(' et ') : 'Total');
    mettre('nb', lignes.length + ' prestations' + (nVar ? ', ' + nVar + ' variante' + (nVar > 1 ? 's' : '') : '') + (nOpt ? ', ' + nOpt + ' option' + (nOpt > 1 ? 's' : '') : ''));
    mettre('dictee', '«' + NB + (m ? m.dictee : COMMUN.dictee) + NB + '»');
    mettre('phrase', '«' + NB + (m ? debut(m.dictee) : COMMUN.phrase) + '…' + NB + '»');
    mettre('qui', m ? 'Exemple · ' + m.libelle : 'Exemple');
    mettre('geste2', PREST.indexOf(choisi) >= 0 ? 'Ajustez vos tarifs.' : 'Ajustez vos prix.');
    $$('.bl-metiers [data-m]').forEach(function (p) { p.setAttribute('aria-pressed', p.dataset.m === choisi ? 'true' : 'false'); });
    replier();
  }
  // Un métier touché règle aussi le reste de la page (fenêtre d'essai, adresse /metiers/…) par le bouton d'origine, gardé caché.
  function choisir(k) {
    choisi = k;
    var origine = d.querySelector('#mt-liste .mt-puce[data-m="' + k + '"]');
    if (origine) { origine.click(); }
    regler();
  }
  $$('.bl-metiers [data-m]').forEach(function (p) { p.addEventListener('click', function () { choisir(p.dataset.m); }); });
  // Au téléphone : une liste, pour voir l'offre au plus vite.
  var liste = d.querySelector('.bl-m-select');
  $$('.bl-metiers [data-m]').forEach(function (p) { var o = d.createElement('option'); o.value = p.dataset.m; o.textContent = p.textContent; liste.appendChild(o); });
  liste.addEventListener('change', function () { choisir(liste.value); });
  regler();
  window.addEventListener('resize', function () { if (!zoneDictee.classList.contains('ouverte')) { replier(); } });

  // Un modèle touché s'ouvre en grand, avec la couleur choisie.
  var loupe = d.querySelector('.bl-loupe');
  $$('.bl-modeles button.bl-feuille').forEach(function (f) {
    f.addEventListener('click', function () {
      var img = f.querySelector('img');
      loupe.querySelector('img').src = img.src; loupe.querySelector('img').alt = img.alt;
      loupe.querySelector('p').textContent = f.parentNode.querySelector('figcaption').textContent;
      loupe.showModal();
    });
  });
  loupe.querySelector('.bl-loupe-x').addEventListener('click', function () { loupe.close(); });
  loupe.addEventListener('click', function (ev) { if (ev.target === loupe) { loupe.close(); } });
  loupe.querySelector('.bl-feuille').addEventListener('click', function () { loupe.classList.toggle('grand'); });
  loupe.addEventListener('close', function () { loupe.classList.remove('grand'); });

  // Simulateur : au téléphone, les réglages sont repliés à l'arrivée.
  var regler2 = d.querySelector('.bl-regler');
  var etroit = matchMedia('(max-width: 860px)');
  function plier() { if (regler2) { regler2.open = !etroit.matches; } }
  plier();
  if (etroit.addEventListener) { etroit.addEventListener('change', plier); }

  // Simulateur : le verdict se calcule sur les réglages du moment.
  function verdict() {
    var v = function (c) { return +d.getElementById('c-' + c).dataset.v; };
    var o = v('offres'), abo = o <= 20 ? 44 : 88, parOffre = v('minutes') / 60 * v('heure'), n = Math.ceil(abo / parOffre - 1e-9);
    var mn = Math.round(o * v('minutes')), hh = Math.floor(mn / 60), rr = mn % 60;
    mettre('heures-c', hh ? hh + NB + 'h' + (rr ? NB + (rr < 10 ? '0' : '') + rr : '') : rr + NB + 'min');
    mettre('rentable', n > o ? 'Avec ces réglages, le temps gagné vaut moins que l' + AP + 'abonnement.'
      : 'Rentabilisé dès votre ' + (n === 1 ? 'première' : n + 'e') + NB + 'offre du mois.');
    $$('[data-bl="equipe"]').forEach(function (e) { e.hidden = o <= 20; });
    // Aux bornes d'un réglage, le bouton s'éteint.
    $$('.pas-c', d.getElementById('calculette')).forEach(function (b) {
      var s = d.getElementById('c-' + b.dataset.c), val = +s.dataset.v;
      b.disabled = +b.dataset.pas < 0 ? val <= +s.dataset.min : val >= +s.dataset.max;
    });
  }
  var calc = d.getElementById('calculette');
  // Les réglages sont tenus par vente.js : on suit leurs valeurs plutôt que les clics.
  var suivi = new MutationObserver(verdict);
  ['offres', 'minutes', 'heure', 'montant', 'sans', 'rappel'].forEach(function (c) { suivi.observe(d.getElementById('c-' + c), { attributes: true, childList: true, characterData: true, subtree: true }); });
  verdict();

  // La couleur de l'entreprise sur les trois modèles.
  var pastilles = $$('.bl-couleurs button');
  pastilles.forEach(function (p) {
    p.addEventListener('click', function () {
      pastilles.forEach(function (q) { q.setAttribute('aria-pressed', q === p ? 'true' : 'false'); });
      $$('.bl-teinte').forEach(function (t) { t.style.backgroundColor = p.dataset.t; t.classList.toggle('on', !!p.dataset.t); });
    });
  });
})();
