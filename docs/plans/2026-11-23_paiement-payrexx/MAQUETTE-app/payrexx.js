/* Prototype cliquable du paiement par Payrexx (chantier 2026-11-23_paiement-payrexx, maquette du 7 décembre 2026,
   troisième passage). Rien n'est enregistré, rien n'est payé.
   Adresse : ecran.html#b/<moment>/<tour>/<formule>/<rôle>. Version B seule (retenue par Xavier le 7 décembre).
   Moments : souscrire, abonne, refuse. Formules : solo, equipe. Rôles (Équipe) : titulaire, membre.
   Règles : Solo bloqué dès le refus ; Équipe, bandeau tout de suite et dictée fermée 2 jours plus tard (SPEC B3).
   Le balisage reprend les gabarits Twig de la version servie (560e97e) ; les classes « mq- » sont les ajouts (payrexx.css). */
(function () {
  'use strict';
  var H = location.hash.slice(1).split('/');
  var MOMENT = H[1] || 'souscrire', FORMULE_DEPART = H[3] === 'equipe' ? 'equipe' : 'solo', ROLE = H[4] === 'membre' ? 'membre' : 'titulaire';
  var NB = String.fromCharCode(160);
  var TITULAIRE = 'Luc Essai';
  /* Les prix de Abonnement::FORMULES (lancement), en francs. Équipe : 100 offres par mois (Xavier, 7 décembre). */
  var FORMULES = {
    solo: { nom: 'Dicta Solo', mois: 44, an: 468, offres: 20, places: 1 },
    equipe: { nom: 'Dicta Équipe', mois: 88, an: 948, offres: 100, places: 3 }
  };
  var s, minuteur = null;

  function svg(d, cl, sw) { return '<svg' + (cl === null ? '' : ' class="' + (cl || 'i') + '"') + ' viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="' + (sw || 1.8) + '" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + d + '</svg>'; }
  var IC = {
    micro: svg('<rect x="9" y="3" width="6" height="11" rx="3"/><path d="M5 11a7 7 0 0 0 14 0M12 18v3"/>', null, 1.9),
    cadenas: svg('<rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/>', null, 1.9),
    juste: svg('<path d="M5 12.5l4.5 4.5L19 7.5"/>', null, 2.2),
    bouclier: svg('<path d="M12 3l7 3v5c0 4.5-3 8.3-7 10-4-1.7-7-5.5-7-10V6z"/><path d="M8.5 12l2.5 2.5 4.5-4.5"/>', null, 1.8)
  };
  function f() { return FORMULES[s.formule]; }
  function chf(n) { return 'CHF' + NB + n; }
  function parMoisAn() { return Math.floor(f().an / 12); }
  function prix() { return s.rythme === 'an' ? chf(f().an) : chf(f().mois); }
  /* Changement de formule (SPEC A6) : exemple de la maquette, 15 jours de Solo restants sur 30 à CHF 44, soit CHF 22 déduits. */
  var DEDUIT = 22;
  function montantDu() { var plein = s.rythme === 'an' ? f().an : f().mois; return chf(s.changement ? plein - DEDUIT : plein); }
  function offresTexte() { return f().offres === null ? '<span class="mq-a-fixer">?? offres</span>' : f().offres + NB + 'offres'; }
  function quota() { return f().offres === null ? '<span class="mq-a-fixer">??</span>' : String(f().offres); }
  function places() { return f().places + NB + (f().places > 1 ? 'utilisateurs' : 'utilisateur'); }
  function fin() { return s.rythme === 'an' ? '6' + NB + 'décembre' + NB + '2027' : '6' + NB + 'janvier'; }
  function prochain() { return s.rythme === 'an' ? '7' + NB + 'décembre' + NB + '2027' : '7' + NB + 'janvier'; }
  var FERMETURE = '9' + NB + 'janvier';
  function equipe() { return s.formule === 'equipe'; }
  function autreFormule() { return equipe() ? 'solo' : 'equipe'; }
  function membre() { return equipe() && ROLE === 'membre'; }
  /* refuse : Solo bloqué ; delai : Équipe, refus annoncé, dictée encore ouverte ; ferme : Équipe, 2 jours passés. */
  function dicte() { return s.etat === 'abonne' || s.etat === 'arrete' || s.etat === 'delai'; }
  function bloquePaiement() { return s.etat === 'refuse' || s.etat === 'ferme'; }

  /* ---------- la coque d'un écran ---------- */
  function ruban() {
    if (s.etat === 'gratuit' || s.etat === 'echec') {
      return '<div class="ruban-demo ruban-gratuit ruban-alerte" role="note"><span><b>Vos 5 offres gratuites sont faites</b></span><a class="btn" data-go="fenetre">S\'abonner</a></div>';
    }
    if (membre() && (s.etat === 'delai' || bloquePaiement())) {
      return '<div class="ruban-demo ruban-gratuit ruban-alerte" role="note"><span><b>' + texteMembre() + '</b></span></div>';
    }
    if (s.etat === 'delai' || bloquePaiement()) {
      var texte = s.etat === 'delai' ? 'Paiement refusé. Dictée jusqu\'au ' + FERMETURE : 'Paiement refusé';
      return '<div class="ruban-demo ruban-gratuit ruban-alerte" role="note"><span><b>' + texte + '</b></span><a class="btn" data-go="bloque">Payer</a></div>';
    }
    return '';
  }
  /* Le membre ne voit ni prix ni paiement : seulement l'état de la dictée et qui règle (SPEC C4). */
  function texteMembre() {
    return (s.etat === 'delai' ? 'Dictée ouverte jusqu\'au ' + FERMETURE : 'Dictée fermée') + NB + ': abonnement géré par ' + TITULAIRE;
  }
  function onglets() {
    function a(cle, d, texte) { return '<a' + (cle === s.ecran ? ' aria-current="page"' : '') + ' data-go="' + (cle === 'liste' ? 'liste' : 'non-simule') + '">' + svg(d) + texte + '</a>'; }
    var micro = !dicte()
      ? '<a class="micro-central verrou" data-go="micro" aria-label="Payer pour dicter"><span>' + IC.cadenas + '</span><em class="bulle mobile-seul">' + (membre() ? 'Dictée fermée' : bloquePaiement() ? 'Payer pour dicter' : 'S\'abonner pour dicter') + '</em><b class="pc-seul">Dicter une offre</b></a>'
      : '<button class="micro-central" type="button" aria-label="Dicter une offre" data-go="micro"><span>' + IC.micro + '</span><b class="pc-seul">Dicter une offre</b></button>';
    return '<nav class="tabs" aria-label="Sections">' +
      a('liste', '<path d="M7 3h7l5 5v13H7z"/><path d="M14 3v5h5M10 13h6M10 17h6"/>', 'Offres') +
      a('clients', '<circle cx="9" cy="8" r="3.5"/><path d="M3 20c0-3.3 2.7-6 6-6s6 2.7 6 6"/><path d="M16 4.5a3.5 3.5 0 0 1 0 7M18 14c2 .7 3 2.7 3 6"/>', 'Clients') + micro +
      a('factures', '<path d="M6 3h12v18l-3-2-3 2-3-2-3 2z"/><path d="M9 8h6M9 12h6M9 16h3"/>', 'Factures') +
      '<a class="mobile-seul" data-go="reglages"><svg class="i" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><circle cx="5" cy="12" r="2"/><circle cx="12" cy="12" r="2"/><circle cx="19" cy="12" r="2"/></svg>Plus</a></nav>';
  }
  function page(o) {
    return '<div class="app"><header class="bar">' + (o.retour ? '<a class="back" data-go="' + o.retour[1] + '">' + o.retour[0] + '</a>' : '') + '<h1>' + o.titre + '</h1>' +
      '<a class="vers-site mobile-seul" data-go="rien"><img class="logo" src="img/dicta-logo-sombre.svg" alt="" width="177" height="64"></a></header>' +
      (o.sansRuban ? '' : ruban()) + '<main class="screen' + (o.ecran || '') + '">' + o.contenu + '</main>' +
      (s.snack ? '<div class="snack" role="status"><span>' + s.snack + '</span></div>' : '') +
      '<div class="bas">' + (o.actions || '') + (o.menu ? onglets() : '') + '</div></div>';
  }
  function attente(texte) { return '<div class="mq-attente" role="status"><i aria-hidden="true"></i><span>' + texte + '</span></div>'; }
  function bandeauAbonne() {
    var t = s.repris ? 'Paiement reçu, dictée rouverte.'
      : s.change ? 'Vous voici sur ' + f().nom + '. ' + offresTexte() + ' par mois.'
      : 'Abonnement ouvert. ' + offresTexte() + ' par mois.';
    return '<p class="abonne" role="status">' + IC.juste + '<span>' + t + '</span></p>';
  }
  function simul(geste, texte) { return '<button type="button" class="mq-simul" data-go="' + geste + '">Maquette' + NB + ': ' + texte + '</button>'; }

  /* ---------- les écrans ---------- */
  var OFFRES = [['Boiseries, cuisine', 'Café du Marché', 'CHF 2’008.00'], ['Chambre d\'enfant', 'Aline Monnin', 'CHF 1’010.00'], ['Façade nord, crépi', 'Marc Chappuis', 'CHF 6’480.00']];
  function ecranListe() {
    var h = '<p class="muted ent">Peinture Essai</p>';
    if (s.etat === 'attente') { h += attente('Paiement en cours de confirmation.'); }
    if (s.etat === 'abonne' && s.vient_de_payer) { h += bandeauAbonne(); }
    h += '<div class="cat liste"><h5>Offres</h5><span>' + OFFRES.length + '</span></div>';
    OFFRES.forEach(function (o, i) {
      h += '<a class="ocard" data-go="non-simule"><span class="l1"><b class="titre">' + o[0] + '</b><span class="status relue">Prête</span></span><span class="l2"><span>' + o[1] + ' · Offre ' + (5 - i) + '</span><b>' + o[2] + '</b></span></a>';
    });
    if (s.etat === 'delai') { h += simul('deux-jours', 'deux jours plus tard, le 9' + NB + 'janvier'); }
    if (membre() && s.etat === 'abonne') { h += simul('simul-refus', 'le paiement de l\'équipe est refusé'); }
    return page({ titre: 'Mes offres', ecran: ' gris avec-rond', contenu: h, menu: true });
  }

  function ecranAbonnement() {
    var h = '<div class="achat">', actions = '';
    var refus = s.etat === 'refuse' || s.etat === 'delai' || s.etat === 'ferme';
    if (s.etat === 'attente') {
      h += attente('Paiement en cours de confirmation.');
    } else if (s.etat === 'echec') {
      h += '<p class="alerte bad" role="alert">Paiement non abouti. Rien n\'a été prélevé.</p><a class="btn primary large principal" data-go="fenetre">Réessayer</a>';
    } else if (s.etat === 'gratuit') {
      h += '<a class="btn primary large principal" data-go="fenetre">S\'abonner</a>';
    } else {
      if (s.etat === 'abonne') { h += bandeauAbonne(); }
      if (s.etat === 'refuse' || s.etat === 'ferme') {
        h += '<p class="alerte bad" role="alert">Paiement du 7' + NB + 'janvier refusé. La dictée est fermée' + (equipe() ? ' pour toute l\'équipe' : '') + ', vos offres restent accessibles.</p>';
      }
      if (s.etat === 'delai') {
        h += '<p class="alerte bad" role="alert">Paiement du 7' + NB + 'janvier refusé. La dictée se ferme le ' + FERMETURE + ' pour toute l\'équipe.</p>';
      }
      if (s.etat === 'arrete') { h += '<p class="alerte info" role="status">Renouvellement arrêté. Dictée jusqu\'au ' + fin() + '.</p>'; }
      h += '<div class="card etat-abonnement"><b>' + f().nom + ', ' + (s.rythme === 'an' ? 'à l\'année' : 'au mois') + '</b>' +
        (equipe() ? '<span>' + places() + '</span>' : '') +
        '<span>' + s.dictees + ' offres sur ' + quota() + ', repart le ' + prochain() + '</span>' +
        (membre() ? '<span>Géré par ' + TITULAIRE + ', titulaire du compte</span>' : '') +
        (!membre() && s.etat === 'abonne' ? '<span>Prochain paiement' + NB + ': ' + prochain() + ', ' + prix() + ', Visa 4242</span>' : '') +
        (!membre() && refus ? '<span>Visa 0002</span>' : '') + '</div>';
      if (!membre() && refus) {
        h += '<a class="btn primary large principal" data-go="espace">Changer de carte</a>';
      }
      if (!membre() && s.etat === 'abonne') {
        h += '<div class="mq-gestes"><a class="btn large" data-go="espace">Changer de carte</a></div>';
        h += '<p class="liens"><a class="lien" data-go="changer">Passer à ' + FORMULES[autreFormule()].nom + '</a></p>';
        if (s.dessus === 'arret') {
          h += '<div class="card"><p><b>Arrêter le renouvellement' + NB + '?</b></p><p>Vous dictez jusqu\'au ' + fin() + ', puis plus rien n\'est prélevé.</p>' +
            '<div class="mq-gestes"><a class="btn large" data-go="arreter">Arrêter</a><a class="btn primary large" data-go="garder">Garder</a></div></div>';
        } else {
          h += '<p class="liens"><a class="lien" data-go="demander-arret">Arrêter le renouvellement</a></p>';
        }
      }
      if (s.etat === 'abonne') { h += simul('simul-refus', 'simuler le refus du paiement du 7' + NB + 'janvier'); }
      if (!membre()) { h += '<p class="muted">Reçus par courriel, envoyés par Payrexx.</p>'; }
      if (dicte()) { actions = '<div class="actionbar"><button class="btn primary grand" type="button" data-go="micro">Dicter une offre</button></div>'; }
    }
    h += '</div>';
    return page({ titre: 'Abonnement', retour: ['Réglages', 'reglages'], ecran: ' gris', contenu: h, actions: actions, sansRuban: true });
  }

  function ecranReglages() {
    var etat = { gratuit: 'Offres gratuites faites', echec: 'Offres gratuites faites', attente: 'Paiement en cours', abonne: (equipe() ? 'Équipe' : 'Solo') + ', au mois', arrete: 'Jusqu\'au ' + fin(), refuse: 'Paiement refusé', delai: 'Paiement refusé', ferme: 'Paiement refusé' }[s.etat];
    var h = '<nav class="plus" aria-label="Réglages">' + (membre() ? '' : '<a class="plus-ligne" data-go="abonnement">' + svg('<rect x="3" y="6" width="18" height="13" rx="2"/><path d="M3 10h18"/>') + '<span><b>Abonnement</b><small>' + etat + '</small></span></a>') +
      '<a class="plus-ligne" data-go="non-simule">' + svg('<path d="M4 6h16v12H4z"/><path d="m4 7 8 6 8-6"/>') + '<span><b>Courriels</b><small>Rappels et avis</small></span></a></nav>';
    return page({ titre: 'Réglages', ecran: ' gris', contenu: h, menu: true });
  }

  function boutonsCartes() {
    return '<button type="button" data-go="px-ok">Visa 4242 4242 4242 4242<small>carte d\'essai acceptée</small></button>' +
      '<button type="button" data-go="px-refus">Visa 4000 0000 0000 0002<small>carte d\'essai refusée</small></button>' +
      '<button type="button" data-go="px-ok">TWINT<small>toujours accepté en mode test</small></button>';
  }
  function ecranPayrexx() {
    var h = '<div class="mq-px"><div class="mq-px-tete"><span>Paiement sécurisé</span><small>Page de Payrexx, imitée</small></div><div class="mq-px-carte">';
    if (s.ecran === 'espace') {
      h += '<p>Votre abonnement · XtraDev</p><h2>' + f().nom + '</h2><p>Moyen de paiement</p>';
      if (s.erreur_px) { h += '<p class="mq-px-erreur">Carte refusée. Essayez une autre carte.</p>'; }
      h += boutonsCartes() + '<a class="mq-px-retour" data-go="px-retour">Revenir à Dicta</a>';
    } else {
      h += '<p>Dicta · XtraDev, Delémont</p><h2>' + f().nom + '</h2><p>' + (s.rythme === 'an' ? 'Abonnement annuel' : 'Abonnement mensuel, sans engagement') + '</p>' +
        '<div class="mq-px-prix">' + montantDu() + '.00<small>' + (s.changement ? 'aujourd\'hui, puis ' + prix() + (s.rythme === 'an' ? ' par an' : ' par mois') : (s.rythme === 'an' ? 'par an' : 'par mois')) + '</small></div>';
      if (s.erreur_px) { h += '<p class="mq-px-erreur">Carte refusée. Essayez une autre carte ou TWINT.</p>'; }
      h += boutonsCartes() + '<a class="mq-px-retour" data-go="px-abandon">Annuler et revenir à Dicta</a>';
    }
    return h + '</div></div>';
  }

  /* ---------- les fenêtres du bas ---------- */
  function feuille(id, contenu, classe) {
    return '<div class="feuille-fond ouvert"><div class="feuille feuille-achat' + (classe || '') + '" role="dialog" aria-modal="true" aria-labelledby="' + id + '"><div class="poignee" aria-hidden="true"></div><div class="achat">' + contenu + '</div></div></div>';
  }
  function fenetreAbonnement() {
    var F = f(), an = s.rythme === 'an', economie = F.mois * 12 - F.an;
    var mesure = '<a class="lien" data-go="mesure">Sur mesure</a>';
    var autre = s.changement ? '<p class="mq-abo-plus">Besoin de plus' + NB + '? ' + mesure + '</p>'
      : equipe() ? '<p class="mq-abo-plus">Autre formule' + NB + ': <a class="lien" data-go="formule-solo">Solo</a> · ' + mesure + '</p>'
      : '<p class="mq-abo-plus">Besoin de plus' + NB + '? <a class="lien" data-go="formule-equipe">Équipe</a> · ' + mesure + '</p>';
    var bouton = s.changement ? 'Passer à ' + F.nom + ' · ' + montantDu() : 'S\'abonner · ' + prix() + (an ? ' / an' : ' / mois');
    return feuille('abo-titre',
      '<div class="mq-abo-tete"><small>' + F.nom + '</small><button type="button" class="mq-fermer" data-go="fermer" aria-label="Fermer">×</button></div>' +
      '<h2 id="abo-titre">Vos prochaines offres, en quelques minutes</h2>' +
      '<p class="mq-abo-sous"><b>' + offresTexte() + ' par mois</b> · ' + places() + '</p>' +
      '<div class="mq-abo-choix" role="radiogroup" aria-label="Rythme de paiement">' +
      '<a class="mq-abo-carte" role="radio" data-go="rythme-mois" aria-checked="' + !an + '"><i class="mq-coche" aria-hidden="true"></i><span class="mq-abo-rythme">Au mois</span><b class="mq-abo-prix">' + chf(F.mois) + '</b><span>par mois</span><small>Sans engagement</small></a>' +
      '<a class="mq-abo-carte" role="radio" data-go="rythme-an" aria-checked="' + an + '"><i class="mq-coche" aria-hidden="true"></i><span class="mq-abo-rythme">À l\'année</span><b class="mq-abo-prix">' + chf(parMoisAn()) + '</b><span>par mois</span><small>' + chf(F.an) + ' facturés par an</small><em class="mq-badge">' + chf(economie) + ' économisés par an</em></a>' +
      '</div>' +
      '<a class="btn primary large principal" data-go="payer">' + bouton + '</a>' +
      (s.changement ? '<p class="mq-abo-note">' + chf(DEDUIT) + ' déduits pour vos jours restants, puis ' + prix() + (an ? ' par an' : ' par mois') + '.</p>'
        : '<p class="mq-abo-note">Carte ou TWINT · ' + (an ? chf(F.an) + ' facturés annuellement' : 'Résiliable à tout moment') + '</p>') +
      '<div class="mq-abo-garantie">' + IC.bouclier + '<span><b>30 jours satisfait ou remboursé</b></span></div>' +
      autre, ' mq-abo');
  }
  function fenetreRefus() {
    var texte = s.etat === 'delai'
      ? 'La dictée reste ouverte jusqu\'au ' + FERMETURE + ' pour toute l\'équipe, puis se ferme.'
      : 'La dictée est fermée' + (equipe() ? ' pour toute l\'équipe' : '') + '. Vos offres restent accessibles.';
    return feuille('refus-titre', '<h2 id="refus-titre">Paiement refusé</h2><p>' + texte + '</p>' +
      '<a class="btn primary large principal" data-go="espace">Changer de carte</a><p class="liens"><a class="lien" data-go="fermer">Plus tard</a></p>');
  }
  /* Sur mesure : cinq champs, entreprise et courriel préremplis par le compte (SPEC A7). */
  function fenetreMesure() {
    function champ(id, label, type, valeur, aide) {
      return '<label class="mq-champ" for="' + id + '"><span>' + label + '</span><input id="' + id + '" type="' + type + '"' + (valeur ? ' value="' + valeur + '"' : '') + (aide ? ' placeholder="' + aide + '"' : '') + (type === 'number' ? ' inputmode="numeric" min="1"' : '') + '></label>';
    }
    return feuille('mesure-titre',
      '<div class="mq-abo-tete"><h2 id="mesure-titre">Une offre à votre taille</h2><button type="button" class="mq-fermer" data-go="fermer" aria-label="Fermer">×</button></div>' +
      '<div class="mq-champs-deux">' + champ('mq-offres', 'Offres par mois, environ', 'number', '', '200') + champ('mq-places', 'Utilisateurs, environ', 'number', '', '8') + '</div>' +
      champ('mq-entreprise', 'Entreprise', 'text', 'Peinture Essai', '') +
      champ('mq-courriel', 'Courriel', 'email', 'luc@peinture-essai.ch', '') +
      champ('mq-tel', 'Téléphone', 'tel', '', '032 000 00 00') +
      '<a class="btn primary large principal" data-go="mesure-envoyer">Demander une offre</a>' +
      '<p class="mq-abo-note">Réponse par courriel.</p>' +
      '<p class="mq-abo-plus"><a class="lien" data-go="fenetre">Revenir aux formules</a></p>', ' mq-abo');
  }
  function fenetre() {
    if (s.dessus === 'fenetre') { return fenetreAbonnement(); }
    if (s.dessus === 'bloque') { return fenetreRefus(); }
    if (s.dessus === 'mesure') { return fenetreMesure(); }
    return '';
  }
  function annulerChangement() {
    if (s.changement) { s.formule = s.formuleAvant; s.changement = false; }
  }

  /* ---------- les gestes ---------- */
  function confirmer() {
    s.etat = 'attente';
    s.ecran = 'liste';
    if (minuteur) { clearTimeout(minuteur); }
    minuteur = setTimeout(function () { s.etat = 'abonne'; s.vient_de_payer = true; rendre(); }, 2500);
  }
  function refuser() {
    s.etat = equipe() ? 'delai' : 'refuse';
    s.ecran = 'liste';
    s.dessus = membre() ? null : 'bloque';
    s.repris = false;
  }
  function go(a) {
    s.snack = null;
    switch (a) {
      case 'rien': return;
      case 'liste': s.ecran = 'liste'; s.dessus = null; s.vient_de_payer = false; break;
      case 'reglages': s.ecran = 'reglages'; s.dessus = null; break;
      case 'abonnement': s.ecran = 'abonnement'; s.dessus = null; break;
      case 'fenetre': s.dessus = 'fenetre'; break;
      case 'bloque': s.dessus = 'bloque'; break;
      case 'fermer': if (s.dessus === 'fenetre') { annulerChangement(); } s.dessus = null; break;
      case 'mesure': s.dessus = 'mesure'; break;
      case 'mesure-envoyer': annulerChangement(); s.dessus = null; s.snack = 'Demande envoyée. Réponse par courriel.'; break;
      case 'changer': s.changement = true; s.formuleAvant = s.formule; s.formule = autreFormule(); s.dessus = 'fenetre'; break;
      case 'rythme-mois': s.rythme = 'mois'; break;
      case 'rythme-an': s.rythme = 'an'; break;
      case 'formule-equipe': s.formule = 'equipe'; break;
      case 'formule-solo': s.formule = 'solo'; break;
      case 'micro':
        if (dicte()) { s.snack = 'La dictée s\'ouvre.'; }
        else if (bloquePaiement() && membre()) { s.snack = texteMembre() + '.'; }
        else if (bloquePaiement()) { s.dessus = 'bloque'; }
        else if (s.etat === 'attente') { s.snack = 'Paiement en cours de confirmation.'; }
        else { s.dessus = 'fenetre'; }
        break;
      case 'payer': s.dessus = null; s.erreur_px = false; s.ecran = 'payrexx'; break;
      case 'espace': s.dessus = null; s.erreur_px = false; s.ecran = 'espace'; break;
      case 'px-ok':
        s.erreur_px = false;
        s.repris = s.etat === 'refuse' || s.etat === 'delai' || s.etat === 'ferme';
        s.change = s.changement; s.changement = false;
        confirmer();
        break;
      case 'px-refus': s.erreur_px = true; break;
      case 'px-abandon':
        s.erreur_px = false;
        if (s.changement) { annulerChangement(); s.ecran = 'abonnement'; s.snack = 'Formule inchangée' + NB + ': vous restez sur ' + f().nom + '.'; break; }
        s.etat = 'echec'; s.ecran = 'liste'; s.snack = 'Paiement annulé. Rien n\'a été prélevé.'; break;
      case 'px-retour': s.erreur_px = false; s.ecran = 'abonnement'; break;
      case 'demander-arret': s.dessus = 'arret'; break;
      case 'garder': s.dessus = null; break;
      case 'arreter': s.dessus = null; s.etat = 'arrete'; break;
      case 'simul-refus': refuser(); break;
      case 'deux-jours': s.etat = 'ferme'; s.dessus = membre() ? null : 'bloque'; break;
      default: s.snack = 'Ce geste reste en dehors du prototype.';
    }
  }
  function rendre() {
    var e = { liste: ecranListe, abonnement: ecranAbonnement, reglages: ecranReglages, payrexx: ecranPayrexx, espace: ecranPayrexx }[s.ecran];
    /* Pendant un changement non payé, l'écran du fond garde l'ancienne formule ; seule la fenêtre montre la nouvelle. */
    var fond;
    if (s.changement && s.ecran !== 'payrexx') { var cible = s.formule; s.formule = s.formuleAvant; fond = e(); s.formule = cible; } else { fond = e(); }
    document.body.innerHTML = fond + (s.ecran === 'payrexx' || s.ecran === 'espace' ? '' : fenetre());
    window.scrollTo(0, 0);
  }
  function depart() {
    s = { etat: 'gratuit', ecran: 'liste', dessus: null, formule: FORMULE_DEPART, rythme: 'mois', snack: null, erreur_px: false, vient_de_payer: false, repris: false, dictees: MOMENT === 'souscrire' ? 0 : 3 };
    if (MOMENT === 'abonne' || (MOMENT === 'souscrire' && membre())) { s.etat = 'abonne'; s.ecran = membre() ? 'liste' : 'abonnement'; }
    if (MOMENT === 'refuse') { refuser(); }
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
