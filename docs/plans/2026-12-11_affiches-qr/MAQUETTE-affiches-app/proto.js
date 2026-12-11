/* Prototype du suivi des affiches (chantier 2026-12-11_affiches-qr). Données inventées, aucun appel réseau.
   Un écran = l'adresse après « # » : remise/A/libre, tableau/B, lieu/1/A, parcours/p1/A, lot, lot/pret…
   Balisage repris des gabarits de l'administration (admin/base.html.twig, _menu, plus, demo_nouvelle, dictees). */
(function () {
  'use strict';
  var ICONES = {
    tableau: '<rect x="3" y="3" width="8" height="8" rx="1.5"/><rect x="13" y="3" width="8" height="8" rx="1.5"/><rect x="3" y="13" width="8" height="8" rx="1.5"/><rect x="13" y="13" width="8" height="8" rx="1.5"/>',
    prospects: '<circle cx="12" cy="12" r="8.5"/><circle cx="12" cy="12" r="4.5"/><circle cx="12" cy="12" r="1"/>',
    artisans: '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20c.8-3.6 3.3-5.5 6.5-5.5s5.7 1.9 6.5 5.5"/><path d="M16 4.6a3.5 3.5 0 0 1 0 6.8M18 14.8c2 .7 3.2 2.4 3.6 5.2"/>',
    equipe: '<circle cx="8" cy="9" r="3"/><circle cx="16" cy="9" r="3"/><path d="M2 20c.6-3 2.8-4.5 6-4.5s5.4 1.5 6 4.5M14 15.6c.6-.1 1.3-.1 2-.1 3.2 0 5.4 1.5 6 4.5"/>',
    plus: '<circle cx="5" cy="12" r="1.3"/><circle cx="12" cy="12" r="1.3"/><circle cx="19" cy="12" r="1.3"/>',
    lieu: '<path d="M12 21s-6.5-5.6-6.5-11a6.5 6.5 0 0 1 13 0c0 5.4-6.5 11-6.5 11z"/><circle cx="12" cy="10" r="2.3"/>',
    ajout: '<path d="M12 5v14M5 12h14"/>',
    affiche: '<rect x="4" y="3" width="16" height="18" rx="2"/><path d="M8 8h8M8 12h8M8 16h4"/>'
  };
  function ic(n) { return '<svg class="i" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + ICONES[n] + '</svg>'; }

  // ---------------------------------------------------------------- données inventées
  var LIEUX = [
    { id: 1, nom: 'Comptoir du bâtiment', loc: 'Delémont', depuis: '08.12', affiches: ['K7F3Q', 'M2R8T'] },
    { id: 2, nom: 'Matériaux Rérat', loc: 'Porrentruy', depuis: '09.12', affiches: ['P4W6H'] },
    { id: 3, nom: 'Brico Sorne', loc: 'Bassecourt', depuis: '11.12', affiches: ['C9D5N'] }
  ];
  // Étapes du parcours, dans l'ordre (SPEC, évolution du 11.12). « micro » : accordé ou refusé.
  var ETAPES = [
    ['scan', 'Scan'], ['page', 'Page de vente'], ['essai', 'Essai ouvert'], ['micro', 'Micro'], ['dictee', 'Dictée envoyée'],
    ['offre', "Offre d'essai affichée"], ['metier', 'Métier choisi'], ['courriel', 'Courriel donné'], ['compte', 'Compte créé'],
    ['premiere', 'Première offre'], ['abonnement', 'Abonnement payé']
  ];
  var COLONNES = [['scan', 'Scans'], ['dictee', 'Essais'], ['courriel', 'Courriels'], ['compte', 'Comptes'], ['abonnement', 'Abonnés']];
  var PARCOURS = [
    { id: 'p1', lieu: 1, code: 'K7F3Q', qui: 'Peinture Fleury Sàrl', courriel: 'fleury@exemple.ch', t: [
      ['scan', '09.12', '07:12'], ['page', '09.12', '07:12'], ['essai', '09.12', '07:13'], ['micro', '09.12', '07:13', 'accordé'],
      ['dictee', '09.12', '07:14', '38 s'], ['offre', '09.12', '07:14'], ['metier', '09.12', '07:15', 'Peinture'], ['courriel', '09.12', '07:16'],
      ['compte', '09.12', '19:40'], ['premiere', '10.12', '08:05']] },
    { id: 'p2', lieu: 1, code: 'K7F3Q', t: [['scan', '10.12', '06:58'], ['page', '10.12', '06:58'], ['essai', '10.12', '06:59'], ['micro', '10.12', '06:59', 'refusé']] },
    { id: 'p3', lieu: 1, code: 'M2R8T', t: [['scan', '10.12', '11:31'], ['page', '10.12', '11:31']] },
    { id: 'p4', lieu: 1, code: 'M2R8T', courriel: 'j.meier@exemple.ch', t: [
      ['scan', '11.12', '07:05'], ['page', '11.12', '07:05'], ['essai', '11.12', '07:06'], ['micro', '11.12', '07:06', 'accordé'],
      ['dictee', '11.12', '07:07', '52 s'], ['offre', '11.12', '07:07'], ['metier', '11.12', '07:08', 'Menuiserie'], ['courriel', '11.12', '07:09']] },
    { id: 'p5', lieu: 2, code: 'P4W6H', t: [['scan', '10.12', '16:44'], ['page', '10.12', '16:44'], ['essai', '10.12', '16:45'], ['micro', '10.12', '16:45', 'accordé'],
      ['dictee', '10.12', '16:46', '24 s'], ['offre', '10.12', '16:46']] },
    { id: 'p6', lieu: 2, code: 'P4W6H', t: [['scan', '11.12', '12:02'], ['page', '11.12', '12:02']] },
    { id: 'p7', lieu: 0, code: 'B6T2M', t: [['scan', '10.12', '18:20'], ['page', '10.12', '18:20']] }
  ];
  var LOT = ['B6T2M', 'Q8N4R', 'F3H9W', 'X5C7K', 'T2M8P', 'R7V3D', 'N4K6B', 'W9F2H', 'D3Q5T', 'K8R2C', 'H6W4N', 'M5B9F', 'V2D7Q', 'C4T8R', 'P9H3M', 'F6K2W', 'T8N5D', 'R3C9B', 'B7Q4H', 'N2W6T'];

  function atteint(p, e) { return p.t.some(function (x) { return x[0] === e && !(e === 'micro' && x[3] === 'refusé'); }); }
  function compte(liste, e) { return liste.filter(function (p) { return atteint(p, e); }).length; }
  function derniere(p) { var x = p.t[p.t.length - 1]; var nom = libelle(x[0]); return x[0] === 'micro' ? 'Micro ' + x[3] : nom; }
  function libelle(e) { for (var i = 0; i < ETAPES.length; i++) if (ETAPES[i][0] === e) return ETAPES[i][1]; return e; }
  function qui(p) { return p.qui || p.courriel || 'Anonyme'; }
  function minutes(a, b) {   // [jour, heure] -> écart lisible
    function m(x) { var j = x[1].split('.'), h = x[2].split(':'); return ((+j[1]) * 31 + (+j[0])) * 1440 + (+h[0]) * 60 + (+h[1]); }
    var d = m(b) - m(a);
    if (d < 1) return 'même minute';
    if (d < 60) return d + ' min';
    if (d < 1440) return Math.floor(d / 60) + ' h ' + (d % 60 ? (d % 60) + ' min' : '');
    var jours = Math.floor(d / 1440); return jours + (jours > 1 ? ' jours' : ' jour');
  }
  function lieu(id) { for (var i = 0; i < LIEUX.length; i++) if (LIEUX[i].id === id) return LIEUX[i]; return null; }
  function parcoursDe(id) { return PARCOURS.filter(function (p) { return p.lieu === id; }); }

  // ---------------------------------------------------------------- squelette d'une page de l'administration
  function page(o) {
    var menu = [['tableau', 'Tableau'], ['prospects', 'Prospects'], ['artisans', 'Clients'], ['equipe', 'Équipe'], ['plus', 'Plus']]
      .map(function (e) { return '<a href="#" data-go="' + (e[0] === 'plus' ? 'plus' : '') + '"' + (e[0] === 'plus' ? ' aria-current="page"' : '') + '>' + ic(e[0]) + e[1] + '</a>'; }).join('');
    var retour = o.retour ? '<a class="back" href="#" data-go="' + o.retour[0] + '">' + o.retour[1] + '</a>'
      : '<img class="logo mobile-seul" src="img/dicta-logo-sombre.svg" alt="Dicta" width="177" height="64">';
    return '<div class="app">'
      + '<header class="bar">' + retour + '<span class="role-puce">Administrateur</span></header>'
      + '<main class="screen gris">' + (o.tete === false ? '' : '<div class="admin-tete' + (o.action ? ' mq-tete-action' : '') + '"><div><h1>' + o.titre + '</h1>' + (o.sous ? '<p>' + o.sous + '</p>' : '') + '</div>' + (o.action ? '<span class="pc-seul">' + o.action + '</span>' : '') + '</div>')
      + o.corps + '</main>'
      + (o.snack ? '<div class="snack" role="status"><span>' + o.snack + '</span><button type="button" data-go="' + o.annuler + '">Annuler</button></div>' : '')
      + '<div class="bas">' + (o.actions ? '<div class="actionbar mobile-seul">' + o.actions + '</div>' : '')
      + '<nav class="tabs" aria-label="Administration"><a class="marque-pc pc-seul" href="#"><img src="img/dicta-logo-clair.svg" alt="" width="177" height="64"></a>' + menu + '</nav></div>'
      + '</div>';
  }

  // ---------------------------------------------------------------- écrans
  var R = {}, choisi = null;   // lieu choisi sur l'écran de remise A
  // Remise, variante A : choisir le lieu, puis « Remettre ici ».
  R.remiseA = function (etat) {
    var deja = etat === 'deja', nouveau = etat === 'nouveau';
    var choix = LIEUX.map(function (l) {
      return '<label><input type="radio" name="lieu" value="' + l.id + '"' + ((choisi ? choisi === String(l.id) : deja && l.id === 3) ? ' checked' : '') + '><span>' + l.nom + '<br>' + l.loc + '</span></label>';
    }).join('') + '<label><input type="radio" name="lieu" value="n"' + (nouveau ? ' checked' : '') + '><span>Nouveau lieu</span></label>';
    var champs = nouveau ? '<div class="champ"><label for="nom">Nom du lieu</label><input id="nom" type="text" value="Gédéon matériaux"></div>'
      + '<div class="champ"><label for="loc">Localité</label><input id="loc" type="text" value="Moutier"></div>' : '';
    var bouton = '<button class="btn primary" type="button" data-go="remise/A/fait"' + (deja || nouveau || choisi ? '' : ' disabled data-attend="lieu"') + '>Remettre ici</button>';
    return page({ titre: 'Affiche ' + (deja ? 'C9D5N' : 'K7F3Q'), sous: deja ? 'Chez Brico Sorne, Bassecourt, depuis le 11.12.' : 'Pas encore remise.',
      corps: '<div class="carte-admin"><span class="libelle">' + (deja ? 'La déplacer ?' : 'Où la remettez-vous ?') + '</span><fieldset class="metiers" data-go-nouveau="remise/A/nouveau">' + choix + '</fieldset>' + champs
        + '<span class="pc-seul">' + bouton + '</span></div>',
      actions: bouton });
  };
  R.remiseAfait = function () {
    return page({ titre: 'Affiche K7F3Q', sous: 'Remise à Comptoir du bâtiment, Delémont.',
      corps: '<div class="carte-admin"><p class="alerte info mq-etat">Remise.</p><a class="btn large" href="#" data-go="tableau/A">Voir les affiches</a></div>' });
  };
  // Remise, variante B : un toucher sur le lieu suffit.
  R.remiseB = function (etat) {
    var deja = etat === 'deja';
    var lignes = LIEUX.map(function (l) {
      var ici = deja && l.id === 3;
      return '<button type="button" class="plus-ligne' + (ici || (etat === 'fait' && l.id === 1) ? ' mq-ici' : '') + '" data-go="remise/B/fait">' + ic('lieu') + '<span><b>' + l.nom + '</b><small>' + l.loc + (ici ? ', ici maintenant' : '') + '</small></span></button>';
    }).join('') + '<button type="button" class="plus-ligne mq-ajout" data-go="remise/B/nouveau">' + ic('ajout') + '<span><b>Nouveau lieu</b></span></button>';
    return page({ titre: 'Affiche ' + (deja ? 'C9D5N' : 'K7F3Q'), sous: deja ? 'Chez Brico Sorne, Bassecourt, depuis le 11.12.' : 'Où la remettez-vous ?',
      corps: '<div class="mq-lieux">' + lignes + '</div>' });
  };
  R.remiseBnouveau = function () {
    var bouton = '<button class="btn primary" type="button" data-go="remise/B/fait">Remettre ici</button>';
    return page({ titre: 'Nouveau lieu', sous: 'Affiche K7F3Q', retour: ['remise/B/libre', 'Lieux'],
      corps: '<div class="carte-admin"><div class="champ"><label for="nom">Nom du lieu</label><input id="nom" type="text" value="Gédéon matériaux"></div>'
        + '<div class="champ"><label for="loc">Localité</label><input id="loc" type="text" value="Moutier"></div><span class="pc-seul">' + bouton + '</span></div>',
      actions: bouton });
  };
  R.remiseBfait = function () {
    var r = R.remiseB('fait');
    return r.replace('<div class="bas">', '<div class="snack" role="status"><span>Remise à Comptoir du bâtiment.</span><button type="button" data-go="remise/B/libre">Annuler</button></div><div class="bas">')
      .replace('Où la remettez-vous ?', 'Remise à Comptoir du bâtiment, Delémont.');
  };

  // Tableau des affiches : l'entonnoir par lieu. A en tableau, B en cartes.
  function chiffres(liste) { return COLONNES.map(function (c) { return compte(liste, c[0]); }); }
  R.tableau = function (v) {
    var action = '<a class="btn" href="#" data-go="lot">Préparer des affiches</a>';
    var lignes = LIEUX.map(function (l) { return { l: l, n: chiffres(parcoursDe(l.id)), aff: l.affiches.length }; });
    var sans = { n: chiffres(parcoursDe(0)) }, tous = chiffres(PARCOURS);
    var corps;
    if (v === 'A') {
      var tete = '<tr><th>Lieu</th><th class="n">Affiches</th>' + COLONNES.map(function (c) { return '<th class="n">' + c[1] + '</th>'; }).join('') + '</tr>';
      var rangs = lignes.map(function (x) {
        return '<tr><th><a href="#" data-go="lieu/' + x.l.id + '/A">' + x.l.nom + '</a><small class="sous-info">' + x.l.loc + '</small></th><td class="n">' + x.aff + '</td>'
          + x.n.map(function (k) { return '<td class="n">' + k + '</td>'; }).join('') + '</tr>';
      }).join('')
        + '<tr class="mq-gris"><th>Pas encore remises</th><td class="n">' + LOT.length + '</td>' + sans.n.map(function (k) { return '<td class="n">' + k + '</td>'; }).join('') + '</tr>'
        + '<tr class="mq-total"><th>Total</th><td class="n">' + (LOT.length + 4) + '</td>' + tous.map(function (k) { return '<td class="n">' + k + '</td>'; }).join('') + '</tr>';
      corps = '<div class="dictees-defile pc-seul mq-large"><table class="table-admin"><thead>' + tete + '</thead><tbody>' + rangs + '</tbody></table></div>'
        + '<ul class="mq-cartes mobile-seul">' + lignes.map(function (x) {
          return '<li><a class="mq-carte" href="#" data-go="lieu/' + x.l.id + '/A"><b>' + x.l.nom + '</b><small>' + x.l.loc + ', ' + x.aff + ' affiche' + (x.aff > 1 ? 's' : '') + '</small>'
            + '<small>' + x.n[0] + ' scans, ' + x.n[1] + ' essais, ' + x.n[2] + ' courriels, ' + x.n[3] + ' compte' + (x.n[3] > 1 ? 's' : '') + '</small></a></li>';
        }).join('') + '</ul>';
    } else {
      corps = '<ul class="mq-cartes">' + lignes.map(function (x) {
        var n = x.n;
        return '<li><a class="mq-carte" href="#" data-go="lieu/' + x.l.id + '/B"><b>' + x.l.nom + '</b><small>' + x.l.loc + ', ' + x.aff + ' affiche' + (x.aff > 1 ? 's' : '') + '</small>'
          + '<span class="mq-chiffre">' + n[0] + ' <span>scan' + (n[0] > 1 ? 's' : '') + '</span></span>'
          + (n[0] ? '<small>' + n[1] + ' essai' + (n[1] > 1 ? 's' : '') + ', ' + n[2] + ' courriel' + (n[2] > 1 ? 's' : '') + ', ' + n[3] + ' compte' + (n[3] > 1 ? 's' : '') + '</small>' : '') + '</a></li>';
      }).join('') + '<li><span class="mq-carte mq-sans"><b>Pas encore remises</b><small>' + LOT.length + ' affiches</small><span class="mq-chiffre">' + sans.n[0] + ' <span>scan' + (sans.n[0] > 1 ? 's' : '') + '</span></span></span></li></ul>';
    }
    return page({ titre: 'Affiches', retour: ['plus', 'Plus'], action: action, corps: corps, actions: action.replace('class="btn"', 'class="btn primary"') });
  };
  R.vide = function () {
    var action = '<a class="btn primary" href="#" data-go="lot">Préparer des affiches</a>';
    return page({ titre: 'Affiches', retour: ['plus', 'Plus'], corps: '<p class="muted">Aucune affiche remise.</p><span class="pc-seul">' + action + '</span>', actions: action });
  };

  // Un lieu : son entonnoir, ses parcours, ses affiches.
  R.lieu = function (id, v) {
    var l = lieu(id), liste = parcoursDe(id);
    var ent = ETAPES.map(function (e) {
      var k = compte(liste, e[0]);
      var lib = e[0] === 'micro' ? 'Micro accordé' : e[1];
      return '<tr' + (k ? '' : ' class="mq-gris"') + '><th>' + lib + '</th><td class="n">' + k + '</td></tr>';
    }).join('');
    var pc = '<table class="table-admin"><thead><tr><th>Scan</th><th>Qui</th><th>Jusqu’à</th><th class="n">Durée</th></tr></thead><tbody>' + liste.map(function (p) {
      var a = p.t[0], z = p.t[p.t.length - 1];
      return '<tr><th><a href="#" data-go="parcours/' + p.id + '/' + v + '">' + a[1] + ' à ' + a[2] + '</a><small class="sous-info">affiche ' + p.code + '</small></th><td>' + qui(p) + '</td><td>' + derniere(p) + '</td><td class="n">' + (p.t.length > 1 ? minutes(a, z) : '') + '</td></tr>';
    }).join('') + '</tbody></table>';
    var tel = '<ul class="mq-cartes">' + liste.map(function (p) {
      var a = p.t[0], z = p.t[p.t.length - 1];
      return '<li><a class="mq-carte" href="#" data-go="parcours/' + p.id + '/' + v + '"><b>' + qui(p) + '</b><small>' + a[1] + ' à ' + a[2] + ', jusqu’à : ' + derniere(p) + '</small>' + (p.t.length > 1 ? '<small>en ' + minutes(a, z) + '</small>' : '') + '</a></li>';
    }).join('') + '</ul>';
    var aff = '<ul class="mq-cartes">' + l.affiches.map(function (c) {
      var k = PARCOURS.filter(function (p) { return p.code === c; }).length;
      return '<li><span class="mq-carte"><b>' + c + '</b><small>Remise le ' + l.depuis + ', ' + k + ' scan' + (k > 1 ? 's' : '') + '</small></span></li>';
    }).join('') + '</ul>';
    return page({ titre: l.nom, sous: l.loc, retour: ['tableau/' + v, 'Affiches'],
      corps: '<h2 class="dictees-titre">Combien, à chaque étape</h2><div class="dictees-defile mq-etroit"><table class="table-admin"><tbody>' + ent + '</tbody></table></div>'
        + '<h2 class="dictees-titre">Parcours</h2><div class="dictees-defile pc-seul mq-large">' + pc + '</div><div class="mobile-seul">' + tel + '</div>'
        + '<h2 class="dictees-titre">Affiches</h2>' + aff });
  };

  // Un parcours : la frise horodatée.
  R.parcours = function (id, v) {
    var p = PARCOURS.filter(function (x) { return x.id === id; })[0], l = lieu(p.lieu);
    var lignes = p.t.map(function (x, i) {
      var lib = x[0] === 'micro' ? 'Micro ' + x[3] : libelle(x[0]) + (x[3] ? ' (' + x[3] + ')' : '');
      var ecart = i ? (minutes(p.t[i - 1], x) === 'même minute' ? 'même minute' : '+ ' + minutes(p.t[i - 1], x)) : '';
      return '<tr><th>' + lib + '</th><td>' + x[1] + ' à ' + x[2] + '</td><td class="n muted">' + ecart + '</td></tr>';
    }).join('');
    // Au téléphone : une frise, l'heure à gauche, l'étape et l'écart dessous (un tableau de trois colonnes y est coupé).
    var frise = '<ol class="mq-frise">' + p.t.map(function (x, i) {
      var lib = x[0] === 'micro' ? 'Micro ' + x[3] : libelle(x[0]) + (x[3] ? ' (' + x[3] + ')' : '');
      var ecart = i ? (minutes(p.t[i - 1], x) === 'même minute' ? 'même minute' : '+ ' + minutes(p.t[i - 1], x)) : '';
      var jour = i && x[1] === p.t[i - 1][1] ? '' : x[1] + ' ';
      return '<li><span class="mq-h">' + jour + x[2] + '</span><span><b>' + lib + '</b>' + (ecart ? '<small>' + ecart + '</small>' : '') + '</span></li>';
    }).join('') + ETAPES.filter(function (e) { return p.t.map(function (x) { return x[0]; }).indexOf(e[0]) < 0; })
      .map(function (e) { return '<li class="mq-pas"><span class="mq-h"></span><span><b>' + e[1] + '</b><small>pas encore</small></span></li>'; }).join('') + '</ol>';
    var faits = p.t.map(function (x) { return x[0]; });
    var reste = ETAPES.filter(function (e) { return faits.indexOf(e[0]) < 0; }).map(function (e) { return '<tr class="mq-gris"><th>' + e[1] + '</th><td>Pas encore</td><td></td></tr>'; }).join('');
    var a = p.t[0], z = p.t[p.t.length - 1];
    return page({ titre: qui(p), sous: (l ? l.nom + ', ' + l.loc : 'Pas encore remise') + ', affiche ' + p.code + (p.courriel && p.qui ? '<br>' + p.courriel : ''),
      retour: [l ? 'lieu/' + l.id + '/' + v : 'tableau/' + v, l ? l.nom : 'Affiches'],
      corps: '<p class="muted">' + (p.t.length > 1 ? 'Du scan à « ' + derniere(p) + ' » : ' + minutes(a, z) + '.' : 'Scan seul.') + '</p>'
        + '<div class="dictees-defile pc-seul mq-large"><table class="table-admin"><thead><tr><th>Étape</th><th>Quand</th><th class="n">Depuis la précédente</th></tr></thead><tbody>' + lignes + reste + '</tbody></table></div>'
        + '<div class="mobile-seul">' + frise + '</div>' });
  };

  // Préparer des affiches (D-0263) : l'administration fabrique elle-même le PDF, une page par code.
  R.lot = function () {
    var bouton = '<button class="btn primary" type="button" data-go="lot/pret">Préparer le PDF</button>';
    return page({ titre: 'Préparer des affiches', retour: ['tableau/A', 'Affiches'],
      corps: '<div class="carte-admin"><div class="champ"><label for="nb">Combien ?</label><input id="nb" type="number" inputmode="numeric" min="1" max="200" value="20"></div>'
        + '<span class="libelle">Format</span><fieldset class="metiers"><label><input type="radio" name="format" value="A4" checked><span>A4</span></label><label><input type="radio" name="format" value="A3"><span>A3</span></label></fieldset>'
        + '<span class="pc-seul">' + bouton + '</span></div>'
        + '<h2 class="dictees-titre">Lots déjà préparés</h2><ul class="mq-cartes"><li><a class="mq-carte" href="#" data-go="lot/pret"><b>08.12, 4 affiches, A4</b><small>K7F3Q, M2R8T, P4W6H, C9D5N</small></a></li></ul>', actions: bouton });
  };
  R.lotPret = function () {
    var bouton = '<a class="btn primary" href="#" data-telecharger>Télécharger le PDF</a>';
    return page({ titre: '20 affiches prêtes', sous: 'A4, une page par affiche, un code chacune.', retour: ['lot', 'Préparer des affiches'],
      corps: '<div class="carte-admin"><img class="mq-apercu" src="img/affiche-r02g.jpg" alt="Première page du PDF : l\'affiche validée et son code" width="900" height="636"><p class="muted mq-etat">Page 1 sur 20.</p><span class="pc-seul">' + bouton + '</span></div>',
      actions: bouton });
  };
  R.plus = function () {
    return page({ tete: false, corps: '<nav class="plus" aria-label="Plus">'
      + '<a class="plus-ligne" href="#">' + ic('artisans') + '<span><b>Revenir à mon espace</b><small>Offres, clients, factures</small></span></a>'
      + '<a class="plus-ligne" href="#" data-go="tableau/A">' + ic('affiche') + '<span><b>Affiches</b><small>Où elles sont, qui les scanne</small></span></a>'
      + '<a class="plus-ligne" href="#">' + ic('plus') + '<span><b>Sécurité</b><small>Code du téléphone, codes de secours, appareils retenus</small></span></a></nav>' });
  };

  // ---------------------------------------------------------------- aiguillage
  function rendre() {
    var h = (location.hash || '#remise/A/libre').slice(1).split('/'), html;
    if (h[0] !== 'remise' || h[2] === 'fait') choisi = null;
    if (h[0] === 'remise') html = h[1] === 'A' ? (h[2] === 'fait' ? R.remiseAfait() : R.remiseA(h[2])) : (h[2] === 'fait' ? R.remiseBfait() : h[2] === 'nouveau' ? R.remiseBnouveau() : R.remiseB(h[2]));
    else if (h[0] === 'tableau') html = h[1] === 'vide' ? R.vide() : R.tableau(h[1] || 'A');
    else if (h[0] === 'lieu') html = R.lieu(+h[1], h[2] || 'A');
    else if (h[0] === 'parcours') html = R.parcours(h[1], h[2] || 'A');
    else if (h[0] === 'lot') html = h[1] === 'pret' ? R.lotPret() : R.lot();
    else html = R.plus();
    document.body.innerHTML = html;
    window.scrollTo(0, 0);
  }
  document.addEventListener('click', function (ev) {
    var a = ev.target.closest('[data-go]');
    if (a && a.getAttribute('data-go')) { ev.preventDefault(); if (!a.disabled) location.hash = a.getAttribute('data-go'); return; }
    if (ev.target.closest('a[href="#"]')) ev.preventDefault();
    if (ev.target.closest('[data-telecharger]')) ev.target.closest('[data-telecharger]').textContent = 'PDF téléchargé (maquette)';
  });
  document.addEventListener('change', function (ev) {
    if (ev.target.name !== 'lieu') return;
    choisi = ev.target.value === 'n' ? null : ev.target.value;
    if (ev.target.value === 'n') { location.hash = 'remise/A/nouveau'; return; }
    if (location.hash.indexOf('nouveau') > 0) { location.hash = 'remise/A/libre'; return; }
    document.querySelectorAll('[data-attend="lieu"]').forEach(function (b) { b.disabled = false; });
  });
  addEventListener('hashchange', rendre);
  rendre();
})();
