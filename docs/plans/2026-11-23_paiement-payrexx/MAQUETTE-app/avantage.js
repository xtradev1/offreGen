/* Prototype cliquable des avantages (chantier 2026-11-23_paiement-payrexx, maquette du 10 décembre 2026).
   Rien n'est enregistré, rien n'est payé.
   Adresse : avantage.html#admin/<tour> (la fiche d'un compte, dans l'administration) ou avantage.html#client/<tour>
   (la fenêtre d'abonnement que voit ce client). La fiche envoie l'avantage à la page qui porte les deux cadres
   (postMessage), qui le relaie au cadre du client.
   Le balisage reprend templates/admin/artisan.html.twig et le prototype du 7 décembre ; les classes « mq- » sont les ajouts. */
(function () {
  'use strict';
  var VUE = location.hash.slice(1).split('/')[0] === 'client' ? 'client' : 'admin';
  var NB = String.fromCharCode(160);
  var PRIX = 44, DEBUT = new Date(2026, 11, 10);
  /* etat : aucun (rien de posé), pose (posé, client pas encore abonné), cours (client abonné, avantage en cours). */
  var minuteur = null;
  var s = { etat: 'aucun', feuille: false, sorte: 'reduit', pour: 50, mois: 3, payes: 0, snack: '' };

  function chf(n) { return 'CHF' + NB + (Math.round(n * 100) % 100 === 0 ? String(Math.round(n)) : n.toFixed(2)); }
  function reduit() { return Math.round(PRIX * (100 - s.pour)) / 100; }
  function jour(n) {
    var d = new Date(DEBUT.getFullYear(), DEBUT.getMonth() + n, DEBUT.getDate());
    return ('0' + d.getDate()).slice(-2) + '.' + ('0' + (d.getMonth() + 1)).slice(-2) + '.' + d.getFullYear();
  }
  var MOIS = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];
  function jourMots(n) {
    var d = new Date(DEBUT.getFullYear(), DEBUT.getMonth() + n, DEBUT.getDate());
    return d.getDate() + NB + MOIS[d.getMonth()] + NB + d.getFullYear();
  }
  function duree(n) { return n === 12 ? '1' + NB + 'an' : n + NB + 'mois'; }
  function titre() {
    return s.sorte === 'reduit' ? s.pour + NB + '% pendant ' + duree(s.mois)
      : (s.mois === 12 ? 'Première année offerte' : s.mois === 1 ? 'Premier mois offert' : duree(s.mois) + ' offerts');
  }
  function titreMin() { var x = titre(); return x.charAt(0).toLowerCase() + x.slice(1); }
  function cout() { return s.sorte === 'reduit' ? (PRIX - reduit()) * s.mois : PRIX * s.mois; }

  /* Le calendrier des prélèvements. avecEtat : la fiche d'un abonné dit ce qui est déjà passé. */
  function calendrier(avecEtat) {
    var l = [], i;
    function ligne(quand, quoi, montant, fait) {
      return '<li' + (fait ? ' class="mq-fait"' : '') + '><time>' + quand + '</time><span>' + quoi + '</span><b>' + montant + '</b></li>';
    }
    if (s.sorte === 'reduit') {
      if (avecEtat) {
        for (i = 0; i < s.mois && i < 4; i++) { l.push(ligne(jour(i), i < s.payes ? 'payé' : 'prévu', chf(reduit()), i < s.payes)); }
        if (s.mois > 4) { l.push(ligne('…', 'jusqu\'au ' + jour(s.mois - 1), chf(reduit()), false)); }
      } else {
        l.push(ligne('Jour 1', 'à l\'abonnement', chf(reduit()), false));
        if (s.mois > 1) { l.push(ligne(s.mois === 2 ? 'Mois 2' : 'Mois 2 à ' + s.mois, 'prélevé tout seul', chf(reduit()), false)); }
      }
      l.push(ligne(avecEtat ? jour(s.mois) : 'Mois ' + (s.mois + 1), 'puis chaque mois', chf(PRIX), false));
    } else {
      l.push(ligne(avecEtat ? jour(0) : 'Jour 1', 'carte enregistrée', chf(0), avecEtat));
      l.push(ligne(avecEtat ? jour(s.mois) : 'Mois ' + (s.mois + 1), 'puis chaque mois', chf(PRIX), false));
    }
    return '<ul class="mq-cal">' + l.join('') + '</ul>';
  }

  /* ---------- la fiche d'un compte, dans l'administration ---------- */
  function menu() {
    function a(texte, d, actif) { return '<a' + (actif ? ' aria-current="page"' : '') + ' data-go="rien"><svg class="i" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + d + '</svg>' + texte + '</a>'; }
    return '<nav class="tabs" aria-label="Administration">' +
      a('Tableau', '<rect x="3" y="3" width="8" height="8" rx="1.5"/><rect x="13" y="3" width="8" height="8" rx="1.5"/><rect x="3" y="13" width="8" height="8" rx="1.5"/><rect x="13" y="13" width="8" height="8" rx="1.5"/>') +
      a('Prospects', '<circle cx="12" cy="12" r="8.5"/><circle cx="12" cy="12" r="4.5"/><circle cx="12" cy="12" r="1"/>') +
      a('Clients', '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20c.8-3.6 3.3-5.5 6.5-5.5s5.7 1.9 6.5 5.5"/><path d="M16 4.6a3.5 3.5 0 0 1 0 6.8M18 14.8c2 .7 3.2 2.4 3.6 5.2"/>', true) +
      a('Équipe', '<circle cx="8" cy="9" r="3"/><circle cx="16" cy="9" r="3"/><path d="M2 20c.6-3 2.8-4.5 6-4.5s5.4 1.5 6 4.5M14 15.6c.6-.1 1.3-.1 2-.1 3.2 0 5.4 1.5 6 4.5"/>') +
      a('Plus', '<circle cx="5" cy="12" r="1.3"/><circle cx="12" cy="12" r="1.3"/><circle cx="19" cy="12" r="1.3"/>') + '</nav>';
  }
  function carteAvantage() {
    var h = '<section class="card mq-av" aria-labelledby="titre-avantage"><h2 id="titre-avantage">Avantage</h2>';
    if (s.etat === 'aucun') {
      h += '<p class="muted">Aucun. Ce compte paiera ' + chf(PRIX) + ' par mois.</p><button class="btn" type="button" data-go="ouvrir">Offrir un avantage</button>';
    } else if (s.etat === 'pose') {
      h += '<p class="mq-av-titre">' + titre() + '</p><p class="muted">Pas encore abonné · à utiliser avant le ' + jourMots(1) + '</p>' + calendrier(false) +
        '<div class="actions-demo"><button class="btn" type="button" data-go="ouvrir">Modifier</button><button class="btn" type="button" data-go="retirer">Retirer</button></div>' +
        '<button type="button" class="mq-simul" data-go="abonner">Maquette' + NB + ': le client s\'abonne</button>';
    } else {
      var reste = s.sorte === 'reduit' ? s.payes + ' prélèvement' + (s.payes > 1 ? 's' : '') + ' à prix réduit sur ' + s.mois : 'Rien de prélevé avant le ' + jourMots(s.mois);
      h += '<p class="mq-av-titre">' + titre() + '</p><p class="muted">En cours · ' + reste + '</p>' + calendrier(true) +
        '<div class="actions-demo"><button class="btn" type="button" data-go="arreter">Arrêter l\'avantage</button></div>';
    }
    return h + '</section>';
  }
  function carteAbonnement() {
    if (s.etat !== 'cours') { return ''; }
    var ligne = s.sorte === 'reduit'
      ? 'Facture <a class="lien" data-go="rien">DICTA-2026-0020</a> · ' + chf(reduit()) + ' · Payrexx (active) · Payée le ' + jour(0)
      : 'Carte enregistrée le ' + jour(0) + ' · Payrexx · rien de prélevé';
    return '<section class="card" aria-labelledby="titre-abonnement"><h2 id="titre-abonnement">Abonnement</h2><div class="abonnement-equipe">' +
      '<p><b>Dicta Solo, au mois</b> · du ' + jour(0) + ' au ' + jour(s.sorte === 'reduit' ? 1 : s.mois) + '</p><p>' + ligne + '</p></div></section>';
  }
  function fil() {
    var l = [];
    if (s.etat === 'cours') { l.push(['10.12.2026 16:12', s.sorte === 'reduit' ? 'Abonnement payé' : 'Carte enregistrée, période offerte ouverte']); }
    if (s.etat !== 'aucun') { l.push(['10.12.2026 16:05', 'Avantage posé' + NB + ': ' + titreMin() + ', par Xavier']); }
    l.push(['09.12.2026 17:40', 'Offre prête'], ['09.12.2026 17:38', 'Dictée reçue'], ['02.12.2026 08:15', 'Compte gratuit créé']);
    return '<ul class="fil">' + l.map(function (e) { return '<li><time>' + e[0] + '</time><span>' + e[1] + '</span></li>'; }).join('') + '</ul>';
  }
  function puces(nom, valeurs, courant, suffixe) {
    return '<div class="mq-puces" role="group">' + valeurs.map(function (v) {
      return '<button type="button" data-go="' + nom + '-' + v + '" aria-pressed="' + (v === courant) + '">' + (suffixe === 'duree' ? duree(v) : v + NB + '%') + '</button>';
    }).join('') + '</div>';
  }
  function formulaire() {
    if (!s.feuille) { return ''; }
    var r = s.sorte === 'reduit';
    return '<div class="feuille-fond ouvert"><div class="feuille" role="dialog" aria-modal="true" aria-labelledby="av-titre"><div class="poignee" aria-hidden="true"></div><div class="mq-form">' +
      '<div class="mq-abo-tete"><small>Peinture Essai</small><button type="button" class="mq-fermer" data-go="fermer" aria-label="Fermer">×</button></div>' +
      '<h2 id="av-titre">Offrir un avantage</h2>' +
      '<div class="mq-sorte" role="group" aria-label="Sorte d\'avantage"><button type="button" data-go="sorte-reduit" aria-pressed="' + r + '">Prix réduit</button><button type="button" data-go="sorte-offert" aria-pressed="' + !r + '">Période offerte</button></div>' +
      (r ? '<span class="libelle">Réduction</span>' + puces('pour', [20, 30, 50, 70], s.pour, 'pour') : '') +
      '<span class="libelle">' + (r ? 'Pendant' : 'Durée offerte') + '</span>' + puces('mois', [1, 3, 6, 12], s.mois, 'duree') +
      '<span class="libelle">Ce que paiera le client</span>' + calendrier(false) +
      '<p class="mq-cout">Tu offres ' + chf(cout()) + ' en tout.</p>' +
      '<button class="btn primary large" type="button" data-go="poser">Poser l\'avantage</button>' +
      '<p class="liens"><a class="lien" data-go="fermer">Annuler</a></p></div></div></div>';
  }
  function ecranAdmin() {
    return '<div class="app"><header class="bar"><a class="back" data-go="rien">Clients</a><span class="role-puce">Administrateur</span></header>' +
      '<main class="screen gris"><div class="admin-tete"><h1>Peinture Essai</h1><p>' + (s.etat === 'cours' ? 'Compte' : 'Compte gratuit') + ' · luc@peinture-essai.ch</p></div>' +
      '<div class="jauge"><div class="haut"><span class="muted">Dictées reçues</span><b>5 / 5</b></div><progress max="5" value="5" aria-label="Dictées reçues sur le plafond du compte"></progress><span class="badge manque">Plafond atteint</span></div>' +
      carteAvantage() + carteAbonnement() + fil() + '</main>' +
      (s.snack ? '<div class="snack" role="status"><span>' + s.snack + '</span></div>' : '') +
      '<div class="bas">' + menu() + '</div></div>' + formulaire();
  }

  /* ---------- la fenêtre d'abonnement, vue par ce client ---------- */
  var BOUCLIER = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3l7 3v5c0 4.5-3 8.3-7 10-4-1.7-7-5.5-7-10V6z"/><path d="M8.5 12l2.5 2.5 4.5-4.5"/></svg>';
  function fenetreClient() {
    var cartes, bouton, note, offert = '';
    if (s.etat === 'aucun') {
      cartes = '<div class="mq-abo-choix" role="radiogroup" aria-label="Rythme de paiement">' +
        '<a class="mq-abo-carte" role="radio" aria-checked="true"><i class="mq-coche" aria-hidden="true"></i><span class="mq-abo-rythme">Au mois</span><b class="mq-abo-prix">' + chf(PRIX) + '</b><span>par mois</span><small>Sans engagement</small></a>' +
        '<a class="mq-abo-carte" role="radio" aria-checked="false"><i class="mq-coche" aria-hidden="true"></i><span class="mq-abo-rythme">À l\'année</span><b class="mq-abo-prix">' + chf(39) + '</b><span>par mois</span><small>' + chf(468) + ' facturés par an</small><em class="mq-badge">' + chf(60) + ' économisés par an</em></a></div>';
      bouton = 'S\'abonner · ' + chf(PRIX) + ' / mois';
      note = 'Carte ou TWINT · Résiliable à tout moment';
    } else if (s.sorte === 'reduit') {
      offert = '<span class="mq-offert">' + s.pour + NB + '% de réduction pendant ' + duree(s.mois) + '</span>';
      cartes = '<div class="mq-abo-choix mq-seul"><div class="mq-abo-carte" aria-checked="true"><span class="mq-abo-rythme">Au mois</span><b class="mq-abo-prix">' + chf(reduit()) + '</b><span>par mois pendant ' + duree(s.mois) + '</span><small>Puis ' + chf(PRIX) + ' par mois, dès le ' + jourMots(s.mois) + '</small></div></div>';
      bouton = 'S\'abonner · ' + chf(reduit()) + ' / mois';
      note = 'Carte ou TWINT · Résiliable à tout moment';
    } else {
      offert = '<span class="mq-offert">' + titre() + '</span>';
      cartes = '<div class="mq-abo-choix mq-seul"><div class="mq-abo-carte" aria-checked="true"><span class="mq-abo-rythme">Au mois</span><b class="mq-abo-prix">' + chf(0) + '</b><span>jusqu\'au ' + jourMots(s.mois) + '</span><small>Puis ' + chf(PRIX) + ' par mois</small></div></div>';
      bouton = 'Commencer · ' + chf(0) + ' aujourd\'hui';
      note = 'Carte demandée, rien n\'est prélevé aujourd\'hui. Premier prélèvement de ' + chf(PRIX) + ' le ' + jourMots(s.mois) + '. Résiliable avant.';
    }
    return '<div class="feuille-fond ouvert"><div class="feuille feuille-achat mq-abo" role="dialog" aria-modal="true" aria-labelledby="abo-titre"><div class="poignee" aria-hidden="true"></div><div class="achat">' +
      '<div class="mq-abo-tete"><small>Dicta Solo</small><button type="button" class="mq-fermer" data-go="rien" aria-label="Fermer">×</button></div>' +
      '<h2 id="abo-titre">Vos prochaines offres, en quelques minutes</h2>' + offert +
      '<p class="mq-abo-sous"><b>20' + NB + 'offres par mois</b> · 1' + NB + 'utilisateur</p>' + cartes +
      '<a class="btn primary large principal" data-go="rien">' + bouton + '</a>' +
      '<p class="mq-abo-note">' + note + '</p>' +
      '<div class="mq-abo-garantie">' + BOUCLIER + '<span><b>30 jours satisfait ou remboursé</b></span></div></div></div></div>';
  }
  function ecranClient() {
    var h = '<div class="app"><header class="bar"><h1>Mes offres</h1></header>';
    if (s.etat === 'cours') {
      return h + '<main class="screen gris"><p class="muted ent">Peinture Essai</p><div class="mq-vide">Le client est abonné. La dictée est ouverte.<br>' +
        (s.sorte === 'reduit' ? 'Il a payé ' + chf(reduit()) + '.' : 'Il n\'a rien payé. Sa carte est enregistrée.') + '</div></main></div>';
    }
    return h + '<div class="ruban-demo ruban-gratuit ruban-alerte" role="note"><span><b>Vos 5 offres gratuites sont faites</b></span><a class="btn" data-go="rien">S\'abonner</a></div>' +
      '<main class="screen gris"><p class="muted ent">Peinture Essai</p></main></div>' + fenetreClient();
  }

  function publier() {
    if (VUE === 'admin' && window.parent !== window) {
      window.parent.postMessage({ avantage: { etat: s.etat, sorte: s.sorte, pour: s.pour, mois: s.mois, payes: s.payes } }, '*');
    }
  }
  function rendre() {
    document.body.className = VUE === 'admin' ? 'admin' : '';
    document.body.innerHTML = VUE === 'admin' ? ecranAdmin() : ecranClient();
  }
  function go(a) {
    var m = a.match(/^(pour|mois)-(\d+)$/);
    s.snack = '';
    if (m) { s[m[1]] = parseInt(m[2], 10); }
    else if (a === 'sorte-reduit') { s.sorte = 'reduit'; }
    else if (a === 'sorte-offert') { s.sorte = 'offert'; }
    else if (a === 'ouvrir') { s.feuille = true; }
    else if (a === 'fermer') { s.feuille = false; }
    else if (a === 'poser') { s.feuille = false; s.etat = 'pose'; s.payes = 0; s.snack = 'Avantage posé' + NB + ': ' + titreMin() + '.'; }
    else if (a === 'retirer') { s.etat = 'aucun'; s.snack = 'Avantage retiré.'; }
    else if (a === 'abonner') { s.etat = 'cours'; s.payes = s.sorte === 'reduit' ? 1 : 0; }
    else if (a === 'arreter') { s.etat = 'aucun'; s.snack = 'Avantage arrêté. Prochain prélèvement' + NB + ': ' + chf(PRIX) + '.'; }
    else { return; }
    rendre();
    /* Le message s'efface seul, comme dans l'application : il ne doit pas rester sur les boutons. */
    clearTimeout(minuteur);
    if (s.snack) { minuteur = setTimeout(function () { s.snack = ''; rendre(); }, 2600); }
    /* La fenêtre ouverte ne change rien pour le client : il ne voit l'avantage qu'une fois posé. */
    if (a === 'poser' || a === 'retirer' || a === 'abonner' || a === 'arreter') { publier(); }
  }
  document.addEventListener('click', function (ev) {
    var e = ev.target.closest('[data-go]');
    if (e) { ev.preventDefault(); go(e.getAttribute('data-go')); }
  });
  window.addEventListener('message', function (ev) {
    var a = ev.data && ev.data.avantage;
    if (VUE === 'client' && a) { s.etat = a.etat; s.sorte = a.sorte; s.pour = a.pour; s.mois = a.mois; s.payes = a.payes; rendre(); }
  });
  window.addEventListener('hashchange', function () { location.reload(); });
  rendre();
}());
