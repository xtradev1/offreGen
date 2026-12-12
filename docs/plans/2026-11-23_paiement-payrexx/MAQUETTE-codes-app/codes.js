/* Prototype cliquable des codes de promotion, redessiné selon la skill design-dicta (chantier 2026-11-23_paiement-payrexx,
   11 décembre 2026 ; D-0223, D-0318, D-0329). Rien n'est enregistré, rien n'est payé.

   client.html#<version>/<état> : la fenêtre d'abonnement. Version a : « J'ai un code » ouvre le champ ; version b : le
   champ est toujours là. États : vide, ouvert, erreur, attente, applique, long, an, paiement.
   admin.html#<écran>/<état> : l'administration. Écrans : liste (liste/arrete), vide, nouveau (nouveau/erreur,
   nouveau/attente) ; liste/long montre un code de 19 caractères.
   Codes du prototype : NOEL (valable), FOIRE (terminé) ; tout autre mot est inconnu. Aujourd'hui : 11 décembre 2026. */
(function () {
  'use strict';
  var NB = String.fromCharCode(160);
  var H = location.hash.slice(1).split('/');
  var CLIENT = !!document.getElementById('achat');
  var AUJOURDHUI = '2026-12-11';
  /* Prix du 11 décembre 2026 (D-0295, D-0311) : Solo, 39 francs par mois, 420 par an, 25 offres. */
  var MOIS = 39, AN = 420, OFFRES = 25;
  var MOIS_NOMS = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];
  var CODES = {
    NOEL: { mois: 20, duree: 3, an: 10, fin: '2027-01-06', utilisations: 4, arrete: null },
    FOIRE: { mois: 30, duree: 6, an: 15, fin: '2026-11-30', utilisations: 12, arrete: null }
  };
  var LONG = 'ARTISANS-ROMANDS-27';

  function chf(n) { var c = Math.round(n * 100); return 'CHF' + NB + (c % 100 === 0 ? String(c / 100) : (c / 100).toFixed(2)); }
  /* Le prix réduit, arrondi à 5 centimes en faveur du client : 31.21 font 31.20 (D-0338). */
  function reduit(prix, pour) { return Math.floor(Math.round(prix * (100 - pour)) / 5) / 20; }
  function jour(iso) { var p = iso.split('-'); return parseInt(p[2], 10) + NB + MOIS_NOMS[parseInt(p[1], 10) - 1] + NB + p[0]; }
  function duree(n) { return n + NB + 'mois'; }
  function ouvert(c) { return !c.arrete && c.fin >= AUJOURDHUI; }
  function propre(t) { return String(t).toUpperCase().replace(/[^A-Z0-9-]/g, '').slice(0, 20); }
  function snack(html) { document.getElementById('snacks').innerHTML = html; clearTimeout(snack.t); if (html) { snack.t = setTimeout(function () { snack(''); }, 5000); } }

  /* ====================== La fenêtre d'abonnement, vue par le client ====================== */
  var s = { version: H[0] === 'b' ? 'b' : 'a', rythme: 'mois', code: null, champ: false, saisie: '', erreur: '', occupe: null, paye: false };
  if (CLIENT) {
    s.champ = s.version === 'b';
    switch (H[1]) {
      case 'ouvert': s.champ = true; break;
      case 'erreur': s.champ = true; s.saisie = 'NOL'; s.erreur = 'Ce code n\'existe pas.'; break;
      case 'attente': s.champ = true; s.saisie = 'NOEL'; s.occupe = 'code-fige'; break;
      case 'applique': s.code = 'NOEL'; break;
      case 'long': CODES[LONG] = { mois: 25, duree: 12, an: 20, fin: '2027-06-30', utilisations: 0, arrete: null }; s.code = LONG; break;
      case 'an': s.code = 'NOEL'; s.rythme = 'an'; break;
      case 'paiement': s.code = 'NOEL'; s.occupe = 'payer-fige'; break;
      default: break;
    }
  }
  var BOUCLIER = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3l7 3v5c0 4.5-3 8.3-7 10-4-1.7-7-5.5-7-10V6z"></path><path d="M8.5 12l2.5 2.5 4.5-4.5"></path></svg>';

  function blocCode() {
    if (!s.champ && !s.code) { return ''; }
    var applique = !!s.code, occupe = s.occupe === 'code' || s.occupe === 'code-fige';
    return '<form class="code-promo" data-envoi="appliquer" novalidate><div class="champ"><label for="code">Code de réduction</label>' +
      '<div class="code-promo-ligne"><input id="code" name="code" type="text" autocomplete="off" autocapitalize="characters" spellcheck="false" maxlength="20" value="' + (applique ? s.code : s.saisie) + '"' +
      (applique ? ' readonly' : '') + (s.erreur ? ' aria-invalid="true" aria-describedby="code-etat"' : '') + '>' +
      (applique ? '<button class="btn" type="button" data-go="retirer">Retirer</button>'
        : '<button class="btn" type="submit"' + (occupe ? ' aria-busy="true" disabled' : '') + '>Appliquer</button>') + '</div>' +
      (s.erreur ? '<p class="champ-etat bad" id="code-etat" role="alert">' + s.erreur + '</p>' : '') +
      (applique ? '<p class="champ-etat ok" role="status">Code appliqué.</p>' : '') + '</div></form>';
  }
  function fenetre() {
    var c = s.code ? CODES[s.code] : null, an = s.rythme === 'an';
    var prixMois = c ? reduit(MOIS, c.mois) : MOIS, reducAn = c && c.an > 0, prixAn = reducAn ? reduit(AN, c.an) : AN;
    if (s.paye) {
      return '<h2 class="abo-titre">Page de paiement</h2><p class="alerte info">Ici, Dicta ouvre la page de paiement de Payrexx, à ' + chf(an ? prixAn : prixMois) +
        (c && !an ? ' par mois pendant ' + duree(c.duree) : '') + (reducAn && an ? ' la première année' : '') + '. Le prototype s\'arrête là.</p>' +
        '<p class="abo-note"><a class="lien" href="#" data-go="revenir">Revenir à la fenêtre</a></p>';
    }
    /* Trois dessins des cartes de prix (D-0340) : celui d'aujourd'hui, « compact » (deux cartes plus basses) et
       « lignes » (deux rangées, le prix à droite). */
    var dessin = H[2] === 'compact' || H[2] === 'lignes' ? H[2] : '';
    var tete = function (rythme, choisi) { return '<a class="abo-carte" href="#" data-go="rythme-' + rythme + '"' + (choisi ? ' aria-current="true"' : '') + '><i class="abo-coche" aria-hidden="true"></i>'; };
    var economie = '<em class="abo-badge">' + chf(MOIS * 12 - AN) + ' économisés par an</em>';
    var carteMois, carteAn;
    if (dessin === 'lignes') {
      carteMois = tete('mois', !an) + '<span class="abo-g"><span class="abo-rythme">Au mois</span><small>' + (c ? 'pendant ' + duree(c.duree) + ', puis ' + chf(MOIS) : 'Sans engagement') + '</small></span>' +
        '<span class="abo-d"><b class="abo-prix">' + chf(prixMois) + '</b><span>par mois</span></span></a>';
      carteAn = tete('an', an) + '<span class="abo-g"><span class="abo-rythme">À l\'année</span>' + (reducAn ? '<small>puis ' + chf(AN) + ' par an</small>' : '<small>' + chf(AN) + ' par an</small>' + economie) + '</span>' +
        '<span class="abo-d"><b class="abo-prix">' + chf(reducAn ? prixAn : AN / 12) + '</b><span>' + (reducAn ? 'la première année' : 'par mois') + '</span></span></a>';
    } else if (dessin === 'compact') {
      carteMois = tete('mois', !an) + '<span class="abo-rythme">Au mois</span><b class="abo-prix">' + chf(prixMois) + '</b>' +
        (c ? '<span>par mois</span><small>' + duree(c.duree) + ', puis ' + chf(MOIS) + '</small>' : '<span>par mois</span><small>Sans engagement</small>') + '</a>';
      carteAn = tete('an', an) + '<span class="abo-rythme">À l\'année</span>' +
        (reducAn ? '<b class="abo-prix">' + chf(prixAn) + '</b><span>la première année</span><small>Puis ' + chf(AN) + ' par an</small>'
          : '<b class="abo-prix">' + chf(AN / 12) + '</b><span>par mois</span><small>' + chf(AN) + ' par an</small>' + economie) + '</a>';
    } else {
      carteMois = tete('mois', !an) + '<span class="abo-rythme">Au mois</span><b class="abo-prix">' + chf(prixMois) + '</b>' +
        (c ? '<span>par mois</span><span>pendant ' + duree(c.duree) + '</span><small>Puis ' + chf(MOIS) + ' par mois</small>' : '<span>par mois</span><small>Sans engagement</small>') + '</a>';
      carteAn = tete('an', an) + '<span class="abo-rythme">À l\'année</span>' +
        (reducAn ? '<b class="abo-prix">' + chf(prixAn) + '</b><span>la première année</span><small>Puis ' + chf(AN) + ' par an</small>'
          : '<b class="abo-prix">' + chf(AN / 12) + '</b><span>par mois</span><small>' + chf(AN) + ' facturés par an</small>' + economie) + '</a>';
    }
    var payer = s.occupe === 'payer' || s.occupe === 'payer-fige';
    return '<h2 class="abo-titre">Vos prochaines offres, en quelques minutes</h2>' +
      '<p class="abo-sous"><b>' + OFFRES + ' offres par mois</b> · 1 utilisateur</p>' +
      '<nav class="abo-choix' + (dessin ? ' abo-' + dessin : '') + '" aria-label="Rythme de paiement">' + carteMois + carteAn + '</nav>' +
      '<p class="abo-note">Prix hors TVA.' + (!s.champ && !s.code ? ' · <a class="lien" href="#" data-go="ouvrir">J\'ai un code</a>' : '') + '</p>' +
      blocCode() +
      '<form id="abonnement" data-envoi="payer"><button class="btn primary large principal" type="submit"' + (payer ? ' aria-busy="true" disabled' : '') + '>S\'abonner · ' +
      (an ? chf(prixAn) + ' / an' : chf(prixMois) + ' / mois') + '</button></form>' +
      '<p class="abo-note">Carte ou TWINT · ' + (an ? chf(prixAn) + (reducAn ? ' facturés aujourd\'hui' : ' facturés annuellement') : 'Résiliable à tout moment') + '</p>' +
      '<p class="abo-garantie">' + BOUCLIER + '<b>30 jours satisfait ou remboursé</b></p>' +
      '<p class="abo-note">Besoin de plus' + NB + '? <a class="lien" href="#" data-go="rien">Équipe</a> · <a class="lien" href="#" data-go="rien">Sur mesure</a></p>';
  }
  function gesteClient(a) {
    var champ = document.getElementById('code');
    if (champ && !s.code) { s.saisie = propre(champ.value); }
    switch (a) {
      case 'rythme-mois': s.rythme = 'mois'; break;
      case 'rythme-an': s.rythme = 'an'; break;
      case 'ouvrir': s.champ = true; s.erreur = ''; return 'saisie';
      case 'retirer': s.code = null; s.saisie = ''; s.champ = true; return 'saisie';
      case 'appliquer':
        if (s.occupe) { return ''; }
        if (s.saisie === '') { s.erreur = 'Saisissez votre code.'; return 'saisie'; }
        s.erreur = ''; s.occupe = 'code';
        setTimeout(function () {
          var c = CODES[s.saisie];
          s.occupe = null;
          if (!c) { s.erreur = 'Ce code n\'existe pas.'; } else if (!ouvert(c)) { s.erreur = 'Ce code n\'est plus valable.'; } else { s.code = s.saisie; }
          rendre(s.code ? '' : 'saisie');
        }, 700);
        break;
      case 'payer':
        if (s.occupe) { return ''; }
        s.occupe = 'payer';
        setTimeout(function () { s.occupe = null; s.paye = true; rendre(''); }, 1100);
        break;
      case 'revenir': s.paye = false; break;
      default: break;
    }
    return '';
  }

  /* ====================== L'administration : « Codes de promotion » ====================== */
  var a = { ecran: 'liste', n: { code: '', mois: '20', duree: '3', an: '10', fin: '2027-01-31' }, erreurs: {}, occupe: false };
  if (!CLIENT) {
    if (H[0] === 'vide') { CODES = {}; }
    if (H[0] === 'nouveau') { a.ecran = 'nouveau'; }
    if (H[0] === 'liste' && H[1] === 'arrete') { CODES.NOEL.arrete = AUJOURDHUI; }
    if (H[0] === 'liste' && H[1] === 'long') { CODES[LONG] = { mois: 25, duree: 12, an: 20, fin: '2027-09-30', utilisations: 128, arrete: null }; }
    if (H[1] === 'erreur') { a.n.code = 'NOEL'; a.n.mois = '0'; a.erreurs = { code: 'Ce code existe déjà.', mois: 'De 1 à 100.' }; }
    if (H[1] === 'attente') { a.n.code = 'PRINTEMPS'; a.occupe = 'fige'; }
  }
  function reductionMois(c) { return c.mois + NB + '% pendant ' + duree(c.duree); }
  function reductionAn(c) { return c.an + NB + '%'; }
  function reductionAnCourte(c) { return c.an + NB + '% à l\'année'; }
  function validite(c) { return ouvert(c) ? jour(c.fin) : 'Terminé le ' + jour(c.arrete || c.fin); }
  function abonnes(n) { return n + ' abonné' + (n > 1 ? 's' : ''); }
  function liste() {
    var noms = Object.keys(CODES).sort(function (x, y) { return (ouvert(CODES[y]) - ouvert(CODES[x])) || x.localeCompare(y); });
    var enCours = noms.filter(function (n) { return ouvert(CODES[n]); }).length;
    var tete = '<div class="admin-tete avec-action codes-large"><div><h1>Codes de promotion</h1>' +
      (noms.length ? '<p>' + (enCours === 0 ? 'Aucun code en cours' : enCours + ' code' + (enCours > 1 ? 's' : '') + ' en cours') + '</p>' : '') +
      '</div><a class="btn primary pc-seul" href="#" data-go="nouveau">Nouveau code</a></div>';
    if (!noms.length) {
      return tete + '<p class="codes-vide">Aucun code pour l\'instant. Un code donne une réduction au client qui le tape avant de payer.</p>';
    }
    var rangees = noms.map(function (n) {
      var c = CODES[n], o = ouvert(c);
      return '<tr' + (o ? '' : ' class="codes-termine"') + '><th scope="row">' + n + '</th><td>' + reductionMois(c) + '</td><td>' + reductionAn(c) + '</td><td>' + validite(c) +
        '</td><td class="n">' + c.utilisations + '</td><td class="codes-action">' + (o ? '<button class="btn petit" type="button" data-go="arreter-' + n + '">Arrêter</button>' : '') + '</td></tr>';
    }).join('');
    var lignes = noms.map(function (n) {
      var c = CODES[n], o = ouvert(c);
      return '<div class="plus-ligne' + (o ? '' : ' codes-termine') + '" role="listitem"><span><b>' + n + '</b><small>' + reductionMois(c) + (c.an > 0 ? ' · ' + reductionAnCourte(c) : '') + '</small>' +
        '<small>' + (o ? 'Jusqu\'au ' + jour(c.fin) : validite(c)) + ' · ' + abonnes(c.utilisations) + '</small></span>' +
        (o ? '<button class="btn codes-arreter" type="button" data-go="arreter-' + n + '">Arrêter</button>' : '') + '</div>';
    }).join('');
    return tete +
      '<table class="table-admin codes-large codes-table"><thead><tr><th scope="col">Code</th><th scope="col">Au mois</th><th scope="col">À l\'année</th><th scope="col">Valable jusqu\'au</th>' +
      '<th scope="col" class="n">Abonnés</th><th scope="col"><span class="cache">Action</span></th></tr></thead><tbody>' + rangees + '</tbody></table>' +
      '<div class="plus codes-large codes-cartes" role="list" aria-label="Codes de promotion">' + lignes + '</div>';
  }
  function apercuMois() {
    var m = parseInt(a.n.mois, 10), d = parseInt(a.n.duree, 10);
    if (!(m >= 1 && m <= 100) || !(d >= 1 && d <= 24)) { return 'Le prix réduit s\'affiche ici.'; }
    return '<b>' + chf(reduit(MOIS, m)) + '</b> par mois pendant ' + duree(d) + ', puis ' + chf(MOIS) + '.';
  }
  function apercuAn() {
    var n = parseInt(a.n.an, 10);
    if (!(n >= 0 && n <= 100)) { return 'Le prix réduit s\'affiche ici.'; }
    return n === 0 ? '<b>' + chf(AN) + '</b> par an, sans réduction.' : '<b>' + chf(reduit(AN, n)) + '</b> la première année, puis ' + chf(AN) + '.';
  }
  function champ(id, libelle, attributs, valeur, aide) {
    var e = a.erreurs[id];
    return '<div class="champ"><label for="c-' + id + '">' + libelle + '</label><input id="c-' + id + '" name="' + id + '" ' + attributs + ' value="' + valeur + '"' +
      (e ? ' aria-invalid="true" aria-describedby="e-' + id + '"' : '') + '>' +
      (e ? '<p class="champ-etat bad" id="e-' + id + '" role="alert">' + e + '</p>' : (aide ? '<small class="muted">' + aide + '</small>' : '')) + '</div>';
  }
  function formulaire() {
    var n = a.n, nombre = 'type="number" inputmode="numeric" step="1"';
    return '<div class="admin-tete"><h1>Nouveau code</h1></div>' +
      '<div class="carte-admin codes-form"><form id="code" data-envoi="creer" novalidate>' +
      champ('code', 'Code', 'type="text" maxlength="20" autocomplete="off" autocapitalize="characters" spellcheck="false"', n.code, 'Le client le tape avant de payer.') +
      champ('fin', 'Valable jusqu\'au', 'type="date" min="' + AUJOURDHUI + '"', n.fin, '') +
      '<div class="codes-groupe" role="group" aria-labelledby="g-mois"><h2 id="g-mois">Au mois</h2><div class="duo">' +
      champ('mois', 'Réduction, en' + NB + '%', nombre + ' min="1" max="100"', n.mois, '') +
      champ('duree', 'Durée, en mois', nombre + ' min="1" max="24"', n.duree, '') +
      '</div><p class="codes-apercu" id="apercu-mois" aria-live="polite">' + apercuMois() + '</p></div>' +
      '<div class="codes-groupe" role="group" aria-labelledby="g-an"><h2 id="g-an">À l\'année</h2><div class="duo">' +
      champ('an', 'Réduction, en' + NB + '%', nombre + ' min="0" max="100"', n.an, '') +
      '</div><p class="codes-apercu" id="apercu-an" aria-live="polite">' + apercuAn() + '</p></div>' +
      '<button class="btn primary pc-seul" type="submit"' + (a.occupe ? ' aria-busy="true" disabled' : '') + '>Créer le code</button>' +
      '</form></div>';
  }
  function lireFormulaire() {
    ['code', 'mois', 'duree', 'an', 'fin'].forEach(function (id) {
      var e = document.getElementById('c-' + id);
      if (e) { a.n[id] = id === 'code' ? propre(e.value) : e.value; }
    });
  }
  function valider() {
    var n = a.n, e = {}, m = Number(n.mois), d = Number(n.duree), an = Number(n.an);
    if (n.code === '') { e.code = 'Donnez un nom au code.'; }
    else if (n.code.length < 3) { e.code = 'Trois caractères au moins.'; }
    else if (CODES[n.code]) { e.code = 'Ce code existe déjà.'; }
    if (!n.fin || n.fin < AUJOURDHUI) { e.fin = 'Choisissez une date à venir.'; }
    if (n.mois === '' || m !== Math.floor(m) || m < 1 || m > 100) { e.mois = 'De 1 à 100.'; }
    if (n.duree === '' || d !== Math.floor(d) || d < 1 || d > 24) { e.duree = 'De 1 à 24.'; }
    if (n.an === '' || an !== Math.floor(an) || an < 0 || an > 100) { e.an = 'De 0 à 100.'; }
    /* Trois messages à l'écran au plus (règle 4). */
    var garde = {};
    Object.keys(e).slice(0, 3).forEach(function (k) { garde[k] = e[k]; });
    return garde;
  }
  function gesteAdmin(g) {
    lireFormulaire();
    var m = /^arreter-(.+)$/.exec(g);
    if (m) {
      CODES[m[1]].arrete = AUJOURDHUI;
      snack('<form class="snack" role="status" data-envoi="annuler-' + m[1] + '"><span>Code ' + m[1] + ' arrêté.</span><button type="submit">Annuler</button></form>');
      return '';
    }
    m = /^annuler-(.+)$/.exec(g);
    if (m) { CODES[m[1]].arrete = null; snack(''); return ''; }
    switch (g) {
      case 'nouveau': a.ecran = 'nouveau'; a.erreurs = {}; snack(''); return 'haut';
      case 'liste': case 'retour': a.ecran = 'liste'; a.erreurs = {}; return 'haut';
      case 'creer':
        if (a.occupe) { return ''; }
        a.erreurs = valider();
        if (Object.keys(a.erreurs).length) { return 'erreur'; }
        a.occupe = true;
        setTimeout(function () {
          var n = a.n;
          CODES[n.code] = { mois: Number(n.mois), duree: Number(n.duree), an: Number(n.an), fin: n.fin, utilisations: 0, arrete: null };
          a.occupe = false; a.ecran = 'liste';
          snack('<div class="snack" role="status"><span>Code ' + n.code + ' créé.</span></div>');
          a.n = { code: '', mois: '20', duree: '3', an: '10', fin: '2027-01-31' };
          rendre('haut');
        }, 900);
        break;
      default: break;
    }
    return '';
  }

  /* ====================== Le rendu et les gestes ====================== */
  function rendre(suite) {
    if (CLIENT) {
      document.getElementById('achat').innerHTML = fenetre();
      var c = document.getElementById('code');
      if (suite === 'saisie' && c) { c.focus(); c.setSelectionRange(c.value.length, c.value.length); }
      return;
    }
    var nouveau = a.ecran === 'nouveau', retour = document.getElementById('retour');
    document.getElementById('ecran').innerHTML = nouveau ? formulaire() : liste();
    retour.textContent = nouveau ? 'Codes de promotion' : 'Plus';
    retour.setAttribute('data-go', nouveau ? 'liste' : 'rien');
    document.getElementById('actions').innerHTML = nouveau
      ? '<div class="actionbar mobile-seul"><button class="btn primary" type="submit" form="code"' + (a.occupe ? ' aria-busy="true" disabled' : '') + '>Créer le code</button></div>'
      : '<div class="actionbar mobile-seul"><a class="btn primary" href="#" data-go="nouveau">Nouveau code</a></div>';
    /* La place du message passager : au-dessus de la barre du bas au téléphone, en bas de l'écran sur PC. */
    var bas = document.querySelector('.bas');
    document.documentElement.style.setProperty('--bas', (window.innerWidth >= 1024 ? 0 : bas.offsetHeight) + 'px');
    if (suite === 'haut') { window.scrollTo(0, 0); }
    if (suite === 'erreur') { var faux = document.querySelector('#code [aria-invalid="true"]'); if (faux) { faux.focus(); } }
  }
  function geste(g) { return CLIENT ? gesteClient(g) : gesteAdmin(g); }
  document.addEventListener('click', function (ev) {
    var c = ev.target.closest('[data-go]');
    if (!c) { return; }
    ev.preventDefault();
    rendre(geste(c.getAttribute('data-go')));
  });
  document.addEventListener('submit', function (ev) {
    var f = ev.target.closest('form');
    ev.preventDefault();
    if (f && f.getAttribute('data-envoi')) { rendre(geste(f.getAttribute('data-envoi'))); }
  });
  /* L'aperçu du prix suit la saisie, sans redessiner le formulaire (le curseur reste où il est). */
  document.addEventListener('input', function (ev) {
    if (CLIENT || !ev.target.id || ev.target.id.indexOf('c-') !== 0) { return; }
    lireFormulaire();
    var m = document.getElementById('apercu-mois'), n = document.getElementById('apercu-an');
    if (m) { m.innerHTML = apercuMois(); }
    if (n) { n.innerHTML = apercuAn(); }
  });
  /* La maquette change d'état par l'adresse : la page repart de cet état. */
  window.addEventListener('hashchange', function () { location.reload(); });
  rendre('');
  if (!CLIENT && H[0] === 'liste' && H[1] === 'arrete') {
    snack('<form class="snack" role="status" data-envoi="annuler-NOEL"><span>Code NOEL arrêté.</span><button type="submit">Annuler</button></form>');
    clearTimeout(snack.t);
  }
}());
