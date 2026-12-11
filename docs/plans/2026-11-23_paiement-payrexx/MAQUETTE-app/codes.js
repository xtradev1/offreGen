/* Prototype cliquable des codes de promotion (chantier 2026-11-23_paiement-payrexx, 11 décembre 2026, D-0223 et D-0318).
   Rien n'est enregistré, rien n'est payé.
   Adresse : codes.html#client/<version> (la fenêtre d'abonnement : a, « J'ai un code » ouvre le champ ; b, le champ est
   toujours là) ou codes.html#admin (l'écran « Codes de promotion » de l'administration).
   Codes du prototype : NOEL (valable), FOIRE (périmé) ; tout autre mot est inconnu.
   Le balisage reprend la fenêtre d'abonnement et la fenêtre « Offrir un avantage » validées ; « mq- » marque les ajouts. */
(function () {
  'use strict';
  var H = location.hash.slice(1).split('/');
  var VUE = H[0] === 'admin' ? 'admin' : 'client', VERSION = H[1] === 'b' ? 'b' : 'a';
  var NB = String.fromCharCode(160);
  /* Prix du 11 décembre 2026 (D-0295) : Solo 39 par mois, 420 par an. */
  var MOIS = 39, AN = 420, OFFRES = 25;
  var CODES = {
    NOEL: { mois: 20, duree: 3, an: 10, fin: '6' + NB + 'janvier' + NB + '2027', utilisations: 4, ouvert: true },
    FOIRE: { mois: 30, duree: 6, an: 15, fin: '30' + NB + 'novembre' + NB + '2026', utilisations: 12, ouvert: false }
  };
  var s = { rythme: 'mois', code: null, champ: VERSION === 'b', saisie: '', erreur: '', snack: '',
    feuille: false, n: { code: '', mois: 20, duree: 3, an: 10, fin: '2027-01-31' } };

  function chf(n) { return 'CHF' + NB + (Math.round(n * 100) % 100 === 0 ? String(Math.round(n)) : n.toFixed(2)); }
  /* Le prix réduit, arrondi au franc en faveur du client. */
  function reduit(prix, pour) { return Math.floor(prix * (100 - pour) / 100); }
  function duree(n) { return n === 12 ? '1' + NB + 'an' : n + NB + 'mois'; }
  var MOIS_NOMS = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];
  function dans(n) { var d = new Date(2026, 11 + n, 11); return d.getDate() + NB + MOIS_NOMS[d.getMonth()] + NB + d.getFullYear(); }
  function resume(c) {
    return c.mois + NB + '% au mois pendant ' + duree(c.duree) + ' · ' + (c.an > 0 ? c.an + NB + '% la première année' : 'rien à l\'année');
  }

  /* ---------- la fenêtre d'abonnement, vue par le client ---------- */
  var BOUCLIER = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3l7 3v5c0 4.5-3 8.3-7 10-4-1.7-7-5.5-7-10V6z"/><path d="M8.5 12l2.5 2.5 4.5-4.5"/></svg>';
  function champCode() {
    if (s.code) {
      return '<p class="mq-code-pose"><span class="mq-offert">Code ' + s.code + ' appliqué</span><a class="lien" data-go="retirer">Retirer</a></p>';
    }
    if (!s.champ) { return '<p class="mq-code-lien"><a class="lien" data-go="ouvrir-champ">J\'ai un code</a></p>'; }
    return '<div class="mq-code"><label for="mq-code">Code de réduction</label><div class="mq-code-ligne">' +
      '<input id="mq-code" type="text" autocomplete="off" autocapitalize="characters" value="' + s.saisie + '">' +
      '<button class="btn" type="button" data-go="appliquer">Appliquer</button></div>' +
      (s.erreur ? '<p class="mq-code-erreur" role="alert">' + s.erreur + '</p>' : '') + '</div>';
  }
  function fenetreClient() {
    var c = s.code ? CODES[s.code] : null, an = s.rythme === 'an';
    var prixMois = c ? reduit(MOIS, c.mois) : MOIS, prixAn = c && c.an > 0 ? reduit(AN, c.an) : AN;
    var carteMois = '<a class="mq-abo-carte" role="radio" data-go="rythme-mois" aria-checked="' + !an + '"><i class="mq-coche" aria-hidden="true"></i><span class="mq-abo-rythme">Au mois</span>' +
      '<b class="mq-abo-prix">' + chf(prixMois) + '</b>' +
      (c ? '<span>par mois pendant ' + duree(c.duree) + '</span><small>Puis ' + chf(MOIS) + ' par mois, dès le ' + dans(c.duree) + '</small>'
        : '<span>par mois</span><small>Sans engagement</small>') + '</a>';
    var carteAn = '<a class="mq-abo-carte" role="radio" data-go="rythme-an" aria-checked="' + an + '"><i class="mq-coche" aria-hidden="true"></i><span class="mq-abo-rythme">À l\'année</span>' +
      (c && c.an > 0 ? '<b class="mq-abo-prix">' + chf(prixAn) + '</b><span>la première année</span><small>Puis ' + chf(AN) + ' par an</small>'
        : '<b class="mq-abo-prix">' + chf(AN / 12) + '</b><span>par mois</span><small>' + chf(AN) + ' facturés par an</small>') + '</a>';
    var bouton = an ? 'S\'abonner · ' + chf(prixAn) + ' / an' : 'S\'abonner · ' + chf(prixMois) + ' / mois';
    return '<div class="app"><header class="bar"><h1>Mes offres</h1></header>' +
      '<div class="ruban-demo ruban-gratuit ruban-alerte" role="note"><span><b>Vos 5 offres gratuites sont faites</b></span><a class="btn" data-go="rien">S\'abonner</a></div>' +
      '<main class="screen gris"><p class="muted ent">Peinture Essai</p></main>' +
      (s.snack ? '<div class="snack" role="status"><span>' + s.snack + '</span></div>' : '') + '</div>' +
      '<div class="feuille-fond ouvert"><div class="feuille feuille-achat mq-abo" role="dialog" aria-modal="true" aria-labelledby="abo-titre"><div class="poignee" aria-hidden="true"></div><div class="achat">' +
      '<div class="mq-abo-tete"><small>Dicta Solo</small><button type="button" class="mq-fermer" data-go="rien" aria-label="Fermer">×</button></div>' +
      '<h2 id="abo-titre">Vos prochaines offres, en quelques minutes</h2>' +
      '<p class="mq-abo-sous"><b>' + OFFRES + NB + 'offres par mois</b> · 1' + NB + 'utilisateur</p>' +
      '<div class="mq-abo-choix" role="radiogroup" aria-label="Rythme de paiement">' + carteMois + carteAn + '</div>' +
      champCode() +
      '<a class="btn primary large principal" data-go="payer">' + bouton + '</a>' +
      '<p class="mq-abo-note">Carte ou TWINT · ' + (an ? chf(prixAn) + ' facturés aujourd\'hui' : 'Résiliable à tout moment') + '</p>' +
      '<div class="mq-abo-garantie">' + BOUCLIER + '<span><b>30 jours satisfait ou remboursé</b></span></div></div></div></div>';
  }

  /* ---------- l'écran « Codes de promotion », dans l'administration ---------- */
  function puces(champ, valeurs, courant, suffixe) {
    return '<div class="mq-puces" role="group">' + valeurs.map(function (v) {
      return '<button type="button" data-go="n-' + champ + '-' + v + '" aria-pressed="' + (v === courant) + '">' + (suffixe === 'duree' ? duree(v) : v + NB + '%') + '</button>';
    }).join('') + '</div>';
  }
  function formulaire() {
    if (!s.feuille) { return ''; }
    var n = s.n;
    return '<div class="feuille-fond ouvert"><div class="feuille" role="dialog" aria-modal="true" aria-labelledby="code-titre"><div class="poignee" aria-hidden="true"></div><div class="mq-form">' +
      '<div class="mq-abo-tete"><small>Codes de promotion</small><button type="button" class="mq-fermer" data-go="fermer" aria-label="Fermer">×</button></div>' +
      '<h2 id="code-titre">Nouveau code</h2>' +
      '<label class="libelle" for="n-code">Code</label><input id="n-code" type="text" autocomplete="off" value="' + n.code + '" placeholder="PRINTEMPS">' +
      '<span class="libelle">Réduction au mois</span>' + puces('mois', [10, 20, 30, 50], n.mois, 'pour') +
      '<span class="libelle">Pendant</span>' + puces('duree', [1, 3, 6, 12], n.duree, 'duree') +
      '<span class="libelle">Réduction à l\'année, la première année</span>' + puces('an', [0, 10, 20, 30], n.an, 'pour') +
      '<label class="libelle" for="n-fin">Valable jusqu\'au</label><input id="n-fin" type="date" value="' + n.fin + '">' +
      '<span class="libelle">Ce que paiera le client</span><ul class="mq-cal">' +
      '<li><time>Au mois</time><span>pendant ' + duree(n.duree) + ', puis ' + chf(MOIS) + '</span><b>' + chf(reduit(MOIS, n.mois)) + '</b></li>' +
      '<li><time>À l\'année</time><span>la première année, puis ' + chf(AN) + '</span><b>' + chf(n.an > 0 ? reduit(AN, n.an) : AN) + '</b></li></ul>' +
      '<button class="btn primary large" type="button" data-go="creer">Créer le code</button>' +
      '<p class="liens"><a class="lien" data-go="fermer">Annuler</a></p></div></div></div>';
  }
  function ecranAdmin() {
    var cartes = Object.keys(CODES).map(function (nom) {
      var c = CODES[nom];
      return '<div class="card"><span class="mq-etat' + (c.ouvert ? ' ouvert' : '') + '">' + (c.ouvert ? 'Valable jusqu\'au ' + c.fin : 'Terminé le ' + c.fin) + '</span>' +
        '<h2>' + nom + '</h2><p>' + resume(c) + '</p><p class="muted">' + c.utilisations + ' abonnement' + (c.utilisations > 1 ? 's' : '') + ' avec ce code</p>' +
        (c.ouvert ? '<p class="liens"><a class="lien" data-go="arreter-' + nom + '">Arrêter ce code</a></p>' : '') + '</div>';
    }).join('');
    return '<div class="app"><header class="bar"><a class="back" data-go="rien">Administration</a><h1>Codes de promotion</h1></header>' +
      '<main class="screen gris"><div class="mq-codes"><button class="btn primary large" type="button" data-go="nouveau">Nouveau code</button>' + cartes + '</div></main>' +
      (s.snack ? '<div class="snack" role="status"><span>' + s.snack + '</span></div>' : '') + '</div>' + formulaire();
  }

  /* ---------- les gestes ---------- */
  function lireChamps() {
    var c = document.getElementById('mq-code'); if (c) { s.saisie = c.value.trim().toUpperCase(); }
    var n = document.getElementById('n-code'); if (n) { s.n.code = n.value.trim().toUpperCase(); }
    var f = document.getElementById('n-fin'); if (f) { s.n.fin = f.value; }
  }
  function go(a) {
    lireChamps();
    s.snack = '';
    var m = /^n-(mois|duree|an)-(\d+)$/.exec(a);
    if (m) { s.n[m[1]] = parseInt(m[2], 10); return; }
    m = /^arreter-(.+)$/.exec(a);
    if (m) { CODES[m[1]].ouvert = false; CODES[m[1]].fin = '11' + NB + 'décembre' + NB + '2026'; s.snack = 'Code ' + m[1] + ' arrêté. Les abonnés qui l\'ont gardent leur prix.'; return; }
    switch (a) {
      case 'rien': return;
      case 'rythme-mois': s.rythme = 'mois'; break;
      case 'rythme-an': s.rythme = 'an'; break;
      case 'ouvrir-champ': s.champ = true; s.erreur = ''; break;
      case 'retirer': s.code = null; s.saisie = ''; s.champ = VERSION === 'b'; break;
      case 'appliquer':
        if (s.saisie === '') { s.erreur = 'Saisissez votre code.'; }
        else if (!CODES[s.saisie]) { s.erreur = 'Ce code n\'existe pas.'; }
        else if (!CODES[s.saisie].ouvert) { s.erreur = 'Ce code n\'est plus valable depuis le ' + CODES[s.saisie].fin + '.'; }
        else { s.code = s.saisie; s.erreur = ''; }
        break;
      case 'payer': s.snack = 'La page de paiement s\'ouvre, au montant du bouton.'; break;
      case 'nouveau': s.feuille = true; break;
      case 'fermer': s.feuille = false; break;
      case 'creer':
        if (s.n.code === '') { s.snack = 'Donne un nom au code.'; break; }
        CODES[s.n.code] = { mois: s.n.mois, duree: s.n.duree, an: s.n.an, fin: jourMots(s.n.fin), utilisations: 0, ouvert: true };
        s.feuille = false; s.snack = 'Code ' + s.n.code + ' créé.'; s.n.code = '';
        break;
      default: s.snack = 'Ce geste reste en dehors du prototype.';
    }
  }
  function jourMots(iso) {
    var p = iso.split('-');
    return p.length === 3 ? parseInt(p[2], 10) + NB + MOIS_NOMS[parseInt(p[1], 10) - 1] + NB + p[0] : iso;
  }
  function rendre() {
    document.body.innerHTML = VUE === 'admin' ? ecranAdmin() : fenetreClient();
    if (VUE === 'admin') { document.body.classList.add('admin'); }
    if (s.snack) { clearTimeout(rendre.t); rendre.t = setTimeout(function () { s.snack = ''; rendre(); }, 2800); }
  }
  document.addEventListener('click', function (ev) {
    var c = ev.target.closest('[data-go]');
    if (!c) { return; }
    ev.preventDefault();
    go(c.getAttribute('data-go'));
    rendre();
    var champ = document.getElementById('mq-code');
    if (champ && s.erreur === '' && !s.code) { champ.focus(); }
  });
  document.addEventListener('keydown', function (ev) {
    if (ev.key === 'Enter' && ev.target && ev.target.id === 'mq-code') { ev.preventDefault(); go('appliquer'); rendre(); }
  });
  rendre();
}());
