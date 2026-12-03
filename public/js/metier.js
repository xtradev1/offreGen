// Généré par docs/plans/2026-11-27_site-vente/_controle/integrer.py depuis les sources de la maquette : ne pas éditer à la main.
// Couche « métier » de la page A (Xavier, 2026-12-02) : ?metier= règle la page sur un métier ; sans lui, le bouton
// « Choisissez votre métier » la règle. Les mots par activité sont ceux de src/Compte/Activite.php ; les exemples, ceux
// de sources/metiers.json (lignes vérifiées contre le catalogue par _controle/pdf.php) ; le reste, sources/metier-a.json.
// ?place=haut|phrase|bande : où se trouve le bouton (planche, analyse UX).
(function () {
  'use strict';
  var M = window.DICTA_METIERS || {};
  var X = window.DICTA_COUCHE || {};
  var NB = ' ', AP = '’', d = document;
  var GROUPES = {batiment: ['peintre', 'platrier', 'carreleur', 'macon', 'sanitaire', 'menuisier', 'sols', 'autre'], exterieur: ['paysagiste'], prestations: ['informatique', 'conseil', 'marketing', 'prestation']};
  var NOMS = {batiment: 'Bâtiment', exterieur: 'Extérieur', prestations: 'Prestations'};
  var ACT = {
    batiment: {h1: 'Dictez votre visite de chantier. Dicta rédige l\'offre pour vous.', groupe: 'pièce par pièce', Groupe: 'Pièce par pièce',
      h2: 'Décrivez les travaux comme à un collègue.', etqCalc: 'La pièce, la ligne et son calcul', etq: 'La pièce et la ligne', visite: 'Vous dictez la visite.',
      temps: 'Jusqu\'à 30 minutes de dictée : le temps de faire le tour du chantier.', puces: ['Salon', 'Cuisine', 'Chambre', 'Salle de bains'],
      range: 'Par pièce : votre offre suit le tour que vous avez fait.', additionne: 'Dicta additionne les surfaces et met les prix de votre catalogue. Vous corrigez une ligne si besoin.',
      vehicule: 'dans la camionnette', solo: 'Moins qu\'une heure de régie.', prix: 'vos prix'},
    exterieur: {h1: 'Dictez lors de votre visite. Dicta rédige l\'offre pour vous.', groupe: 'zone par zone', Groupe: 'Zone par zone',
      h2: 'Décrivez les travaux comme à un collègue.', etqCalc: 'La zone, la ligne et son calcul', etq: 'La zone et la ligne', visite: 'Vous dictez la visite.',
      temps: 'Jusqu\'à 30 minutes de dictée : le temps de faire le tour du terrain.', puces: ['Gazon', 'Haie', 'Entrée', 'Potager'],
      range: 'Par zone : gazon, haie, entrée, dans l\'ordre de votre visite.', additionne: 'Dicta additionne les longueurs et les surfaces, et met les prix de votre catalogue. Vous corrigez une ligne si besoin.',
      vehicule: 'dans la camionnette', solo: 'Moins qu\'une heure de régie.', prix: 'vos prix'},
    prestations: {h1: 'Dictez votre offre après le rendez-vous. Dicta la rédige pour vous.', groupe: 'prestation par prestation', Groupe: 'Prestation par prestation',
      h2: 'Décrivez la prestation comme à un collègue.', etqCalc: 'La ligne et son calcul', etq: 'La ligne de votre catalogue', visite: 'Vous dictez l\'offre.',
      temps: 'Jusqu\'à 30 minutes de dictée : le temps de tout décrire.', puces: ['Analyse', 'Réalisation', 'Formation', 'Frais'],
      range: 'Par catégorie de votre catalogue : analyse, réalisation, formation.', additionne: 'Dicta reprend les quantités et met les tarifs de votre catalogue. Vous corrigez une ligne si besoin.',
      vehicule: 'dans la voiture', solo: 'Moins qu\'une heure facturée.', prix: 'vos tarifs'}
  };
  function activite(k) { return GROUPES.exterieur.indexOf(k) >= 0 ? 'exterieur' : (GROUPES.prestations.indexOf(k) >= 0 ? 'prestations' : 'batiment'); }
  function $(s, r) { return (r || d).querySelector(s); }
  function $$(s, r) { return [].slice.call((r || d).querySelectorAll(s)); }
  function fr(t) { return String(t).replace(/ ([:;!?])/g, NB + '$1').replace(/« /g, '«' + NB).replace(/ »/g, NB + '»'); }
  function esc(t) { return String(t).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/"/g, '&quot;'); }
  function fmt(n) { var s = (Math.round(n * 100) / 100).toFixed(2).split('.'); return s[0].replace(/\B(?=(\d{3})+(?!\d))/g, AP) + '.' + s[1]; }
  function qte(q, u) { return q + NB + u; }
  function texte(el, t) { if (el) { el.textContent = fr(t); } }
  // Le dernier nœud de texte d'un élément (après une icône ou une pastille numérotée).
  function finTexte(el, t) { if (!el) { return; } var n = el.lastChild; if (n && n.nodeType === 3) { n.nodeValue = fr(t); } else { el.appendChild(d.createTextNode(fr(t))); } }
  function elle(m) { return /^Madame/.test(m.client); }

  // L'adresse : la clé de l'application ou le nom de personne (D2 de Xavier : jardinier, informaticien, consultant).
  var PAR_NOM = {};
  Object.keys(M).forEach(function (k) { PAR_NOM[k] = k; if (X[k]) { PAR_NOM[X[k].url] = k; } });
  PAR_NOM.independant = 'prestation';  // nom du deuxième tour, avant « service » (2026-12-02)
  var q = new URLSearchParams(location.search);
  var PLACE = 'haut';
  var actuel = PAR_NOM[(q.get('metier') || d.documentElement.dataset.pageMetier || '').toLowerCase()] || null;
  var tel = matchMedia('(max-width: 860px)').matches;
  d.documentElement.classList.add('mt-place-' + PLACE);

  var choix = $('#mt-choix'), pil = $('#mt-pilule'), liste = $('#mt-liste');

  function puces(conteneur, apres, sauf) {
    conteneur.innerHTML = '';
    Object.keys(GROUPES).forEach(function (a) {
      var ks = GROUPES[a].filter(function (k) { return k !== sauf; });
      if (!ks.length) { return; }
      var g = d.createElement('div'); g.className = 'mt-groupe';
      var h = d.createElement('h3'); h.textContent = NOMS[a]; g.appendChild(h);
      var p = d.createElement('div'); p.className = 'mt-puces';
      ks.forEach(function (k) {
        var b = d.createElement('button'); b.type = 'button'; b.className = 'mt-puce'; b.dataset.m = k; b.textContent = M[k].libelle;
        b.addEventListener('click', function () { choisir(k); if (apres) { apres(); } });
        p.appendChild(b);
      });
      g.appendChild(p); conteneur.appendChild(g);
    });
  }

  // Le bouton, là où le placement le met.
  var introVue = tel ? $('.hero .intro.apres') || $('.hero .intro') : $('.hero .intro');
  if (PLACE === 'bande') { var nav = $('.bande nav'); (nav || $('.bande .in')).insertAdjacentElement(nav ? 'afterend' : 'beforeend', choix); }
  function ouvrir(v) {
    liste.classList.toggle('mt-ouverte', v); pil.setAttribute('aria-expanded', v ? 'true' : 'false');
    if (v) { var b = liste.querySelector('[aria-pressed="true"]') || liste.querySelector('.mt-puce'); if (b) { b.focus(); } }
  }
  puces(liste, function () { ouvrir(false); pil.focus(); });
  pil.addEventListener('click', function (ev) { ev.stopPropagation(); ouvrir(!liste.classList.contains('mt-ouverte')); });
  liste.addEventListener('click', function (ev) { ev.stopPropagation(); });
  d.addEventListener('click', function () { ouvrir(false); });
  d.addEventListener('keydown', function (ev) { if (ev.key === 'Escape' && liste.classList.contains('mt-ouverte')) { ouvrir(false); pil.focus(); } });

  // Plus de rappel du métier dans la bande en défilant (Xavier, 2026-12-02 : « il faut enlever ce choix du métier.
  // C'est pas grave. Les gens, ils vont choisir au début. »).
  var rappel = null;

  function etiquette(k) {
    if (PLACE === 'phrase') { return k ? M[k] && X[k].pl : X.peintre.pl; }
    if (PLACE === 'bande') { return k ? M[k].libelle : 'Votre métier'; }
    return k ? 'Pour les ' + X[k].pl : 'Choisissez votre métier';
  }

  // Une ligne d'offre dans le balisage de la vraie page (.ligne, .q).
  function ligneHtml(l, prix, classe, extra) {
    return '<div class="ligne' + (classe ? ' ' + classe : '') + '">' + esc(fr(l.nom)) + '<div class="q"><span>' + esc(qte(l.q, l.u)) + ' × ' + fmt(prix) + '</span><b>' + fmt(l.q * prix) + '</b></div>' + (extra || '') + '</div>';
  }
  function bulle(c) { return c && c[1] ? '<div><span class="bulle">' + esc(c[1].replace(/ m²| m| h/g, function (u) { return NB + u.trim(); }) + ' ' + qte(c[2], c[3])) + '</span></div>' : ''; }
  // L'étiquette d'une option ou d'une variante, hors du total comme dans l'application (Offre\Options).
  function nature(l, m) { return l.nature === 'variante' ? 'Variante, à la place de « ' + m.lignes[l.remplace].nom + ' »' : 'Option, hors du total'; }
  function remDicte(l) { return '<div class="rem"><span>Prix dicté ' + fmt(l.dicte) + ', catalogue ' + fmt(l.p) + '</span></div><span class="okbtn">Prendre ' + fmt(l.dicte) + '</span>'; }

  function remplir(k) {
    var m = M[k], x = X[k], a = activite(k), w = ACT[a];
    var l2 = m.lignes[x.phr[0][1]], l3 = m.lignes[x.phr[1][1]], c = x.calc, lc = m.lignes[c[4]];
    // La ligne en option ou en variante de l'exemple, et sa phrase dans la dictée (« En option, ... »).
    var lo = m.lignes.filter(function (l) { return l.nature; })[0] || null;
    var po = (m.dictee.match(/En (?:option|variante)[^.]*\./) || [''])[0];
    var pour = x.pour || x.pl;
    d.title = 'Dicta, pour les ' + pour;

    // Haut de page
    texte($('.hero h1'), w.h1);
    var intro = a === 'prestations' ? 'Vous décrivez la prestation, l\'offre arrive chiffrée avec vos tarifs.' : 'Vous parlez ' + w.groupe + ', l\'offre arrive chiffrée avec vos prix.';
    $$('.hero .intro').forEach(function (p) {
      if (PLACE === 'phrase' && p === introVue) {
        p.textContent = '';
        p.appendChild(d.createTextNode('Une application pour les'));  // le bouton dit « services » : phrase courte voulue
        p.appendChild(choix);
        p.appendChild(d.createTextNode(fr('. ' + intro)));
      } else { texte(p, 'Une application pour les ' + pour + '. ' + intro); }
    });
    var mh = $('.metiers-h'); if (mh) { mh.hidden = true; }

    // La démonstration du haut de page : les mots dits, puis les lignes écrites.
    var mots = $('#scene .plan[data-p="0"] .mots');
    if (mots) {
      // La dictée parlée (Xavier, 2026-12-02 : « comme une conversation »). Chaque mot porte son rang (--i) : la feuille
      // du site n'en définit que 24 (z16 à z39). Souligné : le prix dicté, du dernier « à » avant « francs » jusqu'à « francs ».
      var dits = x.parle.split(' '), debutPrix = {}, finPrix = {};
      dits.forEach(function (mot, i) {
        if (!/^francs/.test(mot)) { return; }
        for (var j = i - 1; j >= Math.max(0, i - 5); j--) { if (dits[j] === 'à') { debutPrix[j] = true; finPrix[i] = true; break; } }
      });
      var h = '';
      dits.forEach(function (mot, i) {
        if (debutPrix[i]) { h += '<mark>'; }
        h += '<span class="mot" data-i="' + i + '">' + esc(mot) + (i < dits.length - 1 ? ' ' : '') + '</span>';
        if (finPrix[i]) { h += '</mark>'; }
      });
      mots.innerHTML = h;
      $$('.mot', mots).forEach(function (s) { s.style.setProperty('--i', s.dataset.i); });
    }
    var plan = $('#scene .plan[data-p="1"]');
    if (plan) {
      $$('.ligne', plan).forEach(function (n) { n.remove(); });
      plan.insertAdjacentHTML('beforeend', ligneHtml(l2, l2.p, 'a0', c[4] === x.phr[0][1] ? bulle(c) : '') + ligneHtml(l3, l3.p, 'av a1', remDicte(l3))
        + (lo ? ligneHtml(lo, lo.p, 'a2 mt-hors', '<div class="mt-nat">' + esc(nature(lo, m)) + '</div>') : ''));
      texte($('.piece span', plan), m.piece || m.objet);  // prestations : l'objet (les lignes viennent de plusieurs catégories)
      texte($('.piece .tot', plan), fmt(l2.q * l2.p + l3.q * l3.p));
    }
    var doc = $('#scene img.doc');
    if (doc) {
      doc.onload = function () { doc.setAttribute('width', doc.naturalWidth); doc.setAttribute('height', doc.naturalHeight); };
      doc.src = '/img/vente/pdf-' + k + '-dicte.jpg'; doc.alt = 'L\'offre en PDF de ' + m.entreprise;
    }
    var dire = $('#scene .dires p[data-p="0"]');
    if (dire) { dire.innerHTML = '<b>Dicter.</b> ' + esc(fr('Vous touchez le micro et vous parlez, jusqu\'à 30 minutes, ' + w.groupe + '. Si le réseau tombe, la dictée reste sur le téléphone.')); }

    // Le lien de la navigation vers le récit.
    var lien = $('.bande nav a[href="#fil"]'); if (lien) { texte(lien, a === 'prestations' ? 'Du rendez-vous à la signature' : (a === 'exterieur' ? 'De la visite à la signature' : 'Du chantier à la signature')); }

    // Une offre, du premier rendez-vous à la signature.
    var fil = $('#fil');
    if (fil) {
      // Le titre suit le lien de la navigation (Xavier, 2026-12-03 : « vérifie que tout ce qui doit être adapté est adapté »).
      texte($('.tete h2', fil), a === 'prestations' ? 'Une offre, du rendez-vous à la signature.' : (a === 'exterieur' ? 'Une offre, de la visite à la signature.' : 'Une offre, du chantier à la signature.'));
      texte($('.chapo', fil), 'Mardi après-midi, chez ' + m.client + ', à ' + m.lieu + '. Suivez son offre.');
      var et = $$('.etape-f', fil);
      if (et.length === 4) {
        finTexte($('.quand', et[0]), 'Mardi, 16 h 40, chez ' + (elle(m) ? 'la cliente' : 'le client'));
        texte($('h3', et[0]), w.visite);
        texte($('h3 + p', et[0]), w.Groupe + ', comme à un collègue.');
        finTexte($('.quand', et[1]), 'Mardi, 16 h 45, ' + w.vehicule);
        // Fil refait sur les images de Xavier (2026-12-02) : ses phrases des étapes 2 à 4 valent pour tous les
        // métiers ; seuls le client, la phrase dictée et le montant suivent le métier. Les études ont quitté le fil.
        texte($('.dictee-f-cite', et[0]), '« ' + x.phr[0][0] + ' »');
        texte($('.envoi-f .ligne-f b', et[1]), 'Offre n°' + NB + '1, ' + m.client);
        texte($('.envoi-f .ligne-f span', et[1]), 'CHF' + NB + fmt(m.lignes.reduce(function (s, l) { return s + (l.nature ? 0 : l.q * l.p); }, 0)));
        finTexte($('.gain-f', et[1]), (elle(m) ? 'Votre cliente reçoit' : 'Votre client reçoit') + ' son offre le jour même.');
        // Les prestations dictent après le rendez-vous (titre du haut de page) : pas pendant une visite.
        finTexte($('.gain-f', et[0]), a === 'prestations' ? 'Votre offre se prépare juste après le rendez-vous.' : 'Votre offre se prépare pendant la visite.');
        texte($('h3 + p', et[2]), m.client + " n'a pas encore répondu ? Dicta vous le rappelle et prépare un message de relance. Un geste suffit pour l'envoyer.");
        texte($('h3 + p', et[3]), m.client + ' accepte votre offre. Vous la transformez directement en facture, avec son QR-code de paiement.');
      }
    }

    // Faites le compte : montant moyen d'une offre selon l'activité (Xavier, 2026-12-03 ; ordres de grandeur, aucune
    // étude ne donne de moyenne). Le visiteur le change ensuite avec les boutons.
    var mt = $('#c-montant'), zc = $('#calculette');
    if (mt && zc) {
      var montant = a === 'prestations' ? 4000 : 3000;
      mt.dataset.v = montant; mt.textContent = fmt(montant).replace('.00', '') + NB + 'CHF';
      zc.dispatchEvent(new CustomEvent('dicta-recalcul'));
    }

    // « Ce qu'attendent vos clients. » : artisan et visite pour le bâtiment et l'extérieur, prestataire et rendez-vous
    // pour les prestations (Xavier, 2026-12-03 : « doit être adapté le terme artisan »).
    var etudes = $$('#clients .etude-f > p:nth-child(2)');
    if (etudes.length === 2) {
      texte(etudes[0], 'aimeraient avoir leur offre au plus tard le lendemain ' + (a === 'prestations' ? 'du rendez-vous.' : 'de la visite.'));
      texte(etudes[1], 'disent qu' + "'" + (a === 'prestations' ? 'un prestataire' : 'un artisan') + ' les a laissés sans nouvelles.');
    }

    // « Vos données en Suisse » : pour les prestations, la dictée ne part pas d'un chantier.
    $$('#suisse b').forEach(function (el) {
      if (!el.dataset.mtOrig) { el.dataset.mtOrig = el.textContent; }
      if (el.dataset.mtOrig === 'Votre chantier') { el.textContent = a === 'prestations' ? 'Votre téléphone' : 'Votre chantier'; }
    });
    $$('#suisse p, #suisse figcaption, #suisse span').forEach(function (el) {
      [].forEach.call(el.childNodes, function (n) {
        if (n.nodeType !== 3) { return; }
        if (n.mtOrig === undefined) { n.mtOrig = n.nodeValue; }
        if (n.mtOrig.indexOf('La dictée part du chantier vers') >= 0) {
          n.nodeValue = a === 'prestations' ? n.mtOrig.replace('La dictée part du chantier vers', 'La dictée part de votre téléphone vers') : n.mtOrig;
        }
      });
    });

    // Décrivez les travaux comme à un collègue.
    var di = $('#dicter');
    if (di) {
      texte($('.tete h2', di), w.h2);
      var ph = $$('.phrase', di);
      if (ph.length === 3) {
        texte($('.dite', ph[0]), '« Offre pour ' + m.client + ', à ' + m.lieu + '. »');
        texte($('.ecrite .val', ph[0]), m.client + ', ' + m.lieu);
        texte($('.dite', ph[1]), '« ' + x.phr[0][0] + ' »');
        var avecCalc = c[1] && c[4] === x.phr[0][1];
        $('.ecrite', ph[1]).innerHTML = '<p class="etq">' + esc(avecCalc ? w.etqCalc : w.etq) + '</p><div class="carte-ligne">' + ligneHtml(l2, l2.p, '', avecCalc ? bulle(c) : '') + '</div>';
        texte($('.dite', ph[2]), '« ' + x.phr[1][0] + ' »');
        $('.ecrite', ph[2]).innerHTML = '<p class="etq">Votre prix dicté</p><div class="carte-ligne">' + ligneHtml(l3, l3.dicte, '', c[1] && c[4] === x.phr[1][1] ? bulle(c) : '') + '</div>';
      }
    }

    // Ce que Dicta fait pour vous : le calcul, la vérification du prix, le temps.
    var cases = $$('#produit .bento .case');
    if (cases.length >= 3) {
      texte($('.cit2', cases[0]), '« ' + c[0] + ' »');
      var calc = $('.gros .calc', cases[0]); if (calc) { calc.hidden = !c[1]; if (c[1]) { texte(calc, c[1]); } }
      var cpt = $('.gros [data-compte]', cases[0]); if (cpt) { cpt.dataset.compte = c[2]; cpt.textContent = c[2]; }
      texte($('.gros .trait small', cases[0]), c[3]);
      var cl = $('.carte-ligne', cases[0]); if (cl) { cl.innerHTML = ligneHtml(lc, lc.p, '', ''); }
      var duel = $$('.duel b', cases[1]); if (duel.length === 2) { duel[0].textContent = fmt(l3.dicte); duel[1].textContent = fmt(l3.p); }
      var cl2 = $('.carte-ligne', cases[1]); if (cl2) { cl2.innerHTML = ligneHtml(l3, l3.p, 'av', remDicte(l3)); }
      $$('.pieces span', cases[2]).forEach(function (s, i) { s.textContent = w.puces[i] || ''; });
      texte($('p:last-child', cases[2]), w.temps);
    }

    // Dicta connaît votre métier.
    var gen = k === 'autre' || k === 'prestation';
    texte($('#mt-connait-titre'), gen ? 'Dicta part d\'un catalogue général.' : 'Dicta connaît votre métier.');
    texte($('#mt-connait-chapo'), gen ? 'Des prix de départ pour commencer. Remplacez-les par les vôtres : Dicta reprend vos désignations à la dictée suivante.' : 'Ses prix de départ, ses mots, sa façon de ranger une offre.');
    // La page A garde le choix du métier sans cette section (Xavier, 2026-12-03) : tout ce qui suit la suppose présente.
    var t = $('#mt-catalogue');
    if (t) {
      t.innerHTML = '';
      x.cat.forEach(function (r) { var tr = t.insertRow(); tr.insertCell().textContent = fr(r[0]); tr.insertCell().textContent = fmt(r[2]) + ' / ' + r[1]; });
      var mo = $('#mt-mots'); mo.innerHTML = '';
      x.mots.forEach(function (w2) { var s = d.createElement('span'); s.textContent = w2; mo.appendChild(s); });
      texte($('#mt-range'), w.range);
      puces($('#mt-autres-liste'), function () { scrollTo({top: 0, behavior: 'smooth'}); }, k);
    }

    // Tarifs (D5 et E2 de Xavier : Solo générique, sans « Moins qu'une heure... »).
    // Depuis le 2026-12-02, la phrase de Solo est celle de Xavier (« Pour une gestion individuelle de vos offres. ») : plus remplacée ici.
    // Le témoignage d'exemple est celui d'un peintre : il ne paraît que sur la page des peintres.
    var tem = $('figure.temoignage'); if (tem) { tem.hidden = k !== 'peintre'; }

    // L'essai : l'exemple de dictée, et le métier présélectionné (D6 de Xavier).
    var rq = $('.rec-quoi'); if (rq) { texte(rq, 'Par exemple : « ' + m.client + ', à ' + m.lieu + '. ' + x.phr[0][0] + ' »'); }
  }

  function marquer(k) {
    $$('.mt-puce').forEach(function (b) { b.setAttribute('aria-pressed', b.dataset.m === k ? 'true' : 'false'); });
    var lab = etiquette(k);
    $('#mt-pilule-texte').textContent = lab;
    pil.classList.toggle('mt-vide', !k);
    if (rappel) { rappel.textContent = k ? M[k].libelle + ' ▾' : 'Votre métier ▾'; }
    window.dictaMetier = k;
  }

  function choisir(k) {
    actuel = k;
    remplir(k); marquer(k);
    // L'adresse garde le métier, sous son nom de personne : copiée ou transmise, elle rouvre la même page.
    q.delete('metier');
    try { history.replaceState(null, '', '/metiers/' + X[k].url + (q.toString() ? '?' + q.toString() : '')); } catch (e) {}
  }

  remplir(actuel || 'peintre');
  marquer(actuel);
  // E5 de Xavier : une ligne par défaut ; ?liste=complete : tous les métiers ; 0 : rien.
  var autres = $('#mt-autres'), ligne = $('#mt-autre-lien'), lc = 'lien';
  if (autres && (lc === '0' || lc === 'lien')) { autres.hidden = true; }
  if (ligne && lc === 'lien') {
    ligne.hidden = false;
    $('#mt-autre-bouton').addEventListener('click', function (ev) { ev.stopPropagation(); scrollTo({top: 0, behavior: 'smooth'}); setTimeout(function () { ouvrir(true); }, 450); });
  }
})();
