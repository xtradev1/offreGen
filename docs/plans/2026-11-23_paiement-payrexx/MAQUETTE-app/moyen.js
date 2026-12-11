/* Prototype cliquable « Changer de moyen de paiement » (chantier 2026-11-23_paiement-payrexx, 11 décembre 2026, D-0266).
   Rien n'est enregistré, rien n'est payé.
   Adresse : moyen.html#<cas>/<version>/<tour>.
   Cas : refuse (prélèvement refusé, dictée fermée) ou cours (abonnement payé jusqu'au 9 janvier).
   Versions, pour le cas « cours » : a (tout de suite, jours déjà payés déduits) ou b (à l'échéance, sans calcul).
   Le balisage reprend templates/abonnement.html.twig et abonnement_refus.html.twig ; les classes « mq- » sont les ajouts. */
(function () {
  'use strict';
  var H = location.hash.slice(1).split('/');
  var CAS = H[0] === 'refuse' ? 'refuse' : 'cours', VERSION = H[1] === 'a' ? 'a' : 'b';
  var NB = String.fromCharCode(160);
  var PRIX = 44, OFFRES = 20;
  /* Aujourd'hui : 11 décembre 2026. Période payée du 9 décembre au 9 janvier (31 jours), 2 jours écoulés, 29 restants.
     Déduction au jour près, arrondie aux 5 centimes en faveur du client (D-0112) : 44 x 29 / 31 = 41.16, soit 41.20. */
  var RESTANTS = 29, DEDUIT = 41.20, PREMIER = 2.80;
  var s, minuteur = null;

  function svg(d, cl, sw) { return '<svg' + (cl === null ? '' : ' class="' + (cl || 'i') + '"') + ' viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="' + (sw || 1.8) + '" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + d + '</svg>'; }
  var IC = {
    micro: svg('<rect x="9" y="3" width="6" height="11" rx="3"/><path d="M5 11a7 7 0 0 0 14 0M12 18v3"/>', null, 1.9),
    cadenas: svg('<rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/>', null, 1.9),
    juste: svg('<path d="M5 12.5l4.5 4.5L19 7.5"/>', null, 2.2)
  };
  function chf(n) { return 'CHF' + NB + (Math.round(n * 100) % 100 === 0 ? String(Math.round(n)) : n.toFixed(2)); }
  function dicte() { return s.etat === 'abonne' || s.etat === 'arrete'; }

  /* ---------- la coque d'un écran ---------- */
  function ruban() {
    if (s.etat === 'refuse') {
      return '<div class="ruban-demo ruban-gratuit ruban-alerte" role="note"><span><b>Paiement refusé</b></span><a class="btn" data-go="bloque">Payer</a></div>';
    }
    if (s.etat === 'termine') {
      return '<div class="ruban-demo ruban-gratuit ruban-alerte" role="note"><span><b>Abonnement terminé</b></span><a class="btn" data-go="payer">S\'abonner</a></div>';
    }
    return '';
  }
  function onglets() {
    function a(cle, d, texte) { return '<a' + (cle === s.ecran ? ' aria-current="page"' : '') + ' data-go="' + (cle === 'liste' ? 'liste' : 'non-simule') + '">' + svg(d) + texte + '</a>'; }
    var micro = !dicte()
      ? '<a class="micro-central verrou" data-go="micro" aria-label="Payer pour dicter"><span>' + IC.cadenas + '</span><em class="bulle mobile-seul">' + (s.etat === 'refuse' ? 'Payer pour dicter' : 'S\'abonner pour dicter') + '</em><b class="pc-seul">Dicter une offre</b></a>'
      : '<button class="micro-central" type="button" aria-label="Dicter une offre" data-go="micro"><span>' + IC.micro + '</span><b class="pc-seul">Dicter une offre</b></button>';
    return '<nav class="tabs" aria-label="Sections">' +
      a('liste', '<path d="M7 3h7l5 5v13H7z"/><path d="M14 3v5h5M10 13h6M10 17h6"/>', 'Offres') +
      a('clients', '<circle cx="9" cy="8" r="3.5"/><path d="M3 20c0-3.3 2.7-6 6-6s6 2.7 6 6"/><path d="M16 4.5a3.5 3.5 0 0 1 0 7M18 14c2 .7 3 2.7 3 6"/>', 'Clients') + micro +
      a('factures', '<path d="M6 3h12v18l-3-2-3 2-3-2-3 2z"/><path d="M9 8h6M9 12h6M9 16h3"/>', 'Factures') +
      '<a class="mobile-seul" data-go="abonnement"><svg class="i" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><circle cx="5" cy="12" r="2"/><circle cx="12" cy="12" r="2"/><circle cx="19" cy="12" r="2"/></svg>Plus</a></nav>';
  }
  function page(o) {
    return '<div class="app"><header class="bar">' + (o.retour ? '<a class="back" data-go="' + o.retour[1] + '">' + o.retour[0] + '</a>' : '') + '<h1>' + o.titre + '</h1>' +
      '<a class="vers-site mobile-seul" data-go="rien"><img class="logo" src="img/dicta-logo-sombre.svg" alt="" width="177" height="64"></a></header>' +
      (o.sansRuban ? '' : ruban()) + '<main class="screen' + (o.ecran || '') + '">' + o.contenu + '</main>' +
      (s.snack ? '<div class="snack" role="status"><span>' + s.snack + '</span></div>' : '') +
      '<div class="bas">' + (o.actions || '') + (o.menu ? onglets() : '') + '</div></div>';
  }
  function attente(texte) { return '<div class="mq-attente" role="status"><i aria-hidden="true"></i><span>' + texte + '</span></div>'; }
  function simul(geste, texte) { return '<button type="button" class="mq-simul" data-go="' + geste + '">Maquette' + NB + ': ' + texte + '</button>'; }
  function bandeau(texte) { return '<p class="abonne" role="status">' + IC.juste + '<span>' + texte + '</span></p>'; }

  /* ---------- les écrans ---------- */
  var LISTE = [['Boiseries, cuisine', 'Café du Marché', 'CHF 2’008.00'], ['Chambre d\'enfant', 'Aline Monnin', 'CHF 1’010.00'], ['Façade nord, crépi', 'Marc Chappuis', 'CHF 6’480.00']];
  function ecranListe() {
    var h = '<p class="muted ent">Peinture Essai</p>';
    if (s.etat === 'attente') { h += attente('Paiement en cours de confirmation.'); }
    if (s.etat === 'abonne' && s.message) { h += bandeau(s.message); }
    h += '<div class="cat liste"><h5>Offres</h5><span>' + LISTE.length + '</span></div>';
    LISTE.forEach(function (o, i) {
      h += '<a class="ocard" data-go="non-simule"><span class="l1"><b class="titre">' + o[0] + '</b><span class="status relue">Prête</span></span><span class="l2"><span>' + o[1] + ' · Offre ' + (5 - i) + '</span><b>' + o[2] + '</b></span></a>';
    });
    if (s.etat === 'abonne' && s.message) { h += '<p class="liens"><a class="lien" data-go="abonnement">Voir l\'abonnement</a></p>'; }
    return page({ titre: 'Mes offres', ecran: ' gris avec-rond', contenu: h, menu: true });
  }

  function factures() {
    var l = s.factures.map(function (f) { return '<li><a data-go="non-simule"><span>' + f[0] + '</span><b>' + f[1] + '</b><span class="pdf">PDF</span></a></li>'; });
    return '<h3 class="titre-factures">Factures</h3><ul class="factures-abonnement">' + l.join('') + '</ul>';
  }
  function ecranAbonnement() {
    var h = '<div class="achat">', actions = '';
    if (s.etat === 'attente') {
      h += attente('Paiement en cours de confirmation.');
    } else if (s.etat === 'termine') {
      h += '<p class="alerte info" role="status">Abonnement terminé le 9' + NB + 'janvier. Vos offres restent accessibles.</p>' +
        '<a class="btn primary large principal" data-go="payer">S\'abonner · ' + chf(PRIX) + ' / mois</a>' +
        '<p class="muted">Carte ou TWINT, celui de votre choix.</p>';
    } else {
      if (s.etat === 'abonne' && s.message) { h += bandeau(s.message); }
      if (s.etat === 'refuse') {
        h += '<p class="alerte bad" role="alert">Paiement du 9' + NB + 'décembre refusé. La dictée est fermée, vos offres restent accessibles.</p>';
      }
      if (s.etat === 'arrete') {
        h += '<p class="alerte info" role="status">Abonnement résilié. Dictée jusqu\'au 9' + NB + 'janvier, puis réabonnement avec un autre moyen de paiement.</p>';
      }
      h += '<div class="card etat-abonnement"><b>Dicta Solo, au mois</b>' +
        '<span>' + s.dictees + ' offres sur ' + OFFRES + (s.etat === 'arrete' ? ', jusqu\'au ' : ', repart le ') + s.repart + '</span>' +
        (s.etat === 'abonne' ? '<span>Prochain paiement' + NB + ': ' + s.prochain + ', ' + chf(PRIX) + ', ' + s.moyen + '</span>' : '') +
        (s.etat === 'refuse' ? '<span>' + s.moyen + '</span>' : '') + '</div>';
      if (s.etat === 'refuse') {
        h += '<a class="btn primary large principal" data-go="payer">Payer · ' + chf(PRIX) + '</a><p class="muted">Carte ou TWINT, celui de votre choix.</p>';
      }
      if (s.etat === 'abonne') {
        h += '<div class="mq-gestes"><a class="btn large" data-go="changer">Changer de moyen de paiement</a></div>';
        if (s.dessus === 'arret') {
          h += '<div class="card"><p><b>Arrêter le renouvellement' + NB + '?</b></p><p>Vous dictez jusqu\'au ' + s.prochain + ', puis plus rien n\'est prélevé.</p>' +
            '<div class="mq-gestes"><a class="btn large" data-go="non-simule">Arrêter</a><a class="btn primary large" data-go="fermer">Garder</a></div></div>';
        } else {
          h += '<p class="liens"><a class="lien" data-go="demander-arret">Arrêter le renouvellement</a></p>';
        }
      }
      if (s.etat === 'arrete') { h += simul('echeance', 'le 9' + NB + 'janvier, la période payée est finie'); }
      if (dicte()) { actions = '<div class="actionbar"><button class="btn primary grand" type="button" data-go="micro">Dicter une offre</button></div>'; }
    }
    h += factures() + '</div>';
    return page({ titre: 'Abonnement', retour: ['Réglages', 'liste'], ecran: ' gris', contenu: h, actions: actions, sansRuban: true });
  }

  function ecranPayrexx() {
    var reduit = s.reduit;
    var h = '<div class="mq-px"><div class="mq-px-tete"><span>Paiement sécurisé</span><small>Page de Payrexx, imitée</small></div><div class="mq-px-carte">' +
      '<p>Dicta · XtraDev, Delémont</p><h2>Dicta Solo</h2><p>Abonnement mensuel, sans engagement</p>' +
      '<div class="mq-px-prix">' + (reduit ? 'CHF' + NB + PREMIER.toFixed(2) : chf(PRIX) + '.00') + '<small>' + (reduit ? 'aujourd\'hui, puis ' + chf(PRIX) + ' par mois' : 'par mois') + '</small></div>';
    if (s.erreur_px) { h += '<p class="mq-px-erreur">Carte refusée. Essayez une autre carte ou TWINT.</p>'; }
    h += '<button type="button" data-go="px-visa">Visa 4242 4242 4242 4242<small>carte d\'essai acceptée</small></button>' +
      '<button type="button" data-go="px-refus">Visa 4000 0000 0000 0002<small>carte d\'essai refusée</small></button>' +
      '<button type="button" data-go="px-twint">TWINT<small>toujours accepté en mode test</small></button>' +
      '<a class="mq-px-retour" data-go="px-abandon">Annuler et revenir à Dicta</a>';
    return h + '</div></div>';
  }

  /* ---------- les fenêtres du bas ---------- */
  function feuille(id, contenu, classe) {
    return '<div class="feuille-fond ouvert"><div class="feuille feuille-achat' + (classe || '') + '" role="dialog" aria-modal="true" aria-labelledby="' + id + '"><div class="poignee" aria-hidden="true"></div><div class="achat">' + contenu + '</div></div></div>';
  }
  function fenetreRefus() {
    return feuille('refus-titre', '<h2 id="refus-titre">Paiement refusé</h2><p>La dictée est fermée. Vos offres restent accessibles.</p>' +
      '<a class="btn primary large principal" data-go="payer">Payer · ' + chf(PRIX) + '</a>' +
      '<p class="muted centre">Carte ou TWINT, celui de votre choix.</p>' +
      '<p class="liens"><a class="lien" data-go="fermer">Plus tard</a></p>', ' mq-moyen');
  }
  function fenetreChanger() {
    if (VERSION === 'a') {
      return feuille('moyen-titre', '<h2 id="moyen-titre">Changer de moyen de paiement</h2>' +
        '<p>Vous payez avec le nouveau moyen de paiement. L\'abonnement en cours est alors résilié.</p>' +
        '<p class="mq-calcul">Vos ' + RESTANTS + ' jours déjà payés sont déduits' + NB + ': <b>CHF' + NB + PREMIER.toFixed(2) + '</b> aujourd\'hui, puis ' + chf(PRIX) + ' par mois.</p>' +
        '<a class="btn primary large principal" data-go="payer-reduit">Continuer · CHF' + NB + PREMIER.toFixed(2) + '</a>' +
        '<p class="liens"><a class="lien" data-go="fermer">Ne rien changer</a></p>', ' mq-moyen');
    }
    return feuille('moyen-titre', '<h2 id="moyen-titre">Changer de moyen de paiement</h2>' +
      '<p>L\'abonnement en cours est résilié' + NB + ': plus rien n\'est prélevé.</p>' +
      '<p>Vous dictez jusqu\'au 9' + NB + 'janvier. Ce jour-là, vous vous réabonnez avec le moyen de paiement de votre choix.</p>' +
      '<a class="btn primary large principal" data-go="resilier">Résilier l\'abonnement</a>' +
      '<p class="liens"><a class="lien" data-go="fermer">Ne rien changer</a></p>', ' mq-moyen');
  }
  function fenetre() {
    if (s.dessus === 'bloque') { return fenetreRefus(); }
    if (s.dessus === 'changer') { return fenetreChanger(); }
    return '';
  }

  /* ---------- les gestes ---------- */
  function confirmer(moyen) {
    var avant = s.etat;
    s.avant = avant;
    s.etat = 'attente';
    s.ecran = 'liste';
    if (minuteur) { clearTimeout(minuteur); }
    minuteur = setTimeout(function () {
      s.etat = 'abonne';
      s.moyen = moyen;
      if (avant === 'refuse') {
        s.message = 'Paiement reçu, dictée rouverte.'; s.prochain = '11' + NB + 'janvier'; s.repart = '11' + NB + 'janvier'; s.dictees = 0;
        s.factures.unshift(['11 décembre 2026', 'CHF' + NB + '44.00']);
      } else if (avant === 'termine') {
        s.message = 'Abonnement ouvert. ' + OFFRES + NB + 'offres par mois.'; s.prochain = '9' + NB + 'février'; s.repart = '9' + NB + 'février'; s.dictees = 0;
        s.factures.unshift(['9 janvier 2027', 'CHF' + NB + '44.00']);
      } else {
        s.message = 'Moyen de paiement changé' + NB + ': ' + moyen + '.'; s.prochain = '11' + NB + 'janvier'; s.repart = '11' + NB + 'janvier';
        s.factures.unshift(['11 décembre 2026', 'CHF' + NB + PREMIER.toFixed(2)]);
      }
      s.reduit = false;
      rendre();
    }, 2200);
  }
  function go(a) {
    s.snack = null;
    switch (a) {
      case 'rien': return;
      case 'liste': s.ecran = 'liste'; s.dessus = null; break;
      case 'abonnement': s.ecran = 'abonnement'; s.dessus = null; break;
      case 'bloque': s.dessus = 'bloque'; break;
      case 'changer': s.dessus = 'changer'; break;
      case 'fermer': s.dessus = null; break;
      case 'demander-arret': s.dessus = 'arret'; break;
      case 'micro':
        if (dicte()) { s.snack = 'La dictée s\'ouvre.'; }
        else if (s.etat === 'refuse') { s.dessus = 'bloque'; }
        else if (s.etat === 'attente') { s.snack = 'Paiement en cours de confirmation.'; }
        else { s.ecran = 'abonnement'; s.dessus = null; }
        break;
      case 'payer': s.dessus = null; s.erreur_px = false; s.reduit = false; s.ecran = 'payrexx'; break;
      case 'payer-reduit': s.dessus = null; s.erreur_px = false; s.reduit = true; s.ecran = 'payrexx'; break;
      case 'resilier': s.dessus = null; s.etat = 'arrete'; s.ecran = 'abonnement'; s.message = null; break;
      case 'echeance': s.etat = 'termine'; s.ecran = 'liste'; s.dessus = null; break;
      case 'px-visa': s.erreur_px = false; confirmer('Visa' + NB + '4242'); break;
      case 'px-twint': s.erreur_px = false; confirmer('TWINT'); break;
      case 'px-refus': s.erreur_px = true; break;
      case 'px-abandon':
        s.erreur_px = false; s.reduit = false; s.ecran = s.etat === 'refuse' ? 'liste' : 'abonnement';
        s.snack = s.etat === 'abonne' ? 'Rien n\'a changé.' : 'Paiement annulé. Rien n\'a été prélevé.';
        break;
      default: s.snack = 'Ce geste reste en dehors du prototype.';
    }
  }
  function rendre() {
    var e = { liste: ecranListe, abonnement: ecranAbonnement, payrexx: ecranPayrexx }[s.ecran];
    document.body.innerHTML = e() + (s.ecran === 'payrexx' ? '' : fenetre());
    window.scrollTo(0, 0);
    /* Le message s'efface seul, comme dans l'application. */
    if (s.snack) { clearTimeout(rendre.t); rendre.t = setTimeout(function () { s.snack = null; rendre(); }, 2600); }
  }
  function depart() {
    if (CAS === 'refuse') {
      s = { etat: 'refuse', ecran: 'liste', dessus: 'bloque', moyen: 'Visa' + NB + '0002', dictees: 0, repart: '9' + NB + 'janvier', prochain: '',
        factures: [['9 novembre 2026', 'CHF' + NB + '44.00']] };
    } else {
      s = { etat: 'abonne', ecran: 'abonnement', dessus: null, moyen: 'Visa' + NB + '4242', dictees: 3, repart: '9' + NB + 'janvier', prochain: '9' + NB + 'janvier',
        factures: [['9 décembre 2026', 'CHF' + NB + '44.00'], ['9 novembre 2026', 'CHF' + NB + '44.00']] };
    }
    s.snack = null; s.erreur_px = false; s.reduit = false; s.message = null;
  }
  document.addEventListener('click', function (ev) {
    var c = ev.target.closest('[data-go]');
    if (!c) { return; }
    ev.preventDefault();
    go(c.getAttribute('data-go'));
    rendre();
  });
  window.addEventListener('hashchange', function () { location.reload(); });
  depart();
  rendre();
}());
