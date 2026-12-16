// L'animation de la bienvenue d'un commercial (templates/admin/_animation_demo.html.twig, chantier onboarding,
// lot 12). Chaque propriété est une fonction du temps t : pause, saut et reprise sont exacts. Elle démarre quand
// elle est visible, se met en pause hors de l'écran, et montre une image fixe par partie si le téléphone demande
// moins de mouvements. Les libellés des barres du bas reprennent ceux de templates/admin/_menu.html.twig.
(function () {
  'use strict';
  var IC = {
    suivi: '<path d="M4 20h16M7 20v-6M12 20V6M17 20v-9"/>',
    fiche: '<rect x="3" y="5" width="18" height="14" rx="2"/><circle cx="9" cy="11" r="2"/><path d="M6 16c.6-1.5 1.7-2.3 3-2.3s2.4.8 3 2.3M15 10h3.5M15 13.5h2.5"/>',
    gens: '<circle cx="9" cy="8" r="3.2"/><path d="M3 20c0-3.3 2.7-6 6-6s6 2.7 6 6M16 5.2a3.2 3.2 0 0 1 0 5.6M18 14.5c1.8.9 3 2.8 3 5"/>',
    echange: '<path d="M5 8h13l-3-3M19 16H6l3 3"/>',
    points: '<path d="M5 12h.01M12 12h.01M19 12h.01" stroke-width="3.2"/>',
    doc: '<path d="M7 3h7l4 4v14H7zM14 3v4h4M10 12h5M10 16h5"/>',
    recu: '<path d="M6 3h12v18l-3-2-3 2-3-2-3 2zM9 8h6M9 12h6"/>',
    micro: '<rect x="9" y="3" width="6" height="11" rx="3"/><path d="M5 11a7 7 0 0 0 14 0M12 18v3"/>',
    avion: '<path d="M21 3L3 10.5l7 2.5 2.5 7z"/>',
    coche: '<path d="M5 12.5l4.5 4.5L19 7.5"/>',
    retour: '<path d="M14 6l-6 6 6 6"/>',
    croix: '<path d="M6 6l12 12M18 6L6 18"/>',
    pause: '<path d="M9 6v12M15 6v12" stroke-width="2.6"/>'
  };
  var BARRES = {
    equipe: [['suivi', 'Mon suivi'], ['fiche', 'Prospects'], ['gens', 'Clients'], ['echange', 'Mon espace'], ['points', 'Plus']],
    app: [['doc', 'Offres'], ['gens', 'Clients'], null, ['recu', 'Factures'], ['points', 'Plus']]
  };
  var ACTES = [0, 8.4, 15.6, 36.6, 44], T = 44;
  var POSES = [7.4, 13.6, 31.4, 42.5];
  // Lue 50 % plus lentement que la scène n'est écrite : 66 secondes (Xavier, 2026-12-08).
  var VITESSE = 2 / 3;
  var COURRIEL = 'j.roux@exemple.ch';
  var VUES = {
    'a-suivi': [[0, 1.45], [37.45, 99]], 'a-clients': [[1.45, 2.75]], 'a-nouvelle': [[2.75, 5.35]], 'a-qr': [[5.35, 37.45]],
    'b-veille': [[0, 8.8]], 'b-camera': [[8.8, 11.05]], 'b-entrer': [[11.05, 14.25]], 'b-offres': [[14.25, 23.05], [37.1, 99]],
    'b-attente': [[23.05, 28.2]], 'b-offre': [[28.2, 32.25]], 'b-pdf': [[32.25, 37.1]]
  };
  var TAPS = {
    a: [['[data-k="a-suivi"] .dx-onglets > span:nth-child(3)', 1.3], ['[data-k="a-creer1"]', 2.6], ['[data-k="a-peintre"]', 4.0], ['[data-k="a-creer2"]', 5.2], ['[data-k="a-termine"]', 37.3]],
    b: [['[data-k="b-lien"]', 10.9], ['[data-k="b-commencer"]', 14.1], ['[data-k="b-micro"]', 16.4], ['[data-k="b-terminer"]', 22.9], ['[data-k="b-juste"]', 30.6], ['[data-k="b-generer"]', 32.1], ['[data-k="b-envoyer"]', 34.0]]
  };

  function borne(x) { return x < 0 ? 0 : x > 1 ? 1 : x; }
  function seg(t, a, b) { return borne((t - a) / (b - a)); }
  function eo(x) { return 1 - Math.pow(1 - x, 3); }
  function eio(x) { return x < 0.5 ? 4 * x * x * x : 1 - Math.pow(-2 * x + 2, 3) / 2; }
  function mix(a, b, k) { return a + (b - a) * k; }
  function bosse(t, a, b) { return t <= a || t >= b ? 0 : Math.sin(Math.PI * (t - a) / (b - a)); }
  function alea(n) { var x = Math.sin(n * 127.1 + 3.7) * 43758.5453; return x - Math.floor(x); }
  function chf(x) { var s = x.toFixed(2).split('.'); return s[0].replace(/\B(?=(\d{3})+(?!\d))/g, '’') + '.' + s[1]; }
  function deux(n) { return (n < 10 ? '0' : '') + n; }

  function codeQr(el) {
    var N = 25, c = [], i, j, s;
    for (i = 0; i < N * N; i++) { c[i] = alea(i + 11) > 0.52 ? 1 : 0; }
    function repere(x, y) {
      for (i = -1; i < 8; i++) { for (j = -1; j < 8; j++) {
        var X = x + i, Y = y + j; if (X < 0 || X >= N || Y < 0 || Y >= N) { continue; }
        var dedans = i >= 0 && i <= 6 && j >= 0 && j <= 6;
        c[Y * N + X] = dedans && (i === 0 || i === 6 || j === 0 || j === 6 || (i >= 2 && i <= 4 && j >= 2 && j <= 4)) ? 1 : 0;
      } }
    }
    repere(0, 0); repere(N - 7, 0); repere(0, N - 7);
    s = '<svg viewBox="0 0 ' + N + ' ' + N + '" shape-rendering="crispEdges">';
    for (j = 0; j < N; j++) { for (i = 0; i < N; i++) { if (c[j * N + i]) { s += '<rect x="' + i + '" y="' + j + '" width="1.03" height="1.03"/>'; } } }
    el.innerHTML = s + '</svg>';
  }

  function Animation(racine) {
    function q(s) { return racine.querySelector(s); }
    function k(n) { return q('[data-k="' + n + '"]'); }
    var scene = q('.dx-scene'), plan = k('plan'), jouer = q('.dx-jouer'), actes = racine.querySelectorAll('.dx-actes button');
    var pied = q('.dx-legende'), bas = document.querySelector('.bas');
    var chip = k('chip'), phrase = k('phrase'), legendes = Array.prototype.slice.call(racine.querySelectorAll('.dx-lu li'));
    var reduit = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    var t = 0, joue = false, dernier = 0, S = 1, decalage = 0, mobile = false, legende = -2, vu = false, pauseAuto = false, i;

    Array.prototype.forEach.call(racine.querySelectorAll('[data-barre]'), function (b) {
      var ici = +b.getAttribute('data-ici');
      b.innerHTML = BARRES[b.getAttribute('data-barre')].map(function (e, n) {
        if (!e) { return '<span class="dx-micro" data-k="b-micro"><i data-ic="micro"></i></span>'; }
        return '<span' + (n === ici ? ' class="ici"' : '') + '><i data-ic="' + e[0] + '"></i>' + e[1] + '</span>';
      }).join('');
    });
    Array.prototype.forEach.call(racine.querySelectorAll('[data-ic]'), function (e) { e.innerHTML = '<svg viewBox="0 0 24 24">' + IC[e.getAttribute('data-ic')] + '</svg>'; });
    Array.prototype.forEach.call(racine.querySelectorAll('[data-qr]'), codeQr);
    var ondes = k('b-ondes'), barres = [];
    for (i = 0; i < 34; i++) { barres.push(ondes.appendChild(document.createElement('i'))); }
    var bulle = k('bulle'), mots = bulle.textContent.trim().split(/ +/), cumul = 0, heures = [];
    bulle.textContent = '';
    mots = mots.map(function (m) {
      var s = document.createElement('span'); s.textContent = m + ' '; bulle.appendChild(s);
      heures.push(cumul); cumul += m.length + 2 + (/[.:]$/.test(m) ? 7 : /,$/.test(m) ? 3 : 0);
      return s;
    });
    heures = heures.map(function (h) { return 17.2 + 5.1 * h / cumul; });

    var vues = Object.keys(VUES).map(function (n) { return { el: k(n), iv: VUES[n] }; });
    var ecrans = { a: k('ecran-a'), b: k('ecran-b') };
    var taps = {};
    ['a', 'b'].forEach(function (tel) { taps[tel] = TAPS[tel].map(function (d) { return { el: q(d[0]), t: d[1], c: [0, 0] }; }); });
    function centre(el, base) { var x = el.offsetWidth / 2, y = el.offsetHeight / 2, n = el; while (n && n !== base) { x += n.offsetLeft; y += n.offsetTop; n = n.offsetParent; } return [x, y]; }
    function reperer() { ['a', 'b'].forEach(function (tel) { taps[tel].forEach(function (n) { n.c = centre(n.el, ecrans[tel]); }); }); }

    var E = {};
    ['tel-a', 'tel-b', 'qui-a', 'qui-b', 'a-vide', 'a-demo', 'a-amenes', 'a-peintre', 'a-qrimg', 'b-qrimg', 'b-coins', 'b-lien', 'b-courriel', 'b-curseur', 'b-neuve',
      'b-voile', 'b-feuille', 'b-point', 'b-minuteur', 'b-anneau', 'b-e1', 'b-e2', 'b-e3', 'b-l0', 'b-l1', 'b-l2', 'b-total', 'b-page', 'b-toast',
      'doigt-a', 'rond-a', 'doigt-b', 'rond-b', 'cadenas'].forEach(function (n) { E[n] = k(n); });

    function mesurer() {
      var w = scene.clientWidth; if (!w) { return; }
      mobile = w < 560; racine.classList.toggle('etroit', mobile);
      var large = mobile ? 330 : 720, haut = mobile ? 470 : 580;
      // La scène et sa légende tiennent au-dessus de la barre du bas de l'application, sans défilement.
      if (bas) { haut = Math.max(320, Math.min(haut, window.innerHeight - bas.offsetHeight - scene.getBoundingClientRect().top - window.pageYOffset - pied.offsetHeight - 32)); }
      S = Math.min(w / large, haut / 620); decalage = (w - large * S) / 2;
      scene.style.height = Math.round(620 * S) + 'px';
      dessiner(t);
    }

    function doigt(tel) {
      var liste = taps[tel], el = E['doigt-' + tel], rond = E['rond-' + tel], o = 0, cible = -1, n, i;
      for (i = 0; i < liste.length; i++) {
        n = liste[i];
        o = Math.max(o, seg(t, n.t - 0.9, n.t - 0.62) * (1 - seg(t, n.t + 0.3, n.t + 0.5)));
        n.el.classList.toggle('dx-appui', t >= n.t - 0.03 && t < n.t + 0.2);
        if (cible < 0 && t <= n.t + 0.5) { cible = i; }
      }
      if (cible < 0) { el.style.opacity = 0; rond.style.opacity = 0; return; }
      n = liste[cible];
      var avant = liste[cible - 1], de = avant && n.t - avant.t < 1.7 ? avant.c : [n.c[0] + 30, n.c[1] + 56];
      var kd = eio(seg(t, n.t - 0.72, n.t - 0.12)), kr = seg(t, n.t, n.t + 0.5);
      el.style.opacity = o;
      el.style.transform = 'translate(' + mix(de[0], n.c[0], kd) + 'px,' + mix(de[1], n.c[1], kd) + 'px) scale(' + (1 - 0.2 * bosse(t, n.t - 0.1, n.t + 0.16)) + ')';
      rond.style.opacity = t >= n.t ? (1 - kr) * 0.85 : 0;
      rond.style.transform = 'translate(' + n.c[0] + 'px,' + n.c[1] + 'px) scale(' + (0.5 + 1.8 * kr) + ')';
    }

    function dessiner(t) {
      var x, y, i, kk;
      // La caméra : au téléphone, elle glisse d'un appareil à l'autre.
      var cam = mobile ? mix(mix(30, 360, eio(seg(t, 8.4, 9.3))), 48, eio(seg(t, 36.6, 37.5))) : 0;
      plan.style.transform = 'translate(' + (decalage - cam * S) + 'px,0) scale(' + S + ')';
      var oA = mix(mix(1, 0.42, seg(t, 15.6, 16.2)), 1, seg(t, 36.4, 37));
      var oB = mix(mix(mix(0.42, 1, seg(t, 8.2, 8.9)), 0.6, seg(t, 36.6, 37.2)), 1, seg(t, 40.5, 41));
      var cloche = eio(seg(t, 8.7, 9.6)) * (1 - eio(seg(t, 10.9, 11.6)));
      if (mobile) { oA = 1; oB = 1; cloche = 0; }
      E['tel-a'].style.opacity = oA; E['tel-a'].style.transform = 'scale(' + mix(0.965, 1, (oA - 0.42) / 0.58) + ')';
      E['tel-b'].style.opacity = oB; E['tel-b'].style.transform = 'translateX(' + (-22 * cloche) + 'px) rotate(' + (-5 * cloche) + 'deg) scale(' + mix(0.965, 1, (oB - 0.42) / 0.58) + ')';
      E['qui-a'].style.opacity = mix(0.4, 1, (oA - 0.42) / 0.58); E['qui-b'].style.opacity = mix(0.4, 1, (oB - 0.42) / 0.58);

      vues.forEach(function (v) {
        kk = 0;
        v.iv.forEach(function (iv) { if (t >= iv[0]) { kk = Math.max(kk, (iv[0] <= 0 ? 1 : eo(seg(t, iv[0], iv[0] + 0.32))) * (1 - seg(t, iv[1], iv[1] + 0.22))); } });
        v.el.style.opacity = kk; v.el.style.visibility = kk > 0 ? 'visible' : 'hidden'; v.el.style.transform = 'translateX(' + ((1 - kk) * 14) + 'px)';
      });

      // Le téléphone du commercial.
      E['a-peintre'].classList.toggle('choisi', t >= 4);
      kk = eo(seg(t, 5.45, 6.15)); E['a-qrimg'].style.opacity = kk; E['a-qrimg'].style.transform = 'scale(' + mix(0.88, 1, kk) + ')';
      E['a-vide'].style.opacity = 1 - seg(t, 37.55, 37.7);
      kk = eo(seg(t, 37.7, 38.2)); E['a-demo'].style.opacity = kk; E['a-demo'].style.transform = 'translateY(' + ((1 - kk) * 10) + 'px)';
      E['a-amenes'].textContent = t >= 38.6 ? '1' : '0'; E['a-amenes'].style.transform = 'scale(' + (1 + 0.3 * bosse(t, 38.6, 39.05)) + ')';
      E['a-amenes'].style.color = t >= 38.6 && t < 40.3 ? '#C4552D' : '';

      // Le téléphone du client : l'appareil photo, le courriel.
      kk = eo(seg(t, 8.9, 10)); E['b-qrimg'].style.transform = 'scale(' + mix(0.5, 1, kk) + ') rotate(' + mix(-10, 2, kk) + 'deg)'; E['b-qrimg'].style.filter = 'blur(' + mix(2.5, 0, kk) + 'px)';
      E['b-coins'].style.opacity = seg(t, 9.4, 9.7); E['b-coins'].style.transform = 'scale(' + mix(1.32, 1, eo(seg(t, 9.5, 10.15))) + ')';
      kk = eo(seg(t, 10.15, 10.45)); E['b-lien'].style.opacity = kk; E['b-lien'].style.transform = 'translateY(' + ((1 - kk) * -8) + 'px)';
      E['b-courriel'].textContent = COURRIEL.slice(0, Math.round(COURRIEL.length * seg(t, 11.7, 13.4)));
      E['b-curseur'].style.opacity = Math.floor(t * 2.4) % 2 ? 1 : 0.15;
      E['b-neuve'].hidden = t < 37.1;

      // La dictée.
      kk = eo(seg(t, 16.5, 16.95)) * (1 - seg(t, 22.98, 23.12));
      E['b-voile'].style.opacity = kk; E['b-voile'].style.visibility = kk > 0 ? 'visible' : 'hidden';
      E['b-feuille'].style.visibility = kk > 0 ? 'visible' : 'hidden'; E['b-feuille'].style.transform = 'translateY(' + ((1 - kk) * 100) + '%)';
      E['b-point'].style.opacity = 0.45 + 0.55 * Math.abs(Math.sin(t * 3.1));
      x = Math.floor(seg(t, 17, 22.9) * 19); E['b-minuteur'].textContent = '00:' + deux(x);
      var souffle = seg(t, 17.05, 17.4) * (1 - seg(t, 22.4, 22.9)) * (0.4 + 0.6 * Math.abs(Math.sin(t * 2.3 + 1)));
      for (i = 0; i < barres.length; i++) { barres[i].style.transform = 'scaleY(' + (0.08 + 0.92 * souffle * (0.2 + 0.8 * Math.abs(Math.sin(i * 0.9 + t * 7.3) * Math.cos(i * 0.37 - t * 4.1)))) + ')'; }
      kk = eo(seg(t, 17, 17.3)) * (1 - seg(t, 22.9, 23.1)); bulle.style.opacity = kk; bulle.style.transform = 'translateY(' + ((1 - kk) * 8) + 'px)';
      y = -1;
      for (i = 0; i < mots.length; i++) { mots[i].style.opacity = seg(t, heures[i], heures[i] + 0.14); if (t >= heures[i]) { y = i; } }
      for (i = 0; i < mots.length; i++) { mots[i].classList.toggle('courant', i === y && t < 22.5); }

      // L'attente, l'offre, le PDF.
      E['b-anneau'].style.strokeDashoffset = 263.9 * (1 - eio(seg(t, 23.2, 27.95)));
      [['b-e1', 24.3], ['b-e2', 26.1], ['b-e3', 27.9]].forEach(function (e, n, tout) {
        E[e[0]].classList.toggle('fait', t >= e[1]); E[e[0]].classList.toggle('encours', t < e[1] && (n === 0 || t >= tout[n - 1][1]));
      });
      for (i = 0; i < 3; i++) { kk = eo(seg(t, 28.45 + i * 0.28, 28.85 + i * 0.28)); E['b-l' + i].style.opacity = kk; E['b-l' + i].style.transform = 'translateY(' + ((1 - kk) * 8) + 'px)'; }
      E['b-total'].textContent = 'CHF ' + chf(2110.1 * eo(seg(t, 29.2, 30.1)));
      E['b-l2'].classList.toggle('confirme', t >= 30.6);
      kk = eo(seg(t, 32.3, 32.8)); x = eio(seg(t, 34.15, 34.9));
      E['b-page'].style.opacity = kk * (1 - seg(t, 34.6, 34.9));
      E['b-page'].style.transform = 'translate(' + (64 * x) + 'px,' + ((1 - kk) * 40 - 250 * x) + 'px) rotate(' + (14 * x) + 'deg) scale(' + (mix(0.94, 1, kk) * (1 - 0.82 * x)) + ')';
      kk = eo(seg(t, 34.7, 35)) * (1 - seg(t, 36.7, 37)); E['b-toast'].style.opacity = kk; E['b-toast'].style.transform = 'translateY(' + ((1 - kk) * 8) + 'px)';

      doigt('a'); doigt('b');

      kk = eo(seg(t, 40.7, 41.2)); E.cadenas.style.opacity = kk; E.cadenas.style.transform = 'scale(' + mix(0.4, 1, kk) + ')';

      // La légende : les phrases de la liste lue par les lecteurs d'écran.
      var n = -1;
      for (i = 0; i < legendes.length; i++) { if (t >= +legendes[i].getAttribute('data-de') && t < +legendes[i].getAttribute('data-a')) { n = i; } }
      if (n < 0 && t >= T) { n = legendes.length - 1; }
      if (n !== legende) {
        legende = n;
        var li = legendes[n];
        phrase.innerHTML = li ? li.innerHTML : '';
        chip.textContent = li ? (li.getAttribute('data-qui') === 'a' ? E['qui-a'] : E['qui-b']).textContent : '';
        chip.className = 'dx-chip' + (li && li.getAttribute('data-qui') === 'b' ? ' b' : '');
        chip.style.visibility = li ? 'visible' : 'hidden';
      }
      if (legendes[n]) {
        var de = +legendes[n].getAttribute('data-de'), a = +legendes[n].getAttribute('data-a');
        kk = (de <= 0 ? 1 : seg(t, de, de + 0.3)) * (a >= T ? 1 : 1 - seg(t, a - 0.22, a));
        phrase.style.opacity = kk; chip.style.opacity = kk;
        var verbe = t < 28.1 ? 1 : t < 32.1 ? 2 : 3;
        Array.prototype.forEach.call(phrase.querySelectorAll('[data-v]'), function (s) { s.classList.toggle('dit', +s.getAttribute('data-v') === verbe); });
      }
      for (i = 0; i < actes.length; i++) { actes[i].firstElementChild.style.setProperty('--k', seg(t, ACTES[i], ACTES[i + 1])); }
    }

    function etat() {
      jouer.classList.toggle('lecture', joue);
      jouer.setAttribute('aria-label', jouer.getAttribute(joue ? 'data-pause' : t >= T ? 'data-revoir' : 'data-lire'));
    }
    function tic(maintenant) {
      if (!joue) { return; }
      t += VITESSE * Math.min(0.1, (maintenant - dernier) / 1000); dernier = maintenant;
      if (t >= T) { t = T; joue = false; etat(); }
      dessiner(t);
      if (joue) { requestAnimationFrame(tic); }
    }
    function lire() { if (joue) { return; } if (t >= T) { t = 0; } joue = true; dernier = performance.now(); etat(); requestAnimationFrame(tic); }
    function arreter() { joue = false; etat(); }
    function aller(x) { joue = false; t = Math.max(0, Math.min(T, x)); etat(); dessiner(t); }

    jouer.addEventListener('click', function () { pauseAuto = false; if (joue) { arreter(); } else { lire(); } });
    Array.prototype.forEach.call(actes, function (b, n) {
      b.style.flexGrow = ACTES[n + 1] - ACTES[n];
      b.addEventListener('click', function () { pauseAuto = false; if (reduit) { aller(POSES[n]); } else { t = ACTES[n]; dessiner(t); lire(); } });
    });
    // Les flèches : la partie suivante, ou le début de la partie en cours (la précédente si on vient d'y entrer).
    function partie() { for (var n = ACTES.length - 2; n > 0; n--) { if (t >= ACTES[n] - 0.01) { return n; } } return 0; }
    function sauter(n) {
      pauseAuto = false;
      n = Math.max(0, Math.min(ACTES.length - 2, n));
      if (reduit) { aller(POSES[n]); } else { t = ACTES[n]; dessiner(t); lire(); }
    }
    Array.prototype.forEach.call(racine.querySelectorAll('[data-saut]'), function (b) {
      b.addEventListener('click', function () {
        var n = partie();
        if (+b.getAttribute('data-saut') > 0) { sauter(t >= T ? n : n + 1); } else { sauter(t - ACTES[n] < 1.5 ? n - 1 : n); }
      });
    });
    if (window.ResizeObserver) { new ResizeObserver(mesurer).observe(scene); }
    window.addEventListener('resize', mesurer);
    if (window.IntersectionObserver) {
      new IntersectionObserver(function (es) {
        var r = es[0].intersectionRatio;
        if (r >= 0.55 && !reduit && (!vu || pauseAuto)) { vu = true; pauseAuto = false; lire(); }
        if (r < 0.15 && joue) { pauseAuto = true; arreter(); }
      }, { threshold: [0, 0.15, 0.55, 1] }).observe(scene);
    }
    reperer(); mesurer();
    if (reduit) { aller(POSES[0]); }
    if (document.fonts && document.fonts.ready) { document.fonts.ready.then(function () { reperer(); dessiner(t); }); }
    return { aller: aller, lire: lire, arreter: arreter, duree: T, mesurer: mesurer, reperer: reperer };
  }

  window.dxAnimations = Array.prototype.map.call(document.querySelectorAll('[data-dx]'), Animation);
})();
