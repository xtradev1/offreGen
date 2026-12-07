/* Prototype cliquable du parcours d'achat (maquette du 5 décembre 2026). Rien n'est enregistré, rien n'est payé.
   Adresse : ecran.html#<version>/<moment>/<compteur>. Versions : auj (comme aujourd'hui), v1 (pousse à l'achat),
   v2 (agressive), v3 (très agressive), admin (la liste « Offres gratuites faites » de l'administration), ret (retenue par Xavier le 5 décembre : la v2, la fenêtre de la v1 à la
   dernière offre, le rappel dès la 3e offre, boutons d'entrée à « dès CHF 39 par mois », l'année présélectionnée),
   retm (ret, le mois présélectionné), reta (ret, boutons d'entrée à CHF 468 par an : écartée, gardée pour mémoire). Le balisage reprend les gabarits Twig de la version servie (1330a7a) ;
   les classes « mq- » sont les ajouts du prototype (achat.css). Montants, durées et dates sont inventés. */
(function () {
  'use strict';
  var H = location.hash.slice(1).split('/'), V = H[0] || 'v1', MOMENT = H[1] || 'liste';
  var NB = String.fromCharCode(160);
  var RET = V === 'ret' || V === 'reta' || V === 'retm', ACCORD = V === 'reta', DEUX = V === 'v2' || RET;
  var PRIX = {
    solo: { nom: 'Dicta Solo', court: 'Solo', mois: 44, an: 39, total: 468, plein: 55, quota: '20 offres par mois', comptes: 'Un compte', pour: 'Pour un artisan seul. Moins qu\'une heure de régie.' },
    equipe: { nom: 'Dicta Équipe', court: 'Équipe', mois: 88, an: 79, total: 948, plein: 110, quota: '100 offres par mois', comptes: '3 comptes', pour: 'Pour une entreprise où plusieurs personnes dictent.' }
  };
  var INCLUS = ['Vos données en Suisse', 'Dictée jusqu\'à 30 minutes', 'Offre en PDF à votre en-tête', 'Facture avec QR-facture', 'Lignes et prix d\'exemple pour votre métier'];
  var ECHEANCE = '14' + NB + 'décembre', SUPPRESSION = '9' + NB + 'janvier' + NB + '2027';
  var OFFRES = [
    { titre: 'Travaux de peinture, salon', client: 'Famille Rossier', adresse: ['Rue des Tilleuls 4', '2800 Delémont'], min: 2, date: '01.12.2026',
      lignes: [['Général', 'Nettoyage final', 2, 'h', 60], ['Salon', 'Protection du sol', 20, 'm²', 5], ['Salon', 'Peinture des murs, 2 couches', 30, 'm²', 28]] },
    { titre: 'Cage d\'escalier, 3 étages', client: 'Régie du Faubourg', adresse: ['Faubourg des Capucins 18', '2800 Delémont'], min: 4, date: '03.12.2026',
      lignes: [['Général', 'Échafaudage intérieur', 1, 'forfait', 650], ['Escalier', 'Lessivage des murs', 130, 'm²', 4], ['Escalier', 'Peinture des murs, 2 couches', 130, 'm²', 16]] },
    { titre: 'Façade nord, crépi', client: 'Marc Chappuis', adresse: ['Chemin du Verger 7', '2852 Courtételle'], min: 3, date: '05.12.2026',
      lignes: [['Général', 'Échafaudage', 1, 'forfait', 1800], ['Façade', 'Crépi de finition', 120, 'm²', 32], ['Façade', 'Peinture de façade', 120, 'm²', 7]] },
    { titre: 'Chambre d\'enfant', client: 'Aline Monnin', adresse: ['Rue du Stand 22', '2830 Courrendlin'], min: 2, date: '08.12.2026',
      lignes: [['Chambre', 'Protection du sol', 14, 'm²', 5], ['Chambre', 'Peinture des murs, 2 couches', 40, 'm²', 16], ['Chambre', 'Peinture du plafond', 12, 'm²', 15]] },
    { titre: 'Boiseries, cuisine', client: 'Café du Marché', adresse: ['Place du Marché 3', '2800 Delémont'], min: 3, date: '10.12.2026',
      lignes: [['Cuisine', 'Ponçage des boiseries', 16, 'h', 65], ['Cuisine', 'Vernis, 2 couches', 34, 'm²', 20]] }
  ];
  var s;

  /* ---------- outils ---------- */
  function mt(f) { var p = (Math.round(f * 100) / 100).toFixed(2).split('.'); return p[0].replace(/\B(?=(\d{3})+(?!\d))/g, '’') + '.' + p[1]; }
  function chf(f) { return 'CHF' + NB + mt(f); }
  function rond(f) { return 'CHF' + NB + String(Math.round(f)).replace(/\B(?=(\d{3})+(?!\d))/g, '’'); }
  function esc(t) { return String(t).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/"/g, '&quot;'); }
  function svg(d, cl, sw) { return '<svg' + (cl === null ? '' : ' class="' + (cl || 'i') + '"') + ' viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="' + (sw || 1.8) + '" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + d + '</svg>'; }
  var IC = {
    micro: svg('<rect x="9" y="3" width="6" height="11" rx="3"/><path d="M5 11a7 7 0 0 0 14 0M12 18v3"/>', null, 1.9),
    cadenas: svg('<rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/>', null, 1.9),
    juste: svg('<path d="M5 12.5l4.5 4.5L19 7.5"/>', null, 2.2),
    envoi: svg('<path d="M21 3 10 14M21 3l-7 18-4-7-7-4z"/>'),
    plus: svg('<path d="M12 5v14M5 12h14"/>', 'i', 2),
    chevron: svg('<path d="m9 18 6-6-6-6"/>'),
    poubelle: svg('<path d="M4 7h16M10 11v6M14 11v6M6 7l1 12a2 2 0 0 0 2 2h6a2 2 0 0 0 2-2l1-12M9 7V4h6v3"/>'),
    croix: svg('<path d="M6 6l12 12M18 6 6 18"/>', null, 2)
  };
  function total(o) { var t = 0; o.lignes.forEach(function (l) { t += l[2] * l[4]; }); return t; }
  function somme(n) { var t = 0, i; for (i = 0; i < n; i++) { t += total(OFFRES[i]); } return t; }
  function minutes(n) { var t = 0, i; for (i = 0; i < n; i++) { t += OFFRES[i].min; } return t; }
  function reste() { return OFFRES.length - s.faites; }
  function pluriel(n, mot) { return n + NB + mot + (n > 1 ? 's' : ''); }
  function logo() { return '<picture><source srcset="img/dicta-logo-sombre.svg" media="(prefers-color-scheme: dark)"><img class="logo" src="img/dicta-logo-clair.svg" alt="Dicta" width="177" height="64"></picture>'; }
  function prixEntree() { return (V === 'ret' || V === 'retm') ? 'dès CHF' + NB + '39 par mois' : (ACCORD ? 'CHF' + NB + '468 par an' : 'CHF' + NB + '44 par mois'); }
  function montant() { var p = PRIX[s.formule]; return s.rythme === 'an' ? p.total : p.mois; }

  /* ---------- le ruban du compte gratuit, par version ---------- */
  function ruban() {
    if (s.abonne) { return ''; }
    var r = reste(), t, classe = '', bouton = 'S\'abonner', i, jauge = '';
    if (V === 'auj' || V === 'v1') {
      t = '<b>Compte gratuit</b> · ' + (r === 0 ? '5 offres utilisées' : (r === 1 ? '1 offre restante' : r + ' offres restantes'));
      if (V === 'auj') { bouton = 'Voir les formules'; }
    } else if (DEUX) {
      for (i = 0; i < 5; i++) { jauge += '<i' + (i < r ? ' class="on"' : '') + '></i>'; }
      t = '<b>' + (r === 0 ? 'Vos 5 offres gratuites sont faites' : (r === 1 ? 'Dernière offre gratuite' : 'Plus que ' + r + ' offres gratuites')) + '</b>' + (r > 0 ? '<span class="mq-jauge" aria-hidden="true">' + jauge + '</span>' : '');
      classe = r <= 2 ? ' mq-alerte' : '';
    } else {
      t = r === 0 ? '<b>Offres gratuites faites</b> · compte supprimé le ' + SUPPRESSION.replace(NB + '2027', '') : '<b>' + pluriel(r, 'offre') + ' gratuite' + (r > 1 ? 's' : '') + '</b> · encore 9 jours';
      classe = ' mq-urgent';
    }
    return '<div class="ruban-demo' + classe + '" role="note"><span>' + t + '</span><a class="btn' + (DEUX && !classe ? ' primary' : '') + '" data-go="ruban">' + bouton + '</a></div>';
  }

  function onglets(actif, pcSeul) {
    function a(cle, d, texte, classe, go) {
      return '<a' + (classe ? ' class="' + classe + '"' : '') + (cle === actif ? ' aria-current="page"' : '') + ' data-go="' + (go || 'non-simule') + '">' + svg(d) + texte + '</a>';
    }
    var ferme = !s.abonne && reste() === 0 && (DEUX || V === 'v3');
    var micro = ferme
      ? '<button class="micro-central mq-verrou" type="button" aria-label="S\'abonner pour dicter" data-go="micro"><span>' + IC.cadenas + '</span><em class="mq-bulle">S\'abonner pour dicter</em><b class="pc-seul">S\'abonner pour dicter</b></button>'
      : '<button class="micro-central" type="button" aria-label="Dicter une offre" data-go="micro"><span>' + IC.micro + '</span><b class="pc-seul">Dicter une offre</b></button>';
    return '<nav class="tabs' + (pcSeul ? ' pc-seul' : '') + '" aria-label="Sections">' +
      '<a class="marque-pc pc-seul" data-go="rien"><img src="img/dicta-logo-clair.svg" alt="" width="177" height="64"></a>' +
      a('offres', '<path d="M7 3h7l5 5v13H7z"/><path d="M14 3v5h5M10 13h6M10 17h6"/>', 'Offres', '', 'liste') +
      a('clients', '<circle cx="9" cy="8" r="3.5"/><path d="M3 20c0-3.3 2.7-6 6-6s6 2.7 6 6"/><path d="M16 4.5a3.5 3.5 0 0 1 0 7M18 14c2 .7 3 2.7 3 6"/>', 'Clients') +
      micro +
      a('factures', '<path d="M6 3h12v18l-3-2-3 2-3-2-3 2z"/><path d="M9 8h6M9 12h6M9 16h3"/>', 'Factures') +
      '<a class="mobile-seul" data-go="non-simule"><svg class="i" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><circle cx="5" cy="12" r="2"/><circle cx="12" cy="12" r="2"/><circle cx="19" cy="12" r="2"/></svg>Plus</a></nav>';
  }

  /* Un écran de l'application : { titre, retour:[texte, action], ecran, contenu, actions, menu, menuPcSeul, sansRuban } */
  function page(o) {
    return '<div class="app">' +
      '<header class="bar">' + (o.retour ? '<a class="back" data-go="' + o.retour[1] + '">' + o.retour[0] + '</a>' : '') + '<h1>' + o.titre + '</h1>' +
      '<a class="vers-site mobile-seul" data-go="rien"><img class="logo" src="img/dicta-logo-sombre.svg" alt="" width="177" height="64"></a></header>' +
      (o.sansRuban ? '' : ruban()) +
      '<main class="screen' + (o.ecran || '') + '">' + o.contenu + '</main>' +
      (s.snack ? '<div class="snack" role="status"><span>' + s.snack + '</span></div>' : '') +
      '<div class="bas">' + (o.actions || '') + (o.menu ? onglets(o.menu, o.menuPcSeul) : '') + '</div></div>';
  }

  /* ---------- payer : les briques communes ---------- */
  function boutonsPayer() {
    return '<a class="btn primary large" data-go="twint">Payer ' + rond(montant()) + ' avec TWINT</a><a class="btn large" data-go="carte">Payer ' + rond(montant()) + ' par carte</a>';
  }
  function choixRythme() {
    var p = PRIX[s.formule];
    function b(cle, titre, prix, sous) {
      return '<button type="button" class="mq-choix' + (s.rythme === cle ? ' on' : '') + '" aria-pressed="' + (s.rythme === cle) + '" data-go="rythme-' + cle + '"><b>' + titre + '</b><span>' + prix + '</span><small>' + sous + '</small></button>';
    }
    return '<div class="mq-rythme">' + b('mois', 'Au mois', 'CHF' + NB + p.mois + ' par mois', 'au lieu de CHF' + NB + p.plein + ', sans engagement') +
      b('an', 'À l\'année', 'CHF' + NB + p.an + ' par mois', 'CHF' + NB + p.total + ' facturés annuellement') + '</div>';
  }
  function garantie() { return '<p class="mq-garantie">30 jours satisfait ou remboursé.' + (s.rythme === 'mois' ? ' Au mois, sans engagement.' : '') + '</p>'; }

  /* ---------- les écrans ---------- */
  function ecranListe() {
    var n = s.faites, i, o, h = '<p class="muted ent">Peinture Essai</p><p class="compteur">' + pluriel(n, 'offre') + ' ce mois</p>';
    if (s.abonne) {
      h += '<div class="mq-abonne" role="status">' + IC.juste + '<span><b>Vous êtes abonné à ' + PRIX[s.formule].nom + '.</b> ' + PRIX[s.formule].quota.charAt(0).toUpperCase() + PRIX[s.formule].quota.slice(1) + '.</span></div>';
    } else if (DEUX && n > 0) {
      h += '<div class="mq-valeur"><b>' + rond(somme(n)) + ' chiffrés en ' + pluriel(n, 'offre') + '</b><span>' + pluriel(minutes(n), 'minute') + ' de dictée.</span>' +
        '<a class="btn primary" data-go="abonner">Continuer avec Solo · ' + prixEntree() + '</a></div>';
    }
    h += '<div class="cat liste"><h5>Offres</h5><span>' + n + '</span></div>';
    for (i = n - 1; i >= 0; i--) {
      o = OFFRES[i];
      h += '<a class="ocard" data-go="ouvrir-' + i + '"><span class="l1"><b class="titre">' + esc(o.titre) + '</b><span class="status relue">Prête</span></span>' +
        '<span class="l2"><span>' + esc(o.client) + ' · Offre ' + (i + 1) + ' · ' + o.date + '</span><b>' + chf(total(o)) + '</b></span></a>';
    }
    return page({ titre: 'Mes offres', ecran: ' gris avec-rond', contenu: h, menu: 'offres' });
  }

  function rangees(o) {
    var h = '<div class="rows une" id="lignes">', cat = null;
    o.lignes.forEach(function (l) {
      if (l[0] !== cat) { cat = l[0]; h += '<div class="cat"><h5>' + cat + '</h5><span class="ch">Qté</span><span class="ch">Prix</span><span class="ch">Total</span><span></span></div>'; }
      h += '<div class="row"><a class="nm" data-go="non-simule">' + esc(l[1]) + '</a>' +
        '<form class="q"><input class="saisie" value="' + l[2] + '" inputmode="decimal" aria-label="Quantité" readonly><span class="u">' + l[3] + '</span></form>' +
        '<form class="p"><input class="saisie" value="' + l[4] + '" inputmode="decimal" aria-label="Prix" readonly></form>' +
        '<div class="tt">' + mt(l[2] * l[4]) + '</div>' +
        '<form><button class="del" type="button" data-go="non-simule" aria-label="Supprimer">' + IC.poubelle + '</button></form></div>';
    });
    return h + '</div>';
  }
  function ecranOffre() {
    var o = OFFRES[s.offre], t = total(o);
    var mention = (V === 'v3' && !s.abonne) ? '<p class="alerte warn mq-mention">Le PDF porte la mention «' + NB + 'version gratuite de Dicta' + NB + '». Elle disparaît avec l\'abonnement. <a data-go="ruban">S\'abonner</a></p>' : '';
    return page({ titre: 'Offre n°' + NB + (s.offre + 1), retour: ['Offres', 'liste'],
      contenu: '<div class="onglets-colles" id="onglets-offre"><nav class="onglets-offre" aria-label="Offre ou suivi"><a aria-current="page" data-go="rien">Offre</a><a data-go="non-simule">Suivi<small class="etat-onglet">Prête</small></a></nav></div>' +
        '<div class="ohead"><a class="who carte-lien" data-go="non-simule"><span><b>' + esc(o.client) + '</b><small>' + o.adresse.join(', ') + '</small></span>' + svg('<circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/>', 'i loupe') + '</a>' +
        '<a class="t carte-lien" data-go="non-simule"><span><b>' + esc(o.titre) + '</b><small>Objet de l\'offre</small></span></a>' +
        '<span class="meta"><span class="status relue">Prête</span><span class="muted">Créée le ' + o.date + '</span></span></div>' +
                mention + rangees(o) +
        '<div class="totals" id="totaux"><div class="r"><span>Sous-total</span><span>' + chf(t) + '</span></div><a class="lien plus" data-go="non-simule">+ Rabais</a></div>',
      actions: '<div class="totalbar" id="total-fixe"><span>Total</span><b>' + chf(t) + '</b></div><div class="actionbar" id="actions-offre"><a class="btn ajout" data-go="non-simule">' + IC.plus + 'Ligne</a>' +
        '<a class="btn primary grand" data-go="generer"><span class="libelle-total"><span>Générer l\'offre</span><small data-total-bouton>' + chf(t) + '</small></span>' + IC.chevron + '</a></div>',
      menu: 'offres', menuPcSeul: true });
  }

  function papier(o, gratuit) {
    var corps = '', cat = null, t = total(o);
    o.lignes.forEach(function (l) {
      if (l[0] !== cat) { cat = l[0]; corps += '<tr class="cat"><td colspan="4">' + cat + '</td></tr>'; }
      corps += '<tr><td>' + esc(l[1]) + '</td><td>' + l[2] + ' ' + l[3] + '</td><td>' + mt(l[4]) + '</td><td>' + mt(l[2] * l[4]) + '</td></tr>';
    });
    return '<div class="mq-papier"><div>' +
      '<div class="tete"><b>Peinture Essai</b><span><b>Peinture Essai</b>Rue de la Démonstration 12<br>2800 Delémont<br>atelier@example.invalid</span></div>' +
      '<div class="dest">' + esc(o.client) + '<br>' + o.adresse.join('<br>') + '</div>' +
      '<h3>Offre n° ' + (s.offre + 1) + '</h3><p class="objet">' + esc(o.titre) + '</p>' +
      '<div class="infos"><span><small>Date</small>' + o.date + '</span><span><small>Valable jusqu\'au</small>09.01.2027</span><span><small>Votre contact</small>Camille Test</span></div>' +
      '<table><thead><tr><th>Désignation</th><th>Quantité</th><th>Prix unit.</th><th>Montant</th></tr></thead><tbody>' + corps + '</tbody></table>' +
      '<div class="tot"><div><span>Sous-total</span><span>' + mt(t) + '</span></div><div class="grand"><span>Total</span><span>' + chf(t) + '</span></div></div>' +
      '<div class="cond"><small>Conditions</small>Paiement : à 30 jours dès la fin des travaux.<br>Prix en francs suisses.</div>' +
      (gratuit ? '<div class="mq-filigrane">Offre créée avec la version gratuite de Dicta · dicta.ch</div>' : '') +
      '<div class="pied"><span>Peinture Essai</span><span>Page 1 / 1</span></div></div></div>';
  }
  function ecranPdf() {
    var o = OFFRES[s.offre], gratuit = V === 'v3' && !s.abonne;
    return page({ titre: 'Offre n°' + NB + (s.offre + 1), retour: ['Offre', 'ouvrir-' + s.offre], ecran: ' apercu-pdf',
      contenu: (gratuit ? '<div class="mq-loupe"><small>Pied de page du PDF, agrandi</small><p>Offre créée avec la version gratuite de Dicta · dicta.ch</p></div>' : '') + papier(o, gratuit),
      actions: '<div class="actionbar"><a class="btn grand" data-go="ouvrir-' + s.offre + '">Modifier</a><a class="btn grand" data-go="telecharger">Télécharger</a><a class="btn primary grand" data-go="envoyer">' + IC.envoi + 'Envoyer</a></div>' });
  }

  function ecranDictee() {
    var onde = '', i;
    for (i = 0; i < 34; i++) { onde += '<i style="height:' + (6 + Math.round(Math.abs(Math.sin(i * 1.7)) * 54)) + 'px"></i>'; }
    return '<div class="feuille-fond ouvert sombre plein"><div class="feuille" role="dialog" aria-modal="true" aria-label="Dictée"><div class="poignee" aria-hidden="true"></div>' +
      '<div class="rec"><p class="rec-haut"><span class="rec-etat" role="status">Enregistrement</span><span>Nouvelle offre</span></p><div class="timer">02:14</div><div class="onde" aria-hidden="true">' + onde + '</div>' +
      '<div class="rec-conseil"><small>Dictée simulée</small><p>Touchez «' + NB + 'Terminer' + NB + '»' + NB + ': le prototype crée l\'offre suivante.</p></div>' +
      '<div class="rec-commandes"><button class="rec-petit" type="button" data-go="liste"><span>' + IC.croix + '</span><b>Abandonner</b></button>' +
      '<button class="rec-stop" type="button" data-go="terminer" aria-label="Terminer et créer l\'offre"><span><i></i></span><b>Terminer</b></button><span></span></div></div></div></div>';
  }

  /* Version 3 : l'écran qui passe avant chaque dictée, dès la deuxième offre. */
  function ecranIntercalaire() {
    var r = reste();
    return '<div class="mq-plein">' + logo() + '<h2>Il vous reste ' + pluriel(r, 'offre') + ' gratuite' + (r > 1 ? 's' : '') + '</h2>' +
      '<p>' + (r > 1 ? 'Elles sont valables' : 'Elle est valable') + ' jusqu\'au ' + ECHEANCE + '.</p>' +
      '<p class="mq-chiffre">Abonnez-vous avant cette date' + NB + ': CHF' + NB + '44 par mois au lieu de CHF' + NB + '55, tant que vous restez abonné.</p>' +
      '<div class="mq-bas"><a class="btn primary large" data-go="abonner">S\'abonner · CHF' + NB + '44 par mois</a><a class="btn large" data-go="dicter">Dicter une offre gratuite</a></div></div>';
  }

  /* Version 2 : l'écran plein après la dernière offre gratuite. */
  function ecranFinPlein() {
    return '<div class="mq-plein">' + logo() + '<h2>Vos 5 offres gratuites sont faites</h2>' +
      '<p class="mq-chiffre">' + rond(somme(5)) + ' chiffrés en ' + minutes(5) + ' minutes de dictée.</p><p>Pour dicter la suivante' + NB + ':</p>' +
      '<div class="mq-formule"><b>Dicta Solo</b><span>CHF' + NB + '44 par mois <small>au lieu de CHF' + NB + '55</small></span><small>20 offres par mois, 1 utilisateur</small></div>' +
      '<div class="mq-bas">' + boutonsPayer() + garantie() +
      '<p class="mq-liens"><a class="lien" data-go="abonner">À l\'année</a><a class="lien" data-go="formules">Équipe ou sur mesure</a><a class="lien" data-go="plus-tard">Plus tard</a></p></div></div>';
  }

  /* Version 3 : le mur. Seule sortie, consulter ses offres. */
  function ecranMur() {
    return '<div class="mq-plein">' + logo() + '<h2>Abonnez-vous pour continuer</h2>' +
      (s.motif === 'envoi' ? '<p><b>Envoyer cette offre demande un abonnement.</b></p>' : (s.motif === 'pdf' ? '<p><b>Télécharger cette offre demande un abonnement.</b></p>' : '')) +
      '<p>Vos 5 offres gratuites sont faites. Dicter, télécharger et envoyer une offre demandent maintenant un abonnement.</p>' +
      '<p class="alerte bad">Votre compte et vos offres seront supprimés le ' + SUPPRESSION + '.</p>' +
      '<div class="mq-formule"><b>Dicta Solo</b><small>20 offres par mois, 1 utilisateur</small></div>' + choixRythme() +
      '<div class="mq-bas">' + boutonsPayer() + garantie() + '<p class="mq-liens"><a class="lien" data-go="consulter">Consulter mes offres</a></p></div></div>';
  }

  function carteFormule(cle, achat) {
    var p = PRIX[cle], an = achat && s.rythme === 'an';
    return '<section class="card formule"><h3>' + p.nom + '</h3><p class="muted">' + p.pour + '</p>' +
      '<p class="formule-prix"><b>CHF ' + (an ? p.an : p.mois) + ' par mois</b> <span class="muted">' + (an ? 'CHF ' + p.total + ' facturés annuellement.' : 'au lieu de CHF ' + p.plein) + '</span></p>' +
      '<p class="formule-quota">' + p.quota + '</p>' +
      (achat ? '<a class="btn primary" data-go="choisir-' + cle + '">Choisir ' + p.court + '</a>' : '') +
      '<ul class="formule-inclus"><li>' + p.comptes + '</li><li>' + INCLUS.join('</li><li>') + '</li></ul></section>';
  }
  function ecranFormules() {
    var achat = V !== 'auj', epuise = !s.abonne && reste() === 0, h = '';
    if (epuise) {
      h += '<h2 class="formules-titre">Vous avez utilisé vos 5 offres gratuites</h2><p>Elles restent dans votre compte' + NB + ': vous pouvez toujours les corriger et les envoyer. Pour continuer à dicter vos offres comme jusqu\'ici, choisissez votre formule.</p>';
    }
    if (achat) {
      h += '<div class="mq-bascule" role="group" aria-label="Rythme de paiement"><button type="button" aria-pressed="' + (s.rythme === 'mois') + '" data-go="rythme-mois">Au mois</button><button type="button" aria-pressed="' + (s.rythme === 'an') + '" data-go="rythme-an">À l\'année</button></div>';
    }
    h += '<div class="formules">' + carteFormule('solo', achat) + carteFormule('equipe', achat) +
      '<section class="card formule"><h3>Sur mesure</h3><p class="muted">Plus de 100 offres par mois, ou plusieurs équipes.</p><p class="formule-prix"><b>Parlons-en</b></p>' +
      '<ul class="formule-inclus"><li>Le nombre de comptes qu\'il vous faut</li><li>Le nombre d\'offres qu\'il vous faut</li><li>' + INCLUS.join('</li><li>') + '</li></ul><a class="btn" data-go="appel">Réserver un appel</a></section></div>' +
      (achat ? '<p class="muted">30 jours satisfait ou remboursé après votre premier abonnement.</p>' : '') +
      '<p class="muted">Prix de lancement, réservé aux 50 premiers abonnés. Vous le gardez tant que vous restez abonné. Au mois, sans engagement. En francs suisses. TVA en sus dès l\'assujettissement.</p>';
    return page({ titre: 'Les formules', ecran: ' gris', sansRuban: true, contenu: h,
      actions: '<div class="actionbar">' + (achat ? '<a class="btn" data-go="liste">Voir mes offres</a>' : '<a class="btn" data-go="appel">Demander un appel</a><a class="btn primary" data-go="liste">Voir mes offres</a>') + '</div>' });
  }

  /* La page du prestataire de paiement, hors de Dicta. Aucun champ réel : rien ne se saisit. */
  function ecranPaiement() {
    var p = PRIX[s.formule], an = s.rythme === 'an', h;
    h = '<div class="mq-px"><div class="mq-px-tete"><span>Paiement sécurisé</span><small>Page de Payrexx, simulée</small></div><div class="mq-px-carte">' +
      '<p>Dicta · XtraDev, Delémont</p><h2>' + p.nom + '</h2><p>' + (an ? 'Abonnement annuel' : 'Abonnement mensuel, sans engagement') + '</p>' +
      '<div class="mq-px-prix">' + chf(montant()) + '<small>' + (an ? 'par an' : 'par mois') + '</small></div>';
    if (s.moyen === null) {
      h += '<p>Moyen de paiement</p><button type="button" data-go="px-twint">TWINT</button><button type="button" data-go="px-carte">Carte</button>';
    } else if (s.moyen === 'twint') {
      h += '<div class="mq-px-twint"><b>TWINT</b>Confirmez le paiement dans l\'application TWINT.</div><button type="button" class="mq-px-payer" data-go="px-confirmer">Confirmer dans TWINT (simulé)</button>';
    } else {
      h += '<div class="mq-px-champ">Numéro de carte</div><div class="mq-px-champ">Date d\'expiration · Code</div><button type="button" class="mq-px-payer" data-go="px-confirmer">Payer ' + chf(montant()) + ' (simulé)</button>';
    }
    return h + '<a class="mq-px-retour" data-go="px-retour">Annuler et revenir à Dicta</a></div></div>';
  }

  function ecranAbsent() {
    return '<div class="mq-absent"><b>Cet écran n\'existe pas aujourd\'hui</b><p>La page des formules n\'a aucun bouton d\'achat' + NB + ': le paiement n\'est pas développé.</p><a class="btn" data-go="formules">Voir la page des formules</a></div>';
  }


  /* ---------- l'administration : les comptes gratuits au bout de leurs offres (pour les appels de Xavier) ---------- */
  var APPELS = [
    { nom: 'Peinture Essai', metier: 'Peintre', date: '10.12.2026', jours: 2, total: 13400, tel: '032 555 01 23' },
    { nom: 'Carrelage Exemple Sàrl', metier: 'Carreleur', date: '07.12.2026', jours: 5, total: 8250, tel: null, courriel: 'contact@carrelage-exemple.invalid' },
    { nom: 'Menuiserie Modèle', metier: 'Menuisier', date: '03.12.2026', jours: 9, total: 21900, tel: '079 555 01 45' }
  ];
  function menuAdmin() {
    function a(d, texte, actif) { return '<a' + (actif ? ' aria-current="page"' : '') + ' data-go="non-simule">' + svg(d) + texte + '</a>'; }
    return '<nav class="tabs" aria-label="Administration">' +
      a('<rect x="3" y="3" width="8" height="8" rx="1.5"/><rect x="13" y="3" width="8" height="8" rx="1.5"/><rect x="3" y="13" width="8" height="8" rx="1.5"/><rect x="13" y="13" width="8" height="8" rx="1.5"/>', 'Tableau') +
      a('<circle cx="12" cy="12" r="8.5"/><circle cx="12" cy="12" r="4.5"/><circle cx="12" cy="12" r="1"/>', 'Prospects') +
      a('<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20c.8-3.6 3.3-5.5 6.5-5.5s5.7 1.9 6.5 5.5"/><path d="M16 4.6a3.5 3.5 0 0 1 0 6.8M18 14.8c2 .7 3.2 2.4 3.6 5.2"/>', 'Clients', true) +
      a('<circle cx="8" cy="9" r="3"/><circle cx="16" cy="9" r="3"/><path d="M2 20c.6-3 2.8-4.5 6-4.5s5.4 1.5 6 4.5M14 15.6c.6-.1 1.3-.1 2-.1 3.2 0 5.4 1.5 6 4.5"/>', 'Équipe') +
      a('<circle cx="5" cy="12" r="1.3"/><circle cx="12" cy="12" r="1.3"/><circle cx="19" cy="12" r="1.3"/>', 'Plus') + '</nav>';
  }
  function ecranAppels() {
    var n = 0, lignes = '', h;
    function puce(texte) { return '<a class="puce-lien" data-go="non-simule">' + texte + '</a>'; }
    APPELS.forEach(function (a, i) {
      if (s.vus[i]) { return; }
      n++;
      lignes += '<div class="plus-ligne mq-appel">' + svg('<path d="M4 21V5l8-2v18M12 8h8v13M4 21h16M8 8h.01M8 12h.01M8 16h.01M16 12h.01M16 16h.01"/>') +
        '<span><b>' + esc(a.nom) + ' <i class="badge role">Compte gratuit</i></b><small>' + a.metier + ' · 5 offres sur 5, la dernière le ' + a.date + '</small>' +
        '<small>Il y a ' + a.jours + ' jours · ' + rond(a.total) + ' chiffrés</small></span>' +
        '<div class="mq-appel-gestes">' +
        (a.tel ? '<a class="btn primary" data-go="appeler-' + i + '">' + svg('<path d="M5 4h4l2 5-2.5 1.5a11 11 0 0 0 5 5L15 13l5 2v4a2 2 0 0 1-2 2A16 16 0 0 1 3 6a2 2 0 0 1 2-2z"/>', null) + a.tel + '</a>'
          : '<small class="mq-sans-tel">Téléphone non saisi · ' + a.courriel + '</small>') +
        '<a class="btn" data-go="fiche-' + i + '">Fiche</a><a class="btn" data-go="vu-' + i + '">Vu</a></div></div>';
    });
    h = '<div class="admin-tete"><h1>Clients</h1><p>' + (n === 0 ? 'Aucun compte à voir.' : (n === 1 ? '1 compte gratuit a fait ses 5 offres.' : n + ' comptes gratuits ont fait leurs 5 offres.')) + '</p></div>' +
      '<nav class="puces-liens filtres-admin" aria-label="Type de compte">' + puce('Tous') + puce('Démos') + puce('Essais') + puce('Comptes') +
      '<a class="puce-lien" aria-current="true" data-go="rien">Offres gratuites faites · ' + n + '</a></nav>' +
      (n ? '<nav class="plus" aria-label="Comptes gratuits au bout de leurs offres">' + lignes + '</nav>' : '<p class="muted">Un compte marqué «' + NB + 'Vu' + NB + '» reste dans «' + NB + 'Tous' + NB + '».</p>');
    return '<div class="app"><header class="bar"><img class="logo mobile-seul" src="img/dicta-logo-sombre.svg" alt="Dicta" width="177" height="64"><span class="role-puce">Administrateur</span></header>' +
      '<main class="screen gris">' + h + '</main>' + (s.snack ? '<div class="snack" role="status"><span>' + s.snack + '</span></div>' : '') + '<div class="bas">' + menuAdmin() + '</div></div>';
  }

  /* ---------- les fenêtres du bas ---------- */
  function fenetre() {
    var o;
    if (s.dessus === 'fin') {
      return '<div class="feuille-fond ouvert"><div class="feuille fin-gratuite" role="dialog" aria-modal="true" aria-labelledby="fin-gratuite-titre"><div class="poignee" aria-hidden="true"></div>' +
        '<h2 id="fin-gratuite-titre">C\'était votre dernière offre gratuite</h2>' +
        '<p>Vos 5 offres restent dans votre compte' + NB + ': vous pouvez les corriger et les envoyer. Pour dicter la suivante, choisissez votre formule.</p>' +
        '<p class="fin-gratuite-prix"><b>Solo, CHF 44 par mois au lieu de CHF 55.</b> Prix de lancement, réservé aux 50 premiers abonnés.</p>' +
        (V === 'auj'
          ? '<a class="btn primary large" data-go="formules">Voir les formules</a><a class="btn large" data-go="fermer">Plus tard</a>'
          : '<a class="btn primary large" data-go="abonner">S\'abonner à Solo</a><p class="mq-garantie">30 jours satisfait ou remboursé.</p><a class="btn large" data-go="formules">Voir les formules</a><p class="mq-liens"><a class="lien" data-go="fermer">Plus tard</a></p>') +
        '</div></div>';
    }
    if (s.dessus === 'rappel') {
      o = OFFRES[s.offre];
      return '<div class="feuille-fond ouvert"><div class="feuille mq-feuille" role="dialog" aria-modal="true" aria-labelledby="rappel-titre"><div class="poignee" aria-hidden="true"></div>' +
        '<h2 id="rappel-titre">Offre prête en ' + pluriel(o.min, 'minute') + '</h2><p>Il vous reste ' + pluriel(reste(), 'offre') + ' gratuite' + (reste() > 1 ? 's' : '') + '.</p>' +
        '<a class="btn primary large" data-go="abonner">S\'abonner · ' + prixEntree() + '</a><a class="btn large" data-go="fermer">Continuer</a></div></div>';
    }
    if (s.dessus === 'abonnement') {
      return '<div class="feuille-fond ouvert"><div class="feuille mq-feuille" role="dialog" aria-modal="true" aria-labelledby="abo-titre"><div class="poignee" aria-hidden="true"></div>' +
        '<h2 id="abo-titre">Dicta Solo</h2><p class="mq-sous">20 offres par mois, 1 utilisateur.</p>' + choixRythme() + boutonsPayer() + garantie() +
        '<p class="mq-liens"><a class="lien" data-go="formules">Équipe ou sur mesure</a><a class="lien" data-go="fermer">Fermer</a></p></div></div>';
    }
    return '';
  }

  /* ---------- les gestes ---------- */
  function apres() {
    if (s.abonne) { return; }
    if (reste() === 0) {
      if (V === 'auj' || V === 'v1' || RET) { s.dessus = 'fin'; } else if (V === 'v2') { s.ecran = 'finplein'; } else { s.ecran = 'mur'; s.motif = null; }
    } else if (V === 'v2' || (RET && s.faites >= 3)) { s.dessus = 'rappel'; }
  }
  function plafond() {
    if (V === 'auj' || V === 'v1') { s.ecran = 'formules'; } else if (DEUX) { s.dessus = 'abonnement'; } else { s.ecran = 'mur'; s.motif = null; }
  }
  function versPaiement(moyen) { s.retour = s.ecran === 'paiement' ? s.retour : s.ecran; s.moyen = moyen; s.dessus = null; s.ecran = 'paiement'; }
  function ferme() { return V === 'v3' && !s.abonne && reste() === 0; }

  function go(a) {
    s.snack = null;
    if (a === 'rien') { return; }
    if (a.indexOf('ouvrir-') === 0) { s.offre = +a.slice(7); s.ecran = 'offre'; s.dessus = null; return; }
    if (a.indexOf('vu-') === 0) { s.vus[+a.slice(3)] = true; s.snack = 'Retiré de la liste.'; return; }
    if (a.indexOf('appeler-') === 0) { s.snack = 'Le téléphone compose le ' + APPELS[+a.slice(8)].tel + '.'; return; }
    if (a.indexOf('fiche-') === 0) { s.snack = 'La fiche du compte existe déjà' + NB + ': on y offre aussi des offres en plus.'; return; }
    switch (a) {
      case 'liste': case 'consulter': s.ecran = 'liste'; s.dessus = null; break;
      case 'micro':
        s.dessus = null;
        if (s.abonne) { s.ecran = 'dictee'; } else if (reste() === 0) { plafond(); } else if (V === 'v3' && s.faites >= 1) { s.ecran = 'intercalaire'; } else { s.ecran = 'dictee'; }
        break;
      case 'dicter': s.ecran = 'dictee'; break;
      case 'terminer':
        if (reste() === 0) { s.ecran = 'liste'; s.snack = 'Le prototype s\'arrête à 5 offres' + NB + ': abonné, la dictée reprend.'; break; }
        s.faites++; s.offre = s.faites - 1; s.ecran = 'offre'; s.dessus = null; apres();
        break;
      case 'ruban':
        if (V === 'auj' || V === 'v1') { s.ecran = 'formules'; s.dessus = null; } else { s.dessus = 'abonnement'; }
        break;
      case 'abonner':
        if (V === 'v1') { s.formule = 'solo'; s.rythme = 'mois'; versPaiement(null); } else { s.dessus = 'abonnement'; }
        break;
      case 'formules': s.ecran = 'formules'; s.dessus = null; break;
      case 'fermer': s.dessus = null; break;
      case 'plus-tard': s.ecran = 'offre'; s.dessus = null; break;
      case 'rythme-mois': s.rythme = 'mois'; break;
      case 'rythme-an': s.rythme = 'an'; break;
      case 'choisir-solo': s.formule = 'solo'; versPaiement(null); break;
      case 'choisir-equipe': s.formule = 'equipe'; versPaiement(null); break;
      case 'twint': case 'carte': versPaiement(a); break;
      case 'px-twint': s.moyen = 'twint'; break;
      case 'px-carte': s.moyen = 'carte'; break;
      case 'px-confirmer': s.abonne = true; s.ecran = 'liste'; s.dessus = null; break;
      case 'px-retour': s.ecran = s.retour || 'liste'; s.dessus = null; break;
      case 'generer': s.ecran = 'pdf'; break;
      case 'envoyer': if (ferme()) { s.ecran = 'mur'; s.motif = 'envoi'; } else { s.snack = 'Envoi simulé.'; } break;
      case 'telecharger': if (ferme()) { s.ecran = 'mur'; s.motif = 'pdf'; } else { s.snack = 'Téléchargement simulé.'; } break;
      case 'appel': s.snack = 'Dans l\'application' + NB + ': la page «' + NB + 'Demander un appel' + NB + '».'; break;
      default: s.snack = 'Ce geste reste en dehors du prototype.';
    }
  }

  function rendre() {
    var e = { liste: ecranListe, offre: ecranOffre, pdf: ecranPdf, dictee: ecranDictee, intercalaire: ecranIntercalaire, finplein: ecranFinPlein, mur: ecranMur, formules: ecranFormules, paiement: ecranPaiement, absent: ecranAbsent, appels: ecranAppels }[s.ecran];
    document.body.className = s.ecran === 'appels' ? 'admin' : '';
    document.body.innerHTML = e() + fenetre();
    window.scrollTo(0, 0);
  }

  /* ---------- le moment de départ, choisi par la page ---------- */
  function depart() {
    s = { faites: 2, ecran: 'liste', offre: 1, dessus: null, abonne: false, formule: 'solo', rythme: (V === 'v3' || (RET && V !== 'retm')) ? 'an' : 'mois', moyen: null, motif: null, snack: null, retour: 'liste', vus: {} };
    if (V === 'admin') { s.ecran = 'appels'; return; }
    switch (MOMENT) {
      case 'micro': go('micro'); break;
      case 'prete': s.faites = 3; s.offre = 2; s.ecran = 'offre'; apres(); break;
      case 'derniere': s.faites = 5; s.offre = 4; s.ecran = 'offre'; apres(); break;
      case 'plafond': s.faites = 5; plafond(); break;
      case 'abonner': s.faites = 3; go('ruban'); break;
      case 'carte': s.faites = 3; go(V === 'auj' ? 'ruban' : 'abonner'); break;
      case 'paiement':
        s.faites = 5;
        if (V === 'auj') { s.ecran = 'absent'; } else { versPaiement(V === 'v1' ? null : 'twint'); s.retour = 'liste'; }
        break;
      case 'paye':
        s.faites = 5;
        if (V === 'auj') { s.ecran = 'absent'; } else { s.abonne = true; }
        break;
      default: break;
    }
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
})();
