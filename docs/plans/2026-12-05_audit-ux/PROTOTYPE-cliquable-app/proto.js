/* Prototype cliquable de l'audit du 5 décembre 2026. Rien n'est enregistré : chaque cadre est une simulation.
   Adresse : ecran.html#<parcours>/<variante>, variante « auj » (comme aujourd'hui) ou « pro » (proposé).
   Le balisage reprend les gabarits Twig de l'application (branche chantier-voix-offre) ; les classes « mq- » sont
   les ajouts du prototype (proto.css). */
(function () {
  'use strict';
  var H = location.hash.slice(1).split('/'), PARCOURS = H[0] || 'envoi', VARIANTE = H[1] || 'pro', PRO = VARIANTE !== 'auj';
  var JOUR = '05.12.2026';

  /* ---------- outils ---------- */
  function mt(f) { var s = (Math.round(f * 100) / 100).toFixed(2).split('.'); return s[0].replace(/\B(?=(\d{3})+(?!\d))/g, '’') + '.' + s[1]; }
  function chf(f) { return 'CHF ' + mt(f); }
  function nb(v) { var n = parseFloat(String(v).replace(',', '.')); return isNaN(n) ? 0 : n; }
  function esc(s) { return String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/"/g, '&quot;'); }
  function svg(d, cl, sw) { return '<svg' + (cl === null ? '' : ' class="' + (cl || 'i') + '"') + ' viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="' + (sw || 1.8) + '" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + d + '</svg>'; }
  var IC = {
    micro: svg('<rect x="9" y="3" width="6" height="11" rx="3"/><path d="M5 11a7 7 0 0 0 14 0M12 18v3"/>', null, 1.9),
    importer: svg('<path d="M12 16V4M7 9l5-5 5 5M5 20h14"/>'),
    juste: svg('<path d="M5 12.5l4.5 4.5L19 7.5"/>', 'i', 2.2),
    crayon: svg('<path d="M4 20h4L19 9l-4-4L4 16zM13.5 6.5l4 4"/>'),
    envoi: svg('<path d="M21 3 10 14M21 3l-7 18-4-7-7-4z"/>'),
    telecharger: svg('<path d="M12 4v12M7 11l5 5 5-5M5 20h14"/>'),
    plus: svg('<path d="M12 5v14M5 12h14"/>', 'i', 2),
    chevron: svg('<path d="m9 18 6-6-6-6"/>'),
    loupe: svg('<circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/>'),
    poubelle: svg('<path d="M4 7h16M10 11v6M14 11v6M6 7l1 12a2 2 0 0 0 2 2h6a2 2 0 0 0 2-2l1-12M9 7V4h6v3"/>'),
    coche: svg('<path d="M5 12.5l4.5 4.5L19 7.5"/>', null, 2.2),
    alerte: svg('<path d="M12 4l9 16H3z"/><path d="M12 10v4M12 17.2v.1"/>', null, 1.9)
  };

  function ruban(n) { return '<div class="ruban-demo" role="note"><span><b>Compte gratuit</b> · ' + n + ' offres restantes</span><a class="btn" data-go="rien">Voir les formules</a></div>'; }

  function onglets(actif, pcSeul) {
    function a(cle, d, texte, classe, go) {
      var cur = (cle === actif || (cle === 'plus' && (actif === 'reglages' || actif === 'catalogue'))) ? ' aria-current="page"' : '';
      return '<a' + (classe ? ' class="' + classe + '"' : '') + cur + ' data-go="' + (go || 'rien') + '">' + svg(d) + texte + '</a>';
    }
    return '<nav class="tabs' + (pcSeul ? ' pc-seul' : '') + '" aria-label="Sections">' +
      '<a class="marque-pc pc-seul" data-go="rien"><img src="img/dicta-logo-clair.svg" alt="" width="177" height="64"></a>' +
      a('offres', '<path d="M7 3h7l5 5v13H7z"/><path d="M14 3v5h5M10 13h6M10 17h6"/>', 'Offres', '', 'menu-offres') +
      a('clients', '<circle cx="9" cy="8" r="3.5"/><path d="M3 20c0-3.3 2.7-6 6-6s6 2.7 6 6"/><path d="M16 4.5a3.5 3.5 0 0 1 0 7M18 14c2 .7 3 2.7 3 6"/>', 'Clients') +
      '<button class="micro-central" type="button" aria-label="Dicter une offre" data-go="micro"><span>' + IC.micro + '</span><b class="pc-seul">Dicter une offre</b></button>' +
      a('factures', '<path d="M6 3h12v18l-3-2-3 2-3-2-3 2z"/><path d="M9 8h6M9 12h6M9 16h3"/>', 'Factures') +
      a('catalogue', '<path d="M21 8 12 3 3 8v8l9 5 9-5z"/><path d="m3 8 9 5 9-5M12 13v8"/>', 'Catalogue', 'pc-seul') +
      a('reglages', '<path d="M4 6h9M17 6h3M4 12h3M11 12h9M4 18h11M19 18h1"/><circle cx="15" cy="6" r="2"/><circle cx="9" cy="12" r="2"/><circle cx="17" cy="18" r="2"/>', 'Réglages', 'pc-seul', 'menu-reglages') +
      '<a class="mobile-seul"' + (actif === 'reglages' ? ' aria-current="page"' : '') + ' data-go="menu-reglages"><svg class="i" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><circle cx="5" cy="12" r="2"/><circle cx="12" cy="12" r="2"/><circle cx="19" cy="12" r="2"/></svg>Plus</a>' +
      '<a class="pc-seul importer" data-go="importer">' + IC.importer + 'Importer un fichier</a>' +
      '<small class="pc-seul aide-micro">Micro du portable ou d\'un casque · touche <kbd>D</kbd></small></nav>';
  }

  /* Un écran : { titre, retour:[texte, action], ecran, contenu, actions, menu, menuPcSeul, colonne, dessus, restantes, snack:[texte, action, libellé] } */
  function page(o) {
    var snack = '';
    if (o.snack) { snack = '<div class="snack" role="status"><span>' + o.snack[0] + '</span>' + (o.snack[1] ? '<button type="button" data-go="' + o.snack[1] + '">' + (o.snack[2] || 'Annuler') + '</button>' : '') + '</div>'; }
    return (o.colonne || '') + '<div class="app">' +
      '<header class="bar">' + (o.retour ? '<a class="back" data-go="' + o.retour[1] + '">' + o.retour[0] + '</a>' : '') + '<h1>' + o.titre + '</h1>' +
      '<a class="vers-site mobile-seul" data-go="rien"><img class="logo" src="img/dicta-logo-sombre.svg" alt="" width="177" height="64"></a></header>' +
      ruban(o.restantes === undefined ? 4 : o.restantes) +
      '<main class="screen' + (o.ecran || '') + '">' + o.contenu + '</main>' + snack +
      '<div class="bas">' + (o.actions || '') + (o.menu ? onglets(o.menu, o.menuPcSeul) : '') + '</div></div>' + (o.dessus || '');
  }

  /* ---------- l'offre ---------- */
  function totaux(o) {
    var ht = 0; o.lignes.forEach(function (l) { ht += nb(l.q) * nb(l.p); });
    var tva = Math.round(ht * o.tva) / 100, brut = ht + tva, ttc = o.tva ? Math.round(brut * 20) / 20 : brut;
    return { ht: ht, tva: tva, arrondi: ttc - brut, ttc: ttc };
  }
  function copie(o) { return JSON.parse(JSON.stringify(o)); }
  function salon() {
    return { numero: 1, titre: 'Travaux de peinture, salon', client: 'Client Test Salon', adresse: ['Rue de la Maquette 4', '2800 Delémont'], tva: 0, validite: 30, rev: '',
      lignes: [{ id: 1, cat: 'Général', nom: 'Nettoyage final', q: 2, u: 'h', p: 60 }, { id: 2, cat: 'Salon', nom: 'Protection du sol', q: 20, u: 'm²', p: 5 }, { id: 3, cat: 'Salon', nom: 'Peinture des murs, 2 couches', q: 30, u: 'm²', p: 28 }] };
  }
  function echeance(o) { return o.validite === 15 ? '20.12.2026' : '04.01.2027'; }

  function papier(o, auto) {
    var t = totaux(o), corps = '', cat = null;
    o.lignes.forEach(function (l) {
      if (l.cat !== cat) { cat = l.cat; corps += '<tr class="cat"><td colspan="4">' + cat + '</td></tr>'; }
      corps += '<tr><td>' + esc(l.nom) + '</td><td>' + l.q + ' ' + l.u + '</td><td>' + (nb(l.p) ? mt(nb(l.p)) : '') + '</td><td>' + (nb(l.p) ? mt(nb(l.q) * nb(l.p)) : '') + '</td></tr>';
    });
    var tot = o.tva
      ? '<div><span>Sous-total HT</span><span>' + mt(t.ht) + '</span></div><div><span>TVA ' + String(o.tva).replace('.', ',') + ' %</span><span>' + mt(t.tva) + '</span></div>' + (Math.abs(t.arrondi) > .001 ? '<div><span>Arrondi</span><span>' + mt(t.arrondi) + '</span></div>' : '') + '<div class="grand"><span>Total TTC</span><span>' + chf(t.ttc) + '</span></div>'
      : '<div><span>Sous-total</span><span>' + mt(t.ht) + '</span></div><div class="grand"><span>Total</span><span>' + chf(t.ttc) + '</span></div>';
    return '<div class="mq-papier"><div>' +
      '<div class="tete"><b>Peinture Essai</b><span><b>Peinture Essai</b>Rue de la Démonstration 12<br>2800 Delémont<br>atelier@example.invalid</span></div>' +
      '<div class="dest">' + esc(o.client) + '<br>' + o.adresse.join('<br>') + '</div>' +
      '<h3>Offre n° ' + o.numero + (o.rev && !auto ? ', révision ' + o.rev : '') + '</h3><p class="objet">' + esc(o.titre) + '</p>' +
      (o.rev || auto === 'maj' ? '<p class="rev">' + (auto ? 'Mise à jour du ' + JOUR + '. Remplace la version précédente.' : 'Remplace l\'offre n° ' + o.numero + ' du ' + JOUR + '.') + '</p>' : '') +
      '<div class="infos"><span><small>Date</small>' + JOUR + '</span><span><small>Valable jusqu\'au</small>' + echeance(o) + '</span><span><small>Votre contact</small>Camille Test</span></div>' +
      '<table><thead><tr><th>Désignation</th><th>Quantité</th><th>Prix unit.</th><th>Montant</th></tr></thead><tbody>' + corps + '</tbody></table>' +
      '<div class="tot">' + tot + '</div>' +
      '<div class="cond"><small>Conditions</small>Paiement : à 30 jours dès la fin des travaux.<br>Offre valable jusqu\'au ' + echeance(o) + '. Prix en francs suisses' + (o.tva ? ', TVA comprise dans le total' : '') + '.</div>' +
      '<div class="pied"><span>Peinture Essai</span><span>Page 1 / 1</span></div></div></div>';
  }

  /* Les rangées de l'éditeur (_rangee.html.twig). notes(l) rend ce qui s'écrit sous la ligne. */
  function rangees(o, notes) {
    var h = '<div class="rows une" id="lignes">', cat = null;
    o.lignes.forEach(function (l) {
      if (l.cat !== cat) { cat = l.cat; h += '<div class="cat"><h5>' + cat + '</h5><span class="ch">Qté</span><span class="ch">Prix</span><span class="ch">Total</span><span></span></div>'; }
      var manque = !nb(l.p), cl = manque ? ' miss' : (l.verifier ? ' flag' : '');
      h += '<div class="row' + cl + (l.eclair ? ' mq-eclair' : '') + '" id="l' + l.id + '">' +
        '<a class="nm" data-go="rien">' + esc(l.nom) + '</a>' +
        '<form class="q"><input class="saisie" value="' + l.q + '" inputmode="decimal" data-champ="q-' + l.id + '" aria-label="Quantité"><span class="u">' + l.u + '</span></form>' +
        '<form class="p"><input class="saisie' + (manque ? ' manque' : '') + '" value="' + (manque ? '' : l.p) + '" placeholder="Prix" inputmode="decimal" data-champ="p-' + l.id + '" aria-label="Prix"></form>' +
        '<div class="tt">' + (manque ? '' : mt(nb(l.q) * nb(l.p))) + '</div>' +
        '<form><button class="del" type="button" data-go="rien" aria-label="Supprimer">' + IC.poubelle + '</button></form>' +
        (notes ? notes(l) : '') + (manque ? '<div class="note bad"><span>Prix manquant</span></div>' : '') + '</div>';
      l.eclair = false;
    });
    return h + '</div>';
  }
  function ok(action, texte) { return '<button class="okbtn" type="button" data-go="' + action + '"><span>' + texte + '</span></button>'; }
  function detailTotaux(o) {
    var t = totaux(o);
    return '<div class="totals" id="totaux"><div class="r"><span>Sous-total' + (o.tva ? ' HT' : '') + '</span><span>' + chf(t.ht) + '</span></div><a class="lien plus" data-go="rien">+ Rabais</a>' +
      (o.tva ? '<div class="r"><span>TVA ' + String(o.tva).replace('.', ',') + ' %</span><span>' + chf(t.tva) + '</span></div>' : '') + '</div>';
  }
  function tete(o, etat) {
    return '<div class="ohead"><a class="who carte-lien" data-go="rien"><span><b>' + esc(o.client) + '</b><small>' + o.adresse.join(', ') + '</small></span>' + svg('<circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/>', 'i loupe') + '</a>' +
      '<a class="t carte-lien" data-go="rien"><span><b>' + esc(o.titre) + '</b><small>Objet de l\'offre</small></span></a>' +
      '<span class="meta"><span class="status ' + etat[0] + '">' + etat[1] + '</span><span class="muted">Créée le ' + JOUR + ' 13:58</span></span></div>';
  }
  function ongletsOffre(actif, pastille, point) {
    return '<div class="onglets-colles" id="onglets-offre"><nav class="onglets-offre" aria-label="Offre ou suivi">' +
      '<a data-go="onglet-offre"' + (actif === 'offre' ? ' aria-current="page"' : '') + '>Offre</a>' +
      '<a data-go="onglet-suivi"' + (actif === 'suivi' ? ' aria-current="page"' : '') + '>Suivi' + (point ? '<span class="point ' + point + '" aria-hidden="true"></span>' : '') + '<small class="etat-onglet">' + pastille + '</small></a></nav></div>';
  }
  function boutonTotal(action, libelle, total, coche) {
    return '<a class="btn primary grand" data-go="' + action + '">' + (coche ? IC.juste : '') + '<span class="libelle-total"><span>' + libelle + '</span><small data-total-bouton>' + chf(total) + '</small></span>' + (coche ? '' : IC.chevron) + '</a>';
  }
  function colonne(o, etat) {
    return '<aside class="colonne-liste" aria-label="Offres en cours"><form class="search" role="search"><div class="box">' + IC.loupe + '<input type="search" placeholder="Chercher une offre, un client"></div></form>' +
      '<div id="liste-pc"><div class="bloc-offres"><div class="cat liste"><h5>' + (etat === 'Envoyée' ? 'En attente' : 'Nouvelles') + '</h5><span>1</span></div></div>' +
      '<a class="lcard" aria-current="page" data-go="menu-offres"><span class="l1"><b>' + esc(o.titre) + '</b><span class="montant">' + mt(totaux(o).ttc) + '</span></span><small>' + esc(o.client) + ' · ' + etat + '</small></a></div></aside>';
  }
  function telech(nom) { return '<div class="mq-telech" role="status">' + svg('<path d="M12 4v12M7 11l5 5 5-5M5 20h14"/>', null) + '<span>' + nom + '<small>Téléchargement terminé (le navigateur)</small></span></div>'; }
  function partage(nom) {
    function ap(c, s, n) { return '<button type="button" data-go="partage-fait"><i style="background:' + c + '">' + s + '</i>' + n + '</button>'; }
    return '<div class="mq-partage"><div><p>' + nom + '<small>Document PDF · le partage du téléphone</small></p><div class="applis">' + ap('#1E88E5', '✉', 'Mail') + ap('#25D366', '✆', 'WhatsApp') + ap('#34C759', '✎', 'Messages') + '</div><button class="annuler" type="button" data-go="partage-annule">Annuler</button></div></div>';
  }
  function dictee() {
    return '<div class="avertissement-envoi"><div class="avertissement-carte" role="dialog" aria-modal="true"><h2>La dictée s\'ouvre ici</h2><p>Dans l\'application, le micro enregistre votre visite. Le prototype s\'arrête là.</p><button class="btn primary" type="button" data-go="fermer">Fermer</button></div></div>';
  }

  /* ---------- les parcours ---------- */
  var P = {};

  /* 1. Envoi sur PC, suivi, révision */
  P.envoi = function () {
    var s = { ecran: 'apercu', onglet: 'offre', o: salon(), sorti: null, envoyee: false, anciennes: [], hist: [['Offre créée par dictée', JOUR + ' 13:58']], bulle: false, dialogue: false, vue: null, snack: null };
    function change() { return !!s.sorti && ecarts(s.sorti, s.o).length > 0; }
    /* Ce qui change entre le PDF sorti et l'offre : une ligne par écart. Sans écart, pas de révision. */
    function ecarts(a, b) {
      var e = [];
      b.lignes.forEach(function (l) {
        var x = a.lignes.filter(function (y) { return y.id === l.id; })[0];
        if (nb(x.q) !== nb(l.q)) { e.push([esc(l.nom), 'Quantité', x.q + ' ' + x.u, l.q + ' ' + l.u]); }
        if (nb(x.p) !== nb(l.p)) { e.push([esc(l.nom), 'Prix', mt(nb(x.p)), mt(nb(l.p))]); }
      });
      function t(v) { return v ? String(v).replace('.', ',') + ' %' : 'non assujetti'; }
      if (a.tva !== b.tva) { e.push(['TVA', 'Taux', t(a.tva), t(b.tva)]); }
      return e;
    }
    /* Une carte par produit : ses changements (quantité, prix) dessous, un par ligne. */
    function groupes(e) { var g = []; e.forEach(function (x) { var c = g.filter(function (y) { return y[0] === x[0]; })[0]; if (!c) { c = [x[0], []]; g.push(c); } c[1].push(x); }); return g; }
    function nomPdf(o) { return 'Offre-' + o.numero + (o.rev ? '-rev-' + o.rev : '') + '.pdf'; }
    function nomVersion(o) { return o.rev ? 'Révision ' + o.rev : 'Offre du ' + JOUR; }
    function etatListe() { return s.envoyee ? 'Envoyée' : 'Prête'; }
    function apercu() {
      var o = s.vue !== null ? s.anciennes[s.vue].o : (PRO && s.sorti && change() ? s.sorti : s.o), fige = s.vue !== null || (PRO && s.sorti && change());
      var barre, avant = '';
      if (fige) {
        avant = '<p class="mq-question">' + (s.vue !== null ? 'PDF remplacé par une révision : il reste tel qu\'il est sorti.' : 'PDF tel qu\'il est sorti le ' + JOUR + '. Vos changements depuis ne s\'y trouvent pas.') + '</p>';
        barre = '<div class="actionbar"><a class="btn grand" data-go="telecharger-fige">' + IC.telecharger + 'Télécharger</a>' + (s.vue !== null ? '<a class="btn grand" data-go="reprendre">Reprendre cette version</a>' : '') + '<a class="btn primary grand" data-go="vers-offre">Retour à l\'offre</a></div>';
      } else if (!PRO) {
        barre = '<div class="actionbar"><a class="btn grand" data-go="vers-offre">Modifier</a><a class="btn grand" data-go="non-simule">Facturer</a><a class="btn primary grand" data-go="envoyer">' + IC.envoi + 'Envoyer</a></div>';
      } else if (s.envoyee) {
        barre = '<div class="actionbar"><a class="btn grand" data-go="vers-offre">Modifier</a><a class="btn grand" data-go="non-simule">Facturer</a><a class="btn grand" data-go="telecharger">' + IC.telecharger + 'Télécharger</a><a class="btn primary grand" data-go="vers-offre">Retour à l\'offre</a></div>';
      } else if (s.sorti) {
        avant = '<p class="mq-question"><b>PDF téléchargé.</b> Une fois l\'offre envoyée à votre client, marquez-la : Dicta date l\'envoi et vous rappelle de relancer.</p>';
        barre = '<div class="actionbar"><a class="btn grand" data-go="vers-offre">Modifier</a><a class="btn grand" data-go="telecharger">Télécharger</a><a class="btn primary grand" data-go="marquer">' + IC.juste + 'Marquer comme envoyée</a></div>';
      } else {
        barre = '<div class="actionbar"><a class="btn grand" data-go="vers-offre">Modifier</a><a class="btn grand" data-go="non-simule">Facturer</a><a class="btn primary grand" data-go="telecharger">' + IC.telecharger + 'Télécharger le PDF</a></div>';
      }
      return page({ titre: 'Offre ' + o.numero + (o.rev ? ', révision ' + o.rev : '') + ' · PDF', retour: ['Offre', 'vers-offre'], ecran: ' apercu-pdf', contenu: '<div class="pdf-zone"><div class="pdf-pages">' + papier(o) + '</div></div>',
        actions: avant + barre, menu: 'offres', menuPcSeul: true, snack: s.snack, dessus: s.bulle ? telech(nomPdf(o)) : '' });
    }
    function suivi() {
      var t = totaux(s.o), h = '<section class="suivi" id="suivi-offre"><div class="suivi-tete"><b>' + esc(s.o.titre) + '</b><span>' + esc(s.o.client) + ' · ' + chf(t.ttc) + '</span></div>';
      if (!PRO) {
        h += '<p class="suivi-etat"><span class="status relue">Prête</span><span>Prête, pas encore envoyée.</span></p><p class="suivi-aide">Le suivi commence quand vous envoyez l\'offre depuis son PDF (« Générer l\'offre », puis « Envoyer »). Dicta vous rappelle ensuite de la relancer.</p><div class="suivi-gestes"><a class="btn grand" data-go="generer">Voir l\'offre</a></div>';
        return h + '</section>';
      }
      if (s.envoyee) {
        h += '<p class="suivi-etat"><span class="status pret">En attente</span><span>Envoyée le ' + JOUR + '. Relance conseillée dans 7 jours.</span></p><div class="suivi-gestes"><a class="btn grand" data-go="non-simule">Relancer</a><a class="btn grand accepter" data-go="non-simule">Acceptée</a><a class="btn grand" data-go="non-simule">Refusée</a><a class="btn grand" data-go="pas-envoyee">Je ne l\'ai pas envoyée</a></div>';
      } else if (s.sorti) {
        h += '<p class="suivi-etat"><span class="status relue">Prête</span><span>PDF téléchargé le ' + JOUR + ', pas encore marquée envoyée.</span></p><p class="suivi-aide">Vous l\'avez envoyée à votre client ? Marquez-la : Dicta date l\'envoi et vous rappelle de relancer.</p><div class="suivi-gestes"><button class="btn grand primary" type="button" data-go="marquer">Marquer comme envoyée</button></div>';
      } else {
        h += '<p class="suivi-etat"><span class="status relue">Prête</span><span>Prête, pas encore envoyée.</span></p><p class="suivi-aide">Le suivi commence quand le PDF sort de Dicta : téléchargé ou partagé.</p>';
      }
      h += '<h2 class="suivi-h">Versions</h2>';
      h += '<div class="mq-version"><span><b>' + nomVersion(s.sorti || s.o) + '</b><small>' + chf(totaux(s.sorti || s.o).ttc) + ' · ' + (s.envoyee ? 'envoyée le ' + JOUR : (s.sorti ? 'téléchargée, pas marquée envoyée' : 'pas encore sortie')) + (change() ? ' · changements en attente' : '') + '</small></span><a class="btn" data-go="generer">Voir le PDF</a></div>';
      s.anciennes.slice().reverse().forEach(function (v, i) {
        var idx = s.anciennes.length - 1 - i;
        h += '<div class="mq-version"><span><b>' + nomVersion(v.o) + '</b><small>' + chf(totaux(v.o).ttc) + ' · ' + v.etat + ' · remplacée</small></span><a class="btn" data-go="voir-' + idx + '">Voir le PDF</a></div>';
      });
      h += '<h2 class="suivi-h">Historique</h2><ol class="historique">' + s.hist.slice().reverse().map(function (x) { return '<li><span>' + x[0] + '</span><time>' + x[1] + '</time></li>'; }).join('') + '</ol>';
      return h + '</section>';
    }
    function offre() {
      var t = totaux(s.o), corps, pastille = PRO ? (s.envoyee ? 'En attente' : (s.sorti ? 'À marquer' : 'Prête')) : 'Prête', point = PRO && s.sorti && !s.envoyee ? 'jaune' : '';
      if (s.onglet === 'suivi') { corps = suivi(); }
      else { corps = '<div id="panneau-offre">' + tete(s.o, s.envoyee && PRO ? ['pret', 'Envoyée le ' + JOUR] : ['relue', 'Prête']) + rangees(s.o) + detailTotaux(s.o) + '<p class="aide-clavier pc-seul">Changez un prix ou une quantité pour voir la suite.</p></div>'; }
      var bandeau = '', principal;
      if (PRO && change()) {
        bandeau = '<div class="bandeau-renvoi" role="status"><span>Modifiée depuis le PDF du ' + JOUR + (s.envoyee ? ', envoyé au client' : '') + '</span></div>';
        principal = boutonTotal('reviser', 'Créer une révision', t.ttc);
      } else { principal = boutonTotal('generer', s.sorti && PRO ? 'Voir le PDF' : 'Générer l\'offre', t.ttc); }
      var dessus = '';
      if (s.dialogue) {
        var a = s.sorti, ta = totaux(a), ecart = t.ttc - ta.ttc, lettre = String.fromCharCode(66 + s.anciennes.length);
        dessus = '<div class="avertissement-envoi"><div class="avertissement-carte mq-rev" role="alertdialog" aria-modal="true">' +
          '<button class="mq-croix" type="button" data-go="fermer" aria-label="Fermer">×</button>' +
          '<h2>Révision ' + lettre + '<small>Offre ' + s.o.numero + ' · ' + esc(s.o.titre) + '</small></h2>' +
          '<p>' + (s.envoyee ? 'Le PDF envoyé à votre client reste comme il est.' : 'Le PDF déjà téléchargé reste comme il est.') + ' La révision ' + lettre + ' aura le sien.</p>' +
          groupes(ecarts(a, s.o)).map(function (g) { return '<div class="mq-ecart"><b class="nom">' + g[0] + '</b>' + g[1].map(function (x) { return '<span>' + x[1] + '</span><span class="de">' + x[2] + '</span><span aria-hidden="true">→</span><b>' + x[3] + '</b>'; }).join('') + '</div>'; }).join('') +
          '<div class="mq-nouveau"><span>Nouveau total<small>avant : ' + chf(ta.ttc) + '</small></span><span><b>' + chf(t.ttc) + '</b><small>' + (ecart >= 0 ? '+ ' : '− ') + chf(Math.abs(ecart)) + '</small></span></div>' +
          '<a class="btn primary" data-go="reviser-oui">Créer la révision ' + lettre + '</a><button class="mq-discret" type="button" data-go="fermer">Pas maintenant</button></div></div>';
      }
      return page({ titre: 'Offre ' + s.o.numero + (s.o.rev ? ', révision ' + s.o.rev : ''), retour: ['Offres', 'rien'], ecran: s.onglet === 'suivi' ? ' en-suivi' : '', contenu: ongletsOffre(s.onglet, pastille, point) + corps,
        actions: '<div class="totalbar" id="total-fixe"><span>Total' + (s.o.tva ? ' TTC' : '') + '</span><b>' + chf(t.ttc) + '</b></div>' + bandeau + '<div class="actionbar" id="actions-offre">' + (s.onglet === 'offre' ? '<a class="btn ajout" data-go="non-simule">' + IC.plus + 'Ligne</a>' : '') + principal + '</div>',
        menu: 'offres', colonne: colonne(s.o, etatListe()), snack: s.snack, dessus: dessus });
    }
    function reglages() {
      function r(v, t, d) { return '<label class="radio"><input type="radio" name="tva" value="' + v + '" data-champ="tva"' + (s.o.tva === v ? ' checked' : '') + '><span>' + t + '<small>' + d + '</small></span></label>'; }
      return page({ titre: 'TVA et arrondi', retour: ['Réglages', 'rien'], ecran: ' gris', menu: 'reglages', snack: s.snack,
        contenu: '<form id="reglages"><div class="card"><fieldset class="groupe"><legend>TVA de l\'entreprise</legend>' +
          r(8.1, '8,1 %, taux normal', 'La plupart des travaux et des fournitures.') + r(0, 'Non assujetti', 'Moins de 100 000 francs de chiffre d\'affaires par an : l\'offre ne porte pas de TVA.') + '</fieldset>' +
          '<p class="muted petit">' + (PRO ? '<b>Vaut pour vos prochaines offres.</b> Un PDF déjà créé ne change plus ; pour l\'actualiser, ouvrez l\'offre et créez une révision.' : 'Changer la TVA ou l\'arrondi change aussi le total des offres déjà faites.') + '</p></div></form>' });
    }
    s.rendre = function () { return s.ecran === 'apercu' ? apercu() : (s.ecran === 'reglages' ? reglages() : offre()); };
    s.on = {
      'vers-offre': function () { s.ecran = 'offre'; s.vue = null; s.bulle = false; },
      'menu-offres': function () { s.ecran = 'offre'; s.vue = null; s.bulle = false; },
      'menu-reglages': function () { s.ecran = 'reglages'; s.bulle = false; },
      'onglet-offre': function () { s.onglet = 'offre'; }, 'onglet-suivi': function () { s.onglet = 'suivi'; },
      generer: function () { s.ecran = 'apercu'; s.vue = null; },
      envoyer: function () { s.bulle = true; },
      telecharger: function () { s.bulle = true; if (!s.sorti) { s.sorti = copie(s.o); s.hist.push(['PDF téléchargé' + (s.o.rev ? ' (révision ' + s.o.rev + ')' : ''), JOUR + ' 14:12']); } },
      'telecharger-fige': function () { s.bulle = true; },
      marquer: function () { s.envoyee = true; s.bulle = false; s.hist.push(['Marquée comme envoyée' + (s.o.rev ? ' (révision ' + s.o.rev + ')' : ''), JOUR + ' 14:15']); s.snack = ['Offre notée envoyée le ' + JOUR, 'pas-envoyee']; },
      'pas-envoyee': function () { s.envoyee = false; s.hist.push(['Envoi retiré', JOUR + ' 14:16']); },
      reviser: function () { s.dialogue = true; },
      'reviser-oui': function () {
        var lettre = String.fromCharCode(66 + s.anciennes.length);
        s.anciennes.push({ o: s.sorti, etat: s.envoyee ? 'envoyée le ' + JOUR : 'téléchargée' });
        s.o.rev = lettre; s.sorti = null; s.envoyee = false; s.dialogue = false; s.ecran = 'apercu';
        s.hist.push(['Révision ' + lettre + ' créée', JOUR + ' 14:30']); s.snack = ['Révision ' + lettre + ' créée. L\'ancien PDF reste dans le suivi.'];
      },
      reprendre: function () {
        var v = s.anciennes[s.vue].o, rev = s.o.rev;
        s.o = copie(v); s.o.rev = rev; s.vue = null; s.ecran = 'offre'; s.onglet = 'offre';
        s.snack = [change() ? 'Les lignes de « ' + nomVersion(v) + ' » sont reprises. « Créer une révision » en fait le PDF en vigueur.' : 'Les lignes de « ' + nomVersion(v) + ' » sont reprises.'];
      },
      fermer: function () { s.dialogue = false; }
    };
    s.dyn = function (nom) { var m = nom.match(/^voir-(\d+)$/); if (!m) { return false; } s.vue = +m[1]; s.ecran = 'apercu'; s.bulle = false; return true; };
    s.champ = function (nom, v) {
      if (nom === 'tva') { s.o.tva = nb(v); s.snack = ['Modification sauvegardée']; return; }
      var m = nom.split('-'), l = s.o.lignes.filter(function (x) { return x.id === +m[1]; })[0];
      if (l) { l[m[0]] = nb(v); }
    };
    return s;
  };

  /* 1 bis. Le même parcours, versions automatiques (note de Xavier du 05.12) : ni lettre de révision, ni fenêtre.
     On modifie, on vérifie, on envoie ; Dicta garde chaque PDF sorti. La variante « rev » garde la révision à la main. */
  P.envoiRev = P.envoi;
  P.envoi = function () {
    if (VARIANTE === 'rev' || !PRO) { return P.envoiRev(); }
    var s = { ecran: 'apercu', onglet: 'offre', o: salon(), sorti: null, envoyee: false, acceptee: null, anciennes: [], hist: [['Offre créée par dictée', JOUR + ' 13:58']], bulle: false, vue: null, compare: null, avance: false, snack: null };
    function ecarts(a, b) {
      var e = [];
      b.lignes.forEach(function (l) {
        var x = a.lignes.filter(function (y) { return y.id === l.id; })[0];
        if (nb(x.q) !== nb(l.q)) { e.push([esc(l.nom), 'Quantité', x.q + ' ' + x.u, l.q + ' ' + l.u]); }
        if (nb(x.p) !== nb(l.p)) { e.push([esc(l.nom), 'Prix', mt(nb(x.p)), mt(nb(l.p))]); }
      });
      function t(v) { return v ? String(v).replace('.', ',') + ' %' : 'non assujetti'; }
      if (a.tva !== b.tva) { e.push(['TVA', 'Taux', t(a.tva), t(b.tva)]); }
      return e;
    }
    function groupes(e) { var g = []; e.forEach(function (x) { var c = g.filter(function (y) { return y[0] === x[0]; })[0]; if (!c) { c = [x[0], []]; g.push(c); } c[1].push(x); }); return g; }
    function change() { return !!s.sorti && ecarts(s.sorti, s.o).length > 0; }
    function ref(o) { return o.numero + (o.rev ? '-' + o.rev : ''); }
    function signe(d) { return (d >= 0 ? '+ ' : '− ') + chf(Math.abs(d)); }
    /* Toutes les versions, de la plus ancienne à la plus récente : les PDF sortis, puis le brouillon s'il diffère. */
    function versions() {
      var v = s.anciennes.map(function (x) { return { o: x.o, nom: 'Ancienne version', etat: x.etat, fige: true }; });
      if (s.sorti) { v.push({ o: s.sorti, nom: s.envoyee ? 'Version envoyée' : 'Version téléchargée', etat: s.envoyee ? 'envoyée le ' + JOUR : 'téléchargée le ' + JOUR + ', pas marquée envoyée', fige: change() }); }
      if (!s.sorti || change()) { v.push({ o: s.o, nom: 'Brouillon en cours', etat: s.sorti ? 'modifications à envoyer' : 'pas encore sortie de Dicta', brouillon: true }); }
      return v;
    }
    function apercu() {
      var V = versions(), vu = s.vue !== null && V[s.vue] && V[s.vue].fige ? V[s.vue] : null, o = vu ? vu.o : s.o, barre, avant = '';
      if (vu) {
        avant = '<p class="mq-question">' + vu.nom + ', ' + vu.etat + '. Ce PDF reste tel qu\'il est sorti.</p>';
        barre = '<div class="actionbar"><a class="btn grand" data-go="telecharger-fige">' + IC.telecharger + 'Télécharger</a><a class="btn grand" data-go="reprendre">Reprendre cette version</a><a class="btn primary grand" data-go="vers-offre">Retour à l\'offre</a></div>';
      } else if (s.sorti && !change() && s.envoyee) {
        barre = '<div class="actionbar"><a class="btn grand" data-go="vers-offre">Modifier</a><a class="btn grand" data-go="non-simule">Facturer</a><a class="btn grand" data-go="telecharger">' + IC.telecharger + 'Télécharger</a><a class="btn primary grand" data-go="vers-offre">Retour à l\'offre</a></div>';
      } else if (s.sorti && !change()) {
        avant = '<p class="mq-question"><b>PDF téléchargé.</b> Une fois l\'offre envoyée à votre client, marquez-la : Dicta date l\'envoi et vous rappelle de relancer.</p>';
        barre = '<div class="actionbar"><a class="btn grand" data-go="vers-offre">Modifier</a><a class="btn grand" data-go="telecharger">Télécharger</a><a class="btn primary grand" data-go="marquer">' + IC.juste + 'Marquer comme envoyée</a></div>';
      } else {
        if (change()) { avant = '<p class="mq-question">Ce PDF contient vos modifications. Votre offre précédente est conservée automatiquement.</p>'; }
        barre = '<div class="actionbar"><a class="btn grand" data-go="vers-offre">Modifier</a><a class="btn grand" data-go="non-simule">Facturer</a><a class="btn primary grand" data-go="telecharger">' + IC.telecharger + 'Télécharger le PDF</a></div>';
      }
      return page({ titre: 'Offre ' + o.numero + ' · PDF', retour: ['Offre', 'vers-offre'], ecran: ' apercu-pdf', contenu: '<div class="pdf-zone"><div class="pdf-pages">' + papier(o, !vu && change() ? 'maj' : true) + '</div></div>',
        actions: avant + barre, menu: 'offres', menuPcSeul: true, snack: s.snack, dessus: s.bulle ? telech('Offre-' + ref(o) + '.pdf') : '' });
    }
    function suivi() {
      var t = totaux(s.o), V = versions(), h = '<section class="suivi" id="suivi-offre"><div class="suivi-tete"><b>' + esc(s.o.titre) + '</b><span>' + esc(s.o.client) + ' · ' + chf(t.ttc) + '</span></div>';
      if (s.acceptee) {
        h += '<p class="suivi-etat"><span class="status relue">Acceptée</span><span>Acceptée le ' + JOUR + ' : la version envoyée le ' + JOUR + ', ' + chf(totaux(s.acceptee).ttc) + '.</span></p>' +
          (change() ? '<p class="suivi-aide">Vos modifications depuis ne font pas partie de ce que votre client a accepté.</p>' : '') + '<div class="suivi-gestes"><a class="btn grand" data-go="non-simule">Facturer</a></div>';
      } else if (change()) {
        h += '<p class="suivi-etat"><span class="status a-verifier">Modifications à envoyer</span><span>' + (s.envoyee ? 'Votre client a la version du ' + JOUR + ', ' + chf(totaux(s.sorti).ttc) + '.' : 'Le PDF téléchargé le ' + JOUR + ' date d\'avant vos modifications.') + '</span></p>' +
          '<p class="suivi-aide">Vos modifications ne partent pas toutes seules : générez l\'offre, puis envoyez le nouveau PDF.</p><div class="suivi-gestes"><a class="btn grand primary" data-go="generer">Générer l\'offre</a>' + (s.envoyee ? '<a class="btn grand accepter" data-go="accepter">Acceptée</a><a class="btn grand" data-go="non-simule">Refusée</a>' : '') + '</div>';
      } else if (s.envoyee) {
        h += '<p class="suivi-etat"><span class="status pret">Envoyée</span><span>Envoyée le ' + JOUR + '. Relance conseillée dans 7 jours.</span></p><div class="suivi-gestes"><a class="btn grand" data-go="non-simule">Relancer</a><a class="btn grand accepter" data-go="accepter">Acceptée</a><a class="btn grand" data-go="non-simule">Refusée</a><a class="btn grand" data-go="pas-envoyee">Je ne l\'ai pas envoyée</a></div>';
      } else if (s.sorti) {
        h += '<p class="suivi-etat"><span class="status relue">Prête</span><span>PDF téléchargé le ' + JOUR + ', pas encore marquée envoyée.</span></p><p class="suivi-aide">Vous l\'avez envoyée à votre client ? Marquez-la : Dicta date l\'envoi et vous rappelle de relancer.</p><div class="suivi-gestes"><button class="btn grand primary" type="button" data-go="marquer">Marquer comme envoyée</button></div>';
      } else {
        h += '<p class="suivi-etat"><span class="status relue">Prête</span><span>Prête, pas encore envoyée.</span></p><p class="suivi-aide">Le suivi commence quand le PDF sort de Dicta : téléchargé ou partagé.</p>';
      }
      h += '<button class="mq-avance" type="button" data-go="avance" aria-expanded="' + (s.avance ? 'true' : 'false') + '"><span>Options avancées<small>' + V.length + ' version' + (V.length > 1 ? 's' : '') + ', anciens PDF, historique</small></span><span aria-hidden="true">›</span></button>';
      if (s.avance) {
        h += '<h2 class="suivi-h">Versions</h2>';
        V.slice().reverse().forEach(function (v, i) {
          var idx = V.length - 1 - i, d = idx > 0 ? totaux(v.o).ttc - totaux(V[idx - 1].o).ttc : 0;
          h += '<div class="mq-version"><span><b>' + v.nom + '</b><small>' + (v.brouillon ? '' : 'Réf. ' + ref(v.o) + ' · ') + chf(totaux(v.o).ttc) + (idx > 0 ? ' (' + signe(d) + ')' : '') + ' · ' + v.etat + (s.acceptee && v.o === s.sorti ? ' · acceptée' : '') + '</small></span>' +
            (idx > 0 ? '<a class="btn" data-go="comparer-' + idx + '">Ce qui a changé</a>' : '') + '<a class="btn" data-go="' + (v.fige ? 'voir-' + idx : 'generer') + '">Voir le PDF</a></div>';
        });
        h += '<h2 class="suivi-h">Historique</h2><ol class="historique">' + s.hist.slice().reverse().map(function (x) { return '<li><span>' + x[0] + '</span><time>' + x[1] + '</time></li>'; }).join('') + '</ol>';
      }
      return h + '</section>';
    }
    function comparaison() {
      var V = versions(), a = V[s.compare - 1], b = V[s.compare], ta = totaux(a.o).ttc, tb = totaux(b.o).ttc;
      return '<div class="avertissement-envoi"><div class="avertissement-carte mq-rev" role="dialog" aria-modal="true"><button class="mq-croix" type="button" data-go="fermer" aria-label="Fermer">×</button>' +
        '<h2>Ce qui a changé<small>' + a.nom + ' (réf. ' + ref(a.o) + '), puis ' + b.nom.toLowerCase() + '</small></h2>' +
        groupes(ecarts(a.o, b.o)).map(function (g) { return '<div class="mq-ecart"><b class="nom">' + g[0] + '</b>' + g[1].map(function (x) { return '<span>' + x[1] + '</span><span class="de">' + x[2] + '</span><span aria-hidden="true">→</span><b>' + x[3] + '</b>'; }).join('') + '</div>'; }).join('') +
        '<div class="mq-nouveau"><span>Total<small>avant : ' + chf(ta) + '</small></span><span><b>' + chf(tb) + '</b><small>' + signe(tb - ta) + '</small></span></div>' +
        '<button class="mq-discret" type="button" data-go="fermer">Fermer</button></div></div>';
    }
    function etat() {
      if (s.acceptee) { return ['relue', 'Acceptée', 'Acceptée', '']; }
      if (change()) { return ['a-verifier', 'Modifications à envoyer', 'À envoyer', 'jaune']; }
      if (s.envoyee) { return ['pret', 'Envoyée le ' + JOUR, 'Envoyée', '']; }
      return ['relue', 'Prête', s.sorti ? 'À marquer' : 'Prête', s.sorti ? 'jaune' : ''];
    }
    function offre() {
      var t = totaux(s.o), e = etat(), corps;
      if (s.onglet === 'suivi') { corps = suivi(); }
      else { corps = '<div id="panneau-offre">' + tete(s.o, e) + rangees(s.o) + detailTotaux(s.o) + '<p class="aide-clavier pc-seul">Changez un prix ou une quantité pour voir la suite.</p></div>'; }
      var bandeau = change() ? '<div class="bandeau-renvoi" role="status"><span>Modifications à envoyer. Votre offre précédente est conservée automatiquement.</span></div>' : '';
      return page({ titre: 'Offre ' + s.o.numero, retour: ['Offres', 'rien'], ecran: s.onglet === 'suivi' ? ' en-suivi' : '', contenu: ongletsOffre(s.onglet, e[2], e[3]) + corps,
        actions: '<div class="totalbar" id="total-fixe"><span>Total' + (s.o.tva ? ' TTC' : '') + '</span><b>' + chf(t.ttc) + '</b></div>' + bandeau + '<div class="actionbar" id="actions-offre">' + (s.onglet === 'offre' ? '<a class="btn ajout" data-go="non-simule">' + IC.plus + 'Ligne</a>' : '') + boutonTotal('generer', s.sorti && !change() ? 'Voir le PDF' : 'Générer l\'offre', t.ttc) + '</div>',
        menu: 'offres', colonne: colonne(s.o, s.envoyee && !change() ? 'Envoyée' : e[1]), snack: s.snack, dessus: s.compare !== null ? comparaison() : '' });
    }
    function reglages() {
      function r(v, t, d) { return '<label class="radio"><input type="radio" name="tva" value="' + v + '" data-champ="tva"' + (s.o.tva === v ? ' checked' : '') + '><span>' + t + '<small>' + d + '</small></span></label>'; }
      return page({ titre: 'TVA et arrondi', retour: ['Réglages', 'rien'], ecran: ' gris', menu: 'reglages', snack: s.snack,
        contenu: '<form id="reglages"><div class="card"><fieldset class="groupe"><legend>TVA de l\'entreprise</legend>' +
          r(8.1, '8,1 %, taux normal', 'La plupart des travaux et des fournitures.') + r(0, 'Non assujetti', 'Moins de 100 000 francs de chiffre d\'affaires par an : l\'offre ne porte pas de TVA.') + '</fieldset>' +
          '<p class="muted petit"><b>Vaut pour vos prochaines offres.</b> Un PDF déjà créé ne change plus ; le prochain PDF de cette offre prendra le nouveau taux.</p></div></form>' });
    }
    s.rendre = function () { return s.ecran === 'apercu' ? apercu() : (s.ecran === 'reglages' ? reglages() : offre()); };
    s.on = {
      'vers-offre': function () { s.ecran = 'offre'; s.vue = null; s.bulle = false; },
      'menu-offres': function () { s.ecran = 'offre'; s.vue = null; s.bulle = false; },
      'menu-reglages': function () { s.ecran = 'reglages'; s.bulle = false; },
      'onglet-offre': function () { s.onglet = 'offre'; }, 'onglet-suivi': function () { s.onglet = 'suivi'; },
      generer: function () { s.ecran = 'apercu'; s.vue = null; },
      /* Le PDF sort de Dicta : il devient une version. Celui d'avant est rangé, jamais écrasé. */
      telecharger: function () {
        s.bulle = true;
        if (!s.sorti) { s.sorti = copie(s.o); s.hist.push(['PDF téléchargé', JOUR + ' 14:12']); return; }
        if (!change()) { return; }
        s.anciennes.push({ o: s.sorti, etat: s.envoyee ? 'envoyée le ' + JOUR : 'téléchargée le ' + JOUR + ', pas marquée envoyée' });
        s.o.rev = String.fromCharCode(66 + s.anciennes.length - 1); s.sorti = copie(s.o); s.envoyee = false;
        s.hist.push(['Nouveau PDF téléchargé, version précédente conservée', JOUR + ' 14:30']);
      },
      'telecharger-fige': function () { s.bulle = true; },
      marquer: function () { s.envoyee = true; s.bulle = false; s.hist.push(['Marquée comme envoyée', JOUR + ' 14:15']); s.snack = ['Offre notée envoyée le ' + JOUR, 'pas-envoyee']; },
      'pas-envoyee': function () { s.envoyee = false; s.hist.push(['Envoi retiré', JOUR + ' 14:16']); },
      accepter: function () { s.acceptee = s.sorti; s.hist.push(['Acceptée par le client : réf. ' + ref(s.sorti) + ', ' + chf(totaux(s.sorti).ttc), JOUR + ' 16:40']); },
      avance: function () { s.avance = !s.avance; },
      reprendre: function () {
        var v = versions()[s.vue].o, rev = s.o.rev;
        s.o = copie(v); s.o.rev = rev; s.vue = null; s.ecran = 'offre'; s.onglet = 'offre';
        s.snack = ['Les lignes de cette version sont reprises.' + (change() ? ' Elles partiront avec le prochain PDF.' : '')];
      },
      fermer: function () { s.compare = null; }
    };
    s.dyn = function (nom) {
      var m = nom.match(/^(voir|comparer)-(\d+)$/); if (!m) { return false; }
      if (m[1] === 'voir') { s.vue = +m[2]; s.ecran = 'apercu'; s.bulle = false; } else { s.compare = +m[2]; }
      return true;
    };
    s.champ = function (nom, v) {
      if (nom === 'tva') { s.o.tva = nb(v); s.snack = ['Modification sauvegardée']; return; }
      var m = nom.split('-'), l = s.o.lignes.filter(function (x) { return x.id === +m[1]; })[0];
      if (l) { l[m[0]] = nb(v); }
    };
    return s;
  };

  /* 2. Relecture : les cartes d'aujourd'hui, ou tout dans l'offre */
  P.relecture = function () {
    var o = salon(); o.client = 'Client Test Salon';
    o.lignes = [
      { id: 1, cat: 'Général', nom: 'Nettoyage final', q: 2, u: 'h', p: 60, verifier: true, etapes: ['verif'], entendu: 'Nettoyage final, 2 heures à 60 francs par heure' },
      { id: 2, cat: 'Préparation', nom: 'Protection des sols et des meubles', q: 20, u: 'forfait', p: PRO ? 5 : 0, verifier: PRO, etapes: ['produit', 'unite', 'prix', 'catalogue'], dicteNom: 'Protection du sol', dicteU: 'm²', catU: 'forfait', dicteP: 5, catP: 0, entendu: 'Protection du sol, 20 m² à 5 francs le m²' },
      { id: 3, cat: 'Peinture intérieure', nom: 'Peinture des murs, 2 couches', q: 30, u: 'm²', p: PRO ? 28 : 0, verifier: PRO, etapes: ['prix', 'catalogue'], dicteP: 28, catP: 0, entendu: 'Peinture des murs, 2 couches, 30 m² à 28 francs le m²' }
    ];
    o.lignes.forEach(function (l) { l.repris = PRO && l.dicteP && !l.catP; l.question = l.repris; l.attente = true; });
    var s = { ecran: 'offre', o: o, rang: 0, snack: null, fin: false, vise: null, choix: null };
    var PRODUITS = ['Protection des sols et des meubles', 'Protection des sols, film', 'Bâchage des meubles', 'Masquage des plinthes et des prises'];
    function bloque(l) { return l.etapes.some(function (e) { return e !== 'catalogue'; }); }
    function passer(l) { l.etapes.shift(); l.verifier = bloque(l); }
    function choisir() {
      var l = ligne(s.choix);
      return '<div class="avertissement-envoi"><div class="avertissement-carte" role="dialog" aria-modal="true"><h2>Quel produit ?</h2><p>Dicté : « ' + l.dicteNom + ' ». Le nom dicté mènera au produit choisi.</p>' +
        '<div class="search box-seule"><div class="box">' + IC.loupe + '<input type="search" placeholder="Chercher dans le catalogue"></div></div>' +
        PRODUITS.map(function (n, i) { return '<button class="kchoix' + (n === l.nom ? ' on' : '') + '" type="button" data-go="produit-' + l.id + '-' + i + '"><span class="rond" aria-hidden="true"></span><span><b>' + n + '</b></span></button>'; }).join('') +
        '<button class="btn" type="button" data-go="fermer">Fermer</button></div></div>';
    }
    function ligne(id) { return o.lignes.filter(function (x) { return x.id === +id; })[0]; }
    /* Aujourd'hui, une ligne reste à relire jusqu'à « C'est juste » ; proposé, tant qu'elle porte un doute ou n'a pas de prix. */
    function aRelire() { return o.lignes.filter(function (l) { return PRO ? (bloque(l) || !nb(l.p)) : l.attente; }); }
    /* Proposé : sous chaque ligne, une seule question à la fois, toujours deux réponses. */
    function notes(l) {
      var h = '';
      if (PRO) {
        var e = l.etapes[0];
        function q(texte, a, b, cl) { return '<div class="note ' + cl + ' mq-pas"><span>' + texte + '</span>' + ok('e-' + l.id + '-a', a) + ok('e-' + l.id + '-b', b) + '</div>'; }
        if (l.corrige) { return q(e === 'prix' ? 'Tapez le bon prix dans la case' : 'Corrigez la quantité ou le prix', 'Valider', 'Annuler', 'warn'); }
        if (e === 'verif') { h = q('À vérifier', 'C\'est juste', 'Changer', 'warn'); }
        if (e === 'produit') { h = q('Dicté « ' + l.dicteNom + ' » : ce produit ?', 'Oui', 'Autre', 'warn'); }
        if (e === 'unite') { h = q('Dicté en ' + l.dicteU + ', catalogue au ' + l.catU, l.dicteU, l.catU, 'warn'); }
        if (e === 'prix') { h = q('Prix dicté ' + mt(l.dicteP), 'Juste', 'Changer', 'warn'); }
        if (e === 'catalogue') { h = q('Mettre ' + mt(nb(l.p)) + ' au catalogue ?', 'Oui', 'Non', 'prix-dit'); }
      } else {
        if (l.dicteP && !nb(l.p) && l.id === 3) { h += '<div class="note prix-dit"><span>Prix dicté ' + mt(l.dicteP) + ', catalogue 0.00</span>' + ok('prendre-' + l.id, 'Prendre ' + mt(l.dicteP)) + '</div>'; }
        if (l.question) { h += '<div class="note prix-dit"><span>Mettre aussi ' + mt(nb(l.p)) + ' au catalogue ?</span>' + ok('cat-oui-' + l.id, 'Oui') + ok('cat-non-' + l.id, 'Non') + '</div>'; }
        if (l.verifier && nb(l.p)) { h += '<div class="note warn"><span>À vérifier</span>' + ok('juste-' + l.id, 'C\'est juste') + '</div>'; }
      }
      return h;
    }
    function offre() {
      var t = totaux(o), n = aRelire().length, principal;
      if (n > 0 && PRO) { principal = boutonTotal('suivante', 'Vérifier ' + n + ' ligne' + (n > 1 ? 's' : ''), t.ttc, true); }
      else if (n > 0) { principal = boutonTotal('relire', 'Relire ' + n + ' ligne' + (n > 1 ? 's' : ''), t.ttc, true); }
      else { principal = boutonTotal('fin', 'Générer l\'offre', t.ttc); }
      return page({ titre: 'Offre 1', retour: ['Offres', 'rien'], contenu: ongletsOffre('offre', n > 0 ? n + ' à relire' : 'Prête', '') + '<div id="panneau-offre">' + tete(o, n > 0 ? ['a-verifier', 'À relire'] : ['relue', 'Prête']) + rangees(o, notes) + detailTotaux(o) + '</div>',
        actions: '<div class="actionbar" id="actions-offre"><a class="btn ajout" data-go="non-simule">' + IC.plus + 'Ligne</a>' + principal + '</div>', menu: 'offres', menuPcSeul: true, snack: s.snack, dessus: s.choix ? choisir() : '' });
    }
    function carte() {
      var liste = aRelire();
      if (!liste.length) {
        return page({ titre: 'Relecture', retour: ['Offre', 'vers-offre'], ecran: ' relecture', contenu: '<div class="relu-fin">' + svg('<path d="M5 12.5l4.5 4.5L19 7.5"/>', 'i', 2) + '<h2>Toutes les lignes sont relues</h2><p class="muted">L\'offre est prête à être générée.</p></div>',
          actions: '<div class="actionbar"><a class="btn grand" data-go="vers-offre">Revenir à l\'offre</a><a class="btn primary grand" data-go="fin">Générer l\'offre</a></div>' });
      }
      var l = liste[0], manque = !nb(l.p);
      return page({ titre: 'Relecture', retour: ['Offre', 'vers-offre'], ecran: ' relecture', snack: s.snack,
        contenu: '<section><p class="relu-reste">Encore ' + liste.length + ' à relire</p><div class="relu-carte"><p class="relu-cat">' + l.cat + '</p><h2 class="relu-nom">' + esc(l.nom) + '</h2><p class="relu-entendu">Entendu : « ' + l.entendu + ' »</p><form><div class="relu-champs">' +
          '<label class="relu-champ"><span>Quantité <small>' + l.u + '</small></span><input value="' + l.q + '" inputmode="decimal" data-champ="q-' + l.id + '"></label>' +
          '<label class="relu-champ"><span>Prix <small>CHF</small></span><input value="' + (manque ? '' : l.p) + '" inputmode="decimal" placeholder="Prix ?" data-champ="p-' + l.id + '" data-vif></label></div>' +
          '<p class="relu-montant"><span>Montant</span><b>' + (manque ? '' : chf(nb(l.q) * nb(l.p))) + '</b></p></form></div></section>',
        actions: '<div class="actionbar"><a class="btn grand" data-go="corriger">' + IC.crayon + 'Corriger</a><button class="btn grand' + (manque ? '' : ' ok') + '" type="button" data-go="' + (manque ? 'indiquer' : 'juste-' + l.id) + '">' + (manque ? '' : IC.juste) + '<span>' + (manque ? 'Indiquez le prix' : 'C\'est juste') + '</span></button></div>' });
    }
    function fin() {
      return page({ titre: 'Offre 1 · PDF', retour: ['Offre', 'vers-offre'], ecran: ' apercu-pdf', contenu: '<div class="pdf-zone"><div class="pdf-pages">' + papier(o) + '<p class="pdf-attente">Fin du parcours : le PDF, comme aujourd\'hui.</p></div></div>',
        actions: '<div class="actionbar"><a class="btn grand" data-go="vers-offre">Modifier</a><a class="btn grand" data-go="non-simule">Facturer</a><a class="btn primary grand" data-go="non-simule">' + IC.envoi + 'Envoyer</a></div>' });
    }
    s.rendre = function () { return s.ecran === 'carte' ? carte() : (s.ecran === 'fin' ? fin() : offre()); };
    s.on = {
      'vers-offre': function () { s.ecran = 'offre'; }, relire: function () { s.ecran = 'carte'; }, fin: function () { s.ecran = 'fin'; },
      suivante: function () { var l = aRelire()[0]; if (l) { l.eclair = true; s.vise = 'l' + l.id; } },
      indiquer: function () { s.snack = ['Le curseur va dans le champ « Prix » : il faut retaper le prix entendu.']; s.vise = 'prix'; },
      corriger: function () { s.ecran = 'offre'; s.snack = ['Dans l\'application, la fiche de la ligne s\'ouvre ; une fois enregistrée, on revient ici, à l\'offre entière.']; }
    };
    s.dyn = function (nom) {
      var m = nom.match(/^e-(\d+)-(a|b)$/), l, e;
      if (m) {
        l = ligne(m[1]); e = l.etapes[0];
        /* « Changer » : le curseur va dans la case, la question devient « Valider » ou « Annuler ». */
        if (l.corrige) { l.corrige = false; if (m[2] === 'b') { l.q = l.avant[0]; l.p = l.avant[1]; return true; } passer(l); return true; }
        if (m[2] === 'b' && (e === 'verif' || e === 'prix')) { l.corrige = true; l.avant = [l.q, l.p]; s.vise = 'champ-' + (e === 'prix' ? 'p-' : 'q-') + l.id; return true; }
        if (m[2] === 'b' && e === 'produit') { s.choix = l.id; return true; }
        if (e === 'produit') { s.snack = ['« ' + l.dicteNom + ' » mènera à « ' + l.nom + ' » à la prochaine dictée.', 'defaire-' + l.id]; }
        if (e === 'unite' && m[2] === 'a') { l.u = l.dicteU; }
        if (e === 'catalogue' && m[2] === 'a') { s.snack = [mt(nb(l.p)) + ' est le prix de ce produit au catalogue.']; }
        passer(l); return true;
      }
      m = nom.match(/^produit-(\d+)-(\d+)$/);
      if (m) { l = ligne(m[1]); l.nom = PRODUITS[+m[2]]; s.choix = null; s.snack = ['« ' + l.dicteNom + ' » mènera à « ' + l.nom + ' » à la prochaine dictée.']; passer(l); return true; }
      m = nom.match(/^(juste|unite|prendre|cat-oui|cat-non)-(\d+)$/); if (!m) { return false; }
      l = ligne(m[2]);
      if (m[1] === 'juste') {
        l.verifier = false; l.attente = false;
      }
      if (m[1] === 'unite') { l.u = l.dicteU; s.snack = ['Unité de cette ligne : ' + l.u + '. Le catalogue garde la sienne.']; }
      if (m[1] === 'prendre') { l.p = l.dicteP; l.question = true; l.attente = false; }
      if (m[1] === 'cat-oui') { l.question = false; s.snack = [mt(nb(l.p)) + ' est le prix de ce produit au catalogue.']; }
      if (m[1] === 'cat-non') { l.question = false; }
      return true;
    };
    s.on['defaire-2'] = function () { var l = ligne(2); if (l.etapes[0] !== 'produit') { l.etapes.unshift('produit'); } l.verifier = true; };
    s.on.fermer = function () { s.choix = null; };
    s.champ = function (nom, v) { var m = nom.split('-'), l = ligne(m[1]); if (!l) { return; } l[m[0]] = nb(v);
      if (PRO && !l.corrige && ((m[0] === 'p' && l.etapes[0] === 'prix') || (m[0] === 'q' && l.etapes[0] === 'verif'))) { passer(l); }
      if (m[0] === 'p' && !PRO && s.ecran === 'offre' && !l.verifier) { l.attente = false; } };
    return s;
  };

  /* 3. Mise en route : entreprise, modèle, Mes offres vides */
  P.debut = function () {
    var MODELES = [['sobre', 'Sobre'], ['lettre', 'Lettre'], ['atelier', 'Atelier'], ['marge', 'Marge'], ['moderne', 'Moderne'], ['epure', 'Épuré'], ['bandeau', 'Bandeau'], ['lateral', 'Latéral'], ['enseigne', 'Enseigne'], ['chantier', 'Chantier'], ['technique', 'Technique'], ['recap', 'Récap']];
    var TEINTES = ['#1D4E89', '#1F5F2A', '#992B2B', '#7A4A1E', '#0F5F6B', '#3A4048'];
    var s = { ecran: 'ent', q: 'Peinture Essai', modele: PRO ? 'marge' : 'sobre', teinte: 0, dessus: false, appel: false, snack: null, grand: 0, essai: false };
    function nomModele(c) { return MODELES.filter(function (m) { return m[0] === c; })[0][1]; }
    function tete(n, titre, sous) { var b = ''; for (var i = 1; i <= 5; i++) { b += i <= n ? '<i class="fait"></i>' : '<i></i>'; } return '<div class="progression" aria-hidden="true">' + b + '</div><p class="muted petit">Étape ' + n + ' sur 5</p><h2 class="etape-titre">' + titre + '</h2><p class="etape-sous">' + sous + '</p>'; }
    function ent() {
      var vide = '<p class="muted petit" role="status">Aucune entreprise de ce nom au registre.</p>';
      return page({ titre: 'Bienvenue', ecran: ' gris', restantes: 5, contenu: tete(1, 'Votre entreprise', 'Trouvez-la dans le registre du commerce : Dicta reprend son nom et son adresse.') +
        '<form class="card registre" role="search"><div class="champ"><label for="q">Nom de l\'entreprise</label><div class="registre-ligne"><input id="q" type="search" value="' + esc(s.q) + '" data-champ="q" autocomplete="off"></div></div>' + vide +
        (PRO ? '<a class="btn primary mq-plein" data-go="main">Saisir mon entreprise</a>' : '') + '<p class="muted petit">Source : registre du commerce (Zefix)</p></form>' +
        (PRO ? '' : '<p><a class="lien" data-go="main">Elle n\'est pas au registre</a></p>'),
        actions: '<div class="actionbar"><a class="btn" data-go="modele">Passer</a></div>' });
    }
    function main() {
      return page({ titre: 'Bienvenue', ecran: ' gris', restantes: 5, contenu: tete(1, 'Votre entreprise', 'Tapez le nom et l\'adresse de votre entreprise.') +
        '<form id="reglages" class="card"><div class="champ"><label for="e">Nom</label><input id="e" value="' + esc(s.q) + '"></div><fieldset class="adresse"><legend>Adresse <span class="badge manque">à compléter</span></legend>' +
        '<div class="rue-numero"><div class="champ"><label for="r">Rue</label><input id="r"></div><div class="champ"><label for="n">N°</label><input id="n"></div></div><div class="npa-localite"><div class="champ"><label for="np">NPA</label><input id="np"></div><div class="champ"><label for="lo">Localité</label><input id="lo"></div></div></fieldset>' +
        '<div class="champ"><label for="ide">Numéro IDE</label><input id="ide" placeholder="Facultatif"></div></form><p><a class="lien" data-go="ent">Chercher à nouveau dans le registre</a></p>',
        actions: '<div class="actionbar"><a class="btn" data-go="modele">Passer</a><button class="btn primary" type="button" data-go="modele">Continuer</button></div>' });
    }
    function teintes() { return '<fieldset class="groupe choix"><legend>Votre couleur</legend><div class="teintes">' + TEINTES.map(function (t, i) { return '<label class="teinte"><input type="radio" name="c" value="' + i + '" data-champ="teinte"' + (i === s.teinte ? ' checked' : '') + '><svg viewBox="0 0 10 10" aria-hidden="true"><circle cx="5" cy="5" r="5" fill="' + t + '"/></svg></label>'; }).join('') + '<label class="puce teinte-autre"><input type="radio" name="c" value="autre">Autre</label></div></fieldset>'; }
    function caseModele(m) { return '<div class="modele-case"><label class="modele"><input type="radio" name="modele" value="' + m[0] + '" data-champ="modele"' + (s.modele === m[0] ? ' checked' : '') + '><img src="img/modeles/' + m[0] + '.jpg" alt="" width="180" height="255"><span>' + m[1] + '</span>' + (m[0] === 'marge' ? '<span class="badge propose">Proposé pour votre métier</span>' : '') + '</label><a class="voir" data-go="non-simule">' + svg('<path d="M15 3h6v6M9 21H3v-6M21 3l-7 7M3 21l7-7"/>') + 'Voir en grand</a></div>'; }
    function carteModele(c, on, etiquette) { return '<div class="mq-modele' + (on ? ' on' : '') + '" data-go="choisir-' + c + '"><img src="img/modeles/' + c + '.jpg" alt=""><div><b>' + nomModele(c) + '</b><small>' + etiquette + '</small>' + (c === 'marge' ? '<span class="badge propose">Proposé pour votre métier</span>' : '') + '</div></div>'; }
    function modele() {
      var corps;
      if (!PRO) { corps = '<fieldset class="groupe"><legend>Votre modèle</legend><div class="modeles">' + MODELES.map(caseModele).join('') + '</div></fieldset>'; }
      else {
        corps = '<fieldset class="groupe"><legend>Votre modèle</legend>' + (s.modele !== 'marge' ? carteModele(s.modele, true, 'Votre choix') : '') + carteModele('marge', s.modele === 'marge', s.modele === 'marge' ? 'Votre choix' : 'Touchez pour le reprendre') +
          '<a class="btn mq-plein" data-go="grille">Voir les 11 autres modèles</a></fieldset>';
      }
      return page({ titre: 'Bienvenue', ecran: ' gris', restantes: 5, contenu: tete(4, 'Modèle et couleur', PRO ? 'Touchez une couleur, puis gardez le modèle proposé ou choisissez-en un autre.' : 'Touchez une couleur, puis un modèle. Les modèles s\'affichent aussitôt dans votre couleur.') + '<form id="reglages" class="etape-marque"><div class="card" id="marque">' + teintes() + corps + '</div></form>',
        actions: '<div class="actionbar"><a class="btn" data-go="offres">Passer</a><button class="btn primary" type="button" data-go="offres">Suivant</button></div>' });
    }
    function grille() {
      return page({ titre: 'Tous les modèles', retour: ['Modèle', 'modele'], ecran: ' gris', restantes: 5, contenu: '<p class="mq-note">Touchez un modèle pour le voir en grand.</p><div class="card"><div class="modeles">' + MODELES.map(function (m, i) { return '<div class="modele-case"><a class="modele" data-go="grand-' + i + '"><img src="img/modeles/' + m[0] + '.jpg" alt="" width="180" height="255"><span>' + m[1] + '</span>' + (m[0] === 'marge' ? '<span class="badge propose">Proposé pour votre métier</span>' : '') + '</a></div>'; }).join('') + '</div></div>',
        actions: '<div class="actionbar"><a class="btn" data-go="modele">Garder ' + nomModele(s.modele) + '</a></div>' });
    }
    /* Un modèle en grand : on fait défiler (flèches ou glissement du doigt), puis « Je prends celui-là ». */
    function grand() {
      var m = MODELES[s.grand];
      return page({ titre: m[1], retour: ['Modèles', 'grille'], ecran: ' gris', restantes: 5,
        contenu: '<div class="mq-grand" data-glisser><button class="mq-fleche" type="button" data-go="avant" aria-label="Modèle précédent">‹</button><img src="img/modeles/grand/' + m[0] + '.jpg" alt="Modèle ' + m[1] + '" draggable="false"><button class="mq-fleche" type="button" data-go="apres" aria-label="Modèle suivant">›</button></div>' +
          '<p class="mq-grand-pied"><b>' + m[1] + '</b> · ' + (s.grand + 1) + ' sur ' + MODELES.length + (m[0] === 'marge' ? ' <span class="badge propose">Proposé pour votre métier</span>' : '') + '</p>' +
          (m[0] === 'marge' ? '' : '<p class="centre"><a class="lien" data-go="grand-3">Voir le modèle proposé pour votre métier</a></p>'),
        actions: '<div class="actionbar"><a class="btn primary" data-go="choisir-' + m[0] + '">Je prends celui-là</a></div>' });
    }
    function offres() {
      var c = '<p class="muted ent">Peinture Essai</p><p class="compteur">' + (s.essai ? 1 : 0) + ' offre ce mois</p>';
      if (PRO) {
        c += '<div class="mq-depart"><h2>' + (s.essai ? 'Votre première offre depuis l\'application' : 'Votre première offre') + '</h2><p>Décrivez les travaux comme à un collègue : Dicta en fait une offre chiffrée.</p><a class="btn mq-dicter" data-go="montrer-micro">' + IC.micro + 'Dicter une offre</a><a class="btn" data-go="importer">' + IC.importer + 'Importer un audio</a></div>';
        if (s.essai) { c += '<div class="cat liste"><h5>Offres</h5><span>1</span></div><a class="ocard" data-go="non-simule"><span class="l1"><b class="titre">Rénovation de la cuisine</b><span class="status relue">Prête</span></span><span class="l2"><span>Offre 1 · dictée à l\'essai, ' + JOUR + '</span><b>CHF 2’340.00</b></span></a>'; }
        c += '<p class="mq-proto"><a data-go="essai">Prototype : ' + (s.essai ? 'revenir à un compte sans offre' : 'arriver par l\'essai du site, une offre existe déjà') + '</a></p>';
      } else {
        c += '<div class="vp-bandeau"><b>12 produits attendent votre prix</b><span>Deux minutes. Un prix par produit, et vous retirez ce que vous ne faites pas.</span><div class="vp-bandeau-gestes"><a class="btn primary" data-go="non-simule">Mettre mes prix</a><form><button class="btn" type="button" data-go="non-simule">Plus tard</button></form></div></div>' +
          '<div class="cat liste"><h5>Offres</h5><span>0</span></div><p class="vide">Aucune offre pour l\'instant. Le micro, en bas, enregistre la visite ; la flèche importe un fichier.</p>';
      }
      return page({ titre: 'Mes offres', ecran: ' gris avec-rond', restantes: 5, contenu: c, menu: 'offres', snack: s.snack, dessus: s.dessus ? dictee() : '' });
    }
    s.rendre = function () { return { ent: ent, main: main, modele: modele, grille: grille, grand: grand, offres: offres }[s.ecran](); };
    s.on = {
      ent: function () { s.ecran = 'ent'; }, main: function () { s.ecran = 'main'; }, modele: function () { s.ecran = 'modele'; }, grille: function () { s.ecran = 'grille'; }, offres: function () { s.ecran = 'offres'; },
      micro: function () { s.dessus = true; }, fermer: function () { s.dessus = false; },
      essai: function () { s.essai = !s.essai; },
      avant: function () { s.grand = (s.grand + MODELES.length - 1) % MODELES.length; }, apres: function () { s.grand = (s.grand + 1) % MODELES.length; },
      'montrer-micro': function () { s.appel = true; s.snack = ['C\'est ce bouton orange, en bas : il reste là sur tous les écrans.']; },
      importer: function () { s.snack = ['Dans l\'application, le choix du fichier audio s\'ouvre ici.']; },
      'menu-reglages': function () { s.snack = ['« Plus » : aujourd\'hui, l\'import d\'un audio est rangé ici.']; }
    };
    s.dyn = function (nom) {
      var m = nom.match(/^grand-(\d+)$/); if (m) { s.grand = +m[1]; s.ecran = 'grand'; return true; }
      m = nom.match(/^choisir-(\w+)$/); if (!m) { return false; } s.modele = m[1]; s.ecran = 'modele'; return true;
    };
    s.champ = function (nom, v) { if (nom === 'q') { s.q = v; } if (nom === 'modele') { s.modele = v; } if (nom === 'teinte') { s.teinte = +v; } };
    s.apres = function () {
      var z = document.querySelector('[data-glisser]'), x0 = null;
      if (z) {
        /* Glisser au doigt (téléphone) ou à la souris : l'image suit, puis passe au modèle voisin au-delà de 40 px. */
        var im = z.querySelector('img');
        var debut = function (x) { x0 = x; im.style.transition = 'none'; };
        var bouge = function (x) { if (x0 !== null) { im.style.transform = 'translateX(' + (x - x0) + 'px)'; } };
        var fin = function (x) { if (x0 === null) { return; } var d = x - x0; x0 = null; im.style.transition = 'transform .15s'; im.style.transform = ''; if (Math.abs(d) > 40) { s.on[d < 0 ? 'apres' : 'avant'](); dessiner(); } };
        z.addEventListener('touchstart', function (e) { debut(e.touches[0].clientX); }, { passive: true });
        z.addEventListener('touchmove', function (e) { bouge(e.touches[0].clientX); }, { passive: true });
        z.addEventListener('touchend', function (e) { fin(e.changedTouches[0].clientX); });
        z.addEventListener('touchcancel', function () { x0 = null; im.style.transform = ''; });
        z.addEventListener('pointerdown', function (e) { if (e.pointerType === 'mouse' && !e.target.closest('button')) { debut(e.clientX); z.setPointerCapture(e.pointerId); } });
        z.addEventListener('pointermove', function (e) { if (e.pointerType === 'mouse') { bouge(e.clientX); } });
        z.addEventListener('pointerup', function (e) { if (e.pointerType === 'mouse') { fin(e.clientX); } });
      }
      if (s.appel) { var r = document.querySelector('.micro-central > span'); if (r) { r.classList.add('mq-appel'); } s.appel = false; }
    };
    return s;
  };

  /* 4. Premier client, puis le partage du téléphone */
  P.client = function () {
    var o = salon(); o.client = ''; o.adresse = [];
    var s = { ecran: 'offre', o: o, nom: '', partage: false, envoyee: false, snack: null, suite: false };
    function offre() {
      var t = totaux(o);
      return page({ titre: 'Offre 1', retour: ['Offres', 'rien'], contenu: ongletsOffre('offre', s.envoyee ? 'En attente' : 'Prête', '') + '<div id="panneau-offre"><div class="ohead"><a class="who carte-lien" data-go="choisir"><span>' + (o.client ? '<b>' + esc(o.client) + '</b>' : '<span class="manque-client">Choisir le client</span>') + '</span>' + svg('<circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/>', 'i loupe') + '</a><a class="t carte-lien" data-go="rien"><span><b>' + esc(o.titre) + '</b><small>Objet de l\'offre</small></span></a><span class="meta"><span class="status ' + (s.envoyee ? 'pret">Envoyée le ' + JOUR : 'relue">Prête') + '</span></span></div>' + rangees(o) + detailTotaux(o) + '</div>',
        actions: '<div class="actionbar" id="actions-offre"><a class="btn ajout" data-go="non-simule">' + IC.plus + 'Ligne</a>' + boutonTotal('generer', 'Générer l\'offre', t.ttc) + '</div>', menu: 'offres', menuPcSeul: true, snack: s.snack });
    }
    function vide() {
      return page({ titre: s.suite ? 'Pour qui est cette offre ?' : 'Client de l\'offre', retour: ['Offre', 'vers-offre'], contenu: '', actions: '<div class="actionbar"><a class="btn" data-go="fiche">' + svg('<path d="M12 5v14M5 12h14"/>') + 'Nouveau client</a></div>' });
    }
    function fiche() {
      return page({ titre: PRO && s.suite ? 'Pour qui est cette offre ?' : 'Nouveau client', retour: ['Offre', 'vers-offre'], snack: s.snack,
        contenu: (PRO ? '<p class="mq-note">Votre carnet de clients est vide : créez la première fiche. Elle servira aussi aux offres suivantes.</p>' : '') +
          '<form id="client"><div class="champ"><label for="nom">Nom</label><input id="nom" value="' + esc(s.nom) + '" data-champ="nom" autocomplete="off"></div><fieldset class="adresse"><legend>Adresse</legend><div class="rue-numero"><div class="champ"><label for="rue">Rue</label><input id="rue"></div><div class="champ"><label for="num">N°</label><input id="num"></div></div>' +
          '<div class="npa-localite"><div class="champ"><label for="npa">NPA</label><input id="npa"></div><div class="champ"><label for="loc">Localité</label><input id="loc"></div></div></fieldset>' +
          '<div class="duo"><div class="champ"><label for="tel">Téléphone</label><input id="tel"></div><div class="champ"><label for="cou">Courriel</label><input id="cou"></div></div></form>',
        actions: '<div class="actionbar mq-large"><a class="btn" data-go="vers-offre">Annuler</a><button class="btn primary" type="button" data-go="enregistrer">' + (s.suite ? 'Enregistrer et voir le PDF' : (PRO ? 'Enregistrer' : 'Ajouter')) + '</button></div>' });
    }
    function apercu() {
      var barre;
      if (s.envoyee) { barre = '<div class="actionbar apres-envoi"><a class="btn grand" data-go="vers-offre">Modifier</a><a class="btn grand" data-go="non-simule">Facturer</a><a class="btn grand" data-go="partager">' + IC.envoi + 'Renvoyer</a><a class="btn primary grand" data-go="vers-offre">Retour aux offres</a></div>'; }
      else if (PRO) { barre = '<div class="actionbar apres-envoi"><a class="btn grand" data-go="vers-offre">Modifier</a><a class="btn grand" data-go="non-simule">Facturer</a><a class="btn primary grand" data-go="partager">' + IC.envoi + 'Partager le PDF</a></div>'; }
      else { barre = '<div class="actionbar"><a class="btn grand" data-go="vers-offre">Modifier</a><a class="btn grand" data-go="non-simule">Facturer</a><a class="btn primary grand" data-go="partager">' + IC.envoi + 'Envoyer</a></div>'; }
      return page({ titre: 'Offre 1 · PDF', retour: ['Offre', 'vers-offre'], ecran: ' apercu-pdf', contenu: '<div class="pdf-zone"><div class="pdf-pages">' + papier(o) + '<p class="pdf-attente">Pincer pour agrandir</p></div></div>', actions: barre, snack: s.snack, dessus: s.partage ? partage('Offre-1.pdf') : '' });
    }
    s.rendre = function () { return { offre: offre, vide: vide, fiche: fiche, apercu: apercu }[s.ecran](); };
    s.on = {
      'vers-offre': function () { s.ecran = 'offre'; },
      /* « Générer l'offre » sans client : la fiche mène au PDF. La carte du client : la fiche ramène à l'offre. */
      generer: function () { s.suite = !o.client; s.ecran = o.client ? 'apercu' : (PRO ? 'fiche' : 'vide'); },
      choisir: function () { if (o.client) { s.snack = ['Dans l\'application, la liste des clients s\'ouvre ici.']; return; } s.suite = false; s.ecran = PRO ? 'fiche' : 'vide'; },
      fiche: function () { s.ecran = 'fiche'; },
      enregistrer: function () { if (!s.nom.trim()) { s.snack = ['La fiche n\'est pas créée : indiquez le nom.']; return; } o.client = s.nom.trim(); o.adresse = []; s.ecran = s.suite ? 'apercu' : 'offre'; if (!s.suite) { s.snack = ['Client enregistré. L\'offre attend « Générer l\'offre ».']; } },
      partager: function () { s.partage = true; },
      'partage-fait': function () { s.partage = false; s.envoyee = true; s.snack = ['Offre notée envoyée le ' + JOUR, 'pas-envoyee', 'Je ne l\'ai pas envoyée']; },
      'partage-annule': function () { s.partage = false; s.snack = ['Partage annulé : rien n\'est noté.']; },
      'pas-envoyee': function () { s.envoyee = false; }
    };
    s.champ = function (nom, v) { if (nom === 'nom') { s.nom = v; } };
    return s;
  };

  /* 5. Mes offres vides sur PC : aujourd'hui, la proposition de l'audit, la même sans doublon */
  P.vide = function () {
    var s = { dessus: false, snack: null };
    s.rendre = function () {
      var c = '<p class="muted ent">Peinture Essai</p><p class="compteur">0 offre ce mois</p>';
      if (VARIANTE === 'auj') {
        c += '<div class="vp-bandeau"><b>12 produits attendent votre prix</b><span>Deux minutes. Un prix par produit, et vous retirez ce que vous ne faites pas.</span><div class="vp-bandeau-gestes"><a class="btn primary" data-go="non-simule">Mettre mes prix</a><form><button class="btn" type="button" data-go="non-simule">Plus tard</button></form></div></div>' +
          '<div class="cat liste"><h5>Offres</h5><span>0</span></div><p class="vide">Aucune offre pour l\'instant. Le micro, en bas, enregistre la visite ; la flèche importe un fichier.</p>';
      } else if (VARIANTE === 'audit') {
        c += '<div class="mq-depart mq-depart-pc"><h2>Votre première offre</h2><p>Décrivez les travaux comme à un collègue : Dicta en fait une offre chiffrée.</p><a class="btn primary" data-go="micro">' + IC.micro + 'Dicter une offre</a><a class="btn" data-go="importer">' + IC.importer + 'Importer un audio</a></div>';
      } else {
        c += '<div class="mq-depart mq-depart-pc"><h2>Votre première offre</h2><p>Cliquez sur « Dicter une offre », à gauche, et décrivez les travaux comme à un collègue : Dicta en fait une offre chiffrée. « Importer un fichier » reprend un audio déjà enregistré.</p></div>';
      }
      return page({ titre: 'Mes offres', ecran: ' gris avec-rond', restantes: 5, contenu: c, menu: 'offres', snack: s.snack, dessus: s.dessus ? dictee() : '' });
    };
    s.on = { micro: function () { s.dessus = true; }, fermer: function () { s.dessus = false; }, importer: function () { s.snack = ['Dans l\'application, le choix du fichier audio s\'ouvre ici.']; } };
    return s;
  };

  /* 6. Réglages */
  P.reglages = function () {
    var D = { entreprise: '<path d="M4 21V5l8-2v18M12 8h8v13M4 21h16M8 8h.01M8 12h.01M8 16h.01M16 12h.01M16 16h.01"/>', marque: '<path d="M12 3a9 9 0 1 0 0 18c1.1 0 1.6-.9 1.2-1.8-.5-1-.1-2.2 1.1-2.2H17a4 4 0 0 0 4-4c0-5.5-4-10-9-10z"/><circle cx="7.5" cy="11" r="1"/><circle cx="10.5" cy="7.5" r="1"/><circle cx="15" cy="8" r="1"/>', phrases: '<path d="M4 6h16M4 12h10M4 18h13"/>', conditions: '<path d="M7 3h7l5 5v13H7z"/><path d="M14 3v5h5M10 13h6M10 17h6"/>', tva: '<path d="M19 5 5 19"/><circle cx="7" cy="7" r="2.5"/><circle cx="17" cy="17" r="2.5"/>', courriels: '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/>', passe: '<rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/>' };
    var s = { ecran: 'sommaire', tva: 0, courriels: [true, true, true], iban: '', saisi: '', refus: false, snack: null, vise: null };
    /* IBAN suisse ou liechtensteinois (le seul admis sur une QR-facture) : 21 caractères, contrôle modulo 97. */
    function ibanJuste(v) {
      var t = v.replace(/\s+/g, '').toUpperCase(), r = 0, i, c;
      if (!/^(CH|LI)\d{2}[0-9A-Z]{17}$/.test(t)) { return false; }
      t = t.slice(4) + t.slice(0, 4);
      for (i = 0; i < t.length; i++) { c = t.charCodeAt(i); c = c >= 65 ? String(c - 55) : t[i]; r = +(String(r) + c) % 97; }
      return r === 1;
    }
    function rub(cle, titre, resume, manque, go) { return '<a class="rubrique" data-go="' + (go || 'non-simule') + '"><span class="ic"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + D[cle] + '</svg></span><span class="corps"><b>' + titre + (manque ? ' <span class="badge manque">à compléter</span>' : '') + '</b><small>' + resume + '</small></span><span class="fl" aria-hidden="true">›</span></a>'; }
    function sommaire() {
      var R = { e: rub('entreprise', 'Mon entreprise', 'Peinture Essai · ' + (s.iban ? 'IBAN renseigné' : 'IBAN manque'), !s.iban, 'iban'), m: rub('marque', 'Ma marque', 'Sans logo · modèle Sobre'), p: rub('phrases', 'Phrases du document', 'Dans Lettre seulement'), c: rub('conditions', 'Conditions de l\'offre', 'Valable 30 jours · à 30 jours'),
        t: rub('tva', 'TVA et arrondi', (s.tva ? '8,1 %' : 'Non assujetti') + ' · arrondi aux 5 centimes', false, 'tva'), k: rub('courriels', 'Courriels', 'Être prévenu quand une offre est prête', false, 'courriels'), w: rub('passe', 'Mot de passe', 'Changer le mot de passe') };
      var c;
      if (PRO) {
        c = '<div class="mq-etats"><p class="mq-etat ok">' + IC.coche + '<span>Prêt à créer des offres</span></p>' + (s.iban ? '<p class="mq-etat ok">' + IC.coche + '<span>Prêt à facturer</span></p>' : '<a class="mq-etat warn" data-go="iban">' + IC.alerte + '<span>Pour facturer, ajoutez votre IBAN</span><span aria-hidden="true">›</span></a>') + '</div>' +
          '<h2 class="mq-groupe">Entreprise</h2>' + R.e + R.t + '<h2 class="mq-groupe">Documents</h2>' + R.m + R.p + R.c + '<h2 class="mq-groupe">Compte</h2>' + R.k + R.w;
      } else {
        c = '<p class="etat-reglages"><span class="points" aria-hidden="true"><i' + (s.iban ? ' class="ok"' : '') + '></i><i class="ok"></i><i class="ok"></i><i class="ok"></i><i class="ok"></i></span><span>' + (s.iban ? 5 : 4) + ' rubriques sur 5 complètes</span></p>' + R.e + R.m + R.p + R.c + R.t + R.k + R.w;
      }
      return page({ titre: 'Réglages', ecran: ' gris avec-rond', restantes: 3, contenu: c, menu: 'reglages', snack: s.snack });
    }
    function entreprise() {
      return page({ titre: 'Mon entreprise', retour: ['Réglages', 'sommaire'], ecran: ' gris', restantes: 3, menu: 'reglages', snack: s.snack,
        contenu: '<form><div class="card"><div class="champ"><label for="ent">Nom</label><input id="ent" value="Peinture Essai"></div><div class="champ"><label for="adr">Adresse</label><input id="adr" value="Rue de la Démonstration 12, 2800 Delémont"></div></div>' +
          '<div class="card"><div class="champ"><label for="iban">IBAN' + (s.iban ? '' : ' <span class="badge manque">à compléter</span>') + '</label><input id="iban" value="' + esc(s.saisi) + '" placeholder="CH93 0076 2011 6238 5295 7" data-champ="iban" autocomplete="off"' + (s.refus ? ' class="manque" aria-invalid="true"' : '') + '>' + (s.refus ? '<span class="mq-refus" role="alert">Cet IBAN ne passe pas le contrôle : il manque un caractère ou un chiffre est faux. Il n\'est pas enregistré.</span>' : '') + '<span class="muted petit">Il figure sur vos factures, avec le code QR. IBAN suisse ou du Liechtenstein, 21 caractères.</span></div></div></form>' });
    }
    function tva() {
      function r(v, t, d) { return '<label class="radio"><input type="radio" name="tva" value="' + v + '" data-champ="tva"' + (s.tva === v ? ' checked' : '') + '><span>' + t + '<small>' + d + '</small></span></label>'; }
      return page({ titre: 'TVA et arrondi', retour: ['Réglages', 'sommaire'], ecran: ' gris', restantes: 3, menu: 'reglages', snack: s.snack,
        contenu: '<form><div class="card"><fieldset class="groupe"><legend>TVA de l\'entreprise</legend>' + r(8.1, '8,1 %, taux normal', 'La plupart des travaux et des fournitures.') + r(2.6, '2,6 %, taux réduit', 'Denrées alimentaires, livres, médicaments, plantes.') + r(3.8, '3,8 %, hébergement', 'Nuitées avec petit déjeuner.') + r(0, 'Non assujetti', 'Moins de 100 000 francs de chiffre d\'affaires par an : l\'offre ne porte pas de TVA.') +
          '<span class="muted petit">Une prestation à un autre taux se règle sur sa ligne, ou sur son produit dans le catalogue.</span></fieldset><fieldset class="groupe"><legend>Arrondi</legend><label class="check"><input type="checkbox" checked data-champ="arrondi"><span>Arrondir le total aux 5 centimes<small>L\'écart s\'affiche sur la ligne « Arrondi ».</small></span></label></fieldset>' +
          '<p class="muted petit">' + (PRO ? '<b>Vaut pour vos prochaines offres.</b> Un PDF déjà créé ne change plus ; pour l\'actualiser, ouvrez l\'offre et créez une révision.' : 'Changer la TVA ou l\'arrondi change aussi le total des offres déjà faites.') + '</p></div></form>' });
    }
    function courriels() {
      var T = ['Me prévenir par courriel quand une offre est prête', 'Me prévenir par courriel quand une dictée n\'a pas pu être traitée', 'Le lundi et le mercredi, mes offres à relancer'];
      function c(i) { return '<label class="check"><input type="checkbox" data-champ="courriel-' + i + '"' + (s.courriels[i] ? ' checked' : '') + '><span>' + T[i] + '</span></label>'; }
      return page({ titre: 'Courriels', retour: ['Réglages', 'sommaire'], restantes: 3, menu: 'reglages', snack: s.snack,
        contenu: '<form id="courriels">' + c(0) + c(1) + '<p class="muted">Seulement si vous n\'êtes pas sur l\'écran d\'attente : application fermée ou téléphone en veille. Si vous attendez à l\'écran, il vous montre le résultat et aucun courriel ne part.</p>' + c(2) + '</form>',
        actions: PRO ? '' : '<div class="actionbar"><button class="btn primary" type="button" data-go="enregistrer">Enregistrer</button></div>' });
    }
    s.rendre = function () { return { sommaire: sommaire, tva: tva, courriels: courriels, entreprise: entreprise }[s.ecran](); };
    s.on = {
      sommaire: function () { s.ecran = 'sommaire'; }, tva: function () { s.ecran = 'tva'; }, courriels: function () { s.ecran = 'courriels'; }, 'menu-reglages': function () { s.ecran = 'sommaire'; },
      iban: function () { s.ecran = 'entreprise'; s.vise = 'iban'; },
      enregistrer: function () { s.snack = ['Réglages enregistrés.']; }
    };
    s.champ = function (nom, v, el) {
      if (nom === 'tva') { s.tva = nb(v); s.snack = ['Modification sauvegardée']; }
      if (nom === 'arrondi') { s.snack = ['Modification sauvegardée']; }
      if (nom === 'iban') {
        s.saisi = v.trim();
        if (!s.saisi) { s.iban = ''; s.refus = false; }
        else if (ibanJuste(s.saisi)) { s.iban = s.saisi.replace(/\s+/g, '').toUpperCase().replace(/(.{4})/g, '$1 ').trim(); s.saisi = s.iban; s.refus = false; s.snack = ['Modification sauvegardée']; }
        else { s.iban = ''; s.refus = true; s.vise = 'iban'; }
      }
      var m = nom.match(/^courriel-(\d)$/); if (m) { s.courriels[+m[1]] = el.checked; s.snack = PRO ? ['Modification sauvegardée'] : null; }
    };
    return s;
  };

  /* ---------- moteur ---------- */
  var S = (P[PARCOURS] || P.envoi)();
  function dessiner() {
    var haut = document.querySelector('.screen'), y = haut ? window.scrollY : 0;
    document.body.innerHTML = S.rendre();
    S.snack = null;
    if (S.vise) {
      var c = S.vise === 'prix' ? document.querySelector('[data-vif]') : (S.vise.indexOf('champ-') === 0 ? document.querySelector('[data-champ="' + S.vise.slice(6) + '"]') : document.getElementById(S.vise));
      if (c) { c.scrollIntoView({ block: 'center' }); if (c.matches('input')) { c.focus(); c.select(); } }
      S.vise = null;
    } else { window.scrollTo(0, y); }
    if (S.apres) { S.apres(); }
  }
  function jouer(nom, el) {
    if (nom === 'rien') { return false; }
    if (nom === 'non-simule') { S.snack = ['Ce geste existe dans l\'application ; le prototype ne le joue pas.']; }
    else if (S.on[nom]) { S.on[nom](el); }
    else if (!(S.dyn && S.dyn(nom))) { return false; }
    return true;
  }
  /* Un champ tapé puis un bouton cliqué : le champ s'enregistre au moment où le doigt se pose, l'écran se redessine
     et le clic tombait dans le vide (il fallait cliquer deux fois). Le bouton visé se joue donc avec le champ. */
  var vise = null, avale = false;
  document.addEventListener('pointerdown', function (e) { var el = e.target.closest('[data-go]'); vise = el ? el.dataset.go : null; avale = false; }, true);
  document.addEventListener('click', function (e) {
    var el = e.target.closest('[data-go]');
    vise = null;
    if (avale) { avale = false; e.preventDefault(); return; }
    if (!el) { if (e.target.closest('a[href]')) { e.preventDefault(); } return; }
    e.preventDefault();
    if (jouer(el.dataset.go, el)) { dessiner(); }
  });
  document.addEventListener('change', function (e) {
    var el = e.target.closest('[data-champ]');
    if (!el || !S.champ) { return; }
    S.champ(el.dataset.champ, el.value, el);
    dessiner();
    /* Le bouton visé ne se joue que s'il existe encore : « Voir le PDF » devenu « Créer une révision » attend un vrai clic. */
    if (vise) { if (document.querySelector('[data-go="' + vise + '"]') && jouer(vise, null)) { dessiner(); } vise = null; avale = true; }
  });
  document.addEventListener('submit', function (e) { e.preventDefault(); });
  dessiner();
})();
