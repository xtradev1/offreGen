/* Code de parrainage (chantier 2026-12-19_parrainage, phase 3, lot 1). Tout est simulé : rien ne part, rien n'est
   enregistré. Adresse : ecran.html#<parcours>/<variante>/<état>. Parcours : filleul (saisir le code au moment de
   s'abonner), parrain (« Mon code »), admin (liste « Parrains »). Variante : auj (comme aujourd'hui), a, b.
   Moteur et style repris de la maquette « Équipe vers Solo » du 16.12 (proto.css, equipe.css) ; ajouts : parrainage.css.
   Montants : SPEC.md, tableau 4.1 (D-0506, D-0526, D-0527, D-0528). On est le 19.12.2026. */
(function () {
  'use strict';
  var NB = '\u00A0';
  var H = location.hash.slice(1).split('/');
  var PARCOURS = H[0] || 'filleul', VAR = H[1] || 'a', PRO = VAR !== 'auj', ETAT = H[2] || 'depart';

  /* ---------- outils ---------- */
  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; }); }
  /* Un montant en centimes : « CHF 19.50 ». nu() : « 19.50 » ou « 385 », pour les cartes de prix. */
  function chf(c) { var s = (c / 100).toFixed(2).split('.'); return 'CHF' + NB + s[0].replace(/\B(?=(\d{3})+(?!\d))/g, '’') + '.' + s[1]; }
  function nu(c) { return c % 100 === 0 ? String(c / 100) : (c / 100).toFixed(2); }
  /* Le prix réduit, arrondi à 5 centimes en faveur du client (CodePromo::reduit). */
  function reduit(c, p) { return Math.floor(c * (100 - p) / 500) * 5; }
  function tel() { return window.matchMedia('(max-width: 1023px)').matches; }
  var IC = {
    offres: '<path d="M7 3h7l5 5v13H7z"/><path d="M14 3v5h5M10 13h6M10 17h6"/>',
    clients: '<circle cx="9" cy="8" r="3.5"/><path d="M3 20c0-3.3 2.7-6 6-6s6 2.7 6 6"/><path d="M16 4.5a3.5 3.5 0 0 1 0 7M18 14c2 .7 3 2.7 3 6"/>',
    factures: '<path d="M6 3h12v18l-3-2-3 2-3-2-3 2z"/><path d="M9 8h6M9 12h6M9 16h3"/>',
    prix: '<path d="M3 12V4h8l10 10-8 8z"/><circle cx="7.5" cy="8.5" r="1.5"/>',
    reglages: '<path d="M4 6h9M17 6h3M4 12h3M11 12h9M4 18h11M19 18h1"/><circle cx="15" cy="6" r="2"/><circle cx="9" cy="12" r="2"/><circle cx="17" cy="18" r="2"/>',
    micro: '<rect x="9" y="3" width="6" height="11" rx="3"/><path d="M5 11a7 7 0 0 0 14 0M12 18v3"/>',
    cad: '<rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/>',
    retour: '<path d="m15 18-6-6 6-6"/>',
    chev: '<path d="m9 6 6 6-6 6"/>',
    coche: '<path d="m5 12 5 5 9-10"/>',
    croix: '<path d="M6 6l12 12M18 6 6 18"/>',
    ent: '<path d="M4 21V5l8-2v18M12 8h8v13M8 8h.01M8 12h.01M8 16h.01M16 12h.01M16 16h.01"/>',
    pal: '<circle cx="12" cy="12" r="9"/><circle cx="8" cy="10" r="1.2"/><circle cx="12" cy="7.5" r="1.2"/><circle cx="16" cy="10" r="1.2"/>',
    pct: '<path d="M19 5 5 19"/><circle cx="7" cy="7" r="2.5"/><circle cx="17" cy="17" r="2.5"/>',
    mail: '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/>',
    carte: '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 10h18M7 15h4"/>',
    plusm: '<circle cx="5" cy="12" r="1.6"/><circle cx="12" cy="12" r="1.6"/><circle cx="19" cy="12" r="1.6"/>',
    sortir: '<path d="M15 4h4v16h-4M10 8l-4 4 4 4M6 12h10"/>'
  };
  function ic(n) { return '<svg viewBox="0 0 24 24" class="i" aria-hidden="true">' + IC[n] + '</svg>'; }

  /* ---------- données ---------- */
  var MOI = { n: 'Camille Test', e: 'Peinture Essai', m: 'camille@example.invalid', i: 'CT', code: 'PEIN7K' };
  var PRIX = { mois: 3900, an: 42000 };
  /* Les codes à essayer. parrain : un autre client ; commercial : même avantage pour le filleul (D-0528) ;
     promo : un code de promotion d'aujourd'hui (20 % pendant 3 mois, 10 % sur la première année). */
  var CODES = {
    ROCH42: { type: 'parrain', nom: 'Rochat Peinture' },
    LEA9MX: { type: 'commercial', nom: 'Léa Monnier' },
    NOEL26: { type: 'promo', mois: 20, duree: 3, an: 10 }
  };
  var FILLEULS = {
    vide: [],
    filleuls: [['Kohler Peinture', 'acquis'], ['Favre Rénovation', 'attente'], ['Bühler Plâtrerie', 'sans']],
    gratuit: [['Kohler Peinture', 'acquis']],
    annee: [['Kohler Peinture', 'acquis'], ['Favre Rénovation', 'attente']]
  };
  var PILLES = { acquis: '<span class="etat acceptee">Acquis</span>', attente: '<span class="etat attente">En attente</span>', sans: '<span class="etat">Sans suite</span>' };
  /* Administration : inscrits, payants (filleuls confirmés), mois à venir, mois déjà pris. */
  var PARRAINS = [
    { n: 'Rochat Peinture', c: 'ROCH42', ins: 14, pay: 12, av: 3, pris: 9 },
    { n: 'Monnier Carrelage', c: 'MONN8P', ins: 8, pay: 7, av: 2, pris: 5, regarder: true },
    { n: 'Peinture Essai', c: 'PEIN7K', ins: 6, pay: 5, av: 1, pris: 4 },
    { n: 'Kohler Peinture', c: 'KOHL3T', ins: 3, pay: 3, av: 0, pris: 3 },
    { n: 'Favre Rénovation', c: 'FAVR5D', ins: 2, pay: 1, av: 1, pris: 0, arrete: true },
    { n: 'Bühler Plâtrerie', c: 'BUHL6R', ins: 1, pay: 0, av: 0, pris: 0 }
  ];

  var S = {
    formule: 'gratuit', abo: '', rythme: 'mois', nouveau: false, ecran: 'reglages', rub: 'abonnement', rubM: true, page: '',
    code: '', saisi: '', erreur: '', saisir: false, credit: false, filtre: 0, fen: null
  };

  function init() {
    if (PARCOURS === 'filleul') {
      /* Compte gratuit qui s'abonne. État « lien » : arrivé par le lien d'un confrère, le code est déjà rempli. */
      if (ETAT === 'lien' && PRO) S.code = 'ROCH42';
      return;
    }
    if (PARCOURS === 'parrain') {
      if (ETAT === 'gratuit') { S.credit = PRO; }
      else { S.formule = 'solo'; S.abo = 'actif'; S.rythme = ETAT === 'annee' ? 'an' : 'mois'; }
      if (VAR === 'b') S.rub = 'parrainage';
      if (ETAT === 'courriel') S.page = 'courriel';
      return;
    }
    if (PARCOURS === 'admin') { S.page = ETAT === 'alerte' ? 'recap' : 'admin'; }
  }

  /* ---------- coquille ---------- */
  function dictees() { return S.formule === 'solo' ? (S.nouveau ? 0 : 12) : 1; }
  function quota() { return S.formule === 'solo' ? 25 : 5; }
  function blocPlan(mobile) {
    var nom, ligne, lien;
    if (S.formule === 'gratuit') { nom = 'Compte gratuit'; ligne = 'Il vous reste 4 offres gratuites sur 5'; lien = '<a href="#" data-go="rub" data-v="abonnement">Abonnement</a>'; }
    else { nom = 'Solo'; ligne = dictees() + ' offres sur 25 ce mois'; lien = '<a href="#" data-go="rub" data-v="abonnement">Abonnement</a>'; }
    var w = Math.round(dictees() / quota() * 100);
    if (mobile) return '<div class="plan-m mobile-seul"><b>' + nom + '</b><span class="jauge"><i style="width:' + w + '%"></i></span>' + lien + '<span class="muted" style="grid-column:1/-1;font-size:13px">' + ligne + '</span></div>';
    return '<div class="plan"><div class="plan-l1"><b>' + nom + '</b></div><p>' + ligne + '</p><div class="jauge"><i style="width:' + w + '%"></i></div>' + lien + '</div>';
  }
  function coquille(contenu) {
    var actif = S.ecran === 'plus' ? 'reglages' : S.ecran;
    var m = [['offres', 'Offres', 'offres'], ['clients', 'Clients', 'clients'], ['factures', 'Factures', 'factures'], ['prix', 'Mes prix', 'prix'], ['reglages', 'Réglages', 'reglages']];
    var nav = m.map(function (x) { return '<a href="#" data-go="ecran" data-v="' + x[0] + '"' + (actif === x[0] ? ' aria-current="page"' : '') + '>' + ic(x[2]) + x[1] + '</a>'; }).join('');
    var tb = [['offres', 'Offres', 'offres'], ['clients', 'Clients', 'clients'], null, ['factures', 'Factures', 'factures'], ['plus', 'Plus', 'plusm']].map(function (x) {
      if (!x) return '<button class="micro" type="button" data-go="nonsimule" aria-label="Dicter une offre"><span>' + ic('micro') + '</span></button>';
      var cur = actif === x[0] || (x[0] === 'plus' && /prix|reglages|plus/.test(actif));
      return '<a href="#" data-go="ecran" data-v="' + x[0] + '"' + (cur ? ' aria-current="page"' : '') + '>' + ic(x[2]) + x[1] + '</a>';
    }).join('');
    return '<div class="shell"><aside class="side" aria-label="Menu"><a class="logo" href="#" data-go="ecran" data-v="offres"><img src="dicta-logo-sombre.svg" alt="Dicta" width="122" height="44"></a>' +
      '<button class="dicter" type="button" data-go="nonsimule">' + ic('micro') + '<span>Dicter une offre</span><kbd>D</kbd></button><nav class="nav">' + nav + '</nav><div class="side-bas"><a class="aide-lien" href="#" data-go="nonsimule">Aide et contact</a>' + blocPlan(false) +
      '<a class="moi" href="#" data-go="ecran" data-v="reglages"><span class="avatar">' + MOI.i + '</span><span><b>' + MOI.e + '</b><small>' + MOI.n + '</small></span></a>' +
      '<button class="sortir" type="button" data-go="nonsimule">' + ic('sortir') + 'Se déconnecter</button></div></aside><main id="main" tabindex="-1">' + contenu + '</main></div>' +
      '<nav class="tabbar" id="tabbar" aria-label="Menu">' + tb + '</nav>';
  }
  function tete(titre, sous, f) { return '<header class="page-head"><div class="t">' + (f || '') + '<h1>' + titre + '</h1>' + (sous ? '<p>' + sous + '</p>' : '') + '</div></header>'; }
  function fil(texte, go, v) { return '<a class="fil" href="#" data-go="' + go + '"' + (v ? ' data-v="' + v + '"' : '') + '>' + ic('retour') + texte + '</a>'; }
  function ecranVide(titre) { return '<div class="page">' + tete(titre) + '<section class="carte rien"><p>Écran inchangé, non simulé dans ce prototype.</p></section></div>'; }
  function ecranPlus() {
    var l = '<a class="carte" href="#" data-go="ecran" data-v="prix">' + ic('prix') + '<b>Mes prix</b>' + ic('chev') + '</a>' +
      '<a class="carte" href="#" data-go="ecran" data-v="reglages">' + ic('reglages') + '<b>Réglages</b>' + ic('chev') + '</a>' +
      '<a class="carte" href="#" data-go="nonsimule">' + ic('mail') + '<b>Aide et contact</b>' + ic('chev') + '</a>';
    return '<div class="page">' + tete('Plus') + blocPlan(true) + '<div class="plus-liste">' + l + '</div><button class="sortir-m" data-go="nonsimule">' + ic('sortir') + 'Se déconnecter</button></div>';
  }

  /* ---------- Réglages ---------- */
  function rubriques() {
    var nomFormule = S.formule === 'gratuit' ? 'Compte gratuit' : 'Solo' + (S.rythme === 'an' ? ', à l’année' : ', au mois');
    var rs = [['entreprise', 'ent', 'Mon entreprise', MOI.e], ['marque', 'pal', 'Ma marque', 'Sans logo · modèle Sobre'], ['phrases', 'offres', 'Phrases du document', 'Introduction et fin'],
      ['conditions', 'offres', 'Conditions de l’offre', 'Valable 30 jours'], ['tva', 'pct', 'TVA et arrondi', 'Non assujetti'], ['abonnement', 'carte', 'Abonnement', nomFormule]];
    /* Version B : le parrainage a sa rubrique, juste après Abonnement. */
    if (VAR === 'b') rs.push(['parrainage', 'clients', 'Parrainage', 'Code ' + MOI.code]);
    return rs.concat([['courriels', 'mail', 'Courriels', 'Prévenu quand une offre est prête'], ['mdp', 'cad', 'Mot de passe', 'Changer votre mot de passe']]);
  }
  function ecranReglages() {
    var rs = rubriques();
    if (!rs.some(function (r) { return r[0] === S.rub; })) S.rub = 'abonnement';
    var liste = '<section class="carte liste-rub' + (S.rubM ? ' cache-m' : '') + '" style="padding:8px">' + rs.map(function (r) {
      return '<button class="rub" data-go="rub" data-v="' + r[0] + '" aria-current="' + (S.rub === r[0] && !(tel() && !S.rubM)) + '"><span class="ic">' + ic(r[1]) + '</span><span style="flex:1;min-width:0"><b>' + r[2] + '</b><small>' + r[3] + '</small></span>' + ic('chev') + '</button>';
    }).join('') + '</section>';
    var titreRub = rs.filter(function (x) { return x[0] === S.rub; })[0][2];
    var titre = tel() && S.rubM ? titreRub : 'Réglages';
    var f = tel() && S.rubM ? fil('Réglages', 'rub-liste') : (tel() ? fil('Plus', 'ecran', 'plus') : '');
    var h2 = '<h2 class="pc-seul">' + titreRub + '</h2>', corps;
    if (S.rub === 'abonnement') corps = rubAbonnement();
    else if (S.rub === 'parrainage') corps = blocCode(true);
    else corps = '<p class="muted">Rubrique inchangée, non simulée dans ce prototype.</p>';
    return '<div class="page">' + tete(titre, '', f) + '<div class="reglages">' + liste + '<section class="carte form form-cote' + (S.rubM ? '' : ' cache-m') + '">' + h2 + corps + '</section></div></div>';
  }

  /* Les filleuls du parcours en cours. Un filleul qui vient de s'abonner n'en a aucun. */
  function filleuls() { return PARCOURS === 'parrain' ? (FILLEULS[ETAT] || FILLEULS.vide) : []; }
  function aVenir() { return filleuls().some(function (f) { return f[1] === 'acquis'; }); }

  /* « Mon code ». seul : dans sa propre rubrique (version B), le partage y est le bouton principal ; dans la rubrique
     Abonnement (version A), un bouton simple : l'écran a déjà « Passer à Équipe » ou « S'abonner ». */
  function blocCode(seul) {
    var fs = filleuls(), resume;
    if (!fs.length) resume = '<p class="muted">Aucun filleul pour l’instant.</p>';
    else if (!aVenir()) resume = '';
    else if (S.formule === 'gratuit') resume = '<p><b>1 mois à moitié prix vous attend.</b></p>';
    else if (S.rythme === 'an') resume = '<p><b>1 mois offert sur votre prochaine année.</b></p>';
    else resume = '<p><b>1 mois à moitié prix à venir.</b></p>';
    /* La phrase d'explication (D-0537) : chacun un mois à moitié prix, le sien dès le deuxième mois du filleul, pour un
       nouvel abonné. Un parrain à l'année reçoit un mois offert (D-0527). */
    var phrase = S.rythme === 'an' && S.formule !== 'gratuit'
      ? 'Votre filleul paie un mois à moitié prix. Vous recevez un mois offert sur votre prochaine année, dès son deuxième mois. Réservé aux nouveaux abonnés.'
      : 'Vous payez chacun un mois à moitié prix' + NB + ': votre filleul le premier, vous le prochain, dès son deuxième mois. Réservé aux nouveaux abonnés.';
    var liste = fs.length ? '<ul class="membres" aria-label="Vos filleuls">' + fs.map(function (f) {
      return '<li><span class="qui"><b>' + f[0] + '</b></span><span class="act-m">' + PILLES[f[1]] + '</span></li>';
    }).join('') + '</ul>' : '';
    return '<div class="parr' + (seul ? ' seul' : '') + '">' + (seul ? '' : '<b class="parr-t">Mon code</b>') +
      '<p class="muted">' + phrase + '</p>' +
      '<div class="parr-code"><span class="code">' + MOI.code + '</span><button class="btn' + (seul ? ' primary' : '') + '" type="button" data-go="partager">' + (tel() ? 'Partager' : 'Copier le lien') + '</button></div>' +
      resume + liste + '</div>';
  }

  /* La réduction en cours sur l'abonnement du compte : le filleul qui vient de payer, ou le parrain qui a un mois acquis. */
  function rubAbonnement() {
    var an = S.rythme === 'an', bloc = PRO && VAR === 'a' ? blocCode(false) : '';
    if (S.formule === 'gratuit') {
      return '<div class="abo"><p>Compte gratuit' + NB + ': il vous reste 4 offres sur 5.</p><button class="btn primary" data-go="fen-abo">S’abonner</button>' + bloc + '</div>';
    }
    if (S.abo === 'attente') return '<div class="abo"><p class="alerte info" role="status">Paiement en cours de confirmation.</p><div class="abo-etat"><b>Dicta Solo, ' + (an ? 'à l’année' : 'au mois') + '</b></div></div>';
    var prochain, ensuite = '';
    if (S.nouveau) {
      /* Le filleul vient de payer (19.12). Premier renouvellement : après la garantie de 30 jours (D-0431). */
      var c = CODES[S.code];
      if (c && c.type === 'promo' && !an) { prochain = '18.01.2027, ' + chf(reduit(PRIX.mois, c.mois)); ensuite = 'Prix réduit encore 2' + NB + 'fois, puis ' + chf(PRIX.mois); }
      else prochain = an ? '16.12.2027, ' + chf(PRIX.an) : '18.01.2027, ' + chf(PRIX.mois);
    } else if (PRO && aVenir()) {
      prochain = an ? '28.11.2027, ' + chf(PRIX.an - 3500) : '29.12.2026, ' + chf(1950);
      ensuite = 'Ensuite' + NB + ': ' + chf(an ? PRIX.an : PRIX.mois);
    } else prochain = an ? '28.11.2027, ' + chf(PRIX.an) : '29.12.2026, ' + chf(PRIX.mois);
    return '<div class="abo"><p class="abo-ok">' + ic('coche') + 'Abonnement ouvert. 25 offres par mois.</p>' +
      '<div class="abo-etat"><b>Dicta Solo, ' + (an ? 'à l’année' : 'au mois') + '</b><span>' + dictees() + ' offres sur 25, repart le ' + (S.nouveau ? '19.01' : '01.01') + '</span>' +
      '<span>Prochain paiement' + NB + ': ' + prochain + '</span>' + (ensuite ? '<span>' + ensuite + '</span>' : '') + '<span>TWINT</span></div>' + bloc +
      '<div class="abo-plus"><b>Équipe</b><p>100 offres par mois, 3 utilisateurs.</p><button class="btn primary" data-go="nonsimule">Passer à Équipe</button></div>' +
      '<button class="lien" data-go="nonsimule">Arrêter le renouvellement</button></div>';
  }

  /* ---------- fenêtres ---------- */
  function fenetre(html, cls) {
    var sh = document.querySelector('.shell'), tb = document.getElementById('tabbar');
    if (sh) sh.inert = true; if (tb) tb.inert = true;
    /* Une fenêtre déjà ouverte se redessine sans rejouer son entrée : rien ne saute quand le rythme ou le code change. */
    var calme = document.querySelector('.fenetre') ? ' calme' : '';
    document.getElementById('modal').innerHTML = '<div class="voile' + calme + '" data-go="fermer-fond"><div class="fenetre ' + (cls || '') + '" role="dialog" aria-modal="true"><button class="x" data-go="fermer" aria-label="Fermer">' + ic('croix') + '</button>' + html + '</div></div>';
  }
  function fermer() {
    var sh = document.querySelector('.shell'), tb = document.getElementById('tabbar');
    if (sh) sh.inert = false; if (tb) tb.inert = false;
    document.getElementById('modal').innerHTML = ''; S.fen = null;
  }
  /* Ce que le code appliqué (ou le mois acquis d'un parrain sans abonnement) change aux deux cartes ; null : rien. */
  function offre() {
    var c = S.code ? CODES[S.code] : null;
    if (c && c.type === 'promo') return { mois: { prix: reduit(PRIX.mois, c.mois), l: 'par mois, ' + c.duree + NB + 'mois, puis ' + nu(PRIX.mois), suffixe: ' / mois' }, an: { prix: reduit(PRIX.an, c.an), l: 'la première année, puis ' + nu(PRIX.an), suffixe: '' } };
    if (c || S.credit) return { mois: { prix: reduit(PRIX.mois, 50), l: 'le premier mois, puis ' + nu(PRIX.mois), suffixe: '' }, an: { prix: PRIX.an - 3500, l: 'la première année, puis ' + nu(PRIX.an), suffixe: '' } };
    return null;
  }
  function choixRythme(o) {
    var an = S.rythme === 'an';
    return '<div class="choix-r" role="group" aria-label="Rythme de paiement">' +
      '<button type="button" data-go="rythme" data-v="mois" aria-pressed="' + !an + '"><span class="r">Au mois</span><span class="p">' + nu(o ? o.mois.prix : PRIX.mois) + '</span><small>' + (o ? o.mois.l : 'par mois, sans engagement') + '</small></button>' +
      '<button type="button" data-go="rythme" data-v="an" aria-pressed="' + an + '"><span class="r">À l’année</span><span class="p">' + nu(o ? o.an.prix : 3500) + '</span><small>' + (o ? o.an.l : 'par mois, 420 par an') + '</small>' + (o ? '' : '<em>48 économisés par an</em>') + '</button></div>';
  }
  /* Le champ du code. Aujourd'hui : derrière « J'ai un code », libellé « Code de réduction ». Version A : le même champ,
     libellé « Code », qui prend aussi un code de parrainage. Version B : le champ est toujours visible. */
  function zoneCode() {
    var ouvert = VAR === 'b' || S.saisir || S.code;
    var note = '<p class="note">Prix hors TVA.' + (ouvert ? '' : ' · <button class="lien" type="button" data-go="saisir">J’ai un code</button>') + '</p>';
    if (!ouvert) return note;
    var lib = !PRO ? 'Code de réduction' : (VAR === 'b' ? 'Code de parrainage ou de réduction' : 'Code');
    var c = S.code ? CODES[S.code] : null, etat = '';
    if (S.erreur) etat = '<p class="champ-etat bad" id="code-etat" role="alert">' + S.erreur + '</p>';
    else if (c && c.type === 'parrain') etat = '<p class="champ-etat ok" role="status">' + c.nom + ' verra que vous avez utilisé son code.</p>';
    else if (c && c.type === 'commercial') etat = '<p class="champ-etat ok" role="status">Code de ' + c.nom + ' appliqué.</p>';
    else if (c) etat = '<p class="champ-etat ok" role="status">Code appliqué.</p>';
    return note + '<div class="code-promo"><div class="champ"><label for="code">' + lib + '</label><div class="code-promo-ligne">' +
      '<input id="code" data-champ="code" type="text" autocomplete="off" autocapitalize="characters" spellcheck="false" maxlength="20" value="' + esc(S.code || S.saisi) + '"' + (S.code ? ' readonly' : '') + (S.erreur ? ' aria-invalid="true" aria-describedby="code-etat"' : '') + '>' +
      (S.code ? '<button class="btn" type="button" data-go="retirer">Retirer</button>' : '<button class="btn" type="button" data-go="appliquer">Appliquer</button>') + '</div>' + etat + '</div></div>';
  }
  function fenAbonnement() {
    S.fen = { t: 'abo' };
    var an = S.rythme === 'an', o = offre(), choisi = o ? (an ? o.an : o.mois) : null, montant = choisi ? choisi.prix : (an ? PRIX.an : PRIX.mois);
    var credit = S.credit && !S.code ? '<p class="champ-etat ok" role="status">Votre mois à moitié prix, grâce à Kohler Peinture.</p>' : '';
    fenetre('<h2>Vos prochaines offres, en quelques minutes</h2><p class="sous-t"><b>25 offres par mois</b> · 1 utilisateur</p>' +
      choixRythme(o) + credit + zoneCode() +
      '<button class="btn primary" data-go="payer">S’abonner · ' + chf(montant) + (choisi ? choisi.suffixe : (an ? ' / an' : ' / mois')) + '</button>' +
      '<p class="note">Carte ou TWINT · ' + (an ? (choisi ? chf(montant) + ' facturés aujourd’hui' : '420 francs facturés annuellement') : 'Résiliable à tout moment') + '</p><p class="note"><b>30 jours satisfait ou remboursé</b></p>' +
      '<p class="note">Besoin de plus' + NB + '? <button class="lien" data-go="nonsimule">Équipe</button> · <button class="lien" data-go="nonsimule">Sur mesure</button></p>', 'achat-f');
  }

  /* ---------- pages hors de l'application ---------- */
  function pagePayrexx() {
    var pa = S.paie;
    return '<div class="payrexx"><div class="boite"><p class="simule">Page de paiement Payrexx (simulée)</p><h1>Dicta ' + pa.lib + '</h1><p>' + MOI.e + '</p><p class="mt">' + chf(pa.montant) + '</p>' +
      '<div class="moyens" role="group" aria-label="Moyen de paiement"><button type="button" data-go="moyen" aria-pressed="true">Carte</button><button type="button" data-go="moyen" aria-pressed="false">TWINT</button></div>' +
      '<button class="payer" data-go="paye">Payer ' + chf(pa.montant) + '</button><button class="annuler" data-go="paie-annulee">Annuler et revenir à Dicta</button></div></div>';
  }
  /* La facture du filleul : les lignes de prix seulement, le reste de la facture ne change pas. */
  function pageFacture() {
    var an = S.rythme === 'an', c = CODES[S.code], normal = an ? PRIX.an : PRIX.mois, paye = S.paie.montant, lignes;
    lignes = '<dt>Dicta Solo, ' + (an ? 'à l’année, du 19.12.2026 au 19.12.2027' : 'au mois, du 19.12.2026 au 19.01.2027') + '</dt><dd>' + chf(normal) + '</dd>';
    if (c && c.type === 'promo') lignes += '<dt>Code ' + S.code + ', ' + (an ? c.an : c.mois) + NB + '%</dt><dd>−' + NB + chf(normal - paye) + '</dd>';
    else if (c) lignes += '<dt>Parrainage, code ' + S.code + (an ? ', un mois offert' : ', premier mois à moitié prix') + '</dt><dd>−' + NB + chf(normal - paye) + '</dd>';
    return '<div class="messagerie"><div class="entete-m"><span><b>Facture (extrait simulé)</b></span><span>Seules les lignes de prix sont montrées.</span></div>' +
      '<div class="lettre"><div class="tete-l"><i aria-hidden="true"></i>Dicta</div><h1>Facture 2026-0042</h1><p class="sous-l">' + MOI.e + ' · 19.12.2026</p>' +
      '<dl class="calc">' + lignes + '<dt class="tot">Total</dt><dd class="tot">' + chf(paye) + '</dd></dl>' +
      '<button class="bouton" data-go="retour-app">Revenir à Dicta</button></div></div>';
  }
  /* Le courriel au parrain, le jour où son mois est acquis (gabarit lettre, D-0316). */
  function pageCourriel() {
    return '<div class="messagerie"><div class="entete-m"><span><b>Messagerie de ' + MOI.n + ' (simulée)</b></span><span>De' + NB + ': Dicta · À' + NB + ': ' + MOI.m + '</span><span>Objet' + NB + ': Votre prochain mois est à moitié prix</span></div>' +
      '<div class="lettre"><div class="tete-l"><i aria-hidden="true"></i>Dicta</div><h1>Votre prochain mois est à moitié prix</h1><p>Bonjour,</p>' +
      '<p>Kohler Peinture continue avec Dicta. Merci de nous avoir recommandés.</p>' +
      '<button class="bouton" data-go="retour-parrain">Ouvrir Dicta</button><p class="pied">Votre code' + NB + ': ' + MOI.code + '</p></div></div>';
  }
  /* Le récapitulatif du matin de Xavier (D-0084) : seule la ligne en gras est nouvelle. */
  function pageRecap() {
    return '<div class="messagerie"><div class="entete-m"><span><b>Messagerie de Xavier (simulée)</b></span><span>De' + NB + ': Dicta</span><span>Objet' + NB + ': Dicta, le 18.12.2026</span></div>' +
      '<div class="lettre"><div class="tete-l"><i aria-hidden="true"></i>Dicta</div><h1>Hier sur Dicta</h1><p>2 nouveaux abonnés' + NB + ': Kohler Peinture (Solo, au mois), Favre Rénovation (Solo, à l’année).</p>' +
      '<p><b>Rochat Peinture a 10 filleuls payants.</b></p>' +
      '<button class="bouton" data-go="vers-admin">Voir les parrains</button><p class="pied">Extrait simulé' + NB + ': seule la ligne en gras est nouvelle.</p></div></div>';
  }
  function pageAdmin() {
    var vide = ETAT === 'vide';
    var tous = vide ? [] : PARRAINS, vus = tous.filter(function (p) { return p.pay >= S.filtre; });
    var payants = tous.reduce(function (n, p) { return n + p.pay; }, 0);
    var sous = vide ? '' : tous.length + ' parrains · ' + payants + ' filleuls payants';
    var seg = '<div class="parrains-outils"><div class="seg grand" role="group" aria-label="Filleuls payants">' + [[0, 'Tous'], [5, '5 et plus'], [10, '10 et plus']].map(function (f) {
      return '<button type="button" data-go="filtre" data-v="' + f[0] + '" aria-pressed="' + (S.filtre === f[0]) + '">' + f[1] + '</button>';
    }).join('') + '</div></div>';
    var action = function (p, petit) {
      return p.arrete ? '<span class="etat">Code arrêté</span>' : '<button class="btn' + (petit ? ' petit' : '') + '" type="button" data-go="arreter" data-v="' + p.c + '" aria-label="Arrêter le code ' + p.c + '">Arrêter</button>';
    };
    var corps;
    if (vide) corps = '<p class="vide-p">Aucun parrain pour l’instant. Un parrain paraît ici dès qu’un compte s’abonne avec son code.</p>';
    else if (!vus.length) corps = seg + '<p class="vide-p">Aucun parrain à ce niveau.</p>';
    else {
      var lignes = vus.map(function (p) {
        return '<tr><td><span class="o-t">' + p.n + '</span>' + (p.regarder ? '<span class="sous-n warn">À regarder' + NB + ': même moyen de paiement qu’un filleul</span>' : '') + '</td><td>' + p.c + '</td>' +
          '<td class="n">' + p.ins + '</td><td class="n"><b>' + p.pay + '</b></td><td class="n">' + p.av + '</td><td class="n">' + p.pris + '</td><td class="n">' + (p.pris * 19.5).toFixed(2) + '</td><td class="c-fin">' + action(p, true) + '</td></tr>';
      }).join('');
      var cartes = vus.map(function (p) {
        return '<li><b>' + p.n + '</b><small>' + p.c + ' · ' + p.pay + ' payants sur ' + p.ins + ' · ' + p.av + ' mois à venir</small>' + (p.regarder ? '<small class="warn">À regarder' + NB + ': même moyen de paiement</small>' : '') + action(p, false) + '</li>';
      }).join('');
      corps = seg + '<section class="carte liste pc-seul"><table class="t"><thead><tr><th>Parrain</th><th>Code</th><th class="n">Inscrits</th><th class="n">Payants</th><th class="n">Mois à venir</th><th class="n">Mois pris</th><th class="n">Rabais CHF</th><th><span class="cache">Action</span></th></tr></thead><tbody>' + lignes + '</tbody></table></section>' +
        '<ul class="parrains-m mobile-seul" aria-label="Parrains">' + cartes + '</ul>';
    }
    return '<div class="adm-bar"><b>Dicta</b><span>Administration</span></div><div class="page adm">' + tete('Parrains', sous, '<a class="fil" href="#" data-go="nonsimule">' + ic('retour') + 'Plus</a>') + corps + '</div>';
  }

  /* ---------- rendu ---------- */
  function rendre() {
    var h;
    document.body.classList.toggle('sans-menu', !!S.page);
    if (S.page === 'payrexx') h = pagePayrexx();
    else if (S.page === 'facture') h = pageFacture();
    else if (S.page === 'courriel') h = pageCourriel();
    else if (S.page === 'recap') h = pageRecap();
    else if (S.page === 'admin') h = pageAdmin();
    else {
      var e = S.ecran, c;
      if (e === 'reglages') c = ecranReglages();
      else if (e === 'plus') c = ecranPlus();
      else c = ecranVide({ offres: 'Offres', clients: 'Clients', factures: 'Factures', prix: 'Mes prix' }[e] || 'Offres');
      h = coquille(c);
    }
    document.getElementById('racine').innerHTML = h;
  }

  var tt;
  function toast(t, lib, fn) {
    var el = document.getElementById('toast'); el.textContent = t; el.classList.toggle('action', !!fn);
    if (fn) { var b = document.createElement('button'); b.type = 'button'; b.textContent = lib; b.addEventListener('click', function () { el.classList.remove('vu'); fn(); }); el.appendChild(b); }
    el.classList.add('vu'); clearTimeout(tt); tt = setTimeout(function () { el.classList.remove('vu'); }, fn ? 8000 : 3000);
  }
  function aller(ecran) { S.page = ''; S.ecran = ecran; fermer(); rendre(); window.scrollTo(0, 0); }
  function appliquer(btn) {
    var v = (document.querySelector('[data-champ="code"]').value || '').toUpperCase().replace(/[^A-Z0-9-]/g, '');
    if (!v) { var i = document.querySelector('[data-champ="code"]'); i.focus(); return; }
    btn.setAttribute('aria-busy', 'true');
    setTimeout(function () {
      var c = CODES[v];
      S.saisi = v; S.erreur = '';
      if (v === MOI.code && PRO) S.erreur = 'Code non valable.';
      /* Aujourd'hui, seuls les codes de promotion existent. */
      else if (!c || (!PRO && c.type !== 'promo')) S.erreur = 'Code non valable.';
      else { S.code = v; S.saisi = ''; }
      fenAbonnement();
      if (S.erreur) { var j = document.querySelector('[data-champ="code"]'); j.focus(); j.select(); }
    }, 500);
  }

  var ACTIONS = {
    ecran: function (v) { if (v === 'reglages' && tel()) S.rubM = false; aller(v); },
    rub: function (v) { S.page = ''; S.ecran = 'reglages'; S.rub = v; S.rubM = true; fermer(); rendre(); window.scrollTo(0, 0); },
    'rub-liste': function () { S.rubM = false; rendre(); },
    'fen-abo': function () { fenAbonnement(); },
    rythme: function (v) { S.rythme = v; garderSaisie(); fenAbonnement(); },
    saisir: function () { S.saisir = true; fenAbonnement(); var i = document.querySelector('[data-champ="code"]'); if (i) i.focus(); },
    appliquer: function (v, b) { appliquer(b); },
    retirer: function () { S.code = ''; S.saisi = ''; S.erreur = ''; S.saisir = true; fenAbonnement(); },
    payer: function () {
      var an = S.rythme === 'an', o = offre();
      S.paie = { lib: 'Solo, ' + (an ? 'à l’année' : 'au mois'), montant: o ? (an ? o.an.prix : o.mois.prix) : (an ? PRIX.an : PRIX.mois) };
      fermer(); S.page = 'payrexx'; rendre(); window.scrollTo(0, 0);
    },
    moyen: function (v, b) { b.parentNode.querySelectorAll('button').forEach(function (x) { x.setAttribute('aria-pressed', x === b ? 'true' : 'false'); }); },
    paye: function () {
      /* Rien ne change avant la confirmation de Payrexx. */
      S.page = ''; S.ecran = 'reglages'; S.rub = 'abonnement'; S.rubM = true; S.formule = 'solo'; S.abo = 'attente'; S.credit = false; rendre(); window.scrollTo(0, 0);
      setTimeout(function () {
        S.abo = 'actif'; S.nouveau = true; rendre();
        toast('Abonnement ouvert.', 'Voir la facture', function () { S.page = 'facture'; rendre(); window.scrollTo(0, 0); });
      }, 1500);
    },
    'paie-annulee': function () { S.page = ''; rendre(); toast('Paiement annulé. Rien n’a changé.'); },
    partager: function () { toast(tel() ? 'Partage du téléphone, non simulé ici.' : 'Lien copié.'); },
    'retour-app': function () { S.page = ''; rendre(); },
    'retour-parrain': function () { S.page = ''; S.ecran = 'reglages'; S.rub = VAR === 'b' ? 'parrainage' : 'abonnement'; S.rubM = true; ETAT = 'filleuls'; rendre(); },
    'vers-admin': function () { S.page = 'admin'; rendre(); window.scrollTo(0, 0); },
    filtre: function (v) { S.filtre = +v; rendre(); },
    arreter: function (v) {
      var p = PARRAINS.filter(function (x) { return x.c === v; })[0];
      p.arrete = true; rendre();
      toast('Code ' + v + ' arrêté.', 'Annuler', function () { p.arrete = false; rendre(); });
    },
    fermer: function () { fermer(); },
    nonsimule: function () { toast('Non simulé dans ce prototype.'); }
  };
  /* Changer de rythme ne perd pas ce qui est tapé dans le champ. */
  function garderSaisie() { var i = document.querySelector('[data-champ="code"]'); if (i && !S.code) { S.saisi = i.value; S.erreur = ''; } }

  document.addEventListener('click', function (ev) {
    var el = ev.target.closest('[data-go]');
    if (!el) return;
    var go = el.getAttribute('data-go');
    if (go === 'fermer-fond') { if (ev.target === el) fermer(); return; }
    ev.preventDefault();
    var f = ACTIONS[go];
    if (f) f(el.getAttribute('data-v'), el);
  });
  document.addEventListener('keydown', function (ev) {
    if (ev.key === 'Escape' && document.getElementById('modal').innerHTML) fermer();
    if (ev.key === 'Enter' && ev.target.matches('[data-champ="code"]') && !S.code) { ev.preventDefault(); appliquer(document.querySelector('[data-go="appliquer"]')); }
  });

  init();
  rendre();
})();
