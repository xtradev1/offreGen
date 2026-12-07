/* Prototype cliquable des trois parcours (versions du PDF, relecture, ajout d'une ligne), audit du 5 décembre 2026.
   Rien n'est enregistré : chaque cadre est une simulation. Adresse : ecran-trois.html#<parcours>/<variante>,
   variante « auj » (comme aujourd'hui) ou « pro » (proposé). Le balisage reprend les gabarits Twig de l'application
   (base, _lignes, relecture, ajout, ligne, _feuille) ; les classes « mq- » sont les ajouts du prototype
   (proto.css et trois.css). Les outils du haut du fichier viennent de proto.js, sans changement. */
(function () {
  'use strict';
  var H = location.hash.slice(1).split('/'), PARCOURS = H[0] || 'versions', PRO = (H[1] || 'pro') !== 'auj';
  var JOUR = '05.12.2026';

  /* ---------- outils (repris de proto.js) ---------- */
  function mt(f) { var s = (Math.round(f * 100) / 100).toFixed(2).split('.'); return s[0].replace(/\B(?=(\d{3})+(?!\d))/g, '’') + '.' + s[1]; }
  function chf(f) { return 'CHF ' + mt(f); }
  function court(f) { return 'CHF ' + (Math.round(f) === f ? String(f) : mt(f)); }
  function nb(v) { var n = parseFloat(String(v).replace(',', '.')); return isNaN(n) ? 0 : n; }
  function esc(s) { return String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/"/g, '&quot;'); }
  function taux(t) { return t ? 'TVA ' + String(t).replace('.', ',') + ' %' : 'Non assujetti'; }
  function etroit() { return window.innerWidth < 1024; }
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
    croix: svg('<path d="M6 6l12 12M18 6 6 18"/>'),
    fiche: svg('<rect x="4" y="4" width="16" height="16" rx="2"/><path d="M12 8v8M8 12h8"/>')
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
      '<button class="micro-central" type="button" aria-label="Dicter une offre" data-go="non-simule"><span>' + IC.micro + '</span><b class="pc-seul">Dicter une offre</b></button>' +
      a('factures', '<path d="M6 3h12v18l-3-2-3 2-3-2-3 2z"/><path d="M9 8h6M9 12h6M9 16h3"/>', 'Factures') +
      a('catalogue', '<path d="M21 8 12 3 3 8v8l9 5 9-5z"/><path d="m3 8 9 5 9-5M12 13v8"/>', 'Catalogue', 'pc-seul') +
      a('reglages', '<path d="M4 6h9M17 6h3M4 12h3M11 12h9M4 18h11M19 18h1"/><circle cx="15" cy="6" r="2"/><circle cx="9" cy="12" r="2"/><circle cx="17" cy="18" r="2"/>', 'Réglages', 'pc-seul', 'menu-reglages') +
      '<a class="mobile-seul"' + (actif === 'reglages' ? ' aria-current="page"' : '') + ' data-go="menu-reglages"><svg class="i" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><circle cx="5" cy="12" r="2"/><circle cx="12" cy="12" r="2"/><circle cx="19" cy="12" r="2"/></svg>Plus</a>' +
      '<a class="pc-seul importer" data-go="non-simule">' + IC.importer + 'Importer un fichier</a>' +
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

  function totaux(o) {
    var ht = 0; o.lignes.forEach(function (l) { ht += nb(l.q) * nb(l.p); });
    var tva = Math.round(ht * o.tva) / 100, brut = ht + tva, ttc = o.tva ? Math.round(brut * 20) / 20 : brut;
    return { ht: ht, tva: tva, arrondi: ttc - brut, ttc: ttc };
  }
  function copie(o) { return JSON.parse(JSON.stringify(o)); }
  function echeance(o) { return o.validite === 15 ? '20.12.2026' : '04.01.2027'; }

  function papier(o) {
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
      '<h3>Offre n° ' + o.numero + (o.rev ? ', révision ' + o.rev : '') + '</h3><p class="objet">' + esc(o.titre) + '</p>' +
      (o.rev ? '<p class="rev">Remplace l\'offre n° ' + o.numero + ' du ' + JOUR + '.</p>' : '') +
      '<div class="infos"><span><small>Date</small>' + JOUR + '</span><span><small>Valable jusqu\'au</small>' + echeance(o) + '</span><span><small>Votre contact</small>Camille Test</span></div>' +
      '<table><thead><tr><th>Désignation</th><th>Quantité</th><th>Prix unit.</th><th>Montant</th></tr></thead><tbody>' + corps + '</tbody></table>' +
      '<div class="tot">' + tot + '</div>' +
      '<div class="cond"><small>Conditions</small>Paiement : à 30 jours dès la fin des travaux.<br>Offre valable jusqu\'au ' + echeance(o) + '. Prix en francs suisses' + (o.tva ? ', TVA comprise dans le total' : '') + '.</div>' +
      '<div class="pied"><span>Peinture Essai</span><span>Page 1 / 1</span></div></div></div>';
  }

  /* Les rangées de l'éditeur (_rangee.html.twig). notes(l) rend ce qui s'écrit sous la ligne ; nom(l) l'action du nom. */
  function rangees(o, notes, nom) {
    var h = '<div class="rows une" id="lignes">', cat = null;
    o.lignes.forEach(function (l) {
      if (l.cat !== cat) { cat = l.cat; h += '<div class="cat"><h5>' + cat + '</h5><span class="ch">Qté</span><span class="ch">Prix</span><span class="ch">Total</span><span></span></div>'; }
      var manque = !nb(l.p), cl = manque ? ' miss' : (l.verifier ? ' flag' : '');
      h += '<div class="row' + cl + (l.eclair ? ' mq-eclair' : '') + '" id="l' + l.id + '">' +
        '<a class="nm" data-go="' + (nom ? nom(l) : 'rien') + '">' + esc(l.nom) + '</a>' +
        '<form class="q"><input class="saisie" value="' + l.q + '" inputmode="decimal" data-champ="q-' + l.id + '" aria-label="Quantité"><span class="u">' + l.u + '</span></form>' +
        '<form class="p"><input class="saisie' + (manque ? ' manque' : '') + '" value="' + (manque ? '' : l.p) + '" placeholder="Prix" inputmode="decimal" data-champ="p-' + l.id + '" aria-label="Prix"></form>' +
        '<div class="tt">' + (manque ? '' : mt(nb(l.q) * nb(l.p))) + '</div>' +
        '<form><button class="del" type="button" data-go="non-simule" aria-label="Supprimer">' + IC.poubelle + '</button></form>' +
        (notes ? notes(l) : '') + (manque ? '<div class="note bad"><span>Prix manquant</span></div>' : '') + '</div>';
      l.eclair = false;
    });
    return h + '</div>';
  }
  function ok(action, texte) { return '<button class="okbtn" type="button" data-go="' + action + '"><span>' + texte + '</span></button>'; }
  function detailTotaux(o) {
    var t = totaux(o);
    return '<div class="totals" id="totaux"><div class="r"><span>Sous-total' + (o.tva ? ' HT' : '') + '</span><span>' + chf(t.ht) + '</span></div><a class="lien plus" data-go="non-simule">+ Rabais</a>' +
      (o.tva ? '<div class="r"><span>TVA ' + String(o.tva).replace('.', ',') + ' %</span><span>' + chf(t.tva) + '</span></div>' : '') + '</div>';
  }
  function tete(o, etat, quand) {
    return '<div class="ohead"><a class="who carte-lien" data-go="rien"><span><b>' + esc(o.client) + '</b><small>' + o.adresse.join(', ') + '</small></span>' + svg('<circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/>', 'i loupe') + '</a>' +
      '<a class="t carte-lien" data-go="rien"><span><b>' + esc(o.titre) + '</b><small>Objet de l\'offre</small></span></a>' +
      '<span class="meta"><span class="status ' + etat[0] + '">' + etat[1] + '</span><span class="muted">' + (quand || 'Créée le ' + JOUR + ' 13:58') + '</span></span></div>';
  }
  function ongletsOffre(actif, pastille) {
    return '<div class="onglets-colles" id="onglets-offre"><nav class="onglets-offre" aria-label="Offre ou suivi">' +
      '<a data-go="onglet-offre"' + (actif === 'offre' ? ' aria-current="page"' : '') + '>Offre</a>' +
      '<a data-go="onglet-suivi"' + (actif === 'suivi' ? ' aria-current="page"' : '') + '>Suivi<small class="etat-onglet">' + pastille + '</small></a></nav></div>';
  }
  function boutonTotal(action, libelle, sous, coche) {
    return '<a class="btn primary grand" data-go="' + action + '">' + (coche ? IC.juste : '') + '<span class="libelle-total"><span>' + libelle + '</span><small data-total-bouton>' + sous + '</small></span>' + (coche ? '' : IC.chevron) + '</a>';
  }
  function colonne(o, etat, montant) {
    return '<aside class="colonne-liste" aria-label="Offres en cours"><form class="search" role="search"><div class="box">' + IC.loupe + '<input type="search" placeholder="Chercher une offre, un client"></div></form>' +
      '<div id="liste-pc"><div class="bloc-offres"><div class="cat liste"><h5>Nouvelles</h5><span>1</span></div></div>' +
      '<a class="lcard" aria-current="page" data-go="menu-offres"><span class="l1"><b>' + esc(o.titre) + '</b><span class="montant">' + mt(montant === undefined ? totaux(o).ttc : montant) + '</span></span><small>' + esc(o.client) + ' · ' + etat + '</small></a></div></aside>';
  }
  function telech(nom, detail) { return '<div class="mq-telech" role="status">' + svg('<path d="M12 4v12M7 11l5 5 5-5M5 20h14"/>', null) + '<span>' + nom + '<small>' + detail + '</small></span></div>'; }
  function partage(nom, detail) {
    function ap(c, s, n) { return '<button type="button" data-go="partage-fait"><i style="background:' + c + '">' + s + '</i>' + n + '</button>'; }
    return '<div class="mq-partage"><div><p>' + nom + '<small>' + detail + '</small></p><div class="applis">' + ap('#1E88E5', '✉', 'Mail') + ap('#25D366', '✆', 'WhatsApp') + ap('#34C759', '✎', 'Messages') + '</div><button class="annuler" type="button" data-go="partage-annule">Annuler</button></div></div>';
  }
  /* La fenêtre qui monte par-dessus l'offre (_feuille.html.twig). */
  function feuille(titre, corps, pied) {
    return '<div class="feuille-fond ouvert" data-fond="fermer-feuille"><div class="feuille cadre" role="dialog" aria-modal="true" aria-labelledby="titre-fiche"><div class="poignee" aria-hidden="true"></div>' +
      '<div class="sh-h"><h2 id="titre-fiche">' + titre + '</h2><button class="x" type="button" data-go="fermer-feuille" aria-label="Fermer">' + IC.croix + '</button></div>' +
      '<div class="sh-corps" id="sh-corps">' + corps + '</div><div class="sh-pied" id="sh-pied">' + (pied || '') + '</div></div></div>';
  }
  function champ(id, libelle, valeur, plus, erreur) {
    return '<div class="champ"><label for="' + id + '">' + libelle + '</label><input id="' + id + '" value="' + esc(valeur) + '" data-saisie="' + id + '" autocomplete="off"' + (plus || '') + (erreur ? ' aria-invalid="true"' : '') + '>' + (erreur ? '<span class="err">' + erreur + '</span>' : '') + '</div>';
  }
  var UNITES = ['forfait', 'h', 'm²', 'm', 'pce'];
  function choixUnite(id, valeur) { return '<div class="champ"><label for="' + id + '">Unité</label><select id="' + id + '" data-saisie="' + id + '">' + UNITES.map(function (u) { return '<option' + (u === valeur ? ' selected' : '') + '>' + u + '</option>'; }).join('') + '</select></div>'; }

  /* ---------- les parcours ---------- */
  var P = {};

  /* 1. Les versions du PDF : l'offre n° 2, déjà téléchargée à CHF 180.00, puis les réglages changent. */
  P.versions = function () {
    var o = { numero: 2, titre: 'Travaux sur une porte dans une entrée', client: 'Client Test Salon', adresse: ['Rue de la Maquette 4', '2800 Delémont'], tva: 0, validite: 30, rev: '',
      lignes: [{ id: 1, cat: 'Entrée', nom: 'Ponçage de la porte', q: 3, u: 'h', p: 60 }] };
    var s = { ecran: 'offre', onglet: 'offre', o: o, regl: { tva: 0, validite: 30 }, sorti: { o: copie(o), quand: JOUR + ' à 14:12', envoyee: '' }, anciennes: [], vue: null,
      dialogue: false, bulle: null, partage: false, envoyeeAuj: false, snack: null, hist: [['Offre créée par dictée', JOUR + ' 13:58']] };
    if (PRO) { s.hist.push(['PDF téléchargé (CHF 180.00)', JOUR + ' 14:12']); }
    function lettre() { return String.fromCharCode(66 + s.anciennes.length); }
    function nomPdf(x) { return 'Offre-' + x.numero + (x.rev ? '-rev-' + x.rev : '') + '.pdf'; }
    function nomVersion(x) { return x.rev ? 'Révision ' + x.rev : 'Offre n° ' + x.numero + ' du ' + JOUR; }
    function lignesChangees() {
      if (!s.sorti) { return []; }
      var r = [];
      s.o.lignes.forEach(function (l) {
        var a = s.sorti.o.lignes.filter(function (x) { return x.id === l.id; })[0], p = [];
        if (!a) { return; }
        if (nb(a.q) !== nb(l.q)) { p.push(a.q + ' ' + a.u + ' devient ' + l.q + ' ' + l.u); }
        if (nb(a.p) !== nb(l.p)) { p.push(mt(nb(a.p)) + ' devient ' + mt(nb(l.p)) + ' par ' + l.u); }
        if (p.length) { r.push('<b>' + esc(l.nom) + '</b> : ' + p.join(', ')); }
      });
      return r;
    }
    function reglChange() { return s.sorti && (s.regl.tva !== s.o.tva || s.regl.validite !== s.o.validite); }
    function enAttente() { return PRO && s.sorti && (reglChange() || lignesChangees().length > 0); }
    function revision() { var r = copie(s.o); r.tva = s.regl.tva; r.validite = s.regl.validite; r.rev = lettre(); return r; }
    function exporter(heure) { if (!s.sorti) { s.sorti = { o: copie(s.o), quand: JOUR + ' à ' + heure, envoyee: '' }; s.hist.push(['PDF créé' + (s.o.rev ? ' (révision ' + s.o.rev + ')' : '') + ' (' + chf(totaux(s.o).ttc) + ')', JOUR + ' ' + heure]); } }
    function vivant() { if (!PRO) { s.o.tva = s.regl.tva; s.o.validite = s.regl.validite; } }

    function apercu() {
      var doc, info = '', barre, v = s.vue !== null ? s.anciennes[s.vue] : null;
      function b(go, texte, cl) { return '<a class="btn grand' + (cl || '') + '" data-go="' + go + '">' + texte + '</a>'; }
      if (!PRO) {
        doc = s.o;
        barre = '<div class="actionbar">' + b('vers-offre', 'Modifier') + b('non-simule', 'Facturer') + b('envoyer', IC.envoi + 'Envoyer', ' primary') + '</div>';
      } else if (v) {
        doc = v.o;
        info = '<p class="mq-question"><b>Fichier du ' + v.quand + '</b>, ' + chf(totaux(doc).ttc) + '. Remplacé par une révision, gardé tel qu\'il est sorti.</p>';
        barre = '<div class="actionbar">' + b('vers-suivi', 'Retour au suivi') + b('telecharger', IC.telecharger + 'Télécharger ce PDF', ' primary') + '</div>';
      } else if (s.sorti) {
        doc = s.sorti.o;
        info = '<p class="mq-question"><b>Fichier du ' + s.sorti.quand + '</b>, ' + chf(totaux(doc).ttc) + (s.sorti.envoyee ? ', envoyé au client' : '') + '. ' + (enAttente() ? 'Vos changements depuis n\'y figurent pas.' : 'Il ne changera plus.') + '</p>';
        barre = enAttente()
          ? '<div class="actionbar apres-envoi">' + b('vers-offre', 'Modifier') + b('telecharger', 'Télécharger') + b('envoyer', 'Envoyer') + b('reviser', 'Créer une révision', ' primary') + '</div>'
          : '<div class="actionbar apres-envoi">' + b('vers-offre', 'Modifier') + b('non-simule', 'Facturer') + b('telecharger', 'Télécharger') + b('envoyer', IC.envoi + (s.sorti.envoyee ? 'Renvoyer' : 'Envoyer'), ' primary') + '</div>';
      } else {
        doc = s.o;
        barre = '<div class="actionbar">' + b('vers-offre', 'Modifier') + b('non-simule', 'Facturer') + b('envoyer', IC.envoi + 'Envoyer', ' primary') + '</div>';
      }
      var dessus = s.bulle ? telech(s.bulle[0], s.bulle[1]) : (s.partage ? partage(nomPdf(doc), PRO ? 'Document PDF, ' + chf(totaux(doc).ttc) + ' · le partage du téléphone' : 'Document PDF · le partage du téléphone') : '');
      return page({ titre: 'Offre ' + doc.numero + (doc.rev ? ', révision ' + doc.rev : '') + ' · PDF', retour: v ? ['Suivi', 'vers-suivi'] : ['Offre', 'vers-offre'], ecran: ' apercu-pdf', restantes: 3,
        contenu: '<div class="pdf-zone"><div class="pdf-pages">' + papier(doc) + '<p class="pdf-attente">Pincer pour agrandir</p></div></div>', actions: info + barre, menu: 'offres', menuPcSeul: true, snack: s.snack, dessus: dessus });
    }

    function suivi() {
      var t = totaux(s.o), h = '<section class="suivi" id="suivi-offre"><div class="suivi-tete"><b>' + esc(s.o.titre) + '</b><span>' + esc(s.o.client) + ' · ' + chf(t.ttc) + '</span></div>';
      if (!PRO) {
        if (s.envoyeeAuj) { h += '<p class="suivi-etat"><span class="status pret">En attente</span><span>Envoyée le ' + JOUR + '. Relance conseillée dans 7 jours.</span></p><div class="suivi-gestes"><a class="btn grand" data-go="non-simule">Relancer</a><a class="btn grand accepter" data-go="non-simule">Acceptée</a><a class="btn grand" data-go="non-simule">Refusée</a></div>'; }
        else { h += '<p class="suivi-etat"><span class="status relue">Prête</span><span>Prête, pas encore envoyée.</span></p><p class="suivi-aide">Le suivi commence quand vous envoyez l\'offre depuis son PDF (« Générer l\'offre », puis « Envoyer »). Dicta vous rappelle ensuite de la relancer.</p><div class="suivi-gestes"><a class="btn grand" data-go="generer">Voir l\'offre</a></div>'; }
        return h + '</section>';
      }
      var transmise = s.sorti && s.sorti.envoyee ? s.sorti : s.anciennes.filter(function (a) { return a.envoyee; }).slice(-1)[0];
      if (s.sorti && s.sorti.envoyee) { h += '<p class="suivi-etat"><span class="status pret">En attente</span><span>Envoyée le ' + s.sorti.envoyee + '. Relance conseillée dans 7 jours.</span></p><div class="suivi-gestes"><a class="btn grand" data-go="non-simule">Relancer</a><a class="btn grand accepter" data-go="non-simule">Acceptée</a><a class="btn grand" data-go="non-simule">Refusée</a></div>'; }
      else if (transmise) { h += '<p class="suivi-etat"><span class="status relue">Prête</span><span>' + nomVersion(s.o) + ' pas encore envoyée.</span></p><p class="suivi-aide">Votre client a en main : ' + nomVersion(transmise.o) + ', ' + chf(totaux(transmise.o).ttc) + '.</p>'; }
      else { h += '<p class="suivi-etat"><span class="status relue">Prête</span><span>Prête, pas encore envoyée.</span></p><p class="suivi-aide">Le suivi commence quand vous envoyez l\'offre depuis son PDF. Dicta vous rappelle ensuite de la relancer.</p>'; }
      function version(x, etat, go, badge) {
        return '<div class="mq-version"><span><b>' + nomVersion(x) + (badge ? ' <span class="status pret">Transmise au client</span>' : '') + '</b><small>' + chf(totaux(x).ttc) + ' · valable jusqu\'au ' + echeance(x) + ' · ' + etat + '</small></span><a class="btn" data-go="' + go + '">Voir le PDF</a></div>';
      }
      h += '<h2 class="suivi-h">Versions</h2>';
      h += version(s.sorti ? s.sorti.o : s.o, s.sorti ? (s.sorti.envoyee ? 'envoyée le ' + s.sorti.envoyee : 'téléchargée le ' + s.sorti.quand) + (enAttente() ? ' · changements en attente' : '') : 'PDF pas encore créé', 'generer', s.sorti && !!s.sorti.envoyee);
      s.anciennes.slice().reverse().forEach(function (a, i) {
        h += version(a.o, (a.envoyee ? 'envoyée le ' + a.envoyee : 'téléchargée le ' + a.quand) + ' · remplacée', 'voir-' + (s.anciennes.length - 1 - i), !!a.envoyee);
      });
      h += '<h2 class="suivi-h">Historique</h2><ol class="historique">' + s.hist.slice().reverse().map(function (x) { return '<li><span>' + x[0] + '</span><time>' + x[1] + '</time></li>'; }).join('') + '</ol>';
      return h + '</section>';
    }

    function dialogue() {
      var a = s.sorti.o, r = revision(), ta = totaux(a).ttc, tr = totaux(r).ttc, ecart = tr - ta, L = lignesChangees();
      function rang(titre, avant, apres, plus) { return '<tr' + (avant === apres ? '' : ' class="change"') + '><th scope="row">' + titre + '</th><td>' + avant + '</td><td>' + apres + (plus ? '<small>' + plus + '</small>' : '') + '</td></tr>'; }
      return '<div class="avertissement-envoi"><div class="avertissement-carte mq-revision" role="alertdialog" aria-modal="true"><h2>Créer la révision ' + r.rev + ' de l\'offre ' + a.numero + ' ?</h2>' +
        '<table class="mq-change"><thead><tr><td></td><th scope="col">PDF du ' + JOUR + '</th><th scope="col">Révision ' + r.rev + '</th></tr></thead><tbody>' +
        rang('Montant', chf(ta), chf(tr), Math.abs(ecart) > .001 ? (ecart > 0 ? '+ ' : '− ') + chf(Math.abs(ecart)) : '') +
        rang('Échéance', echeance(a), echeance(r)) + rang('TVA', taux(a.tva).replace('TVA ', ''), taux(r.tva).replace('TVA ', '')) + '</tbody></table>' +
        '<p class="mq-lignes"><span>Lignes</span>' + (L.length ? L.join('<br>') : 'Aucune ligne modifiée.') + '</p>' +
        '<p class="muted">Le PDF du ' + JOUR + ' reste téléchargeable à l\'identique dans le suivi.</p>' +
        '<a class="btn primary" data-go="reviser-oui">Créer la révision ' + r.rev + '</a><button class="btn" type="button" data-go="fermer">Pas maintenant</button></div></div>';
    }

    function offre() {
      var t = totaux(s.o), corps, bandeau = '', principal, envoyee = PRO ? (s.sorti && s.sorti.envoyee) : s.envoyeeAuj;
      var pastille = envoyee ? 'En attente' : 'Prête';
      if (s.onglet === 'suivi') { corps = suivi(); }
      else { corps = '<div id="panneau-offre">' + tete(s.o, envoyee ? ['pret', 'Envoyée le ' + JOUR] : ['relue', 'Prête']) + rangees(s.o) + detailTotaux(s.o) + '</div>'; }
      if (enAttente()) {
        var quoi = [], L = lignesChangees();
        if (L.length) { quoi.push(L.length + ' ligne' + (L.length > 1 ? 's' : '')); }
        if (s.regl.tva !== s.o.tva) { quoi.push(taux(s.regl.tva)); }
        if (s.regl.validite !== s.o.validite) { quoi.push('validité ' + s.regl.validite + ' jours'); }
        bandeau = '<div class="bandeau-renvoi" role="status"><span>Changé depuis le PDF du ' + JOUR + ' : ' + quoi.join(', ') + '</span><a class="btn" data-go="reviser">Créer une révision</a></div>';
      }
      if (PRO && s.sorti) { principal = boutonTotal('generer', 'Voir le PDF', (enAttente() ? 'exporté à ' : '') + chf(totaux(s.sorti.o).ttc)); }
      else { principal = boutonTotal('generer', 'Générer l\'offre', chf(t.ttc)); }
      return page({ titre: 'Offre ' + s.o.numero + (s.o.rev ? ', révision ' + s.o.rev : ''), retour: ['Offres', 'rien'], ecran: s.onglet === 'suivi' ? ' en-suivi' : '', restantes: 3, contenu: ongletsOffre(s.onglet, pastille) + corps,
        actions: '<div class="totalbar" id="total-fixe"><span>Total' + (s.o.tva ? ' TTC' : '') + '</span><b>' + chf(t.ttc) + '</b></div>' + bandeau + '<div class="actionbar" id="actions-offre">' + (s.onglet === 'offre' ? '<a class="btn ajout" data-go="non-simule">' + IC.plus + 'Ligne</a>' : '') + principal + '</div>',
        menu: 'offres', colonne: colonne(s.o, envoyee ? 'Envoyée' : 'Prête', PRO && s.sorti ? totaux(s.sorti.o).ttc : undefined), snack: s.snack, dessus: s.dialogue ? dialogue() : '' });
    }

    function reglages() {
      function r(nom, v, actuel, t, d) { return '<label class="radio"><input type="radio" name="' + nom + '" value="' + v + '" data-champ="' + nom + '"' + (actuel === v ? ' checked' : '') + '><span>' + t + '<small>' + d + '</small></span></label>'; }
      return page({ titre: 'Réglages', retour: ['Offre', 'vers-offre'], ecran: ' gris', restantes: 3, menu: 'reglages', snack: s.snack,
        contenu: '<p class="mq-note">Le prototype réunit ici deux rubriques des réglages : « TVA et arrondi » et « Conditions de l\'offre ».</p><form id="reglages"><div class="card"><fieldset class="groupe"><legend>TVA de l\'entreprise</legend>' +
          r('tva', 8.1, s.regl.tva, '8,1 %, taux normal', 'La plupart des travaux et des fournitures.') + r('tva', 0, s.regl.tva, 'Non assujetti', 'Moins de 100 000 francs de chiffre d\'affaires par an : l\'offre ne porte pas de TVA.') + '</fieldset>' +
          '<fieldset class="groupe"><legend>Validité de l\'offre</legend>' + r('validite', 30, s.regl.validite, '30 jours', 'L\'offre vaut un mois dès sa date.') + r('validite', 15, s.regl.validite, '15 jours', 'Pour des prix de fournitures qui bougent.') + '</fieldset>' +
          '<p class="muted petit">' + (PRO ? '<b>Vaut pour vos prochaines offres.</b> Une offre déjà exportée garde son PDF et ses chiffres ; pour lui appliquer ces réglages, ouvrez-la et créez une révision.' : 'Changer la TVA ou l\'arrondi change aussi le total des offres déjà faites.') + '</p></div></form>' });
    }

    s.rendre = function () { vivant(); return s.ecran === 'apercu' ? apercu() : (s.ecran === 'reglages' ? reglages() : offre()); };
    s.on = {
      'vers-offre': function () { s.ecran = 'offre'; s.onglet = 'offre'; s.vue = null; s.bulle = null; },
      'vers-suivi': function () { s.ecran = 'offre'; s.onglet = 'suivi'; s.vue = null; s.bulle = null; },
      'menu-offres': function () { s.ecran = 'offre'; s.vue = null; s.bulle = null; },
      'menu-reglages': function () { s.ecran = 'reglages'; s.bulle = null; },
      'onglet-offre': function () { s.onglet = 'offre'; }, 'onglet-suivi': function () { s.onglet = 'suivi'; },
      generer: function () { s.ecran = 'apercu'; s.vue = null; s.bulle = null; },
      telecharger: function () {
        var v = s.vue !== null ? s.anciennes[s.vue] : null;
        if (v) { s.bulle = [nomPdf(v.o), 'Fichier du ' + v.quand + ', identique']; return; }
        exporter('14:40'); s.bulle = [nomPdf(s.sorti.o), 'Fichier du ' + s.sorti.quand + ', identique'];
      },
      envoyer: function () {
        if (etroit()) { s.partage = true; s.bulle = null; return; }
        if (PRO) { exporter('14:40'); s.bulle = [nomPdf(s.sorti.o), 'Fichier du ' + s.sorti.quand + ', identique']; }
        else { s.bulle = [nomPdf(s.o), 'Téléchargement terminé (le navigateur)']; }
      },
      'partage-fait': function () {
        s.partage = false;
        if (PRO) { exporter('14:40'); s.sorti.envoyee = JOUR + ' à 14:45'; s.hist.push(['Offre envoyée' + (s.sorti.o.rev ? ' (révision ' + s.sorti.o.rev + ')' : '') + ' (' + chf(totaux(s.sorti.o).ttc) + ')', JOUR + ' 14:45']); }
        else { s.envoyeeAuj = true; }
        s.snack = ['Offre notée envoyée le ' + JOUR];
      },
      'partage-annule': function () { s.partage = false; s.snack = ['Partage annulé : rien n\'est noté.']; },
      reviser: function () { s.dialogue = true; s.ecran = 'offre'; s.vue = null; s.bulle = null; },
      'reviser-oui': function () {
        var r = revision();
        s.anciennes.push(s.sorti); s.o = r; s.sorti = null; s.dialogue = false; s.ecran = 'apercu';
        s.hist.push(['Révision ' + r.rev + ' créée (' + chf(totaux(r).ttc) + ')', JOUR + ' 14:30']); s.snack = ['Révision ' + r.rev + ' créée. Le PDF du ' + JOUR + ' reste dans le suivi.'];
      },
      fermer: function () { s.dialogue = false; }
    };
    s.dyn = function (nom) { var m = nom.match(/^voir-(\d+)$/); if (!m) { return false; } s.vue = +m[1]; s.ecran = 'apercu'; s.bulle = null; return true; };
    s.champ = function (nom, v) {
      if (nom === 'tva' || nom === 'validite') { s.regl[nom] = nb(v); s.snack = ['Modification sauvegardée']; return; }
      var m = nom.split('-'), l = s.o.lignes.filter(function (x) { return x.id === +m[1]; })[0];
      if (l) { l[m[0]] = nb(v); }
    };
    return s;
  };

  /* 2. La relecture : la carte reprend les valeurs dictées en un geste, et « Corriger » revient à la carte suivante. */
  P.relire = function () {
    var o = { numero: 1, titre: 'Travaux de peinture, salon', client: 'Client Test Salon', adresse: ['Rue de la Maquette 4', '2800 Delémont'], tva: 0, validite: 30, rev: '', lignes: [
      { id: 1, cat: 'Général', nom: 'Nettoyage final', q: 2, u: 'h', p: 60, attente: true, entendu: 'Nettoyage final, 2 heures à 60 francs par heure' },
      { id: 2, cat: 'Préparation', nom: 'Protection des sols et des meubles', q: 20, u: 'forfait', p: 0, attente: true, dQ: 20, dU: 'm²', dP: 5, entendu: 'Protection du sol, 20 m² à 5 francs le m²' },
      { id: 3, cat: 'Peinture intérieure', nom: 'Peinture des murs, 2 couches', q: 30, u: 'm²', p: 0, attente: true, dQ: 30, dU: 'm²', dP: 28, entendu: 'Peinture des murs, 2 couches, 30 m² à 28 francs le m²' }] };
    var s = { ecran: 'offre', o: o, snack: null, f: null, avant: null, vise: null };
    function ligne(id) { return o.lignes.filter(function (x) { return x.id === +id; })[0]; }
    function aRelire() { return o.lignes.filter(function (l) { return l.attente; }); }
    /* La dictée porte une quantité, une unité et un prix que la ligne n'a pas. */
    function reprise(l) { return PRO && l.dP && (!nb(l.p) || l.u !== l.dU || nb(l.q) !== l.dQ); }
    function notes(l) {
      var h = '';
      if (l.dP && !nb(l.p) && l.id === 3) { h += '<div class="note prix-dit"><span>Prix dicté ' + mt(l.dP) + ', catalogue 0.00</span>' + ok('prendre-' + l.id, 'Prendre ' + mt(l.dP)) + '</div>'; }
      return h;
    }
    function offre() {
      var t = totaux(o), n = aRelire().length;
      var principal = n > 0 ? boutonTotal('relire', 'Relire ' + n + ' ligne' + (n > 1 ? 's' : ''), chf(t.ttc), true) : boutonTotal('fin', 'Générer l\'offre', chf(t.ttc));
      return page({ titre: 'Offre 1', retour: ['Offres', 'rien'], contenu: ongletsOffre('offre', n > 0 ? n + ' à relire' : 'Prête') + '<div id="panneau-offre">' + tete(o, n > 0 ? ['a-verifier', 'À relire'] : ['relue', 'Prête']) + rangees(o, notes) + detailTotaux(o) + '</div>',
        actions: '<div class="totalbar" id="total-fixe"><span>Total</span><b>' + chf(t.ttc) + '</b></div><div class="actionbar" id="actions-offre"><a class="btn ajout" data-go="non-simule">' + IC.plus + 'Ligne</a>' + principal + '</div>', menu: 'offres', colonne: colonne(o, n > 0 ? 'À relire' : 'Prête'), snack: s.snack });
    }
    function piedCarte(l) {
      var manque = !nb(l.p), droite;
      if (reprise(l)) {
        droite = '<button class="btn grand ok mq-reprendre" type="button" data-go="reprendre-' + l.id + '">' + IC.juste + '<span class="libelle-total"><span>Reprendre ' + l.dQ + ' ' + l.dU + ' à ' + court(l.dP) + '</span><small>soit ' + chf(l.dQ * l.dP) + '</small></span></button>';
      } else {
        droite = '<button class="btn grand' + (manque ? '' : ' ok') + '" type="button" data-go="' + (manque ? 'indiquer' : 'juste-' + l.id) + '">' + (manque ? '' : IC.juste) + '<span>' + (manque ? 'Indiquez le prix' : 'C\'est juste') + '</span></button>';
      }
      return '<div class="actionbar' + (reprise(l) ? ' mq-large' : '') + '"><a class="btn grand" data-go="corriger-' + l.id + '">' + IC.crayon + 'Corriger</a>' + droite + '</div>';
    }
    function carte() {
      var liste = aRelire();
      if (!liste.length) {
        return page({ titre: 'Relecture', retour: ['Offre', 'vers-offre'], ecran: ' relecture', snack: s.snack, contenu: '<div class="relu-fin">' + svg('<path d="M5 12.5l4.5 4.5L19 7.5"/>', 'i', 2) + '<h2>Toutes les lignes sont relues</h2><p class="muted">L\'offre est prête à être générée : ' + chf(totaux(o).ttc) + '.</p></div>',
          actions: '<div class="actionbar"><a class="btn grand" data-go="vers-offre">Revenir à l\'offre</a><a class="btn primary grand" data-go="fin">Générer l\'offre</a></div>' });
      }
      var l = liste[0], manque = !nb(l.p), ecart = '';
      if (reprise(l)) {
        ecart = '<p class="mq-avis">' + (l.u !== l.dU ? 'Le catalogue compte ce produit en ' + l.u + (manque ? ', sans prix' : '') + '.' : 'Le catalogue n\'a pas de prix pour ce produit.') + ' Vous avez dicté ' + l.dQ + ' ' + l.dU + ' à ' + chf(l.dP) + ' : <b>' + chf(l.dQ * l.dP) + '</b>.</p>';
      }
      return page({ titre: 'Relecture', retour: ['Offre', 'vers-offre'], ecran: ' relecture', snack: s.snack,
        contenu: '<section><p class="relu-reste">Encore ' + liste.length + ' à relire</p><div class="relu-carte"><p class="relu-cat">' + l.cat + '</p><h2 class="relu-nom">' + esc(l.nom) + '</h2><p class="relu-entendu">Entendu : « ' + l.entendu + ' »</p>' + ecart + '<form><div class="relu-champs">' +
          '<label class="relu-champ"><span>Quantité <small>' + l.u + '</small></span><input value="' + l.q + '" inputmode="decimal" data-saisie="q-' + l.id + '"></label>' +
          '<label class="relu-champ"><span>Prix <small>CHF</small></span><input value="' + (manque ? '' : l.p) + '" inputmode="decimal" placeholder="Prix ?" data-saisie="p-' + l.id + '" data-vif></label></div>' +
          '<p class="relu-montant"><span>Montant</span><b id="relu-montant">' + (manque ? '' : chf(nb(l.q) * nb(l.p))) + '</b></p></form></div></section>',
        actions: '<div id="pied-carte">' + piedCarte(l) + '</div>' });
    }
    function fiche() {
      var f = s.f;
      return page({ titre: 'Ligne', retour: ['Relecture', 'annuler-fiche'], snack: s.snack,
        contenu: '<form id="ligne">' + champ('f-d', 'Désignation, telle qu\'elle paraîtra sur l\'offre', f.d) +
          '<div class="duo">' + champ('f-q', 'Quantité', f.q, ' inputmode="decimal"' + (f.err ? ' placeholder="en ' + f.u + '"' : ''), f.err) + choixUnite('f-u', f.u) + '</div>' +
          champ('f-p', 'Prix unitaire (CHF)', f.p, ' inputmode="decimal" placeholder="Prix ?"') +
          '<p class="muted petit">Corriger ici change cette offre seulement. Le prix du catalogue se change dans l\'onglet Catalogue.</p></form>',
        actions: '<div class="actionbar"><a class="btn" data-go="annuler-fiche">Annuler</a><button class="btn primary" type="button" data-go="enregistrer">Enregistrer</button></div>' });
    }
    function fin() {
      return page({ titre: 'Offre 1 · PDF', retour: ['Offre', 'vers-offre'], ecran: ' apercu-pdf', contenu: '<div class="pdf-zone"><div class="pdf-pages">' + papier(o) + '<p class="pdf-attente">Fin du parcours : le PDF, comme aujourd\'hui.</p></div></div>',
        actions: '<div class="actionbar"><a class="btn grand" data-go="vers-offre">Modifier</a><a class="btn grand" data-go="non-simule">Facturer</a><a class="btn primary grand" data-go="non-simule">' + IC.envoi + 'Envoyer</a></div>' });
    }
    s.rendre = function () { return { carte: carte, fin: fin, fiche: fiche, offre: offre }[s.ecran](); };
    s.on = {
      'vers-offre': function () { s.ecran = 'offre'; }, relire: function () { s.ecran = 'carte'; }, fin: function () { s.ecran = 'fin'; }, 'menu-offres': function () { s.ecran = 'offre'; },
      indiquer: function () { s.snack = ['Le curseur va dans le champ « Prix » : il faut retaper le prix entendu.']; s.vise = 'prix'; },
      'annuler-fiche': function () { s.ecran = PRO ? 'carte' : 'offre'; },
      defaire: function () { if (s.avant) { var l = ligne(s.avant.id); l.q = s.avant.q; l.u = s.avant.u; l.p = s.avant.p; l.attente = true; s.avant = null; } },
      enregistrer: function () {
        var f = s.f, l = ligne(f.id);
        if (PRO && !nb(f.q)) { f.err = 'Indiquez la quantité en ' + f.u + '.'; return; }
        l.nom = f.d.trim() || l.nom; l.q = nb(f.q); l.u = f.u; l.p = nb(f.p);
        if (PRO) { l.attente = false; s.ecran = 'carte'; var n = aRelire().length; s.snack = ['Ligne corrigée. ' + (n ? 'Encore ' + n + ' à relire.' : 'Tout est relu.')]; }
        else { s.ecran = 'offre'; s.snack = ['Modification sauvegardée']; }
      }
    };
    s.dyn = function (nom) {
      var m = nom.match(/^(juste|prendre|reprendre|corriger)-(\d+)$/); if (!m) { return false; }
      var l = ligne(m[2]);
      if (m[1] === 'juste') { l.attente = false; }
      if (m[1] === 'prendre') { l.p = l.dP; }
      if (m[1] === 'reprendre') {
        s.avant = { id: l.id, q: l.q, u: l.u, p: l.p };
        l.q = l.dQ; l.u = l.dU; l.p = l.dP; l.attente = false;
        s.snack = ['« ' + esc(l.nom) + ' » : ' + l.q + ' ' + l.u + ' à ' + chf(l.p) + ', soit ' + chf(l.q * l.p), 'defaire'];
      }
      if (m[1] === 'corriger') { s.f = { id: l.id, d: l.nom, q: String(l.q), u: l.u, p: nb(l.p) ? String(l.p) : '', err: '' }; s.ecran = 'fiche'; }
      return true;
    };
    s.champ = function (nom, v) { var m = nom.split('-'), l = ligne(m[1]); if (l) { l[m[0]] = nb(v); } };
    s.saisie = function (nom, v) {
      if (nom === 'f-d') { s.f.d = v; return; }
      if (nom === 'f-q') { s.f.q = v; s.f.err = ''; return; }
      if (nom === 'f-p') { s.f.p = v; return; }
      if (nom === 'f-u') {
        /* Proposé : une quantité ne passe pas d'une unité à l'autre. */
        if (PRO && v !== s.f.u) { s.f.q = ''; s.f.err = 'L\'unité change : indiquez la quantité en ' + v + '.'; }
        s.f.u = v; return 'tout';
      }
      var m = nom.split('-'), l = ligne(m[1]);
      if (l) { l[m[0]] = nb(v); var b = document.getElementById('relu-montant'), p = document.getElementById('pied-carte'); if (b) { b.textContent = nb(l.p) ? chf(nb(l.q) * nb(l.p)) : ''; } if (p) { p.innerHTML = piedCarte(l); } }
    };
    return s;
  };

  /* 2b. Le changement d'unité : rattacher une ligne en m² à un produit qui se compte en heures. */
  P.unite = function () {
    var o = { numero: 3, titre: 'Pose de papier peint, bureau', client: 'Client Test Bureau', adresse: ['Chemin du Prototype 7', '2800 Delémont'], tva: 0, validite: 30, rev: '', lignes: [
      { id: 1, cat: 'Général', nom: 'Déplacement', q: 1, u: 'forfait', p: 50 },
      { id: 2, cat: 'Bureau', nom: 'Pose de papier peint', q: 12, u: 'm²', p: 40 },
      { id: 3, cat: 'Bureau', nom: 'Vitrification du parquet', q: 4, u: 'm²', p: 64, hors: true }] };
    var CAT = [{ nom: 'Polissage de finition', cat: 'Préparation', p: 64, u: 'h' }, { nom: 'Vitrification du parquet, 2 couches', cat: 'Sols', p: 24, u: 'm²' }];
    var s = { o: o, panneau: false, etape: null, qte: '', err: '', snack: null, vise: null };
    function L() { return o.lignes[2]; }
    function notes(l) {
      var h = '';
      if (l.ancien) { h += '<div class="note prix-dit"><span>' + (PRO ? 'Ancien prix de la ligne ' : 'Prix dicté ') + mt(l.ancien) + ', catalogue ' + mt(l.p) + '</span>' + ok('prendre', 'Prendre ' + mt(l.ancien)) + '</div>'; }
      if (l.verifier) { h += '<div class="note warn"><span>À vérifier</span>' + ok('juste', 'C\'est juste') + '</div>'; }
      if (l.hors) { h += '<a class="mq-hors" data-go="panneau">' + IC.fiche + '<span><b>Pas dans votre catalogue</b><small>Ajoutez-le pour la prochaine dictée</small></span>' + IC.chevron + '</a>'; }
      return h;
    }
    function panneau() {
      var l = L(), resume = '<div class="mq-resume"><b>' + esc(l.nom) + '</b><span>' + l.q + ' ' + l.u + ' · ' + mt(l.p) + ' CHF</span></div>';
      if (s.etape !== null) {
        var p = CAT[s.etape], q = nb(s.qte);
        return feuille('Quantité de la ligne', '<div class="mq-resume"><b>' + esc(p.nom) + '</b><span>' + mt(p.p) + ' / ' + p.u + '</span></div>' +
          '<p class="mq-avis">La ligne comptait <b>' + l.q + ' ' + l.u + '</b>. Ce produit se compte en ' + p.u + ' : indiquez la quantité dans cette unité.</p>' +
          '<div class="relu-champs"><label class="relu-champ' + (s.err ? ' faux' : '') + '"><span>Quantité <small>' + p.u + '</small></span><input value="' + esc(s.qte) + '" inputmode="decimal" placeholder="?" data-saisie="qte" data-vif></label>' +
          '<label class="relu-champ mq-fige"><span>Prix <small>CHF</small></span><input value="' + p.p + '" disabled></label></div>' +
          (s.err ? '<p class="err" role="alert">' + s.err + '</p>' : '') + '<p class="relu-montant"><span>Montant</span><b id="relu-montant">' + (q ? chf(q * p.p) : '') + '</b></p>',
          '<div class="actionbar"><a class="btn" data-go="retour-liste">Retour</a><button class="btn primary" type="button" data-go="rattacher">Rattacher la ligne</button></div>');
      }
      return feuille('Mettre au catalogue', resume +
        '<div class="segments"><label><input type="radio" name="mode" data-champ="mode"><span>Nouveau produit</span></label><label><input type="radio" name="mode" checked data-champ="mode"><span>Déjà au catalogue</span></label></div>' +
        '<p class="muted petit">Touchez le produit que cette ligne désigne : elle prend son nom et son unité' + (PRO ? '.' : ', et garde sa quantité.') + '</p>' +
        '<form class="search" role="search"><div class="box">' + IC.loupe + '<input type="search" placeholder="Chercher un produit" aria-label="Chercher dans le catalogue"></div></form><div class="res sobre">' +
        CAT.map(function (p, i) {
          var autre = p.u !== l.u ? ' · se compte en ' + p.u + (PRO ? ' : quantité à indiquer' : ', la ligne garde ' + l.q) : '';
          return '<button class="pick" type="button" data-go="choisir-' + i + '"><b class="pn">' + esc(p.nom) + '<small>' + p.cat + autre + '</small></b><span>' + mt(p.p) + ' / ' + p.u + '</span></button>';
        }).join('') + '</div><p class="muted petit">Si le prix du produit diffère, la ligne passe à vérifier et propose de garder ses ' + mt(l.p) + '.</p>');
    }
    s.rendre = function () {
      var t = totaux(o), n = o.lignes.filter(function (l) { return l.verifier; }).length;
      var principal = n ? boutonTotal('non-simule', 'Relire ' + n + ' ligne', chf(t.ttc), true) : boutonTotal('non-simule', 'Générer l\'offre', chf(t.ttc));
      return page({ titre: 'Offre 3', retour: ['Offres', 'rien'], restantes: 2, contenu: ongletsOffre('offre', n ? n + ' à relire' : 'Prête') + '<div id="panneau-offre">' + tete(o, n ? ['a-verifier', 'À relire'] : ['relue', 'Prête'], 'Enregistrée le ' + JOUR + ' 12:03') + rangees(o, notes, function (l) { return l.hors ? 'panneau' : 'rien'; }) + detailTotaux(o) + '</div>',
        actions: '<div class="totalbar" id="total-fixe"><span>Total</span><b>' + chf(t.ttc) + '</b></div><div class="actionbar" id="actions-offre"><a class="btn ajout" data-go="non-simule">' + IC.plus + 'Ligne</a>' + principal + '</div>',
        menu: 'offres', colonne: colonne(o, n ? 'À relire' : 'Prête'), snack: s.snack, dessus: s.panneau ? panneau() : '' });
    };
    function rattacher(p, q) {
      var l = L(), prix = l.p;
      l.nom = p.nom; l.u = p.u; l.q = q; l.hors = false; l.eclair = true;
      if (p.p !== prix) { l.ancien = prix; l.p = p.p; l.verifier = true; }
      s.panneau = false; s.etape = null; s.vise = 'l3';
      s.snack = ['Ligne rattachée à « ' + esc(p.nom) + ' »' + (PRO ? ' : ' + q + ' ' + p.u : '')];
    }
    s.on = {
      panneau: function () { s.panneau = true; s.etape = null; s.qte = ''; s.err = ''; },
      'fermer-feuille': function () { s.panneau = false; s.etape = null; },
      'retour-liste': function () { s.etape = null; s.err = ''; },
      rattacher: function () { var p = CAT[s.etape]; if (!nb(s.qte)) { s.err = 'Indiquez la quantité en ' + p.u + ' : les ' + L().q + ' ' + L().u + ' de la ligne ne se reportent pas.'; s.vise = 'prix'; return; } rattacher(p, nb(s.qte)); },
      prendre: function () { var l = L(); l.p = l.ancien; l.ancien = 0; l.verifier = false; s.snack = ['Prix de cette offre : ' + mt(l.p) + '. Le catalogue garde le sien.']; },
      juste: function () { L().verifier = false; L().ancien = 0; }
    };
    s.dyn = function (nom) {
      var m = nom.match(/^choisir-(\d)$/); if (!m) { return false; }
      var p = CAT[+m[1]], l = L();
      if (PRO && p.u !== l.u) { s.etape = +m[1]; s.qte = ''; s.err = ''; s.vise = 'prix'; } else { rattacher(p, l.q); }
      return true;
    };
    s.champ = function (nom, v) { var m = nom.split('-'), l = o.lignes.filter(function (x) { return x.id === +m[1]; })[0]; if (l && (m[0] === 'q' || m[0] === 'p')) { l[m[0]] = nb(v); } };
    s.saisie = function (nom, v) { if (nom === 'qte') { s.qte = v; s.err = ''; var b = document.getElementById('relu-montant'); if (b) { b.textContent = nb(v) ? chf(nb(v) * CAT[s.etape].p) : ''; } } };
    return s;
  };

  /* 3. Le panneau « Ajouter à l'offre » : la recherche devient la désignation, le brouillon survit à la fermeture,
     le produit gardé au catalogue se retrouve aussitôt. */
  P.ajout = function () {
    var o = { numero: 3, titre: 'Pose de papier peint, bureau', client: 'Client Test Bureau', adresse: ['Chemin du Prototype 7', '2800 Delémont'], tva: 0, validite: 30, rev: '', lignes: [
      { id: 1, cat: 'Général', nom: 'Déplacement', q: 1, u: 'forfait', p: 50 },
      { id: 2, cat: 'Bureau', nom: 'Pose de papier peint', q: 12, u: 'm²', p: 40 }] };
    var CAT = [{ nom: 'Vitrification du parquet', p: 24, u: 'm²', syn: 'vernis parquet vitrifier' }, { nom: 'Pose de papier peint', p: 40, u: 'm²', syn: 'tapisserie' }, { nom: 'Peinture des murs, 2 couches', p: 28, u: 'm²', syn: '' },
      { nom: 'Nettoyage final', p: 60, u: 'h', syn: 'ménage' }, { nom: 'Déplacement', p: 50, u: 'forfait', syn: 'trajet' }];
    function vide() { return { d: '', q: '', u: 'forfait', p: '', garder: false, cat: 'Préparation', touche: false }; }
    var s = { o: o, ouvert: false, q: '', libre: false, f: vide(), err: {}, ajoutee: '', repris: false, snack: null, vise: null, haut: false };
    function plat(t) { return t.toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, ''); }
    function trouves() {
      var mots = plat(s.q).split(/\s+/).filter(Boolean);
      return CAT.filter(function (p) { if (!PRO && p.neuf) { return false; } var t = plat(p.nom + ' ' + p.syn); return mots.every(function (m) { return t.indexOf(m) >= 0; }); });
    }
    function rempli() { return s.libre && s.f.d.trim() !== ''; }
    function resultats() {
      var T = trouves(), h = T.map(function (p) { return '<button class="pick" type="button" data-go="produit-' + CAT.indexOf(p) + '"><b class="pn">' + esc(p.nom) + '</b><span>' + mt(p.p) + ' / ' + p.u + '</span></button>'; }).join('');
      if (!T.length && s.q.trim()) { h += '<div class="pick-libre"><button class="pick" type="button" data-go="rapide"><b class="pn">Ajouter « ' + esc(s.q.trim()) + ' »</b><span>ligne libre</span></button></div>'; }
      return h;
    }
    function pied() {
      if (PRO && rempli()) {
        var q = nb(s.f.q), p = nb(s.f.p);
        return '<div class="actionbar mq-large"><a class="btn grand" data-go="fermer-feuille">Terminé</a><button class="btn primary grand" type="button" data-go="ajouter">' + IC.plus + '<span class="libelle-total"><span>Ajouter la ligne</span>' + (q && p ? '<small>' + s.f.q + ' ' + s.f.u + ' à ' + mt(p) + ' : ' + chf(q * p) + '</small>' : '') + '</span></button></div>';
      }
      return '<div class="actionbar"><a class="btn primary grand" data-go="fermer-feuille">Terminé</a></div>';
    }
    function corps() {
      var f = s.f, CATS = ['Préparation', 'Peinture intérieure', 'Sols', 'Divers'];
      function puce(t, on) { return '<a class="puce-lien" data-go="rien"' + (on ? ' aria-current="true"' : '') + '>' + t + '</a>'; }
      return (s.ajoutee ? '<p class="ajoutee" role="status">' + s.ajoutee + '</p>' : '') +
        (s.repris ? '<p class="mq-brouillon" role="status"><span>Brouillon repris : « ' + esc(f.d) + ' »</span><button class="lien" type="button" data-go="effacer">Effacer</button></p>' : '') +
        '<nav class="pieces-ajout" aria-label="Pièce de la ligne"><span class="lbl">Pièce</span><div class="puces-liens">' + puce('Général') + puce('Bureau', true) + '</div></nav>' +
        '<form class="search" role="search"><div class="box">' + IC.loupe + '<input id="cherche" type="search" value="' + esc(s.q) + '" placeholder="Chercher un produit ou taper une ligne" autocomplete="off" aria-label="Chercher dans le catalogue" data-saisie="q"></div></form>' +
        '<nav class="pieces-ajout mq-va" aria-label="Place de la ligne"><span class="lbl">Elle va</span><div class="puces-liens">' + puce('Dans le total', true) + puce('Option') + puce('Variante') + '</div></nav>' +
        '<div id="res" class="res sobre">' + resultats() + '</div>' +
        '<details class="libre-detail"' + (s.libre ? ' open' : '') + '><summary data-go="libre">Ligne libre avec unité et prix</summary>' +
        '<p class="muted petit">Pour une offre de fournisseur ou un travail ponctuel. Elle reste dans cette offre ; le catalogue ne change que si vous cochez la case.</p><form id="ajout-libre">' +
        champ('f-d', 'Désignation', f.d, ' maxlength="255"', s.err.d) +
        '<div class="duo">' + champ('f-q', 'Quantité', f.q, ' inputmode="decimal"', s.err.q) + choixUnite('f-u', f.u) + '</div>' +
        champ('f-p', 'Prix unitaire (CHF)', f.p, ' inputmode="decimal" placeholder="Prix ?"') +
        '<div class="card"><label class="check"><input type="checkbox" data-champ="garder"' + (f.garder ? ' checked' : '') + '><span>Garder aussi dans le catalogue<small>L\'IA la reconnaîtra dans les prochaines dictées.</small></span></label>' +
        '<div class="champ"><label for="f-c">Catégorie</label><select id="f-c" data-saisie="f-c">' + CATS.map(function (c) { return '<option' + (c === f.cat ? ' selected' : '') + '>' + c + '</option>'; }).join('') + '</select></div></div>' +
        (PRO ? '' : '<button class="btn" type="button" data-go="ajouter">Ajouter la ligne</button>') + '</form></details>';
    }
    s.rendre = function () {
      var t = totaux(o);
      return page({ titre: 'Offre 3', retour: ['Offres', 'rien'], restantes: 2, contenu: ongletsOffre('offre', 'Prête') + '<div id="panneau-offre">' + tete(o, ['relue', 'Prête'], 'Enregistrée le ' + JOUR + ' 12:03') + rangees(o) + detailTotaux(o) + '</div>',
        actions: '<div class="totalbar" id="total-fixe"><span>Total</span><b>' + chf(t.ttc) + '</b></div><div class="actionbar" id="actions-offre"><a class="btn ajout' + (PRO && rempli() ? ' mq-point' : '') + '" data-go="ouvrir">' + IC.plus + 'Ligne</a>' + boutonTotal('non-simule', 'Générer l\'offre', chf(t.ttc)) + '</div>',
        menu: 'offres', colonne: colonne(o, 'Prête'), snack: s.snack, dessus: s.ouvert ? feuille('Ajouter à l\'offre', corps(), pied()) : '' });
    };
    function ligne(nom, q, u, p) { o.lignes.push({ id: o.lignes.length + 1, cat: 'Bureau', nom: nom, q: q, u: u, p: p, eclair: true }); }
    s.on = {
      ouvrir: function () { s.ouvert = true; s.ajoutee = ''; s.repris = PRO && rempli(); s.haut = true; },
      'fermer-feuille': function () {
        s.ouvert = false; s.err = {}; s.haut = true;
        if (PRO && rempli()) { s.snack = ['Brouillon gardé : « ' + esc(s.f.d.trim()) + ' ». « + Ligne » le reprend.']; return; }
        /* Aujourd'hui : la saisie part avec le panneau, et le catalogue se recharge à la réouverture. */
        s.q = ''; s.libre = false; s.f = vide(); CAT.forEach(function (p) { p.neuf = false; });
      },
      effacer: function () { s.f = vide(); s.libre = false; s.repris = false; s.q = ''; },
      libre: function () { s.libre = !s.libre; if (PRO && s.libre && !s.f.touche) { s.f.d = s.q.trim(); } if (s.libre) { s.vise = 'f-q'; } },
      rapide: function () { var n = s.q.trim(); ligne(n, 1, 'forfait', 0); s.ajoutee = '« ' + esc(n) + ' » ajoutée'; s.q = ''; s.haut = true; if (PRO && !s.f.touche) { s.f.d = ''; } },
      ajouter: function () {
        var f = s.f; s.err = {};
        if (!f.d.trim()) { s.err.d = 'Indiquez la désignation.'; }
        if (!nb(f.q)) { s.err.q = 'Indiquez la quantité.'; }
        if (s.err.d || s.err.q) { s.vise = s.err.d ? 'f-d' : 'f-q'; return; }
        var n = f.d.trim();
        ligne(n, nb(f.q), f.u, nb(f.p));
        if (f.garder) { CAT.unshift({ nom: n, p: nb(f.p), u: f.u, syn: '', neuf: true }); }
        s.ajoutee = '« ' + esc(n) + ' » ajoutée à l\'offre' + (f.garder ? ' et au catalogue' : '');
        s.f = vide(); s.q = ''; s.repris = false; s.libre = !PRO; s.haut = true;
      }
    };
    s.dyn = function (nom) {
      var m = nom.match(/^produit-(\d+)$/); if (!m) { return false; }
      var p = CAT[+m[1]]; ligne(p.nom, 1, p.u, p.p); s.ajoutee = '« ' + esc(p.nom) + ' » ajoutée'; s.haut = true;
      return true;
    };
    s.champ = function (nom, v, el) {
      if (nom === 'garder') { s.f.garder = el.checked; return; }
      var m = nom.split('-'), l = o.lignes.filter(function (x) { return x.id === +m[1]; })[0]; if (l) { l[m[0]] = nb(v); }
    };
    s.saisie = function (nom, v) {
      var f = s.f;
      if (nom === 'q') { s.q = v; if (PRO && !f.touche) { f.d = v.trim(); var d = document.getElementById('f-d'); if (d) { d.value = f.d; } } document.getElementById('res').innerHTML = resultats(); }
      if (nom === 'f-d') { f.d = v; f.touche = true; }
      if (nom === 'f-q') { f.q = v; }
      if (nom === 'f-p') { f.p = v; }
      if (nom === 'f-u') { f.u = v; }
      if (nom === 'f-c') { f.cat = v; }
      document.getElementById('sh-pied').innerHTML = pied(); typo(document.getElementById('sh-pied')); typo(document.getElementById('res'));
    };
    return s;
  };

  /* 4. Vérification dans l'offre (validée le 05.12.2026) : la réponse à la question d'unité.
     « auj » rejoue l'écran validé, où la quantité dictée passe telle quelle dans l'unité du catalogue. */
  P.verif = function () {
    var o = { numero: 1, titre: 'Travaux de peinture, salon', client: 'Client Test Salon', adresse: ['Rue de la Maquette 4', '2800 Delémont'], tva: 0, validite: 30, rev: '', lignes: [
      { id: 1, cat: 'Général', nom: 'Nettoyage final', q: 2, u: 'h', p: 60, etapes: [] },
      { id: 2, cat: 'Préparation', nom: 'Protection des sols et des meubles', q: 20, u: 'forfait', p: 5, etapes: ['unite', 'prix', 'catalogue'], verifier: true, dU: 'm²', cU: 'forfait', dP: 5 },
      { id: 3, cat: 'Peinture intérieure', nom: 'Peinture des murs, 2 couches', q: 30, u: 'm²', p: 28, etapes: [] }] };
    var s = { o: o, snack: null, vise: null };
    function L() { return o.lignes[1]; }
    function passer(l) { l.etapes.shift(); l.verifier = l.etapes.some(function (e) { return e !== 'catalogue'; }); }
    function q(texte, a, b, cl) { return '<div class="note ' + cl + ' mq-pas"><span>' + texte + '</span>' + ok('e-a', a) + ok('e-b', b) + '</div>'; }
    function notes(l) {
      if (l.id !== 2) { return ''; }
      var e = l.etapes[0];
      if (l.demande) { return q('Dicté ' + l.avantQ + ' ' + l.dU + '. Quantité en ' + l.cU + ' ?', 'Valider', 'Annuler', 'warn'); }
      if (l.corrige) { return q('Tapez le bon prix dans la case', 'Valider', 'Annuler', 'warn'); }
      if (e === 'unite') { return q('Dicté en ' + l.dU + ', catalogue au ' + l.cU, l.dU, l.cU, 'warn'); }
      if (e === 'prix') { return q('Prix dicté ' + mt(l.dP), 'Juste', 'Changer', 'warn'); }
      if (e === 'catalogue') { return q('Mettre ' + mt(nb(l.p)) + ' au catalogue ?', 'Oui', 'Non', 'prix-dit'); }
      return '';
    }
    s.rendre = function () {
      var t = totaux(o), n = o.lignes.filter(function (l) { return l.verifier; }).length;
      var principal = n ? boutonTotal('suivante', 'Vérifier ' + n + ' ligne', chf(t.ttc), true) : boutonTotal('non-simule', 'Générer l\'offre', chf(t.ttc));
      return page({ titre: 'Offre 1', retour: ['Offres', 'rien'], contenu: ongletsOffre('offre', n ? n + ' à relire' : 'Prête') + '<div id="panneau-offre">' + tete(o, n ? ['a-verifier', 'À relire'] : ['relue', 'Prête']) + rangees(o, notes) + detailTotaux(o) + '</div>',
        actions: '<div class="totalbar" id="total-fixe"><span>Total</span><b>' + chf(t.ttc) + '</b></div><div class="actionbar" id="actions-offre"><a class="btn ajout" data-go="non-simule">' + IC.plus + 'Ligne</a>' + principal + '</div>',
        menu: 'offres', colonne: colonne(o, n ? 'À relire' : 'Prête'), snack: s.snack });
    };
    s.on = {
      suivante: function () { L().eclair = true; s.vise = 'l2'; },
      'e-a': function () {
        var l = L(), e = l.etapes[0];
        if (l.demande) {
          if (!nb(l.q)) { s.snack = ['Indiquez la quantité en ' + l.cU + ' : les ' + l.avantQ + ' ' + l.dU + ' dictés ne se reportent pas.']; s.vise = 'champ:q-2'; return; }
          l.demande = false; passer(l); return;
        }
        if (l.corrige) { l.corrige = false; passer(l); return; }
        if (e === 'unite') { l.u = l.dU; }
        if (e === 'catalogue') { s.snack = [mt(nb(l.p)) + ' est le prix de ce produit au catalogue.']; }
        passer(l);
      },
      'e-b': function () {
        var l = L(), e = l.etapes[0];
        if (l.demande) { l.demande = false; l.q = l.avantQ; return; }
        if (l.corrige) { l.corrige = false; l.p = l.avantP; return; }
        if (e === 'unite' && PRO) { l.demande = true; l.avantQ = l.q; l.q = ''; s.vise = 'champ:q-2'; return; }
        if (e === 'prix') { l.corrige = true; l.avantP = l.p; s.vise = 'champ:p-2'; return; }
        passer(l);
      }
    };
    s.champ = function (nom, v) { var m = nom.split('-'), l = o.lignes.filter(function (x) { return x.id === +m[1]; })[0]; if (l && (m[0] === 'q' || m[0] === 'p')) { l[m[0]] = nb(v) || ''; } };
    return s;
  };

  /* 5. La fenêtre de révision validée le 05.12.2026, avec la validité qui a changé dans les réglages.
     « auj » rejoue la fenêtre validée : elle annonce la TVA et le total, pas la date. */
  P.echeance = function () {
    var o = { numero: 2, titre: 'Travaux sur une porte dans une entrée', client: 'Client Test Salon', adresse: ['Rue de la Maquette 4', '2800 Delémont'], tva: 8.1, validite: 15, rev: '',
      lignes: [{ id: 1, cat: 'Entrée', nom: 'Ponçage de la porte', q: 3, u: 'h', p: 60 }] };
    var sorti = copie(o); sorti.tva = 0; sorti.validite = 30;
    var s = { o: o, ecran: 'offre', dialogue: false, snack: null };
    function t(v) { return v ? String(v).replace('.', ',') + ' %' : 'non assujetti'; }
    function carte(nom, quoi, de, a, neuf) { return '<div class="mq-ecart' + (neuf ? ' mq-neuf' : '') + '"><b class="nom">' + nom + (neuf ? '<small>Ajout proposé</small>' : '') + '</b><span>' + quoi + '</span><span class="de">' + de + '</span><span aria-hidden="true">→</span><b>' + a + '</b></div>'; }
    function fenetre() {
      var ta = totaux(sorti), tb = totaux(o), ecart = tb.ttc - ta.ttc, h = '';
      o.lignes.forEach(function (l) {
        var x = sorti.lignes[0];
        if (nb(x.q) !== nb(l.q)) { h += carte(esc(l.nom), 'Quantité', x.q + ' ' + x.u, l.q + ' ' + l.u); }
        if (nb(x.p) !== nb(l.p)) { h += carte(esc(l.nom), 'Prix', mt(nb(x.p)), mt(nb(l.p))); }
      });
      h += carte('TVA', 'Taux', t(sorti.tva), t(o.tva));
      if (PRO) { h += carte('Validité', 'Valable jusqu\'au', echeance(sorti), echeance(o), true); }
      return '<div class="avertissement-envoi"><div class="avertissement-carte mq-rev" role="alertdialog" aria-modal="true">' +
        '<button class="mq-croix" type="button" data-go="fermer" aria-label="Fermer">×</button>' +
        '<h2>Révision B<small>Offre ' + o.numero + ' · ' + esc(o.titre) + '</small></h2>' +
        '<p>Le PDF déjà téléchargé reste comme il est. La révision B aura le sien.</p>' + h +
        '<div class="mq-nouveau"><span>Nouveau total<small>avant : ' + chf(ta.ttc) + '</small></span><span><b>' + chf(tb.ttc) + '</b><small>' + (ecart >= 0 ? '+ ' : '− ') + chf(Math.abs(ecart)) + '</small></span></div>' +
        '<a class="btn primary" data-go="reviser-oui">Créer la révision B</a><button class="mq-discret" type="button" data-go="fermer">Pas maintenant</button></div></div>';
    }
    s.rendre = function () {
      var tt = totaux(o);
      if (s.ecran === 'pdf') {
        return page({ titre: 'Offre 2, révision B · PDF', retour: ['Offre', 'vers-offre'], ecran: ' apercu-pdf', contenu: '<div class="pdf-zone"><div class="pdf-pages">' + papier(o) + '</div></div>',
          actions: '<div class="actionbar"><a class="btn grand" data-go="vers-offre">Modifier</a><a class="btn primary grand" data-go="non-simule">' + IC.telecharger + 'Télécharger le PDF</a></div>', menu: 'offres', menuPcSeul: true, snack: s.snack });
      }
      var bandeau = o.rev ? '' : '<div class="bandeau-renvoi" role="status"><span>Modifiée depuis le PDF du ' + JOUR + '</span></div>';
      return page({ titre: 'Offre 2' + (o.rev ? ', révision B' : ''), retour: ['Offres', 'rien'], contenu: ongletsOffre('offre', 'Prête') + '<div id="panneau-offre">' + tete(o, ['relue', 'Prête']) + rangees(o) + detailTotaux(o) + '</div>',
        actions: '<div class="totalbar" id="total-fixe"><span>Total TTC</span><b>' + chf(tt.ttc) + '</b></div>' + bandeau + '<div class="actionbar" id="actions-offre"><a class="btn ajout" data-go="non-simule">' + IC.plus + 'Ligne</a>' +
          (o.rev ? boutonTotal('pdf', 'Voir le PDF', chf(tt.ttc)) : boutonTotal('reviser', 'Créer une révision', chf(tt.ttc))) + '</div>',
        menu: 'offres', colonne: colonne(o, 'Prête'), snack: s.snack, dessus: s.dialogue ? fenetre() : '' });
    };
    s.on = {
      reviser: function () { s.dialogue = true; }, fermer: function () { s.dialogue = false; },
      'reviser-oui': function () { o.rev = 'B'; s.dialogue = false; s.ecran = 'pdf'; s.snack = ['Révision B créée. L\'ancien PDF reste dans le suivi.']; },
      pdf: function () { s.ecran = 'pdf'; }, 'vers-offre': function () { s.ecran = 'offre'; }
    };
    s.champ = function (nom, v) { var m = nom.split('-'); if (!o.rev && (m[0] === 'q' || m[0] === 'p')) { o.lignes[0][m[0]] = nb(v); } };
    return s;
  };

  /* 6. Modifier une offre déjà envoyée, sans révision à créer (brief « versions automatiques » du 05.12.2026).
     La version envoyée et son PDF sont gardés ; les changements forment un brouillon jusqu'au prochain envoi. */
  P.modifier = function () {
    var o = { numero: 2, titre: 'Travaux sur une porte dans une entrée', client: 'Client Test Salon', adresse: ['Rue de la Maquette 4', '2800 Delémont'], tva: 0, validite: 30, rev: '', lignes: [
      { id: 1, cat: 'Entrée', nom: 'Ponçage de la porte', q: 3, u: 'h', p: 60 },
      { id: 2, cat: 'Entrée', nom: 'Peinture de la porte, 2 couches', q: 1, u: 'pce', p: 120 }] };
    var s = { o: o, ecran: 'offre', onglet: 'offre', versions: [{ o: copie(o), cree: JOUR + ' 13:58', envoi: JOUR + ' 14:15' }], acceptee: null, refusee: false, dit: false,
      bulle: false, partage: false, avance: false, comparer: null, vue: null, snack: null, hist: [['Offre créée par dictée', JOUR + ' 13:58'], ['Offre envoyée (CHF 300.00)', JOUR + ' 14:15']] };
    function dern() { return s.versions[s.versions.length - 1]; }
    function envoyeeIdx() { for (var i = s.versions.length - 1; i >= 0; i--) { if (s.versions[i].envoi) { return i; } } return -1; }
    function ecarts(a, b) {
      var e = [];
      b.lignes.forEach(function (l, i) {
        var x = a.lignes[i];
        if (nb(x.q) !== nb(l.q)) { e.push([esc(l.nom), 'Quantité', x.q + ' ' + x.u, l.q + ' ' + l.u]); }
        if (nb(x.p) !== nb(l.p)) { e.push([esc(l.nom), 'Prix', mt(nb(x.p)), mt(nb(l.p))]); }
      });
      return e;
    }
    function enCours() { return ecarts(dern().o, s.o).length > 0; }
    function aMarquer() { return !enCours() && !dern().envoi; }
    function etat() {
      if (s.acceptee !== null && !enCours()) { return ['pret', 'Acceptée']; }
      if (s.refusee && !enCours()) { return ['relue', 'Refusée']; }
      if (enCours() || aMarquer()) { return ['a-verifier', 'Modifications à envoyer']; }
      return ['pret', 'Envoyée'];
    }
    function nomPdf() { return 'Offre-' + o.numero + '.pdf'; }
    function sortir(envoi) {
      if (enCours()) { s.versions.push({ o: copie(s.o), cree: JOUR + ' 14:40', envoi: '' }); }
      if (envoi) { dern().envoi = JOUR + ' 14:41'; s.hist.push(['Offre envoyée (' + chf(totaux(dern().o).ttc) + ')', dern().envoi]); s.acceptee = null; s.refusee = false; }
    }
    function apercu() {
      var vieux = s.vue !== null, doc = vieux ? s.versions[s.vue].o : s.o, barre, avant = '';
      if (vieux) {
        avant = '<p class="mq-question">Version ' + (s.vue + 1) + (s.versions[s.vue].envoi ? ', envoyée le ' + s.versions[s.vue].envoi : ', téléchargée') + '. Ce PDF reste tel qu\'il est sorti.</p>';
        barre = '<a class="btn grand" data-go="telecharger-vieux">' + IC.telecharger + 'Télécharger</a><a class="btn primary grand" data-go="vers-suivi">Retour au suivi</a>';
      } else if (enCours() || aMarquer()) {
        barre = '<a class="btn grand" data-go="vers-offre">Modifier</a>' + (etroit()
          ? '<a class="btn primary grand" data-go="envoyer">' + IC.envoi + 'Envoyer</a>'
          : (aMarquer() ? '<a class="btn grand" data-go="telecharger">' + IC.telecharger + 'Télécharger</a><a class="btn primary grand" data-go="marquer">' + IC.juste + 'Marquer comme envoyée</a>' : '<a class="btn primary grand" data-go="telecharger">' + IC.telecharger + 'Télécharger le PDF</a>'));
      } else {
        barre = '<a class="btn grand" data-go="vers-offre">Modifier</a><a class="btn grand" data-go="telecharger-vieux">' + IC.telecharger + 'Télécharger</a><a class="btn primary grand" data-go="vers-offre">Retour à l\'offre</a>';
      }
      return page({ titre: 'Offre ' + o.numero + ' · PDF', retour: ['Offre', vieux ? 'vers-suivi' : 'vers-offre'], ecran: ' apercu-pdf', contenu: '<div class="pdf-zone"><div class="pdf-pages">' + papier(doc) + '</div></div>',
        actions: avant + '<div class="actionbar">' + barre + '</div>', menu: 'offres', menuPcSeul: true, snack: s.snack,
        dessus: (s.bulle ? telech(nomPdf(), 'PDF · 1 page') : '') + (s.partage ? partage(nomPdf(), 'PDF · 1 page') : '') });
    }
    function suivi() {
      var t = totaux(s.o), ie = envoyeeIdx(), ve = s.versions[ie], te = totaux(ve.o).ttc, e = etat();
      var h = '<section class="suivi" id="suivi-offre"><div class="suivi-tete"><b>' + esc(o.titre) + '</b><span>' + esc(o.client) + ' · ' + chf(t.ttc) + '</span></div>', texte, gestes;
      var reponses = '<a class="btn grand accepter" data-go="accepter">Acceptée</a><a class="btn grand" data-go="refuser">Refusée</a>';
      if (s.acceptee !== null) { texte = 'Acceptée le ' + JOUR + ' : la version envoyée le ' + s.versions[s.acceptee].envoi + ', ' + chf(totaux(s.versions[s.acceptee].o).ttc) + '.' + (enCours() ? ' Vos modifications (' + chf(t.ttc) + ') ne sont pas parties.' : ''); gestes = enCours() ? '' : '<a class="btn grand" data-go="non-simule">Facturer</a>'; }
      else if (enCours() || aMarquer()) { texte = 'Votre client a la version du ' + ve.envoi + ' (' + chf(te) + '). Vos modifications (' + chf(t.ttc) + ') ne sont pas encore parties.'; gestes = reponses; }
      else if (s.refusee) { texte = 'Refusée le ' + JOUR + '.'; gestes = ''; }
      else { texte = 'Envoyée le ' + ve.envoi + '. Relance conseillée dans 7 jours.'; gestes = '<a class="btn grand" data-go="non-simule">Relancer</a>' + reponses; }
      h += '<p class="suivi-etat"><span class="status ' + e[0] + '">' + e[1] + '</span><span>' + texte + '</span></p><div class="suivi-gestes">' + gestes + '</div>';
      h += '<h2 class="suivi-h">Historique</h2><ol class="historique">' + s.hist.slice().reverse().map(function (x) { return '<li><span>' + x[0] + '</span><time>' + x[1] + '</time></li>'; }).join('') + '</ol>';
      h += '<details class="mq-avance"' + (s.avance ? ' open' : '') + '><summary data-go="avance">Options avancées</summary>';
      s.versions.slice().reverse().forEach(function (v, k) {
        var i = s.versions.length - 1 - k, tv = totaux(v.o).ttc, d = i ? tv - totaux(s.versions[i - 1].o).ttc : 0;
        var marque = (i === s.acceptee ? ' · acceptée' : '') + (i === ie && s.acceptee === null ? ' · chez le client' : '');
        h += '<div class="mq-version"><span><b>Version ' + (i + 1) + marque + '</b><small>créée le ' + v.cree + (v.envoi ? ' · envoyée le ' + v.envoi : ' · pas envoyée') + '</small><small>' + chf(tv) + (i ? ' · ' + (d >= 0 ? '+ ' : '− ') + chf(Math.abs(d)) : '') + '</small></span>' +
          '<span class="mq-vgestes">' + (i ? '<a class="btn" data-go="comparer-' + i + '">' + (s.comparer === i ? 'Masquer' : 'Comparer') + '</a>' : '') + '<a class="btn" data-go="voir-' + i + '">Voir le PDF</a></span></div>';
        if (s.comparer === i) { h += ecarts(s.versions[i - 1].o, v.o).map(function (x) { return '<div class="mq-ecart"><b class="nom">' + x[0] + '</b><span>' + x[1] + '</span><span class="de">' + x[2] + '</span><span aria-hidden="true">→</span><b>' + x[3] + '</b></div>'; }).join(''); }
      });
      return h + '</details></section>';
    }
    function offre() {
      var t = totaux(s.o), e = etat(), attente = enCours() || aMarquer(), corps;
      if (s.onglet === 'suivi') { corps = suivi(); }
      else { corps = '<div id="panneau-offre">' + tete(o, e, attente ? 'Version envoyée le ' + s.versions[envoyeeIdx()].envoi + ' : ' + chf(totaux(s.versions[envoyeeIdx()].o).ttc) : 'Envoyée le ' + s.versions[envoyeeIdx()].envoi) + rangees(s.o) + detailTotaux(s.o) + '<p class="aide-clavier pc-seul">Changez un prix ou une quantité pour voir la suite.</p></div>'; }
      return page({ titre: 'Offre ' + o.numero, retour: ['Offres', 'rien'], ecran: s.onglet === 'suivi' ? ' en-suivi' : '', contenu: ongletsOffre(s.onglet, attente ? 'À envoyer' : e[1]) + corps,
        actions: '<div class="totalbar" id="total-fixe"><span>Total</span><b>' + chf(t.ttc) + '</b></div><div class="actionbar" id="actions-offre">' + (s.onglet === 'offre' ? '<a class="btn ajout" data-go="non-simule">' + IC.plus + 'Ligne</a>' : '') +
          boutonTotal('generer', attente ? 'Vérifier et envoyer' : 'Voir le PDF', chf(t.ttc)) + '</div>',
        menu: 'offres', colonne: colonne(s.o, attente ? 'À envoyer' : e[1]), snack: s.snack });
    }
    s.rendre = function () { return s.ecran === 'apercu' ? apercu() : offre(); };
    s.on = {
      'onglet-offre': function () { s.onglet = 'offre'; }, 'onglet-suivi': function () { s.onglet = 'suivi'; }, 'menu-offres': function () { s.ecran = 'offre'; s.vue = null; },
      'vers-offre': function () { s.ecran = 'offre'; s.onglet = 'offre'; s.vue = null; s.bulle = false; },
      'vers-suivi': function () { s.ecran = 'offre'; s.onglet = 'suivi'; s.vue = null; s.bulle = false; },
      generer: function () { s.ecran = 'apercu'; s.vue = null; },
      envoyer: function () { s.partage = true; },
      'partage-annule': function () { s.partage = false; },
      'partage-fait': function () { var avant = s.versions[envoyeeIdx()].envoi; s.partage = false; sortir(true); s.snack = ['Offre envoyée. La version du ' + avant + ' reste dans le suivi.']; },
      telecharger: function () { sortir(false); s.bulle = true; },
      'telecharger-vieux': function () { s.bulle = true; },
      marquer: function () { var avant = s.versions[envoyeeIdx()].envoi; s.bulle = false; sortir(true); s.snack = ['Offre notée envoyée. La version du ' + avant + ' reste dans le suivi.']; },
      accepter: function () { s.acceptee = envoyeeIdx(); s.hist.push(['Acceptée (' + chf(totaux(s.versions[s.acceptee].o).ttc) + ')', JOUR + ' 15:02']); if (enCours()) { s.snack = ['Acceptée : la version envoyée le ' + s.versions[s.acceptee].envoi + '. Vos modifications restent à envoyer.']; } },
      refuser: function () { s.refusee = true; s.hist.push(['Refusée', JOUR + ' 15:02']); },
      avance: function () { s.avance = !s.avance; }
    };
    s.dyn = function (nom) {
      var m = nom.match(/^(voir|comparer)-(\d+)$/); if (!m) { return false; }
      if (m[1] === 'voir') { s.vue = +m[2]; s.ecran = 'apercu'; s.bulle = false; } else { s.comparer = s.comparer === +m[2] ? null : +m[2]; }
      return true;
    };
    s.champ = function (nom, v) {
      var m = nom.split('-'), l = s.o.lignes.filter(function (x) { return x.id === +m[1]; })[0];
      if (!l || (m[0] !== 'q' && m[0] !== 'p')) { return; }
      l[m[0]] = nb(v);
      if (enCours() && !s.dit) { s.dit = true; s.snack = ['Votre offre précédente est conservée automatiquement.']; }
    };
    return s;
  };

  /* ---------- moteur ---------- */
  /* Typographie française dans le texte affiché : espace insécable avant : ; ! ? » et après «. */
  function typo(racine) {
    if (!racine) { return; }
    var w = document.createTreeWalker(racine, NodeFilter.SHOW_TEXT, null), n;
    while ((n = w.nextNode())) {
      var t = n.nodeValue.replace(/ ([:;!?»])/g, ' $1').replace(/« /g, '« ').replace(/n° /g, 'n° ');
      if (t !== n.nodeValue) { n.nodeValue = t; }
    }
  }
  var S = (P[PARCOURS] || P.versions)();
  function dessiner() {
    var y = window.scrollY, sc = document.getElementById('sh-corps'), ys = sc ? sc.scrollTop : 0;
    document.body.innerHTML = S.rendre();
    typo(document.body);
    S.snack = null;
    /* Le message se pose au-dessus de la barre du bas (app.js règle --bas de la même façon) et s'efface seul. */
    var bas = document.querySelector('.bas'), msg = document.querySelector('.snack');
    if (bas) { document.documentElement.style.setProperty('--bas', bas.offsetHeight + 'px'); }
    clearTimeout(dessiner.minuterie);
    if (msg) { dessiner.minuterie = setTimeout(function () { if (msg.parentNode) { msg.parentNode.removeChild(msg); } }, 7000); }
    sc = document.getElementById('sh-corps');
    if (sc && !S.haut) { sc.scrollTop = ys; }
    if (S.haut) { window.scrollTo(0, y); }
    S.haut = false;
    if (S.vise) {
      var c = S.vise === 'prix' ? document.querySelector('[data-vif]') : (S.vise.indexOf('champ:') === 0 ? document.querySelector('[data-champ="' + S.vise.slice(6) + '"]') : document.getElementById(S.vise));
      if (c) { if (c.matches('input')) { c.focus({ preventScroll: false }); } else { c.scrollIntoView({ block: 'center' }); } }
      S.vise = null;
    } else { window.scrollTo(0, y); }
  }
  /* Taper dans une case puis toucher un bouton : la case se valide, l'écran se redessine et le clic se perdrait.
     Le bouton visé à l'appui est retenu, puis joué après le redessin. */
  var appui = null;
  document.addEventListener('pointerdown', function (e) { var b = e.target.closest ? e.target.closest('[data-go]') : null; appui = b ? b.dataset.go : null; }, true);
  function jouer(nom) {
    if (nom === 'rien') { return false; }
    if (nom === 'non-simule') { S.snack = ['Ce geste existe dans l\'application ; le prototype ne le joue pas.']; }
    else if (S.on[nom]) { S.on[nom](); }
    else if (!(S.dyn && S.dyn(nom))) { return false; }
    return true;
  }
  document.addEventListener('click', function (e) {
    appui = null;
    var el = e.target.closest('[data-go]');
    if (!el) {
      if (e.target.matches && e.target.matches('[data-fond]') && S.on[e.target.dataset.fond]) { S.on[e.target.dataset.fond](); dessiner(); return; }
      if (e.target.closest('a[href]')) { e.preventDefault(); }
      return;
    }
    e.preventDefault();
    var nom = el.dataset.go;
    if (nom === 'rien') { return; }
    if (nom === 'non-simule') { S.snack = ['Ce geste existe dans l\'application ; le prototype ne le joue pas.']; }
    else if (S.on[nom]) { S.on[nom](el); }
    else if (!(S.dyn && S.dyn(nom))) { return; }
    dessiner();
  });
  document.addEventListener('change', function (e) {
    var el = e.target.closest('[data-champ]');
    if (!el || !S.champ) { return; }
    S.champ(el.dataset.champ, el.value, el);
    var suite = appui, message = S.snack; appui = null;
    dessiner();
    if (suite && jouer(suite)) { if (!S.snack) { S.snack = message; } dessiner(); }
  });
  document.addEventListener('input', function (e) {
    var el = e.target.closest('[data-saisie]');
    if (!el || !S.saisie) { return; }
    if (S.saisie(el.dataset.saisie, el.value, el) === 'tout') { dessiner(); }
  });
  document.addEventListener('submit', function (e) { e.preventDefault(); });
  document.addEventListener('keydown', function (e) { if (e.key === 'Enter' && e.target.matches && e.target.matches('input')) { e.preventDefault(); e.target.blur(); } });
  dessiner();
})();
