// Maquette « site de vente » : l'essai sans compte, les tarifs, le rendez-vous avec Xavier.
// Le micro reste éteint : la dictée est jouée, rien n'est envoyé. Les métiers, leurs lignes et leurs prix viennent de
// sources/metiers.json, que generer.py pose ici ; _controle/pdf.php les compare à src/Catalogue/CatalogueFictif.php.
(function () {
  'use strict';
  var NB = String.fromCharCode(0xA0), AP = String.fromCharCode(0x2019), MOINS = String.fromCharCode(0x2212);
  var d = document, fen = d.getElementById('essai');
  if (!fen) { return; }
  var rm = matchMedia('(prefers-reduced-motion: reduce)').matches;
  var METIERS = /*@METIERS@*/{};
  var ORDRE = ['dicter', 'metier', 'offre', 'pdf'];
  var IMG = 'MAQUETTE-site-vente-img/';
  var LIMITE = 60, ESSAIS_MAX = 2, essais = 0;
  var ALERTE = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 4l9 16H3z"/><path d="M12 10v4M12 17.2v.1"/></svg>';
  var COCHE = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg>';
  var TRAIT = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><path d="M6 12h12"/></svg>';
  var CROIX = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><path d="M6 12h12M12 6v12"/></svg>';
  var e = { metier: null, lignes: [], vus: {}, minuteries: [], debut: 0, arrivee: 0, duree: 0, total: 0, transcrit: false, envoye: '', envoyeLe: 0, compte: false, dernier: null, comptee: false, retiree: null };

  function $(id) { return d.getElementById(id); }
  function esc(t) { return String(t).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/"/g, '&quot;'); }
  // Espaces insécables du texte posé par le script : devant la ponctuation double et entre un nombre et son unité.
  function nb(t) { return String(t).replace(/ ([:;!?])/g, NB + '$1').replace(/(\d) (m²|pce|forfait|%|(?:m|h)(?![A-Za-zÀ-ÿ]))/g, '$1' + NB + '$2'); }
  function fmt(n) { var s = (Math.round(n * 100) / 100).toFixed(2).split('.'); return s[0].replace(/\B(?=(\d{3})+(?!\d))/g, AP) + '.' + s[1]; }
  function deux(n) { return String(n).padStart(2, '0'); }
  function chrono(s) { return Math.floor(s / 60) + ':' + deux(s % 60); }
  function metier() { return METIERS[e.metier]; }
  // Page réglée sur un métier (couche sources/metier-a.js, 2026-12-02) : il est présélectionné dans l'essai. Absent : page A.
  function dePage() { return METIERS[window.dictaMetier] ? window.dictaMetier : null; }
  function entreprise() { return $('entreprise').value.trim() || metier().entreprise; }
  // Le prix d'une ligne : celui que le visiteur a tapé, sinon le prix dicté qu'il a pris, sinon le prix d'exemple.
  function prix(l) { return l.mien !== null ? l.mien : (l.choix === 'dicte' ? l.dicte : l.p); }
  function miens() { return e.lignes.some(function (l) { return l.mien !== null; }); }
  // Une option ou une variante reste hors du total, comme dans l'application (Offre\Options) : le client choisit.
  function ht() { return Math.round(e.lignes.reduce(function (s, l) { return s + (l.n === 'ligne' ? l.q * prix(l) : 0); }, 0) * 100) / 100; }
  function plus(f, ms) { e.minuteries.push(setTimeout(f, rm ? Math.min(ms, 60) : ms)); }
  function arreter() { e.minuteries.forEach(clearTimeout); e.minuteries = []; clearInterval(e.horloge); cancelAnimationFrame(e.image); }

  // Écran 1 : la dictée commence à l'ouverture, s'arrête d'elle-même à une minute.
  function demarrer(depuis) {
    var r = $('rec');
    arreter();
    r.classList.add('on');
    $('rec-etat').textContent = 'Enregistrement';
    e.debut = Date.now() - (depuis || 0) * 1000;
    function battre() {
      var s = Math.min(LIMITE, (Date.now() - e.debut) / 1000);
      $('rec-temps').textContent = chrono(Math.floor(s));
      $('rec-jauge').style.width = (s / LIMITE * 100).toFixed(1) + '%';
      if (s >= LIMITE) { finir(); }
    }
    battre();
    e.horloge = setInterval(battre, 200);
  }
  // Ce que le navigateur imposera au premier clic : sa demande d'accès au micro. La maquette la joue une seconde.
  function demander() {
    arreter();
    $('rec').classList.remove('on');
    $('rec-etat').textContent = 'Autorisez le micro';
    $('rec-temps').textContent = '0:00';
    $('rec-jauge').style.width = '0';
    plus(function () { demarrer(0); }, 900);
  }
  function finir() {
    if (Date.now() - e.arrivee < 600 || !$('rec').classList.contains('on')) { return; }
    e.duree = Math.max(1, Math.min(LIMITE, Math.round((Date.now() - e.debut) / 1000)));
    arreter();
    $('rec').classList.remove('on');
    aller('metier');
  }

  // Écran 2 : pendant la transcription, l'entreprise et le métier.
  function recu() {
    var b = $('recu-dictee');
    // Pendant la transcription : la durée reçue. Ensuite : les premiers mots, que le visiteur reconnaît.
    var debut = '«' + NB + METIERS[dePage() || 'peintre'].dictee.split('. ')[0] + '\u2026' + NB + '»';
    $('recu-detail').textContent = e.duree + NB + (e.duree > 1 ? 'secondes reçues.' : 'seconde reçue.');
    if (e.transcrit) { b.classList.add('ok'); $('recu-titre').textContent = 'Dictée transcrite'; $('recu-detail').textContent = debut; return; }
    b.classList.remove('ok');
    $('recu-titre').textContent = 'Dicta transcrit votre dictée';
    plus(function () { e.transcrit = true; b.classList.add('ok'); $('recu-titre').textContent = 'Dictée transcrite'; $('recu-detail').textContent = debut; }, 2200);
  }
  var MIEN = '<div class="pris">' + COCHE + '<span>Votre prix.</span></div>';
  function copie(l, i, toutes) {
    return { nom: l.nom, q: l.q, q0: l.q, u: l.u, p: l.p, dicte: l.dicte, calcul: l.calcul, choix: null, mien: null,
      n: l.nature || 'ligne', base: l.remplace !== undefined && toutes ? toutes[l.remplace].nom : '' };
  }
  function presser(k) {
    $('metiers').querySelectorAll('button').forEach(function (b) { b.setAttribute('aria-pressed', b.dataset.metier === k ? 'true' : 'false'); });
  }
  function choisir(k) {
    if (k === e.metier && e.lignes.length) { arreter(); aller('offre'); return; }
    arreter();
    if (!e.comptee) { e.comptee = true; essais += 1; }
    e.metier = k; e.transcrit = true; e.lignes = metier().lignes.map(copie); e.envoye = ''; e.compte = false;
    e.vus.offre = false; e.vus.pdf = false;
    presser(k);
    aller('attente');
    var pas = $('etapes-ia').children;
    [].forEach.call(pas, function (li) { li.classList.remove('ok'); });
    plus(function () { pas[0].classList.add('ok'); }, 800);
    plus(function () { pas[1].classList.add('ok'); }, 1750);
    plus(function () {
      var carte = fen.querySelector('.offre-carte');
      carte.classList.add('arrive');
      aller('offre');
      setTimeout(function () { carte.classList.remove('arrive'); }, 2200);
    }, 2350);
  }

  // Écran 3 : l'offre, que l'on corrige.
  function ligne(l, i) {
    var nom = esc(l.nom);
    var nat = l.n === 'option' ? 'Option, hors du total' : (l.n === 'variante' ? 'Variante, à la place de' + NB + '«' + NB + esc(l.base) + NB + '»' : '');
    var h = '<div class="ligne' + (l.dicte && !l.choix && l.mien === null ? ' av' : '') + (nat ? ' hors' : '') + '" data-i="' + i + '" tabindex="-1">' + nb(nom)
      + (nat ? '<span class="nat">' + nat + '</span>' : '')
      + '<div class="q"><span class="saisie"><button type="button" class="pas-q" data-pas="-1" aria-label="Moins, ' + nom + '">' + TRAIT + '</button>'
      + '<input class="qte" type="number" min="0" step="1" inputmode="decimal" value="' + l.q + '" aria-label="Quantité, ' + nom + '">'
      + '<button type="button" class="pas-q" data-pas="1" aria-label="Plus, ' + nom + '">' + CROIX + '</button>'
      + '<span class="unite">' + esc(l.u) + ' × <input class="prix-u" type="text" inputmode="decimal" maxlength="9" autocomplete="off" value="' + prix(l).toFixed(2) + '" aria-label="Prix, ' + nom + '"></span></span><b class="montant">' + fmt(l.q * prix(l)) + '</b></div>';
    if (l.calcul && l.q === l.q0) { h += '<div class="calcul"><span class="bulle">' + nb(esc(l.calcul)) + '</span></div>'; }
    if (l.mien !== null) {
      h += MIEN;
    } else if (l.dicte && !l.choix) {
      h += '<div class="rem">' + ALERTE + '<span>Prix dicté ' + fmt(l.dicte) + ', prix d' + AP + 'exemple ' + fmt(l.p) + '</span></div>'
        + '<div class="choix-prix"><button type="button" class="okbtn" data-prix="dicte">Prendre ' + fmt(l.dicte) + '</button><button type="button" class="okbtn clair" data-prix="catalogue">Garder ' + fmt(l.p) + '</button></div>';
    } else if (l.choix) {
      h += '<div class="pris">' + COCHE + '<span>' + (l.choix === 'dicte' ? fmt(l.dicte) + ' pris pour cette offre.' : 'Prix d' + AP + 'exemple gardé' + NB + ': ' + fmt(l.p) + '.') + '</span></div>';
    }
    return h + '</div>';
  }
  // Le total suit chaque changement : il défile de l'ancien montant au nouveau, l'écart s'affiche à côté.
  function sommes(anime) {
    var n = ht(), b = $('o-total'), pied = $('p-total'), avant = e.total, t0;
    // Le total est écrit deux fois : dans l'offre (grand écran) et dans le pied collant (téléphone).
    function montrer(v) { var t = 'CHF' + NB + fmt(v); b.textContent = t; pied.textContent = t; }
    $('o-sous').textContent = fmt(n);
    e.total = n;
    cancelAnimationFrame(e.image);
    if (!anime || avant === n || rm) { montrer(n); return; }
    [b, pied].forEach(function (x) { x.classList.remove('bouge'); void x.offsetWidth; x.classList.add('bouge'); });
    t0 = performance.now();
    (function pas(t) {
      var k = Math.min(1, (t - t0) / 420), v = avant + (n - avant) * (1 - Math.pow(1 - k, 3));
      montrer(k < 1 ? Math.round(v) : n);
      if (k < 1) { e.image = requestAnimationFrame(pas); }
    })(t0);
  }
  function offre() {
    var m = metier();
    var saisie = $('entreprise').value.trim();
    $('o-entreprise').textContent = saisie || 'Votre entreprise';
    $('o-entreprise').classList.toggle('vide', !saisie);
    $('o-client').textContent = m.client + ', ' + m.lieu;
    $('o-piece').textContent = m.piece || m.objet;
    $('o-dit').textContent = m.dictee;
    lire(false);
    $('o-lignes').innerHTML = e.lignes.map(ligne).join('');
    e.retiree = null; $('o-retiree').hidden = true;
    sommes(false);
  }
  // Une quantité à zéro retire la ligne (décision de Xavier du 28 novembre). La dernière ligne retirée se reprend.
  function retirer(i) {
    e.retiree = { i: i, l: e.lignes.splice(i, 1)[0] };
    $('o-lignes').innerHTML = e.lignes.map(ligne).join('');
    $('o-retiree-nom').textContent = e.retiree.l.nom;
    $('o-retiree').hidden = false;
    sommes(true);
    $('o-annuler').focus({ preventScroll: true });
  }
  function remettre() {
    if (!e.retiree) { return; }
    e.retiree.l.q = e.retiree.l.q0;
    e.lignes.splice(e.retiree.i, 0, e.retiree.l);
    var i = e.retiree.i;
    e.retiree = null; $('o-retiree').hidden = true;
    $('o-lignes').innerHTML = e.lignes.map(ligne).join('');
    sommes(true);
    $('o-lignes').children[i].focus({ preventScroll: true });
  }
  // Sur téléphone, la dictée tient en deux lignes ; un toucher la montre en entier.
  function lire(tout) {
    $('dit-bloc').classList.toggle('ouvert', tout);
    $('dit-plus').setAttribute('aria-expanded', tout ? 'true' : 'false');
    $('dit-plus').textContent = tout ? 'Replier' : 'Tout lire';
  }
  function quantite(bloc, v) {
    var l = e.lignes[+bloc.dataset.i], cal = bloc.querySelector('.calcul');
    l.q = isFinite(v) && v >= 0 ? Math.min(9999, v) : 0;
    if (cal && l.q !== l.q0) { cal.remove(); }
    bloc.querySelector('.montant').textContent = fmt(l.q * prix(l));
    sommes(true);
  }

  // Écran 4 : le PDF que l'application produit, montré en partie ; le reste part par courriel.
  function pdf() {
    var m = metier(), dicte = e.lignes.some(function (l) { return l.choix === 'dicte'; }), img = $('pdf-img');
    $('pdf-nom').textContent = 'Offre n°' + NB + '1, ' + m.client;
    img.src = IMG + 'pdf-' + e.metier + (dicte ? '-dicte' : '') + '.jpg';
    img.alt = 'Haut de la première page du PDF' + NB + ': ' + m.entreprise + ', offre pour ' + m.client + '.';
    $('vis-page').classList.toggle('parti', !!e.envoye);
    $('apercu').classList.toggle('parti', !!e.envoye);
    $('e-client').textContent = m.client;
    $('form-recevoir').hidden = !!e.envoye;
    $('etat-envoye').hidden = !e.envoye || e.compte;
    $('etat-compte').hidden = !e.compte;
    $('envoye-courriel').textContent = e.envoye;
    $('compte-courriel').textContent = e.envoye;
    // Réponse C2 de Xavier (29 novembre) : s'il a mis un prix à lui, le compte promet de le garder.
    $('compte-titre').textContent = miens() ? 'Gardez vos prix.' : 'Mettez vos prix et votre logo.';
    $('compte-texte').textContent = miens()
      ? 'Votre compte gratuit reprend vos prix dans vos prochaines offres et vous donne 5' + NB + 'offres de plus. Sans carte bancaire.'
      : 'Votre compte gratuit reprend cette offre et vous en donne 5 de plus. Sans carte bancaire.';
    // Maquette : le lien montre le courriel reçu, pour ce métier et cette adresse.
    $('voir-courriel').href = 'MAQUETTE-site-vente-courriel.html?metier=' + e.metier + '&courriel=' + encodeURIComponent(e.envoye) + (miens() ? '&prix=mien' : '');
  }

  // D'un écran à l'autre.
  function aller(s) {
    // Deux offres d'essai par jour : la troisième dictée s'arrête sur un message, l'offre en cours reste là.
    if (s === 'dicter' && essais >= ESSAIS_MAX) { s = 'limite'; }
    var courant = s === 'attente' ? 'metier' : (s === 'limite' ? 'dicter' : s);
    if (s === 'dicter') { neuf(); }
    if (s === 'metier') {
      recu();
      // Le métier de la page, déjà choisi : un bouton pour continuer ; les autres métiers restent au choix.
      var suite = $('metier-suite'), k = dePage();
      if (suite) { suite.hidden = !k; if (k) { suite.textContent = 'Continuer : ' + METIERS[k].libelle; presser(k); } }
    }
    if (s === 'offre') { offre(); }
    if (s === 'pdf') { pdf(); }
    e.vus[courant] = true;
    e.arrivee = Date.now();
    fen.dataset.s = s;
    fen.querySelectorAll('.essai-pas button').forEach(function (b) {
      var k = b.dataset.aller;
      if (k === courant) { b.setAttribute('aria-current', 'step'); } else { b.removeAttribute('aria-current'); }
      b.classList.toggle('vu', !!e.vus[k]);
      b.disabled = !e.vus[k] || s === 'attente' || s === 'limite' || (k === 'dicter' && courant !== 'dicter');
    });
    // Le nouvel écran reprend en haut et reçoit le focus : la touche Tab part de son contenu.
    var corps = fen.querySelector('.essai-corps');
    corps.scrollTop = 0;
    // N3 : la première ligne à confirmer (prix dicté contre prix d'exemple) vient au milieu de l'écran ; les autres restent visibles autour.
    if (s === 'offre') {
      var av = corps.querySelector('.ligne.av');
      if (av) {
        var pied = fen.querySelector('.essai-pied'), cache = pied ? Math.max(0, corps.getBoundingClientRect().bottom - pied.getBoundingClientRect().top) : 0;
        var haut = av.getBoundingClientRect().top - corps.getBoundingClientRect().top;
        corps.scrollTop = Math.max(0, haut - Math.max(16, (corps.clientHeight - cache - av.offsetHeight) / 2));
      }
    }
    if (fen.open) { corps.focus({ preventScroll: true }); }
    if (s === 'dicter') { demander(); }
  }
  function neuf() {
    arreter();
    e.vus = {}; e.lignes = []; e.metier = null; e.transcrit = false; e.envoye = ''; e.compte = false; e.total = 0; e.dernier = null; e.comptee = false;
    presser('');
    $('courriel-refus').hidden = true;
    libelles();
  }
  function ouvrir() {
    if (!fen.open) { if (fen.showModal) { fen.showModal(); } else { fen.setAttribute('open', ''); } }
    // Rouverte après la croix, elle revient au dernier écran ; sans dictée finie, elle repart de la dictée.
    aller(e.dernier || 'dicter');
    // Compte créé : le bouton de la page dit « Ouvrir Dicta », la maquette dit ce qui s'ouvrirait.
    if (e.compte) { $('note-ouvrir').hidden = false; }
  }
  // À la fermeture : une dictée en cours est perdue, une attente en cours se termine, le reste se retrouve tel quel.
  function quitter() {
    var s = fen.dataset.s;
    arreter();
    e.dernier = s === 'dicter' ? null : (s === 'attente' || s === 'limite' ? (e.lignes.length ? 'offre' : null) : s);
    libelles();
  }
  // Les boutons de la page disent ce qui attend le visiteur : sa première dictée, ou l'offre qu'il a laissée.
  function libelles() {
    var texte = e.dernier && e.compte ? 'Ouvrir Dicta' : (e.dernier ? 'Reprendre mon offre' : 'Dicter ma première offre');
    d.querySelectorAll('.libelle-essai').forEach(function (s) { s.textContent = texte; });
    d.body.classList.toggle('offre-en-cours', !!e.dernier);
    d.body.classList.toggle('compte-cree', !!(e.dernier && e.compte));
  }
  function fermer() { if (fen.close) { fen.close(); } else { fen.removeAttribute('open'); quitter(); } }

  // Les métiers rangés par activité, comme la liste du haut de page (E7 de Xavier, 2026-12-02) ; un métier absent
  // des groupes (ajouté plus tard à metiers.json) va dans le dernier groupe plutôt que de disparaître.
  var GROUPES = [['Bâtiment', ['peintre', 'platrier', 'carreleur', 'macon', 'sanitaire', 'menuisier', 'sols', 'autre']],
    ['Extérieur', ['paysagiste']], ['Prestations', ['informatique', 'conseil', 'marketing', 'prestation']]];
  var ranges = [].concat.apply([], GROUPES.map(function (g) { return g[1]; }));
  Object.keys(METIERS).forEach(function (k) { if (ranges.indexOf(k) < 0) { GROUPES[GROUPES.length - 1][1].push(k); } });
  $('metiers').innerHTML = GROUPES.map(function (g) {
    var ks = g[1].filter(function (k) { return METIERS[k]; });
    return ks.length ? '<p class="metiers-t">' + esc(g[0]) + '</p>' + ks.map(function (k) {
      return '<button type="button" data-metier="' + k + '" aria-pressed="false">' + esc(METIERS[k].libelle) + '</button>';
    }).join('') : '';
  }).join('');
  d.querySelectorAll('[data-essai]').forEach(function (b) { b.addEventListener('click', ouvrir); });
  // Chaque micro de la page ouvre la dictée (demande de Xavier, 28 novembre) : celui de la démonstration du haut,
  // ceux des phrases de « Comment dicter », ceux des sections d'origine. Hors d'un bloc masqué aux lecteurs d'écran,
  // il devient un bouton atteignable au clavier.
  d.querySelectorAll('svg').forEach(function (s) {
    // Le repère « vous » de la carte de la Suisse reste hors du lot : le bouton du chantier le recouvre.
    if (s.innerHTML.indexOf('M5 11a7 7 0 0 0 14 0') < 0 || s.closest('button, a, dialog, .pt')) { return; }
    var m = s.closest('.micro, .rond, .dite') || s.parentElement;
    if (m.classList.contains('ouvre')) { return; }
    m.classList.add('ouvre');
    m.addEventListener('click', ouvrir);
    if (m.classList.contains('micro')) { m.removeAttribute('aria-hidden'); }
    if (m.closest('[aria-hidden="true"]')) { return; }
    m.setAttribute('role', 'button'); m.setAttribute('tabindex', '0');
    if (!m.classList.contains('dite')) { m.setAttribute('aria-label', 'Dicter ma première offre'); }
    m.addEventListener('keydown', function (ev) { if (ev.key === 'Enter' || ev.key === ' ') { ev.preventDefault(); ouvrir(); } });
  });
  // Sur téléphone, la barre du bas s'efface dès qu'un bouton qui ouvre la dictée, ou la carte du rendez-vous, est à l'écran.
  var visibles = new Set();
  if ('IntersectionObserver' in window) {
    var veille = new IntersectionObserver(function (es) {
      es.forEach(function (x) { if (x.isIntersecting) { visibles.add(x.target); } else { visibles.delete(x.target); } });
      d.body.classList.toggle('haut-visible', visibles.size > 0);
    }, { threshold: [0, 0.5] });
    d.querySelectorAll('[data-essai]').forEach(function (x) { if (!x.closest('.pouce') && !x.closest('.bande')) { veille.observe(x); } });
    if ($('agenda')) { veille.observe($('agenda')); }
  }
  fen.addEventListener('click', function (ev) {
    var c = ev.target.closest('[data-fermer],[data-aller],[data-metier],[data-metier-suite],[data-prix],[data-pas],[data-vers-appel]');
    if (ev.target === fen) { fermer(); return; }
    if (!c) { return; }
    if (c.hasAttribute('data-vers-appel')) {
      // Le lien ferme la fenêtre, puis pose la section sous la bande collante, quelle que soit sa hauteur.
      var cible = d.querySelector(c.getAttribute('href')), bande = d.querySelector('.bande');
      ev.preventDefault();
      fermer();
      setTimeout(function () {
        window.scrollTo({ top: cible.getBoundingClientRect().top + window.pageYOffset - (bande ? bande.offsetHeight : 0) - 8, behavior: 'instant' });
      }, 80);
    }
    else if (c.hasAttribute('data-fermer')) { fermer(); }
    else if (c.dataset.aller) { if (!c.disabled) { arreter(); aller(c.dataset.aller); } }
    else if (c.dataset.metier) { if (Date.now() - e.arrivee > 450) { choisir(c.dataset.metier); } }
    else if (c.hasAttribute('data-metier-suite')) { if (Date.now() - e.arrivee > 450 && dePage()) { choisir(dePage()); } }
    else if (c.dataset.pas) {
      var bloc = c.closest('.ligne'), champ = bloc.querySelector('.qte'), v = Math.min(9999, Math.max(0, e.lignes[+bloc.dataset.i].q + (+c.dataset.pas)));
      if (v === 0) { retirer(+bloc.dataset.i); return; }
      champ.value = v;
      quantite(bloc, v);
    } else if (c.dataset.prix) {
      var b2 = c.closest('.ligne'), i = +b2.dataset.i, l = e.lignes[i];
      l.choix = c.dataset.prix;
      b2.outerHTML = ligne(l, i);
      $('o-lignes').children[i].focus({ preventScroll: true });
      sommes(true);
    }
  });
  fen.addEventListener('close', quitter);
  $('rec-fin').addEventListener('click', finir);
  $('rec-encore').addEventListener('click', function () { demarrer(0); });
  $('refaire').addEventListener('click', function () { aller('dicter'); });
  $('o-annuler').addEventListener('click', remettre);
  $('o-lignes').addEventListener('input', function (ev) {
    if (ev.target.classList.contains('prix-u')) {
      var bp = ev.target.closest('.ligne'), lp = e.lignes[+bp.dataset.i], vp = parseFloat(String(ev.target.value).replace(',', '.'));
      lp.mien = isFinite(vp) && vp >= 0 ? Math.min(99999, Math.round(vp * 100) / 100) : 0;
      bp.querySelector('.montant').textContent = fmt(lp.q * prix(lp));
      sommes(true);
      return;
    }
    if (ev.target.classList.contains('qte')) { quantite(ev.target.closest('.ligne'), parseFloat(ev.target.value)); }
  });
  $('o-lignes').addEventListener('change', function (ev) {
    if (ev.target.classList.contains('prix-u')) {
      // La ligne n'est pas redessinée : un toucher sur « plus » juste après ne doit pas tomber dans le vide.
      var bq = ev.target.closest('.ligne'), lq = e.lignes[+bq.dataset.i];
      if (lq.mien === null) { return; }
      ev.target.value = lq.mien.toFixed(2);
      bq.classList.remove('av');
      bq.querySelectorAll('.rem, .choix-prix, .pris').forEach(function (x) { x.remove(); });
      bq.insertAdjacentHTML('beforeend', MIEN);
      return;
    }
    if (!ev.target.classList.contains('qte')) { return; }
    var i = +ev.target.closest('.ligne').dataset.i;
    // Le champ quitté à zéro (ou vidé, ou négatif) retire la ligne ; sinon il reprend la valeur comptée.
    if (e.lignes[i].q === 0) { retirer(i); } else { ev.target.value = e.lignes[i].q; }
  });
  // L'aperçu du PDF ne se glisse pas et n'ouvre pas le menu « Enregistrer l'image ».
  $('vis-page').addEventListener('contextmenu', function (ev) { ev.preventDefault(); });
  $('form-recevoir').addEventListener('submit', function (ev) {
    ev.preventDefault();
    var c = $('courriel').value.trim(), bon = /^[^\s@]+@[^\s@.]+(\.[^\s@.]+)*\.[^\s@.]{2,}$/.test(c);
    $('courriel-refus').textContent = c ? 'Ce courriel ne semble pas valide.' : 'Indiquez votre courriel.';
    $('courriel-refus').hidden = bon;
    if (!bon) { $('courriel').focus(); return; }
    e.envoye = c; e.envoyeLe = Date.now();
    pdf();
    $('etat-envoye').focus({ preventScroll: true });
  });
  $('courriel').addEventListener('input', function () { $('courriel-refus').hidden = true; });
  // Après les 200 avis du 28 novembre (0 et 1 compte créé sur 100) : le compte s'ouvre d'un clic, avec l'adresse
  // donnée ; le mot de passe (huit caractères, décision de Xavier) se choisit par le courriel de confirmation.
  // Un double clic sur « Recevoir mon offre » ne doit pas créer le compte : le bouton qui prend sa place attend 0,7 s.
  $('creer-compte').addEventListener('click', function () {
    if (Date.now() - e.envoyeLe < 700) { return; }
    e.compte = true; pdf();
    $('etat-compte').focus({ preventScroll: true });
  });
  $('ouvrir-dicta').addEventListener('click', function () { $('note-ouvrir').hidden = false; });
  // Sur téléphone, un toucher agrandit l'aperçu du PDF (la même image, que l'on fait glisser) ; un second le replie.
  $('vis-page').addEventListener('click', function () {
    var v = this, l = v.querySelector('.loupe');
    v.classList.toggle('grand');
    if (l) { l.style.transform = ''; }
    v.scrollLeft = 0;
  });
  // L'indication « Glissez pour tout voir » suit le glissement : elle reste dans le cadre.
  $('vis-page').addEventListener('scroll', function () { var l = this.querySelector('.loupe'); if (l) { l.style.transform = 'translateX(' + this.scrollLeft + 'px)'; } });
  $('dit-plus').addEventListener('click', function () { lire(this.getAttribute('aria-expanded') !== 'true'); });
  // Une adresse mal tapée se corrige avant de créer le compte.
  $('corriger').addEventListener('click', function () {
    if (Date.now() - e.envoyeLe < 700) { return; }
    e.envoye = ''; pdf(); $('courriel').focus();
  });

  // Les pastilles à choix unique du rappel.
  d.querySelectorAll('.pastilles').forEach(function (g) {
    g.addEventListener('click', function (ev) {
      var b = ev.target.closest('button');
      if (!b) { return; }
      g.querySelectorAll('button').forEach(function (x) { x.setAttribute('aria-pressed', x === b ? 'true' : 'false'); });
    });
  });

  // Le gain de temps : trois chiffres que le visiteur règle lui-même. La page n'affirme rien à sa place.
  var calculette = $('calculette');
  if (calculette) {
    var chiffre = function (k) { return +$('c-' + k).dataset.v; };
    var compter = function () {
      var o = chiffre('offres'), minutes = o * chiffre('minutes'), hh = Math.floor(minutes / 60), mm = minutes % 60, duree;
      if (!mm) { duree = hh + NB + (hh > 1 ? 'heures' : 'heure'); }
      else if (!hh) { duree = mm + NB + 'minutes'; }
      else { duree = hh + NB + (hh > 1 ? 'heures' : 'heure') + ' ' + mm + NB + 'minutes'; }
      $('c-heures').textContent = duree;
      $('c-gagne').textContent = minutes === 60 ? 'gagnée par mois' : 'gagnées par mois';
      $('c-francs').textContent = fmt(Math.round(minutes / 60 * chiffre('heure'))).split('.')[0] + NB + 'francs';
      // Les scénarios ajoutent les offres sans réponse : le montant moyen, la part sans réponse, l'estimation de l'artisan.
      if ($('c-montant')) {
        $('c-gagne').textContent = minutes === 60 ? 'rendue' : 'rendues';
        $('c-heure-r').textContent = chiffre('heure');
        $('c-offres-r').textContent = o;
        var parMois = o * chiffre('sans') / 10 * chiffre('rappel') / 10, an = Math.round(parMois * 12);
        $('c-recup').textContent = fmt(Math.round(parMois * chiffre('montant'))).split('.')[0] + NB + 'francs';
        $('c-an').textContent = an + NB + (an > 1 ? 'offres' : 'offre');
      }
      $('c-face').textContent = o <= 20 ? 'Dicta Solo' + NB + ': 44' + NB + 'francs par mois.' : 'Au-delà de 20' + NB + 'offres' + NB + ': Dicta Équipe, 88' + NB + 'francs par mois.';
    };
    calculette.addEventListener('click', function (ev) {
      var b = ev.target.closest('[data-c]');
      if (!b) { return; }
      var s = $('c-' + b.dataset.c), v = Math.min(+s.dataset.max, Math.max(+s.dataset.min, +s.dataset.v + (+b.dataset.pas))), somme = $('c-francs');
      s.dataset.v = v;
      s.textContent = (v >= 1000 ? fmt(v).split('.')[0] : v) + (s.dataset.u ? NB + s.dataset.u.replace(/ /g, NB) : '');
      compter();
      if (!rm) { [somme, $('c-recup')].forEach(function (x) { if (x) { x.classList.remove('saute'); void x.offsetWidth; x.classList.add('saute'); } }); }
    });
  }

  // Les tarifs : au mois ou à l'année. Les deux prix sont dans la page, le sélecteur montre l'un ou l'autre.
  var tarifs = $('tarifs');
  if (tarifs) {
    tarifs.addEventListener('click', function (ev) {
      var b = ev.target.closest('[data-rythme-choix]');
      if (!b || b.getAttribute('aria-pressed') === 'true') { return; }
      tarifs.dataset.rythme = b.dataset.rythmeChoix;
      tarifs.querySelectorAll('[data-rythme-choix]').forEach(function (x) { x.setAttribute('aria-pressed', x === b ? 'true' : 'false'); });
      tarifs.querySelectorAll('.prix b, .prix s').forEach(function (p) { p.classList.remove('saute'); void p.offsetWidth; p.classList.add('saute'); });
    });
  }

  // Le rendez-vous avec Xavier : un jour ouvrable, une heure, ou la demande de rappel.
  var agenda = $('agenda');
  if (agenda) {
    var NOMS = ['dimanche', 'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi'];
    var MOIS = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];
    var ABR = ['janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.'];
    var HEURES = ['07:30', '10:00', '12:15', '13:30', '16:30', '17:30'];
    var jours = [], t = new Date(), rdv = { jour: 0, heure: '' };
    t.setHours(12, 0, 0, 0);
    while (jours.length < 5) { t = new Date(t.getTime() + 864e5); if (t.getDay() % 6) { jours.push(new Date(t)); } }
    var quantieme = function (j) { return j.getDate() === 1 ? '1er' : String(j.getDate()); };
    // « 07:30 » s'affiche « 7 h 30 », « 10:00 » s'affiche « 10 h ».
    var heure = function (h) { var p = h.split(':'); return (+p[0]) + NB + 'h' + (p[1] === '00' ? '' : NB + p[1]); };
    // Créneaux déjà pris, tirés du rang du jour : la maquette n'a pas d'agenda.
    var pris = function (j, h) { return (j * 3 + h * 5) % 7 < 2; };
    var heures = function () {
      $('heures').innerHTML = HEURES.map(function (h, i) {
        var non = pris(rdv.jour, i);
        if (non && rdv.heure === h) { rdv.heure = ''; }
        return '<button type="button" data-heure="' + h + '" aria-pressed="' + (rdv.heure === h ? 'true' : 'false') + '"' + (non ? ' disabled' : '') + '>' + heure(h) + '</button>';
      }).join('');
    };
    $('jours').innerHTML = jours.map(function (j, i) {
      return '<button type="button" data-jour="' + i + '" aria-pressed="' + (i === 0 ? 'true' : 'false') + '" aria-label="' + NOMS[j.getDay()] + ' ' + quantieme(j) + ' ' + MOIS[j.getMonth()] + '"><small>' + NOMS[j.getDay()].slice(0, 3) + '.</small><b>' + quantieme(j) + '</b><small>' + ABR[j.getMonth()] + '</small></button>';
    }).join('');
    heures();
    agenda.addEventListener('click', function (ev) {
      var b = ev.target.closest('[data-jour],[data-heure],[data-onglet]');
      if (!b || b.disabled) { return; }
      if (b.dataset.jour) {
        rdv.jour = +b.dataset.jour;
        $('jours').querySelectorAll('button').forEach(function (x) { x.setAttribute('aria-pressed', x === b ? 'true' : 'false'); });
        heures();
      } else if (b.dataset.heure) {
        rdv.heure = b.dataset.heure;
        $('heures').querySelectorAll('button').forEach(function (x) { x.setAttribute('aria-pressed', x === b ? 'true' : 'false'); });
        $('heure-refus').hidden = true;
      } else {
        agenda.querySelectorAll('[data-onglet]').forEach(function (x) { x.setAttribute('aria-pressed', x === b ? 'true' : 'false'); });
        [['moment', 'form-moment'], ['rappel', 'form-appel'], ['question', 'form-question']].forEach(function (p) { if ($(p[1])) { $(p[1]).hidden = b.dataset.onglet !== p[0]; } });
      }
    });
    var noter = function (texte) {
      [].forEach.call(agenda.children, function (x) { x.hidden = x.id !== 'rdv-ok'; });
      $('rdv-ok').textContent = texte;
      agenda.scrollIntoView({ block: 'center', behavior: 'instant' });
    };
    var viser = function (el) { el.scrollIntoView({ block: 'center', behavior: 'instant' }); el.focus({ preventScroll: true }); };
    // Ce qui manque au formulaire, dit en une phrase sous les champs ; false quand tout y est.
    var manque = function (f, refus) {
      var nom = f.nom.value.trim(), tel = f.telephone.value.trim(), chiffres = (tel.match(/[0-9]/g) || []).length, texte = '', champ = null;
      if (!nom) { texte = 'Indiquez votre nom.'; champ = f.nom; }
      else if (!tel) { texte = 'Indiquez votre numéro de téléphone.'; champ = f.telephone; }
      else if (chiffres < 9) { texte = 'Ce numéro semble incomplet.'; champ = f.telephone; }
      $(refus).textContent = texte; $(refus).hidden = !texte;
      if (champ) { viser(champ); }
      return !!texte;
    };
    $('form-moment').addEventListener('submit', function (ev) {
      ev.preventDefault();
      if (!rdv.heure) { $('heure-refus').hidden = false; viser($('heures').querySelector('button:not(:disabled)')); return; }
      if (manque(ev.target, 'moment-refus')) { return; }
      var j = jours[rdv.jour];
      noter('C' + AP + 'est réservé' + NB + ': ' + NOMS[j.getDay()] + ' ' + quantieme(j) + ' ' + MOIS[j.getMonth()] + ' à ' + heure(rdv.heure)
        + '. Xavier vous appelle au ' + ev.target.telephone.value.trim() + ($('form-question') ? ' et vous guide dans Dicta, sur votre téléphone ou votre ordinateur.' : '.'));
    });
    if ($('form-appel')) {
      $('form-appel').addEventListener('submit', function (ev) {
        ev.preventDefault();
        if (!manque(ev.target, 'rappel-refus')) { noter('C' + AP + 'est noté. Xavier vous rappelle.'); }
      });
    }
    // La question écrite : un courriel et une question ; la réponse arrive par courriel.
    if ($('form-question')) {
      $('form-question').addEventListener('submit', function (ev) {
        ev.preventDefault();
        var f = ev.target, c = f.courriel.value.trim(), qn = f.question.value.trim(), t = '', champ = null;
        if (!c) { t = 'Indiquez votre courriel.'; champ = f.courriel; }
        else if (!/^[^@\s]+@[^@\s]+\.[^@\s]+$/.test(c)) { t = 'Ce courriel ne semble pas valide.'; champ = f.courriel; }
        else if (!qn) { t = 'Écrivez votre question.'; champ = f.question; }
        $('question-refus').textContent = t; $('question-refus').hidden = !t;
        if (champ) { viser(champ); return; }
        noter('Votre question est partie. La réponse arrive à ' + c + '.');
      });
    }
  }

  // Pour la planche et les captures : ?essai=dicter|metier|offre|pdf, &temps=24, &metier=…, &entreprise=…, &prix=dicte|mien,
  // &courriel=… (offre envoyée), &compte=1 (compte créé), ?essai=limite.
  var q = new URLSearchParams(location.search), cible = q.get('essai'), plein = cible === 'limite';
  if (plein) { cible = 'offre'; }
  if (cible && ORDRE.indexOf(cible) >= 0) {
    ouvrir();
    if (cible === 'dicter') { demarrer(+q.get('temps') || 0); return; }
    arreter();
    $('rec').classList.remove('on');
    e.duree = +q.get('temps') || 24; e.transcrit = true;
    if (q.get('entreprise')) { $('entreprise').value = q.get('entreprise'); }
    e.vus.dicter = true;
    if (cible !== 'metier') {
      e.metier = METIERS[q.get('metier')] ? q.get('metier') : 'peintre';
      presser(e.metier);
      e.lignes = metier().lignes.map(copie);
      e.lignes.forEach(function (l) { if (l.dicte && (q.get('prix') === 'dicte' || q.get('prix') === 'catalogue')) { l.choix = q.get('prix'); } });
      // &prix=mien : la première ligne porte un prix tapé par le visiteur, dix pour cent sous le prix d'exemple.
      if (q.get('prix') === 'mien') { e.lignes[0].mien = Math.round(e.lignes[0].p * 0.9 * 20) / 20; }
      e.vus.metier = true;
      if (cible === 'pdf') { e.vus.offre = true; e.total = ht(); e.envoye = q.get('courriel') || ''; e.compte = !!q.get('compte') && !!e.envoye; }
    }
    aller(cible);
    if (plein) { essais = ESSAIS_MAX; e.comptee = true; aller('dicter'); }
    else if (cible !== 'metier') { e.comptee = true; essais = 1; }
  }
})();
